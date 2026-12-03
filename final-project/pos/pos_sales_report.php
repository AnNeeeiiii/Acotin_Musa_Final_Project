<?php
/**
 * pos/pos_sales_report.php
 * POS Sales Report: search filter + table of saved sale items
 * (loads inside the admin iframe). One row = one item sold.
 */
require_once __DIR__ . '/../config/auth.php';   // session check
require_once __DIR__ . '/../config/db.php';     // $pdo
require_once __DIR__ . '/../includes/report_ui.php';   // summary cards and badges

// Search By options: form value => label (whitelist)
$searchOptions = [
    'all'            => 'All Fields',
    'transaction_id' => 'Transaction ID',
    'cashier_name'   => 'Cashier Name',
    'category'       => 'Category',
    'product_name'   => 'Product Name',
    'payment_type'   => 'Payment Type',
    'sale_date'      => 'Sale Date',
];

// SQL expressions each option searches. Only these fixed strings ever reach the SQL.
// Sale Date matches both the stored "2026-11-29 13:21:11" and the displayed "Nov 29, 2026 1:21 PM".
$searchColumns = [
    'all'            => ['transaction_id', 'cashier_name', 'category', 'barcode', 'product_name', 'payment_type'],
    'transaction_id' => ['transaction_id'],
    'cashier_name'   => ['cashier_name'],
    'category'       => ['category'],
    'product_name'   => ['product_name'],
    'payment_type'   => ['payment_type'],
    'sale_date'      => ['sale_date', "DATE_FORMAT(sale_date, '%b %e, %Y %l:%i %p')"],
];

// Read the filter (kept in the form after searching)
$searchBy = $_GET['search_by'] ?? 'all';
if (!array_key_exists($searchBy, $searchOptions)) {
    $searchBy = 'all';
}
$keyword = trim($_GET['keyword'] ?? '');

function e($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

// Build the query
$sql    = 'SELECT transaction_id, cashier_name, category, barcode, product_name, unit_price,
                  quantity, discount_type, discount_amount, total_amount, payment_type, sale_date
             FROM pos_sales';
$params = [];

if ($keyword !== '') {
    // Treat % and _ typed by the user as normal characters, not wildcards
    $like = '%' . addcslashes($keyword, '%_\\') . '%';

    $conditions = [];
    foreach ($searchColumns[$searchBy] as $i => $column) {
        $conditions[]    = "$column LIKE :kw$i";
        $params[":kw$i"] = $like;
    }
    $sql .= ' WHERE ' . implode(' OR ', $conditions);
}

$sql .= ' ORDER BY id DESC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$sales = $stmt->fetchAll();
$total = count($sales);

// How many separate transactions those item rows belong to
$transactions = count(array_unique(array_column($sales, 'transaction_id')));

// Summary cards (for the sales listed below)
$itemsSold      = array_sum(array_column($sales, 'quantity'));
$totalDiscounts = array_sum(array_column($sales, 'discount_amount'));
$totalSales     = array_sum(array_column($sales, 'total_amount'));

// Badge colors. PWD stays for older sales.
$discountBadges = [
    'Senior Citizen' => 'plum',
    'Discount Card'  => 'blue',
    'Employee'       => 'gold',
    'PWD'            => 'teal',
    'None'           => 'grey',
];
$discountNames = ['Discount Card' => 'Disc. Card', 'None' => 'No Discount'];   // shorter labels
$paymentBadges = ['Cash' => 'green', 'GCash' => 'blue', 'Card' => 'rose'];

// Display helpers
function peso($amount)
{
    return '₱' . number_format((float) $amount, 2);
}
function niceDateTime($datetime)
{
    return date('M j, Y g:i A', strtotime($datetime));
}
function plural($n, $word)
{
    return $n . ' ' . $word . ($n === 1 ? '' : 's');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>POS Sales Report</title>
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
            <h1>POS SALES REPORT</h1>
            <p class="subtitle">Search and view every item sold through the Point of Sale.</p>
        </div>
    </div>

    <!-- Summary cards -->
    <section class="report-summary" aria-label="Sales summary">
        <?= statCard('Transactions', number_format($transactions), 'receipt', '',
                     $keyword !== '' ? 'Matching your search' : 'All saved sales') ?>
        <?= statCard('Items Sold', number_format($itemsSold), 'bag', 'gold',
                     plural($total, 'cart line')) ?>
        <?= statCard('Total Discounts', peso($totalDiscounts), 'tag', 'plum') ?>
        <?= statCard('Total Sales', peso($totalSales), 'cash', 'green') ?>
    </section>

    <!-- Filter card -->
    <div class="card">
        <div class="card-header">
            <h2>Search Sales</h2>
        </div>
        <div class="card-body">
            <form id="searchForm" method="get" action="pos_sales_report.php" autocomplete="off">
                <div class="filter-row">
                    <div class="form-group">
                        <label for="search_by">Search By</label>
                        <select id="search_by" name="search_by">
                            <?php foreach ($searchOptions as $value => $label): ?>
                                <option value="<?= e($value) ?>" <?= $searchBy === $value ? 'selected' : '' ?>><?= e($label) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="keyword">Keyword</label>
                        <input type="search" id="keyword" name="keyword"
                               value="<?= e($keyword) ?>"
                               maxlength="100" placeholder="Type a keyword to search">
                    </div>
                    <div class="filter-buttons">
                        <button type="submit" class="btn btn-search" id="btnSearch">Search</button>
                        <button type="button" class="btn btn-secondary" id="btnReset">Reset</button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- Results table -->
    <div class="card">
        <div class="card-header">
            <h2>Sales List</h2>
            <span class="table-meta">
                <?php if ($keyword !== ''): ?>
                    <?= plural($total, 'record') ?> found for
                    "<?= e($keyword) ?>" in <?= e($searchOptions[$searchBy]) ?>
                <?php else: ?>
                    Showing <?= plural($total, 'record') ?>
                <?php endif; ?>
                <?php if ($total > 0): ?>
                    (<?= plural($transactions, 'transaction') ?>)
                <?php endif; ?>
            </span>
        </div>
        <div class="card-body">
            <div class="table-container">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Transaction ID</th>
                            <th>Cashier</th>
                            <th>Category</th>
                            <th>Barcode</th>
                            <th>Product Name</th>
                            <th class="num">Price (₱)</th>
                            <th class="num">Qty</th>
                            <th>Discount Type</th>
                            <th class="num">Discount (₱)</th>
                            <th class="num">Total Amount (₱)</th>
                            <th>Payment Type</th>
                            <th>Date &amp; Time</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($total === 0): ?>
                            <tr>
                                <td colspan="12" class="table-empty">
                                    No POS sales records were found.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($sales as $row): ?>
                                <tr>
                                    <td><?= e($row['transaction_id']) ?></td>
                                    <td><?= e($row['cashier_name']) ?></td>
                                    <td><?= e($row['category']) ?></td>
                                    <td><?= e($row['barcode']) ?></td>
                                    <td class="wrap"><?= e($row['product_name']) ?></td>
                                    <td class="num"><?= peso($row['unit_price']) ?></td>
                                    <td class="num"><?= number_format((int) $row['quantity']) ?></td>
                                    <td>
                                        <span class="badge badge-<?= e($discountBadges[$row['discount_type']] ?? 'grey') ?>">
                                            <?= e($discountNames[$row['discount_type']] ?? $row['discount_type']) ?>
                                        </span>
                                    </td>
                                    <td class="num"><?= peso($row['discount_amount']) ?></td>
                                    <td class="num"><strong><?= peso($row['total_amount']) ?></strong></td>
                                    <td><?= badge($row['payment_type'], $paymentBadges) ?></td>
                                    <td><?= e(niceDateTime($row['sale_date'])) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

</main>

<script>
    // Reset: clear the filter and reload all records (stays inside the iframe)
    document.getElementById('btnReset').addEventListener('click', function () {
        window.location.href = 'pos_sales_report.php';
    });
</script>

</body>
</html>
