<?php
/**
 * pos/pos.php
 * Point of Sale (loads inside the admin iframe).
 *  - The cart, live totals, Calculate Change, the keypad and New are handled
 *    in JavaScript (below).
 *  - Search (Transaction ID) loads a saved sale so it can be changed.
 *  - Save sends the cart as JSON; PHP re-checks everything, then inserts
 *    one pos_sales row per item, all sharing one transaction_id.
 *  - Update re-checks the same way, then replaces the loaded sale's rows.
 *    The sale keeps its transaction_id, cashier and sale date.
 *
 * How the amounts are stored per row:
 *  - unit_price, quantity, discount_amount and total_amount belong to that item
 *    (total_amount = unit_price x quantity - discount_amount).
 *  - discount_type, payment_type, amount_given and change_amount belong to the
 *    whole transaction, so every row of the same transaction repeats them.
 */
require_once __DIR__ . '/../config/auth.php';   // session check
require_once __DIR__ . '/../config/db.php';     // $pdo

// Product catalog for the picture grid (pos/products.php)
$products = require __DIR__ . '/products.php';

// Categories come from the catalog, so the dropdowns and the server check below always match
$categories = array_values(array_unique(array_column($products, 'category')));

// Use a cover only when the file is really there; otherwise the card shows a letter placeholder
foreach ($products as $i => $p) {
    $products[$i]['has_image'] = $p['image'] !== ''
        && is_file(__DIR__ . '/../assets/img/products/' . basename($p['image']));
}

// Discount types: value saved in discount_type => rate
$discounts = [
    'Senior Citizen' => 0.20,
    'Discount Card'  => 0.10,
    'Employee'       => 0.15,
    'None'           => 0.00,
];
// Types that older sales may still have. Offered only when updating such a sale.
$oldDiscounts = ['PWD' => 0.20];

// What the cashier sees for each type
$discountLabels = [
    'Senior Citizen' => 'Senior Citizen',
    'Discount Card'  => 'With Disc. Card',
    'Employee'       => 'Employee Disc.',
    'None'           => 'No Discount',
    'PWD'            => 'PWD (old sale)',
];

$paymentTypes = ['Cash', 'GCash', 'Card'];

const MAX_PRICE    = 99999999.99;     // DECIMAL(10,2)
const MAX_TOTAL    = 9999999999.99;   // DECIMAL(12,2)
const MAX_QUANTITY = 9999;

$cashierName = $_SESSION['full_name'] ?? 'Cashier';

// Values kept after a failed Save / Update, or filled in by Search
$cart         = [];
$discountType = 'None';
$paymentType  = 'Cash';
$amountGiven  = '';
$searchTxn    = '';
$loadedTxn    = '';   // transaction loaded with Search (enables Update)
$loadedRows   = [];   // its saved rows
$notice       = '';   // green message, e.g. "Sale TXN-... loaded."
$errors       = [];
$fieldErrors  = [];

function e($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

// A posted text value ('' when missing or not text)
function post($name)
{
    return isset($_POST[$name]) && is_string($_POST[$name]) ? trim($_POST[$name]) : '';
}

// Rounds to centavos (half a centavo rounds up). Written with the exact same
// steps as round2() in the JavaScript below, so the page and the server
// always get the same centavo.
function round2($value)
{
    return floor(($value + PHP_FLOAT_EPSILON) * 100 + 0.5) / 100;
}

// All rows of one saved sale, in the order they were added
function findSale(PDO $pdo, $transactionId)
{
    $stmt = $pdo->prepare('SELECT * FROM pos_sales WHERE transaction_id = ? ORDER BY id');
    $stmt->execute([$transactionId]);
    return $stmt->fetchAll();
}

// Discount types this sale may use: the current ones, plus its own old type
// (e.g. PWD) when a sale that already had it is loaded
function discountOptions(array $discounts, array $oldDiscounts, array $loadedRows)
{
    $old = $loadedRows ? $loadedRows[0]['discount_type'] : '';
    if (isset($oldDiscounts[$old])) {
        $discounts[$old] = $oldDiscounts[$old];
    }
    return $discounts;
}

/**
 * Reads and checks the cart sent by the page (never trusts the browser's totals).
 * Returns [items that passed, error message or ''].
 */
function readCart($json, array $allowedCategories)
{
    $posted = json_decode($json, true);
    if (!is_array($posted)) {
        $posted = [];
    }

    $cart = [];
    foreach ($posted as $item) {
        if (!is_array($item)) {
            return [$cart, 'One of the cart items is not valid. Please clear the cart and add the items again.'];
        }
        $category = trim((string) ($item['category'] ?? ''));
        $barcode  = trim((string) ($item['barcode'] ?? ''));
        $name     = trim((string) ($item['product_name'] ?? ''));
        $price    = $item['unit_price'] ?? '';
        $qty      = $item['quantity'] ?? '';

        $valid = in_array($category, $allowedCategories, true)
              && $barcode !== '' && mb_strlen($barcode) <= 50
              && $name !== ''    && mb_strlen($name) <= 150
              && is_numeric($price) && $price >= 0 && $price <= MAX_PRICE
              && filter_var($qty, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => MAX_QUANTITY]]) !== false;

        if (!$valid) {
            return [$cart, 'One of the cart items is not valid. Please clear the cart and add the items again.'];
        }

        $cart[] = [
            'category'     => $category,
            'barcode'      => $barcode,
            'product_name' => $name,
            'unit_price'   => round2((float) $price),
            'quantity'     => (int) $qty,
        ];
    }
    return [$cart, ''];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $action = post('action');
    if (!in_array($action, ['load', 'save', 'update'], true)) {
        $action = 'save';
    }

    $discountType = post('discount_type') !== '' ? post('discount_type') : 'None';
    $paymentType  = post('payment_type') !== '' ? post('payment_type') : 'Cash';
    $amountGiven  = str_replace(',', '', post('amount_given'));
    $searchTxn    = strtoupper(post('search_txn'));

    // A loaded sale must still exist
    $loadedTxn = post('loaded_txn');
    if ($loadedTxn !== '') {
        $loadedRows = findSale($pdo, $loadedTxn);
        if (!$loadedRows) {
            $errors[]  = 'Sale ' . $loadedTxn . ' no longer exists. Click New to start over.';
            $loadedTxn = '';
        }
    }

    // Items of an old sale may use categories that are no longer in the catalog
    $allowedCategories = array_merge($categories, array_column($loadedRows, 'category'));

    // ------------------------------------------------------------------
    // SEARCH: load a saved sale by its Transaction ID so it can be updated
    // ------------------------------------------------------------------
    if ($action === 'load') {
        // If the sale can't be loaded, keep what was on the page
        [$cart] = readCart(post('cart_json'), $allowedCategories);

        if ($loadedTxn !== '') {
            $errors[] = 'Sale ' . $loadedTxn . ' is already loaded. Click New first to search another sale.';
        } elseif ($searchTxn === '') {
            $fieldErrors['search_txn'] = 'Enter a Transaction ID to search.';
        } elseif (!preg_match('/^TXN-\d{8}-\d{4,}$/', $searchTxn)) {
            $fieldErrors['search_txn'] = 'A Transaction ID looks like TXN-20261129-0001.';
        } else {
            $rows = findSale($pdo, $searchTxn);
            if (!$rows) {
                $fieldErrors['search_txn'] = 'No sale was found with Transaction ID ' . $searchTxn . '.';
            } else {
                $loadedTxn  = $searchTxn;
                $loadedRows = $rows;
                $cart = array_map(function ($row) {
                    return [
                        'category'     => $row['category'],
                        'barcode'      => $row['barcode'],
                        'product_name' => $row['product_name'],
                        'unit_price'   => (float) $row['unit_price'],
                        'quantity'     => (int) $row['quantity'],
                    ];
                }, $rows);
                $discountType = $rows[0]['discount_type'];
                $paymentType  = $rows[0]['payment_type'];
                $amountGiven  = number_format((float) $rows[0]['amount_given'], 2, '.', '');
                $notice = 'Sale ' . $loadedTxn . ' loaded. Change the items, quantities, discount or cash given, then click Update.';

                if (!array_key_exists($discountType, discountOptions($discounts, $oldDiscounts, $loadedRows))) {
                    $notice .= ' Its discount "' . $discountType . '" is no longer offered, so No Discount is selected.';
                    $discountType = 'None';
                }
            }
        }

    // ------------------------------------------------------------------
    // SAVE (new sale) and UPDATE (the loaded sale)
    // ------------------------------------------------------------------
    } else {

        if ($action === 'update' && $loadedTxn === '' && empty($errors)) {
            $errors[] = 'Search a saved sale by its Transaction ID before clicking Update.';
        }
        if ($action === 'save' && $loadedTxn !== '') {
            $errors[] = 'This sale is already saved as ' . $loadedTxn . '. Click Update to save your changes, or New to start a new sale.';
        }

        $discountRates = discountOptions($discounts, $oldDiscounts, $loadedRows);
        if (!array_key_exists($discountType, $discountRates)) {
            $errors[] = 'Please choose a valid discount type.';
            $discountType = 'None';
        }
        if (!in_array($paymentType, $paymentTypes, true)) {
            $fieldErrors['payment_type'] = 'Please choose Cash, GCash or Card.';
            $paymentType = 'Cash';
        }

        // 1. Read and check every cart item
        [$cart, $cartError] = readCart(post('cart_json'), $allowedCategories);
        if ($cartError !== '') {
            $errors[] = $cartError;
        } elseif (empty($cart)) {
            $errors[] = 'The cart is empty. Please add at least 1 item before saving.';
        }

        // 2. Re-compute the totals on the server
        $rate          = $discountRates[$discountType];
        $subtotal      = 0.0;
        $totalDiscount = 0.0;
        foreach ($cart as $i => $item) {
            $lineTotal    = round2($item['unit_price'] * $item['quantity']);
            $lineDiscount = round2($lineTotal * $rate);

            $cart[$i]['discount_amount'] = $lineDiscount;
            $cart[$i]['total_amount']    = round2($lineTotal - $lineDiscount);

            $subtotal      += $lineTotal;
            $totalDiscount += $lineDiscount;
        }
        $subtotal      = round2($subtotal);
        $totalDiscount = round2($totalDiscount);
        $totalDue      = round2($subtotal - $totalDiscount);

        if ($subtotal > MAX_TOTAL) {
            $errors[] = 'The cart total is too large to save.';
        }

        // 3. Amount Given must cover the Total Due
        if ($amountGiven === '') {
            $fieldErrors['amount_given'] = 'Amount Given is required.';
        } elseif (!is_numeric($amountGiven) || $amountGiven < 0 || $amountGiven > MAX_TOTAL) {
            $fieldErrors['amount_given'] = 'Amount Given must be a valid amount.';
        } elseif (!empty($cart) && round2((float) $amountGiven) < $totalDue) {
            $fieldErrors['amount_given'] = 'Amount Given must be at least ₱' . number_format($totalDue, 2) . ' (the Total Due).';
        }

        // 4. Save / Update
        if (empty($errors) && empty($fieldErrors)) {
            $given  = round2((float) $amountGiven);
            $change = round2($given - $totalDue);
            $money  = function ($value) {
                return number_format((float) $value, 2, '.', '');
            };

            try {
                $pdo->beginTransaction();
                $ready = true;

                if ($action === 'update') {
                    // Lock the sale's rows, keep its cashier and date, then replace its items
                    $lock = $pdo->prepare(
                        'SELECT cashier_name, sale_date FROM pos_sales
                          WHERE transaction_id = ?
                          ORDER BY id
                          FOR UPDATE'
                    );
                    $lock->execute([$loadedTxn]);
                    $originalRows = $lock->fetchAll();

                    if (!$originalRows) {
                        $ready = false;
                        $pdo->rollBack();
                        $errors[]   = 'Sale ' . $loadedTxn . ' no longer exists. Click New to start over.';
                        $loadedTxn  = '';
                        $loadedRows = [];
                    } else {
                        $transactionId = $loadedTxn;
                        $rowCashier    = $originalRows[0]['cashier_name'];
                        $rowDate       = $originalRows[0]['sale_date'];
                        $pdo->prepare('DELETE FROM pos_sales WHERE transaction_id = ?')->execute([$loadedTxn]);
                    }
                } else {
                    // Next transaction number for today, e.g. TXN-20261129-0001.
                    // FOR UPDATE locks the range so two cashiers can't get the same number.
                    $prefix = 'TXN-' . date('Ymd') . '-';
                    $last   = $pdo->prepare(
                        'SELECT transaction_id FROM pos_sales
                          WHERE transaction_id LIKE ?
                          ORDER BY transaction_id DESC
                          LIMIT 1
                          FOR UPDATE'
                    );
                    $last->execute([$prefix . '%']);
                    $lastId = $last->fetchColumn();
                    $next   = $lastId ? ((int) substr($lastId, -4)) + 1 : 1;
                    $transactionId = $prefix . str_pad((string) $next, 4, '0', STR_PAD_LEFT);
                    $rowCashier    = $cashierName;
                    $rowDate       = date('Y-m-d H:i:s');
                }

                if ($ready) {
                    $insert = $pdo->prepare(
                        'INSERT INTO pos_sales
                            (transaction_id, cashier_name, category, barcode, product_name, unit_price, quantity,
                             discount_type, discount_amount, total_amount, payment_type, amount_given, change_amount,
                             sale_date)
                         VALUES
                            (:transaction_id, :cashier_name, :category, :barcode, :product_name, :unit_price, :quantity,
                             :discount_type, :discount_amount, :total_amount, :payment_type, :amount_given, :change_amount,
                             :sale_date)'
                    );

                    foreach ($cart as $item) {
                        $insert->execute([
                            ':transaction_id'  => $transactionId,
                            ':cashier_name'    => $rowCashier,
                            ':category'        => $item['category'],
                            ':barcode'         => $item['barcode'],
                            ':product_name'    => $item['product_name'],
                            ':unit_price'      => $money($item['unit_price']),
                            ':quantity'        => $item['quantity'],
                            ':discount_type'   => $discountType,
                            ':discount_amount' => $money($item['discount_amount']),
                            ':total_amount'    => $money($item['total_amount']),
                            ':payment_type'    => $paymentType,
                            ':amount_given'    => $money($given),
                            ':change_amount'   => $money($change),
                            ':sale_date'       => $rowDate,
                        ]);
                    }

                    $pdo->commit();

                    // Reload so a browser refresh can't save the same sale twice
                    $key = $action === 'update' ? 'updated' : 'saved';
                    header('Location: pos.php?' . $key . '=' . urlencode($transactionId));
                    exit;
                }

            } catch (PDOException $ex) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();   // nothing changes if any item fails
                }
                error_log('POS ' . $action . ' failed: ' . $ex->getMessage());
                $errors[] = 'Something went wrong while saving. Please try again.';
            }
        }
    }

    if (!empty($fieldErrors) && empty($errors)) {
        $errors[] = $action === 'load' ? 'The sale could not be loaded.' : 'Please fix the highlighted fields below.';
    }
}

// Success pop-up: only show a transaction ID in the expected format
$doneId    = '';
$doneTitle = 'Saved';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    foreach (['saved' => 'Saved', 'updated' => 'Updated'] as $key => $title) {
        if (isset($_GET[$key]) && is_string($_GET[$key]) && preg_match('/^TXN-\d{8}-\d{4,}$/', $_GET[$key])) {
            $doneId    = $_GET[$key];
            $doneTitle = $title;
        }
    }
}

// What the page shows
$isLoaded        = $loadedTxn !== '';
$discountOptions = discountOptions($discounts, $oldDiscounts, $loadedRows);
if (!array_key_exists($discountType, $discountOptions)) {
    $discountType = 'None';
}
// A loaded sale shows its own cashier and date
$headerCashier = $isLoaded ? $loadedRows[0]['cashier_name'] : $cashierName;
$headerDate    = $isLoaded ? date('l, F j, Y g:i A', strtotime($loadedRows[0]['sale_date'])) : date('l, F j, Y');

function fieldError($name, $fieldErrors)
{
    return isset($fieldErrors[$name])
        ? '<span class="form-error">' . e($fieldErrors[$name]) . '</span>'
        : '';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Point of Sale</title>
    <link rel="icon" type="image/svg+xml" href="../assets/img/favicon.svg">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Poppins:wght@500;600;700&display=swap">
    <!-- ?v= changes whenever style.css changes, so browsers never keep an old copy -->
    <link rel="stylesheet" href="../assets/css/style.css?v=<?= filemtime(__DIR__ . '/../assets/css/style.css') ?>">
</head>
<body>

<main class="page page-wide">

    <div class="page-header">
        <div>
            <h1>POINT OF SALE (POS)</h1>
            <p class="subtitle">Add items to the cart, apply a discount, then save the sale. Search a Transaction ID to change a saved sale.</p>
        </div>
        <div class="pos-meta">
            <?php if ($isLoaded): ?>
                <div class="pos-meta-item">
                    <span>Transaction ID</span>
                    <strong id="loadedTxnLabel"><?= e($loadedTxn) ?></strong>
                </div>
            <?php endif; ?>
            <div class="pos-meta-item">
                <span>Cashier</span>
                <strong id="cashierName"><?= e($headerCashier) ?></strong>
            </div>
            <div class="pos-meta-item">
                <span>Date</span>
                <strong id="saleDate"><?= e($headerDate) ?></strong>
            </div>
        </div>
    </div>

    <!-- Inline error message (hidden unless something failed) -->
    <div class="alert alert-error" id="formAlert" role="alert" <?= empty($errors) ? 'hidden' : '' ?>>
        <?php foreach ($errors as $error): ?>
            <div><?= e($error) ?></div>
        <?php endforeach; ?>
    </div>

    <form id="posForm" method="post" action="pos.php" autocomplete="off" novalidate>
        <!-- The cart is sent to PHP as JSON in this hidden field -->
        <input type="hidden" name="cart_json" id="cart_json" value="">
        <!-- Transaction loaded with Search; Update replaces this sale -->
        <input type="hidden" name="loaded_txn" id="loaded_txn" value="<?= e($loadedTxn) ?>">

        <div class="pos-layout">

            <!-- LEFT: product grid, then item entry and cart -->
            <div class="pos-stack">

            <!-- Products: click a card to fill Item Entry, double-click to add 1 to the cart -->
            <div class="card">
                <div class="card-header">
                    <h2>Products</h2>
                    <span class="table-meta" id="productCount">Showing <?= count($products) ?> products</span>
                </div>
                <div class="card-body">
                    <div class="product-filters">
                        <div class="form-group">
                            <label for="productSearch">Search</label>
                            <input type="search" id="productSearch" maxlength="100"
                                   placeholder="Search by book title or barcode">
                        </div>
                        <div class="form-group">
                            <label for="productCategory">Category</label>
                            <select id="productCategory">
                                <option value="">All categories</option>
                                <?php foreach ($categories as $c): ?>
                                    <option value="<?= e($c) ?>"><?= e($c) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="product-grid-box">
                        <div class="product-grid" id="productGrid">
                            <?php foreach ($products as $p): ?>
                                <button type="button" class="product-card" aria-pressed="false"
                                        data-barcode="<?= e($p['barcode']) ?>"
                                        data-name="<?= e($p['name']) ?>"
                                        data-category="<?= e($p['category']) ?>"
                                        data-price="<?= number_format($p['price'], 2, '.', '') ?>"
                                        title="Click to select, double-click to add 1 to the cart">
                                    <span class="product-cover">
                                        <span class="product-letter" aria-hidden="true"><?= e(mb_strtoupper(mb_substr($p['name'], 0, 1))) ?></span>
                                        <?php if ($p['has_image']): ?>
                                            <img src="../assets/img/products/<?= e(rawurlencode(basename($p['image']))) ?>"
                                                 alt="" loading="lazy" onerror="this.remove()">
                                        <?php endif; ?>
                                    </span>
                                    <span class="product-category"><?= e($p['category']) ?></span>
                                    <span class="product-name"><?= e($p['name']) ?></span>
                                    <span class="product-price">₱<?= number_format($p['price'], 2) ?></span>
                                </button>
                            <?php endforeach; ?>
                        </div>
                        <p class="product-empty" id="productEmpty" hidden>No products match your search.</p>
                    </div>
                </div>
            </div>

            <div class="card">
                <div class="card-header">
                    <h2>Item Entry</h2>
                </div>
                <div class="card-body">
                    <div class="form-grid cols-3">
                        <div class="form-group">
                            <label for="category">Category <span class="required">*</span></label>
                            <select id="category">
                                <option value="" selected disabled>Select category</option>
                                <?php foreach ($categories as $c): ?>
                                    <option value="<?= e($c) ?>"><?= e($c) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="barcode">Barcode <span class="required">*</span></label>
                            <input type="text" id="barcode" maxlength="50" inputmode="numeric"
                                   data-keypad="code" data-keypad-label="Barcode"
                                   placeholder="e.g. <?= e($products[0]['barcode']) ?>">
                        </div>
                        <div class="form-group">
                            <label for="product_name">Product Name <span class="required">*</span></label>
                            <input type="text" id="product_name" maxlength="150" placeholder="e.g. <?= e($products[0]['name']) ?>">
                        </div>

                        <!-- Price and Quantity are text boxes so the keypad's + - * / work in them -->
                        <div class="form-group">
                            <label for="unit_price">Unit Price (₱) <span class="required">*</span></label>
                            <input type="text" id="unit_price" maxlength="30" inputmode="decimal"
                                   data-keypad="money" data-keypad-label="Unit Price" placeholder="0.00">
                        </div>
                        <div class="form-group">
                            <label for="quantity">Quantity <span class="required">*</span></label>
                            <input type="text" id="quantity" maxlength="20" inputmode="numeric" value="1"
                                   data-keypad="int" data-keypad-label="Quantity">
                        </div>
                        <div class="form-group align-end">
                            <button type="button" class="btn btn-search btn-block" id="btnAddItem">Add Item</button>
                        </div>
                    </div>

                    <!-- Cart: change a quantity in its box, or click ✕ to remove the item -->
                    <div class="cart-title">
                        <h3>Cart</h3>
                        <span class="table-meta" id="cartCount">0 items</span>
                    </div>
                    <div class="table-container cart-table">
                        <table class="data-table" id="cartTable">
                            <thead>
                                <tr>
                                    <th>Barcode</th>
                                    <th>Category</th>
                                    <th>Product Name</th>
                                    <th class="num">Price (₱)</th>
                                    <th class="num">Qty</th>
                                    <th class="num">Total (₱)</th>
                                    <th><span class="visually-hidden">Remove</span></th>
                                </tr>
                            </thead>
                            <tbody id="cartBody">
                                <tr class="cart-empty">
                                    <td colspan="7" class="table-empty">No items in the cart yet.</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <p class="form-error cart-error" id="cartError" role="alert" hidden></p>
                </div>
            </div>

            </div><!-- /.pos-stack -->

            <!-- RIGHT: order details, then the keypad -->
            <div class="pos-stack">

            <div class="card">
                <div class="card-header">
                    <h2>Order Details</h2>
                    <?php if ($isLoaded): ?>
                        <span class="table-meta">Editing <?= e($loadedTxn) ?></span>
                    <?php endif; ?>
                </div>
                <div class="card-body">
                    <div class="alert alert-success" id="formNotice" role="status" <?= $notice === '' ? 'hidden' : '' ?>><?= e($notice) ?></div>

                    <div class="checkout-stack">

                        <!-- Loads a saved sale so it can be updated -->
                        <div class="form-group">
                            <label for="search_txn">Transaction ID</label>
                            <div class="input-group">
                                <input type="text" id="search_txn" name="search_txn" maxlength="30"
                                       class="<?= isset($fieldErrors['search_txn']) ? 'is-invalid' : '' ?>"
                                       value="<?= e($isLoaded ? $loadedTxn : $searchTxn) ?>"
                                       placeholder="e.g. TXN-<?= date('Ymd') ?>-0001" <?= $isLoaded ? 'readonly' : '' ?>>
                                <button type="submit" class="btn btn-search" id="btnLoadSale"
                                        name="action" value="load" formnovalidate
                                        title="Load a saved sale to update it" <?= $isLoaded ? 'disabled' : '' ?>>Search</button>
                            </div>
                            <?= fieldError('search_txn', $fieldErrors) ?>
                        </div>

                        <fieldset class="radio-group">
                            <legend>Discount Type</legend>
                            <?php foreach ($discountOptions as $value => $rateValue): ?>
                                <label class="radio-option">
                                    <input type="radio" name="discount_type" value="<?= e($value) ?>"
                                           data-rate="<?= $rateValue ?>" data-label="<?= e(str_replace(' (old sale)', '', $discountLabels[$value])) ?>"
                                           <?= $discountType === $value ? 'checked' : '' ?>>
                                    <?= e($discountLabels[$value]) ?> <span class="rate"><?= (int) round($rateValue * 100) ?>%</span>
                                </label>
                            <?php endforeach; ?>
                        </fieldset>

                        <div class="form-grid">
                            <div class="form-group">
                                <label for="payment_type">Payment Type <span class="required">*</span></label>
                                <select id="payment_type" name="payment_type"
                                        class="<?= isset($fieldErrors['payment_type']) ? 'is-invalid' : '' ?>">
                                    <?php foreach ($paymentTypes as $pt): ?>
                                        <option value="<?= e($pt) ?>" <?= $paymentType === $pt ? 'selected' : '' ?>><?= e($pt) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <?= fieldError('payment_type', $fieldErrors) ?>
                            </div>
                            <div class="form-group">
                                <label for="amount_given">Amount Given (₱) <span class="required">*</span></label>
                                <input type="text" id="amount_given" name="amount_given" maxlength="30" inputmode="decimal"
                                       class="<?= isset($fieldErrors['amount_given']) ? 'is-invalid' : '' ?>"
                                       value="<?= e($amountGiven) ?>" placeholder="0.00"
                                       data-keypad="money" data-keypad-label="Amount Given">
                                <?= fieldError('amount_given', $fieldErrors) ?>
                            </div>
                        </div>

                        <!-- Receipt summary (filled in by JavaScript) -->
                        <div class="receipt" aria-live="polite">
                            <div class="receipt-title">Receipt Summary</div>
                            <div class="receipt-row"><span>Total Quantity</span><strong id="sumQty">0 pcs</strong></div>
                            <div class="receipt-row"><span>Subtotal</span><strong id="subtotal">₱0.00</strong></div>
                            <div class="receipt-row"><span>Discount</span><strong id="sumDiscount">No Discount (0%)</strong></div>
                            <div class="receipt-row"><span>Total Discount Given</span><strong id="discount_amount">₱0.00</strong></div>
                            <div class="receipt-row"><span>Total Discounted Amount</span><strong id="discounted_amount">₱0.00</strong></div>
                            <div class="receipt-row receipt-total"><span>Total Due</span><strong id="total_amount">₱0.00</strong></div>
                            <div class="receipt-row"><span>Amount Given</span><strong id="sumGiven">₱0.00</strong></div>
                            <div class="receipt-row receipt-change"><span>Change</span><strong id="change_amount">₱0.00</strong></div>
                        </div>

                    </div>

                    <div class="pos-actions">
                        <button type="button" class="btn btn-secondary" id="btnNew">New</button>
                        <button type="button" class="btn btn-compute" id="btnChange">Calculate Change</button>
                        <button type="submit" class="btn btn-search btn-update" id="btnUpdate"
                                name="action" value="update" <?= $isLoaded ? '' : 'disabled' ?>>Update</button>
                        <button type="submit" class="btn btn-primary" id="btnSave"
                                name="action" value="save" <?= $isLoaded ? 'disabled' : '' ?>>Save</button>
                    </div>
                </div>
            </div>

            <!-- On-screen keypad: types into the box clicked last -->
            <div class="card">
                <div class="card-header">
                    <h2>Keypad</h2>
                    <span class="table-meta keypad-target">Typing in: <strong id="keypadTarget">Quantity</strong></span>
                </div>
                <div class="card-body">
                    <div class="keypad" id="keypad">
                        <button type="button" class="key" data-key="7">7</button>
                        <button type="button" class="key" data-key="8">8</button>
                        <button type="button" class="key" data-key="9">9</button>
                        <button type="button" class="key key-op" data-key="/" aria-label="Divide">÷</button>

                        <button type="button" class="key" data-key="4">4</button>
                        <button type="button" class="key" data-key="5">5</button>
                        <button type="button" class="key" data-key="6">6</button>
                        <button type="button" class="key key-op" data-key="*" aria-label="Multiply">×</button>

                        <button type="button" class="key" data-key="1">1</button>
                        <button type="button" class="key" data-key="2">2</button>
                        <button type="button" class="key" data-key="3">3</button>
                        <button type="button" class="key key-op" data-key="-" aria-label="Minus">−</button>

                        <button type="button" class="key" data-key="0">0</button>
                        <button type="button" class="key" data-key="." aria-label="Dot">.</button>
                        <button type="button" class="key key-clear" data-key="clear">C</button>
                        <button type="button" class="key key-op" data-key="+" aria-label="Plus">+</button>

                        <button type="button" class="key key-enter" data-key="enter">ENTER</button>
                    </div>
                    <p class="keypad-help">Enter adds the item when you're on Quantity, and calculates the change when you're on Amount Given. Math like 500+500 is worked out first.</p>
                </div>
            </div>

            </div><!-- /.pos-stack -->

        </div>
    </form>

</main>

<!-- Success pop-up (opened with .is-open after a successful save or update) -->
<div class="modal-overlay<?= $doneId !== '' ? ' is-open' : '' ?>" id="successModal"
     role="dialog" aria-modal="true" aria-labelledby="successTitle">
    <div class="modal">
        <div class="modal-header">
            <h3 id="successTitle"><?= e($doneTitle) ?></h3>
        </div>
        <div class="modal-body">
            <p>POS transaction <?= $doneTitle === 'Updated' ? 'updated' : 'saved' ?> successfully!</p>
            <?php if ($doneId !== ''): ?>
                <p class="text-small">Transaction ID: <strong><?= e($doneId) ?></strong></p>
            <?php endif; ?>
        </div>
        <div class="modal-actions">
            <button type="button" class="btn btn-primary" id="btnModalOk">OK</button>
        </div>
    </div>
</div>

<script>
    // Cart kept after a failed Save / Update, or loaded with Search (empty on a fresh page)
    const savedCart = <?= json_encode($cart, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;

    const $ = function (id) { return document.getElementById(id); };

    const form       = $('posForm');
    const formAlert  = $('formAlert');
    const formNotice = $('formNotice');
    const cartBody   = $('cartBody');
    const modal      = $('successModal');

    const MAX_PRICE    = 99999999.99;
    const MAX_TOTAL    = 9999999999.99;
    const MAX_QUANTITY = 9999;
    const ITEM_FIELDS  = ['barcode', 'product_name', 'unit_price', 'quantity'];

    let cart = [];

    // ---------- Helpers ----------
    // Rounds to centavos, with the exact same steps as round2() in the PHP above
    function round2(value) {
        return Math.floor((value + Number.EPSILON) * 100 + 0.5) / 100;
    }
    function peso(value) {
        return value.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }
    function selectedDiscount() {
        const checked = form.querySelector('input[name="discount_type"]:checked');
        return checked
            ? { rate: parseFloat(checked.dataset.rate), label: checked.dataset.label }
            : { rate: 0, label: 'No Discount' };
    }

    function clearErrors() {
        document.querySelectorAll('.is-invalid').forEach(function (el) { el.classList.remove('is-invalid'); });
        document.querySelectorAll('.form-error:not(#cartError)').forEach(function (el) { el.remove(); });
        hideCartError();
        formAlert.hidden = true;
        formAlert.innerHTML = '';
    }
    function showFieldError(id, message) {
        const input = $(id);
        input.classList.add('is-invalid');
        const span = document.createElement('span');
        span.className = 'form-error';
        span.textContent = message;
        // Boxes with a button beside them get the message under the pair
        const anchor = input.parentElement.classList.contains('input-group') ? input.parentElement : input;
        anchor.insertAdjacentElement('afterend', span);
    }
    function showAlert(message) {
        formAlert.textContent = message;
        formAlert.hidden = false;
        window.scrollTo({ top: 0, behavior: 'smooth' });
    }
    function showCartError(message) {
        $('cartError').textContent = message;
        $('cartError').hidden = false;
    }
    function hideCartError() {
        $('cartError').hidden = true;
        $('cartError').textContent = '';
    }

    // ---------- Simple math in the number boxes (e.g. 500+500, 3*2) ----------
    // Reads + - * / with the usual order (* and / first). Returns NaN if it isn't valid math.
    function calc(text) {
        const s = String(text).replace(/[,\s]/g, '');
        if (s === '' || !/^[0-9.+\-*\/]+$/.test(s)) { return NaN; }
        let i = 0;

        function factor() {
            if (s[i] === '-') { i++; return -factor(); }
            if (s[i] === '+') { i++; return factor(); }
            const m = /^(\d+\.?\d*|\.\d+)/.exec(s.slice(i));
            if (!m) { throw new Error('number expected'); }
            i += m[0].length;
            return parseFloat(m[0]);
        }
        function term() {
            let value = factor();
            while (s[i] === '*' || s[i] === '/') {
                const op = s[i++];
                const right = factor();
                value = op === '*' ? value * right : value / right;
            }
            return value;
        }
        function expression() {
            let value = term();
            while (s[i] === '+' || s[i] === '-') {
                const op = s[i++];
                const right = term();
                value = op === '+' ? value + right : value - right;
            }
            return value;
        }

        try {
            const value = expression();
            return i === s.length && isFinite(value) ? value : NaN;
        } catch (err) {
            return NaN;
        }
    }

    // Works out the math typed in a box and shows the answer in it.
    // Returns the number (NaN when the box is empty or not a number).
    function resolveBox(input) {
        const raw = input.value.trim();
        const value = calc(raw);
        if (!isNaN(value) && /[+\-*\/]/.test(raw.replace(/^[+-]/, ''))) {
            input.value = String(round2(value));
        }
        return value;
    }

    // ---------- Product cards (built by PHP from pos/products.php) ----------
    const productCards = Array.prototype.slice.call(document.querySelectorAll('.product-card'));

    function productFromCard(card) {
        return {
            category: card.dataset.category,
            barcode: card.dataset.barcode,
            product_name: card.dataset.name,
            unit_price: Number(card.dataset.price)
        };
    }

    // ---------- Category: sample placeholders (first book of each category) ----------
    const samples = {};
    productCards.forEach(function (card) {
        const p = productFromCard(card);
        if (!samples[p.category]) {
            samples[p.category] = { barcode: p.barcode, name: p.product_name, price: peso(p.unit_price) };
        }
    });
    const defaultPlaceholders = {
        barcode: $('barcode').placeholder,
        product_name: $('product_name').placeholder
    };
    $('category').addEventListener('change', function () {
        const s = samples[this.value];
        if (!s) { return; }
        $('barcode').placeholder      = 'e.g. ' + s.barcode;
        $('product_name').placeholder = 'e.g. ' + s.name;
        $('unit_price').placeholder   = 'e.g. ' + s.price;
    });

    // ---------- Cart table ----------
    function renderCart() {
        cartBody.innerHTML = '';
        hideCartError();

        if (cart.length === 0) {
            cartBody.innerHTML = '<tr class="cart-empty"><td colspan="7" class="table-empty">No items in the cart yet.</td></tr>';
        }

        cart.forEach(function (item, index) {
            const row = document.createElement('tr');

            function addCell(text, className) {
                const td = document.createElement('td');
                td.textContent = text;          // textContent: typed text can never become HTML
                if (className) { td.className = className; }
                row.appendChild(td);
                return td;
            }

            addCell(item.barcode, '');
            addCell(item.category, 'wrap cart-category');
            addCell(item.product_name, 'wrap');
            addCell('₱' + peso(item.unit_price), 'num');

            // Quantity: type a new number (or use the keypad), then Enter or click away
            const qtyCell = addCell('', 'num');
            const qty = document.createElement('input');
            qty.type = 'text';
            qty.className = 'cart-qty';
            qty.inputMode = 'numeric';
            qty.maxLength = 20;
            qty.value = String(item.quantity);
            qty.dataset.index = String(index);
            qty.dataset.keypad = 'int';
            qty.dataset.keypadLabel = 'Qty of ' + item.product_name;
            qty.setAttribute('aria-label', 'Quantity of ' + item.product_name);
            qtyCell.appendChild(qty);

            addCell('₱' + peso(round2(item.unit_price * item.quantity)), 'num');

            const removeCell = addCell('', 'cart-remove');
            const remove = document.createElement('button');
            remove.type = 'button';
            remove.className = 'btn btn-delete btn-remove';
            remove.textContent = '✕';
            remove.title = 'Remove';
            remove.dataset.index = String(index);
            remove.setAttribute('aria-label', 'Remove ' + item.product_name);
            removeCell.appendChild(remove);

            cartBody.appendChild(row);
        });

        const units = cart.reduce(function (sum, item) { return sum + item.quantity; }, 0);
        $('cartCount').textContent = cart.length + (cart.length === 1 ? ' item' : ' items')
                                   + (cart.length ? ' (' + units + ' pcs)' : '');

        // The keypad was typing in a cart box that was just redrawn: point it at the new one
        if (keypadTarget && !keypadTarget.isConnected) {
            const again = keypadTarget.dataset.index !== undefined
                ? cartBody.querySelector('.cart-qty[data-index="' + keypadTarget.dataset.index + '"]')
                : null;
            setKeypadTarget(again || $('quantity'));
        }

        updateTotals();
    }

    // Change a cart quantity (from its box)
    function applyCartQty(input, keepFocus) {
        const index = Number(input.dataset.index);
        const item  = cart[index];
        if (!item) { return false; }

        const qty = resolveBox(input);
        if (!Number.isInteger(qty) || qty < 1 || qty > MAX_QUANTITY) {
            input.value = String(item.quantity);
            showCartError('Quantity must be a whole number from 1 to 9,999. To take an item out, click ✕ (Remove).');
            return false;
        }

        item.quantity = qty;
        renderCart();
        if (keepFocus) {
            const again = cartBody.querySelector('.cart-qty[data-index="' + index + '"]');
            if (again) { again.focus(); again.select(); }
        }
        return true;
    }

    cartBody.addEventListener('change', function (event) {
        if (event.target.classList.contains('cart-qty')) { applyCartQty(event.target, false); }
    });
    cartBody.addEventListener('click', function (event) {
        const button = event.target.closest('.btn-delete');
        if (!button) { return; }
        cart.splice(Number(button.dataset.index), 1);
        renderCart();
    });

    // ---------- Totals and receipt summary (same rounding as the PHP above) ----------
    function computeTotals() {
        const discount = selectedDiscount();
        let quantity = 0;
        let subtotal = 0;
        let discountGiven = 0;

        cart.forEach(function (item) {
            const lineTotal = round2(item.unit_price * item.quantity);
            quantity      += item.quantity;
            subtotal      += lineTotal;
            discountGiven += round2(lineTotal * discount.rate);
        });
        subtotal      = round2(subtotal);
        discountGiven = round2(discountGiven);

        return {
            quantity: quantity,
            subtotal: subtotal,
            discountGiven: discountGiven,
            totalDue: round2(subtotal - discountGiven),
            label: discount.label,
            rate: discount.rate
        };
    }

    // Shows the live totals. Change goes back to 0.00 until Calculate Change is clicked again.
    function updateTotals() {
        const t = computeTotals();
        const given = calc($('amount_given').value);

        $('sumQty').textContent            = t.quantity + (t.quantity === 1 ? ' pc' : ' pcs');
        $('subtotal').textContent          = '₱' + peso(t.subtotal);
        $('sumDiscount').textContent       = t.label + ' (' + Math.round(t.rate * 100) + '%)';
        $('discount_amount').textContent   = '₱' + peso(t.discountGiven);
        $('discounted_amount').textContent = '₱' + peso(t.totalDue);
        $('total_amount').textContent      = '₱' + peso(t.totalDue);
        $('sumGiven').textContent          = '₱' + peso(isNaN(given) || given < 0 ? 0 : round2(given));
        $('change_amount').textContent     = '₱0.00';
        return t;
    }

    // Calculate Change. quiet: only fill in the result, don't show errors.
    function calculateChange(quiet) {
        if (!quiet) { clearErrors(); }
        const box   = $('amount_given');
        const given = resolveBox(box);
        const t     = updateTotals();
        let message = '';

        if (cart.length === 0) {
            message = 'cart';
        } else if (box.value.trim() === '') {
            message = 'Amount Given is required.';
        } else if (isNaN(given) || given < 0 || given > MAX_TOTAL) {
            message = 'Amount Given must be a valid amount.';
        } else if (round2(given) < t.totalDue) {
            message = 'Amount Given must be at least ₱' + peso(t.totalDue) + ' (the Total Due).';
        }

        if (message !== '') {
            if (!quiet) {
                if (message === 'cart') {
                    showAlert('The cart is empty. Please add at least 1 item first.');
                } else {
                    showFieldError('amount_given', message);
                }
            }
            return false;
        }

        $('sumGiven').textContent      = '₱' + peso(round2(given));
        $('change_amount').textContent = '₱' + peso(round2(round2(given) - t.totalDue));
        return true;
    }

    form.querySelectorAll('input[name="discount_type"]').forEach(function (radio) {
        radio.addEventListener('change', updateTotals);
    });
    $('amount_given').addEventListener('input', updateTotals);
    $('btnChange').addEventListener('click', function () { calculateChange(false); });

    // Leaving a number box shows the answer of any math typed in it
    ['unit_price', 'quantity', 'amount_given'].forEach(function (id) {
        $(id).addEventListener('change', function () {
            resolveBox(this);
            if (id === 'amount_given') { updateTotals(); }
        });
    });

    // ---------- Add Item ----------
    // afterAdd: the element to focus once the item is in the cart (Barcode by default)
    function addItem(afterAdd) {
        clearErrors();

        const category = $('category').value;
        const barcode  = $('barcode').value.trim();
        const name     = $('product_name').value.trim();
        const price    = resolveBox($('unit_price'));
        const qty      = resolveBox($('quantity'));
        let ok = true;

        if (!category)  { showFieldError('category', 'Please choose a category.'); ok = false; }
        if (!barcode)   { showFieldError('barcode', 'Barcode is required.'); ok = false; }
        if (!name)      { showFieldError('product_name', 'Product Name is required.'); ok = false; }
        if (isNaN(price) || price < 0 || price > MAX_PRICE) {
            showFieldError('unit_price', 'Enter a price from 0.00 to 99,999,999.99.');
            ok = false;
        }
        if (!Number.isInteger(qty) || qty < 1 || qty > MAX_QUANTITY) {
            showFieldError('quantity', 'Enter a whole number from 1 to 9,999.');
            ok = false;
        }
        if (!ok) { return false; }

        // Same item already in the cart: add to its quantity instead of a new row
        const existing = cart.find(function (item) {
            return item.barcode === barcode && item.product_name === name
                && item.category === category && item.unit_price === round2(price);
        });

        if (existing) {
            if (existing.quantity + qty > MAX_QUANTITY) {
                showFieldError('quantity', 'The cart already has ' + existing.quantity
                    + ' of this item. The most per item is 9,999.');
                return false;
            }
            existing.quantity += qty;
        } else {
            cart.push({
                category: category,
                barcode: barcode,
                product_name: name,
                unit_price: round2(price),
                quantity: qty
            });
        }
        renderCart();

        // Ready for the next item (same category stays selected)
        $('barcode').value = '';
        $('product_name').value = '';
        $('unit_price').value = '';
        $('quantity').value = '1';
        clearSelection();
        (afterAdd || $('barcode')).focus();
        return true;
    }
    $('btnAddItem').addEventListener('click', function () { addItem(); });

    // ---------- Enter (keyboard or keypad) ----------
    //  - item boxes: add the item      - Amount Given: calculate the change
    //  - cart Qty: change the quantity - Transaction ID: search the sale
    // It never submits the sale; only Save and Update do.
    function handleEnter(el) {
        if (el.classList.contains('cart-qty')) {
            applyCartQty(el, true);
        } else if (el.id === 'amount_given') {
            calculateChange(false);
        } else if (el.id === 'search_txn') {
            if (!$('btnLoadSale').disabled) { $('btnLoadSale').click(); }
        } else if (ITEM_FIELDS.indexOf(el.id) !== -1) {
            addItem();
        }
    }

    form.addEventListener('keydown', function (event) {
        if (event.key !== 'Enter' || event.target.tagName === 'BUTTON') { return; }
        event.preventDefault();
        handleEnter(event.target);
    });

    // ---------- On-screen keypad ----------
    // It types into the box that was clicked last (any box marked data-keypad)
    let keypadTarget = null;

    function setKeypadTarget(el) {
        if (keypadTarget) { keypadTarget.classList.remove('is-keypad-target'); }
        keypadTarget = el;
        el.classList.add('is-keypad-target');
        $('keypadTarget').textContent = el.dataset.keypadLabel || 'Quantity';
    }

    document.addEventListener('focusin', function (event) {
        if (event.target.dataset && event.target.dataset.keypad) {
            setKeypadTarget(event.target);
        }
    });

    function pressKey(key) {
        if (!keypadTarget || !keypadTarget.isConnected) { setKeypadTarget($('quantity')); }
        const el = keypadTarget;

        if (key === 'enter') {
            handleEnter(el);
            return;
        }
        if (el.readOnly || el.disabled) { return; }

        if (key === 'clear') {
            el.focus({ preventScroll: true });
            el.value = '';
            el.dispatchEvent(new Event('input', { bubbles: true }));
            return;
        }

        // Barcode takes digits only; quantities take no dot
        const kind = el.dataset.keypad;
        if (kind === 'code' && !/^\d$/.test(key)) { return; }
        if (kind === 'int' && key === '.') { return; }

        // Type where the cursor is (replacing selected text), or at the end
        const focused = document.activeElement === el;
        const start = focused ? el.selectionStart : el.value.length;
        const end   = focused ? el.selectionEnd : el.value.length;
        if (el.maxLength > 0 && el.value.length - (end - start) + key.length > el.maxLength) { return; }

        el.focus({ preventScroll: true });
        el.setRangeText(key, start, end, 'end');
        el.dispatchEvent(new Event('input', { bubbles: true }));
    }

    const keypad = $('keypad');
    // Keep the cursor in the box while a key is pressed
    keypad.addEventListener('mousedown', function (event) {
        if (event.target.closest('.key')) { event.preventDefault(); }
    });
    keypad.addEventListener('click', function (event) {
        const key = event.target.closest('.key');
        if (key) { pressKey(key.dataset.key); }
    });

    // ---------- Product grid: search and category filter ----------
    const productSearch   = $('productSearch');
    const productCategory = $('productCategory');

    function filterProducts() {
        const keyword  = productSearch.value.trim().toLowerCase();
        const category = productCategory.value;
        let shown = 0;

        productCards.forEach(function (card) {
            const match = (category === '' || card.dataset.category === category)
                && (keyword === ''
                    || card.dataset.name.toLowerCase().indexOf(keyword) !== -1
                    || card.dataset.barcode.indexOf(keyword) !== -1);
            card.hidden = !match;
            if (match) { shown++; }
        });

        $('productEmpty').hidden = shown > 0;
        $('productCount').textContent = shown === productCards.length
            ? 'Showing ' + shown + ' products'
            : 'Showing ' + shown + ' of ' + productCards.length + ' products';
    }
    productSearch.addEventListener('input', filterProducts);
    productCategory.addEventListener('change', filterProducts);

    // ---------- Product grid: select (click) and quick add (double-click) ----------
    function clearSelection() {
        productCards.forEach(function (card) {
            card.classList.remove('is-selected');
            card.setAttribute('aria-pressed', 'false');
        });
    }

    function selectProduct(card) {
        const p = productFromCard(card);
        clearSelection();
        card.classList.add('is-selected');
        card.setAttribute('aria-pressed', 'true');

        clearErrors();
        $('category').value     = p.category;
        $('category').dispatchEvent(new Event('change'));   // updates the sample placeholders
        $('barcode').value      = p.barcode;
        $('product_name').value = p.product_name;
        $('unit_price').value   = p.unit_price.toFixed(2);
        $('quantity').value     = '1';
        setKeypadTarget($('quantity'));                      // the keypad types the quantity next
    }

    // Moving focus to Quantity can scroll the page. Wait a moment first, so the
    // second click of a double-click still lands on the same card.
    let focusTimer = null;

    function focusQuantity() {
        const qty = $('quantity');
        qty.focus({ preventScroll: true });
        qty.select();   // typing a number replaces the 1
        qty.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
    }

    productCards.forEach(function (card) {
        card.addEventListener('click', function (event) {
            clearTimeout(focusTimer);
            selectProduct(card);

            if (event.detail === 0) {          // Enter/Space on the keyboard
                focusQuantity();
            } else if (event.detail === 1) {   // first mouse click
                focusTimer = setTimeout(focusQuantity, 400);
            }
        });

        // A double-click also fires two clicks, so the fields are already filled with Quantity 1
        card.addEventListener('dblclick', function () {
            clearTimeout(focusTimer);
            selectProduct(card);
            addItem(card);   // keep focus on the card that was double-clicked
        });
    });

    // Typing over a selected book's details means it is no longer that book
    ['barcode', 'product_name', 'unit_price'].forEach(function (id) {
        $(id).addEventListener('input', clearSelection);
    });
    $('category').addEventListener('change', function (event) {
        if (event.isTrusted) { clearSelection(); }
    });

    // ---------- Save / Update / Search: check, then send the cart to PHP ----------
    form.addEventListener('submit', function (event) {
        const action = event.submitter ? event.submitter.value : 'save';
        $('cart_json').value = JSON.stringify(cart);   // kept on the page if Search fails

        if (action === 'load') {
            clearErrors();
            if ($('search_txn').value.trim() === '') {
                event.preventDefault();
                showFieldError('search_txn', 'Enter a Transaction ID to search.');
                $('search_txn').focus();
            }
            return;
        }

        if (cart.length === 0) {
            event.preventDefault();
            clearErrors();
            showAlert('The cart is empty. Please add at least 1 item before saving.');
            return;
        }
        if (!calculateChange(false)) {   // also checks Amount Given
            event.preventDefault();
            showAlert('Please fix the highlighted fields below.');
        }
    });

    // ---------- New: clear everything for the next customer ----------
    function clearAll() {
        cart = [];
        $('category').selectedIndex = 0;
        ['barcode', 'product_name', 'unit_price', 'amount_given', 'search_txn'].forEach(function (id) { $(id).value = ''; });
        $('quantity').value = '1';
        $('payment_type').selectedIndex = 0;
        form.querySelector('input[name="discount_type"][value="None"]').checked = true;
        $('barcode').placeholder      = defaultPlaceholders.barcode;
        $('product_name').placeholder = defaultPlaceholders.product_name;
        $('unit_price').placeholder   = '0.00';

        // Product grid: no search, all categories, nothing highlighted
        productSearch.value = '';
        productCategory.selectedIndex = 0;
        filterProducts();
        clearSelection();
        document.querySelector('.product-grid-box').scrollTop = 0;

        clearErrors();
        formNotice.hidden = true;
        setKeypadTarget($('quantity'));
        renderCart();   // also sets every total back to 0.00
    }

    function newSale() {
        // A loaded sale changed the header and buttons, so start from a fresh page
        if ($('loaded_txn').value !== '') {
            window.location.href = 'pos.php';
            return;
        }
        clearAll();
        history.replaceState(null, '', 'pos.php');
    }
    $('btnNew').addEventListener('click', newSale);

    // ---------- Success pop-up ----------
    $('btnModalOk').addEventListener('click', function () {
        modal.classList.remove('is-open');
        clearAll();
        history.replaceState(null, '', 'pos.php');   // a refresh won't show the pop-up again
    });

    // ---------- Start ----------
    setKeypadTarget($('quantity'));
    cart = savedCart.map(function (item) {
        return {
            category: item.category,
            barcode: item.barcode,
            product_name: item.product_name,
            unit_price: Number(item.unit_price),
            quantity: Number(item.quantity)
        };
    });
    renderCart();
    if (cart.length && $('amount_given').value.trim() !== '') {
        calculateChange(true);   // a loaded sale (or a failed save) shows its change right away
    }
    if (modal.classList.contains('is-open')) {
        $('btnModalOk').focus();
    }
</script>

</body>
</html>
