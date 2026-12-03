<?php
/**
 * payroll/payroll.php
 * Payroll form (loads inside the admin iframe). One payroll = one semi-monthly cut-off.
 *  - Search (Employee Number): fills the read-only employee information
 *  - Search (Payroll Code):    loads a saved payroll so it can be updated
 *  - Gross Income / Net Income: computed in JavaScript (below)
 *  - Save:   validates, re-computes and inserts a new row into `payroll`
 *  - Update: validates, re-computes and updates the loaded payroll
 *  - New:    clears the form (JavaScript)
 * The formulas and 2025 contribution rates are in payroll_compute.php.
 */
require_once __DIR__ . '/../config/auth.php';   // session check
require_once __DIR__ . '/../config/db.php';     // $pdo
require_once __DIR__ . '/payroll_compute.php';  // computePayroll() and the rates

const MAX_HOURS  = 9999.99;          // DECIMAL(6,2)
const MAX_AMOUNT = 99999999.99;      // DECIMAL(10,2)
const MAX_TOTAL  = 9999999999.99;    // DECIMAL(12,2)

// Typed-in numbers: field => [label, maximum]. Blank counts as 0.
$numberRules = [
    'hours_worked'            => ['No. of Hours per Cut-off', MAX_HOURS],
    'overtime_hours'          => ['Overtime Hours', MAX_HOURS],
    'honorarium_rate'         => ['Honorarium Rate per Hour', MAX_AMOUNT],
    'honorarium_hours'        => ['Honorarium Hours', MAX_HOURS],
    'other_rate'              => ['Other Income Rate per Hour', MAX_AMOUNT],
    'other_hours'             => ['Other Income Hours', MAX_HOURS],
    'sss_loan'                => ['SSS Loan', MAX_AMOUNT],
    'pagibig_loan'            => ['Pag-IBIG Loan', MAX_AMOUNT],
    'faculty_savings_deposit' => ['Faculty Savings Deposit', MAX_AMOUNT],
    'faculty_savings_loan'    => ['Faculty Savings Loan', MAX_AMOUNT],
    'salary_loan'             => ['Salary Loan', MAX_AMOUNT],
    'other_loans'             => ['Other Loans', MAX_AMOUNT],
];

// Amounts the page computes (shown read-only, always re-computed here before saving)
$computedNames = [
    'basic_income', 'overtime_pay', 'honorarium_income', 'other_income', 'gross_pay',
    'sss_deduction', 'philhealth_deduction', 'pagibig_deduction', 'income_tax',
    'total_deductions', 'net_pay',
];

// Every input on the form (kept after Search or a failed Save/Update)
$fields = [
    'payroll_code'  => '',
    'employee_code' => '',
    'pay_date'      => '',
    // copied from the employee record (read-only)
    'employee_name' => '',
    'department'    => '',
    'position'      => '',
    'rate_per_hour' => '',
];
foreach (array_keys($numberRules) as $name) {
    $fields[$name] = '';
}
foreach ($computedNames as $name) {
    $fields[$name] = '';
}

$loadedCode  = '';   // payroll code loaded with Search (enables Update)
$errors      = [];   // general messages in the alert box
$fieldErrors = [];   // red message under a specific input
$notice      = '';   // green message, e.g. "Payroll PAY-0001 loaded."

function e($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function isValidDate($value)
{
    $d = DateTime::createFromFormat('Y-m-d', $value);
    return $d && $d->format('Y-m-d') === $value;
}

// "1,234.50" -> "1234.50" so numbers typed or shown with commas still work
function cleanNumber($value)
{
    return str_replace(',', '', trim($value));
}

// Looks up an employee by number. Returns the row, or false if not found.
function findEmployee(PDO $pdo, $code)
{
    $stmt = $pdo->prepare(
        'SELECT employee_code, first_name, middle_name, last_name, department, position, rate_per_hour,
                civil_status, qualified_dependents, employee_status, pay_date, photo_path
           FROM employees
          WHERE employee_code = ?
          LIMIT 1'
    );
    $stmt->execute([$code]);
    return $stmt->fetch();
}

// Looks up a saved payroll by its code. Returns the row, or false if not found.
function findPayroll(PDO $pdo, $code)
{
    $stmt = $pdo->prepare('SELECT * FROM payroll WHERE payroll_code = ? LIMIT 1');
    $stmt->execute([$code]);
    return $stmt->fetch();
}

// Copies the employee's details into the read-only fields
function fillEmployee(array &$fields, array $emp)
{
    $name = $emp['first_name'];
    if (!empty($emp['middle_name'])) {
        $name .= ' ' . mb_substr($emp['middle_name'], 0, 1) . '.';
    }
    $name .= ' ' . $emp['last_name'];

    $fields['employee_code'] = $emp['employee_code'];
    $fields['employee_name'] = $name;
    $fields['department']    = $emp['department'];
    $fields['position']      = $emp['position'];
    $fields['rate_per_hour'] = number_format((float) $emp['rate_per_hour'], 2, '.', '');
}

function clearEmployee(array &$fields)
{
    $fields['employee_name'] = '';
    $fields['department']    = '';
    $fields['position']      = '';
    $fields['rate_per_hour'] = '';
}

function clearComputed(array &$fields, array $computedNames)
{
    foreach ($computedNames as $name) {
        $fields[$name] = '';
    }
}

// Checks the typed-in numbers and the pay date, then computes the payroll.
// Returns [numbers, computed amounts], or [numbers, null] if anything is wrong.
function checkAndCompute(array &$fields, array &$fieldErrors, array &$errors, array $numberRules, array $computedNames)
{
    $num = [];
    foreach ($numberRules as $name => [$label, $max]) {
        $raw = cleanNumber($fields[$name]);
        if ($raw === '') {
            $num[$name] = 0.0;
            continue;
        }
        if (!is_numeric($raw) || $raw < 0 || $raw > $max) {
            $fieldErrors[$name] = "$label must be a number from 0 to " . number_format($max, 2) . '.';
            $num[$name] = 0.0;
        } else {
            $num[$name] = (float) $raw;
        }
    }

    if ($fields['pay_date'] !== '' && !isValidDate($fields['pay_date'])) {
        $fieldErrors['pay_date'] = 'Please enter a valid pay date.';
    }

    if (!empty($fieldErrors)) {
        return [$num, null];
    }

    $computed = computePayroll(['rate_per_hour' => (float) $fields['rate_per_hour']] + $num);

    // Compare with what Gross Income / Net Income showed on the page
    $mismatch = false;
    foreach (['gross_pay', 'total_deductions', 'net_pay'] as $name) {
        $shown = cleanNumber($fields[$name]);
        if ($shown === '' || !is_numeric($shown) || abs((float) $shown - $computed[$name]) >= 0.005) {
            $mismatch = true;
        }
    }

    if ($computed['gross_pay'] > MAX_TOTAL || $computed['total_deductions'] > MAX_TOTAL
        || $computed['income_tax'] > MAX_AMOUNT) {
        $errors[] = 'The amounts are too large to save. Please check the rates and hours.';
    } elseif ($mismatch) {
        $errors[] = 'The totals are missing or out of date. Please click Net Income first.';
    } elseif ($computed['net_pay'] < 0) {
        $errors[] = 'Net Income cannot be negative. Please check the other deductions.';
    }

    // Show the server's numbers in the read-only boxes
    foreach ($computedNames as $name) {
        $fields[$name] = number_format($computed[$name], 2);
    }

    return [$num, empty($errors) ? $computed : null];
}

// Column => value list for INSERT / UPDATE
function payrollValues(array $fields, array $num, array $computed)
{
    $money = function ($value) {
        return number_format((float) $value, 2, '.', '');
    };

    $values = [
        'employee_code' => $fields['employee_code'],
        'employee_name' => $fields['employee_name'],
        'department'    => $fields['department'],
        'position'      => $fields['position'],
        'rate_per_hour' => $money($fields['rate_per_hour']),
        'pay_date'      => $fields['pay_date'],
    ];
    foreach ($num as $name => $value) {
        $values[$name] = $money($value);
    }
    foreach ($computed as $name => $value) {
        $values[$name] = $money($value);
    }
    return $values;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    foreach ($fields as $name => $default) {
        $fields[$name] = trim($_POST[$name] ?? '');
    }
    $action     = $_POST['action'] ?? '';
    $loadedCode = trim($_POST['loaded_code'] ?? '');

    // A loaded payroll must still exist; its code and employee can't be changed
    $loadedRow = false;
    if ($loadedCode !== '') {
        $loadedRow = findPayroll($pdo, $loadedCode);
        if ($loadedRow) {
            $fields['payroll_code']  = $loadedRow['payroll_code'];
            $fields['employee_code'] = $loadedRow['employee_code'];
            $fields['employee_name'] = $loadedRow['employee_name'];
            $fields['department']    = $loadedRow['department'];
            $fields['position']      = $loadedRow['position'];
            $fields['rate_per_hour'] = $loadedRow['rate_per_hour'];
        } else {
            $errors[] = 'Payroll "' . $loadedCode . '" no longer exists. Click New to start over.';
            $loadedCode = '';
        }
    }

    // ------------------------------------------------------------------
    // SEARCH EMPLOYEE: fill in the employee's details, keep everything else typed
    // ------------------------------------------------------------------
    if ($action === 'search' && $loadedCode === '') {
        if ($fields['employee_code'] === '') {
            $fieldErrors['employee_code'] = 'Enter an Employee Number to search.';
            clearEmployee($fields);
        } else {
            $emp = findEmployee($pdo, $fields['employee_code']);
            if ($emp) {
                fillEmployee($fields, $emp);
                // Use the employee's pay date if none was typed yet
                if ($fields['pay_date'] === '' && !empty($emp['pay_date'])) {
                    $fields['pay_date'] = $emp['pay_date'];
                }
            } else {
                $fieldErrors['employee_code'] = 'Employee Number "' . $fields['employee_code'] . '" does not exist.';
                clearEmployee($fields);
            }
        }
        // The totals depend on the rate, so they must be computed again
        clearComputed($fields, $computedNames);
    }

    // ------------------------------------------------------------------
    // SEARCH PAYROLL: load a saved payroll so it can be updated
    // ------------------------------------------------------------------
    if ($action === 'load') {
        if ($fields['payroll_code'] === '') {
            $fieldErrors['payroll_code'] = 'Enter a Payroll Code to search.';
        } else {
            $row = findPayroll($pdo, $fields['payroll_code']);
            if (!$row) {
                $fieldErrors['payroll_code'] = 'Payroll Code "' . $fields['payroll_code'] . '" does not exist.';
            } else {
                $loadedCode = $row['payroll_code'];
                foreach ($fields as $name => $value) {
                    $fields[$name] = (string) ($row[$name] ?? '');
                }
                // Blank instead of 0.00 for the optional numbers, so they read as "not used"
                foreach ($numberRules as $name => $rule) {
                    if ($name !== 'hours_worked' && (float) $fields[$name] == 0) {
                        $fields[$name] = '';
                    }
                }
                foreach ($computedNames as $name) {
                    $fields[$name] = number_format((float) $row[$name], 2);
                }
                $notice = 'Payroll ' . $loadedCode . ' loaded. Change what you need, click Net Income, then Update.';
            }
        }
    }

    // ------------------------------------------------------------------
    // SAVE (new payroll) and UPDATE (the loaded payroll)
    // ------------------------------------------------------------------
    if (($action === 'save' || $action === 'update') && empty($errors)) {

        if ($action === 'update' && $loadedCode === '') {
            $errors[] = 'Search for a saved Payroll Code first, then click Update.';
        }
        if ($action === 'save' && $loadedCode !== '') {
            $errors[] = 'This payroll is already saved. Click Update to save your changes, or New to start another one.';
        }

        if (empty($errors)) {
            // 1. Required fields
            $required = [
                'payroll_code'  => 'Payroll Code',
                'employee_code' => 'Employee Number',
                'hours_worked'  => 'No. of Hours per Cut-off',
                'pay_date'      => 'Pay Date',
            ];
            foreach ($required as $name => $label) {
                if ($fields[$name] === '') {
                    $fieldErrors[$name] = "$label is required.";
                }
            }

            if ($action === 'save') {
                // 2. Employee must exist (details always come from the database, not the form)
                if (!isset($fieldErrors['employee_code'])) {
                    $emp = findEmployee($pdo, $fields['employee_code']);
                    if ($emp) {
                        fillEmployee($fields, $emp);
                    } else {
                        $fieldErrors['employee_code'] = 'Employee Number "' . $fields['employee_code'] . '" does not exist.';
                        clearEmployee($fields);
                    }
                }
                // 3. Payroll code must not already be used
                if (!isset($fieldErrors['payroll_code'])) {
                    if (mb_strlen($fields['payroll_code']) > 20) {
                        $fieldErrors['payroll_code'] = 'Payroll Code can be at most 20 characters.';
                    } elseif (findPayroll($pdo, $fields['payroll_code'])) {
                        $fieldErrors['payroll_code'] = 'Payroll Code "' . $fields['payroll_code'] . '" already exists.';
                    }
                }
            }

            // 4. Numbers, pay date, and the server's own computation
            [$num, $computed] = checkAndCompute($fields, $fieldErrors, $errors, $numberRules, $computedNames);

            // 5. Insert or update
            if (empty($fieldErrors) && empty($errors) && $computed !== null) {
                $values = payrollValues($fields, $num, $computed);

                try {
                    if ($action === 'save') {
                        $values  = ['payroll_code' => $fields['payroll_code']] + $values;
                        $columns = array_keys($values);
                        $sql = 'INSERT INTO payroll (' . implode(', ', $columns) . ')
                                VALUES (:' . implode(', :', $columns) . ')';
                    } else {
                        // The employee and payroll code of a saved payroll stay as they are
                        unset($values['employee_code'], $values['employee_name'], $values['department'],
                              $values['position'], $values['rate_per_hour']);
                        $sets = [];
                        foreach (array_keys($values) as $column) {
                            $sets[] = "$column = :$column";
                        }
                        $sql = 'UPDATE payroll SET ' . implode(', ', $sets) . ' WHERE payroll_code = :loaded_code';
                        $values['loaded_code'] = $loadedCode;
                    }

                    $params = [];
                    foreach ($values as $column => $value) {
                        $params[':' . $column] = $value;
                    }
                    $stmt = $pdo->prepare($sql);
                    $stmt->execute($params);

                    // Reload so a browser refresh can't save the same payroll twice
                    header('Location: payroll.php?' . ($action === 'save' ? 'saved=1' : 'updated=1'));
                    exit;

                } catch (PDOException $ex) {
                    if ($action === 'save' && $ex->getCode() === '23000') {
                        $fieldErrors['payroll_code'] = 'Payroll Code "' . $fields['payroll_code'] . '" already exists.';
                    } else {
                        error_log('Payroll ' . $action . ' failed: ' . $ex->getMessage());
                        $errors[] = 'Something went wrong while saving. Please try again.';
                    }
                }
            }
        }

        if (!empty($fieldErrors)) {
            array_unshift($errors, 'Please fix the highlighted fields below.');
        }
    }
}

// Pop-up after a successful Save or Update
$popup = '';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    if (isset($_GET['saved'])) {
        $popup = 'Payroll record saved successfully!';
    } elseif (isset($_GET['updated'])) {
        $popup = 'Payroll record updated successfully!';
    }
}

// Read-only employee information (photo, civil status, ...) from the employee record
$empInfo = false;
if ($fields['employee_name'] !== '' && $fields['employee_code'] !== '' && !isset($fieldErrors['employee_code'])) {
    $empInfo = findEmployee($pdo, $fields['employee_code']);
}
function info($empInfo, $column)
{
    return ($empInfo && $empInfo[$column] !== null && $empInfo[$column] !== '') ? $empInfo[$column] : '';
}
// Photo URL only for a saved file in uploads/employees/ that still exists
function photoUrl($path)
{
    if (!$path || !preg_match('#^uploads/employees/[A-Za-z0-9_]+\.(jpg|png|webp)$#', $path)) {
        return '';
    }
    return is_file(__DIR__ . '/../' . $path) ? '../' . $path : '';
}
$photo        = photoUrl(info($empInfo, 'photo_path'));
$empPayDate   = info($empInfo, 'pay_date');
$overtimeRate = $fields['rate_per_hour'] !== ''
    ? number_format((float) $fields['rate_per_hour'] * OVERTIME_RATE, 2) : '';
$isLoaded     = $loadedCode !== '';

function invalid($name, $fieldErrors)
{
    return isset($fieldErrors[$name]) ? ' is-invalid' : '';
}
function fieldError($name, $fieldErrors)
{
    return isset($fieldErrors[$name])
        ? '<span class="form-error">' . e($fieldErrors[$name]) . '</span>'
        : '';
}
// A typed-in number box (hours, rates, loans)
function numberInput($name, $fields, $fieldErrors, $max, $extra = '')
{
    return '<input type="number" id="' . $name . '" name="' . $name . '"'
         . ' class="calc-input' . invalid($name, $fieldErrors) . '"'
         . ' value="' . e($fields[$name]) . '"'
         . ' min="0" max="' . $max . '" step="0.01" placeholder="0.00"' . $extra . '>'
         . fieldError($name, $fieldErrors);
}
// A read-only computed amount
function outputBox($id, $fields, $name = true, $class = '')
{
    return '<input type="text" id="' . $id . '"' . ($name ? ' name="' . $id . '"' : '')
         . ' class="output-field' . ($class ? ' ' . $class : '') . '"'
         . ' value="' . e($fields[$id] ?? '') . '" placeholder="0.00" readonly tabindex="-1">';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Payroll</title>
    <link rel="icon" type="image/svg+xml" href="../assets/img/favicon.svg">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Poppins:wght@500;600;700&display=swap">
    <!-- ?v= changes whenever style.css changes, so browsers never keep an old copy -->
    <link rel="stylesheet" href="../assets/css/style.css?v=<?= filemtime(__DIR__ . '/../assets/css/style.css') ?>">
</head>
<body>

<main class="page">

    <div class="page-header">
        <div>
            <h1>PAYROLL</h1>
            <p class="subtitle">Look up an employee, enter the hours for this cut-off, then compute and save the payroll.</p>
        </div>
    </div>

    <form id="payrollForm" method="post" action="payroll.php" autocomplete="off">
        <!-- Payroll code loaded with Search; Update changes this payroll -->
        <input type="hidden" id="loaded_code" name="loaded_code" value="<?= e($loadedCode) ?>">

        <div class="card">
            <div class="card-header">
                <h2>Payroll Information</h2>
                <span class="text-small text-muted"><span class="required">*</span> Required field</span>
            </div>

            <div class="card-body">

                <!-- Inline messages -->
                <div class="alert alert-error" id="formAlert" role="alert" <?= empty($errors) ? 'hidden' : '' ?>>
                    <?php foreach ($errors as $error): ?>
                        <div><?= e($error) ?></div>
                    <?php endforeach; ?>
                </div>
                <div class="alert alert-success" id="formNotice" role="status" <?= $notice === '' ? 'hidden' : '' ?>><?= e($notice) ?></div>

                <!-- Payroll and employee lookup -->
                <section class="form-section">
                    <h3 class="form-section-title">Payroll Lookup</h3>
                    <div class="form-grid cols-3">
                        <div class="form-group">
                            <label for="payroll_code">Payroll Code <span class="required">*</span></label>
                            <div class="input-group">
                                <input type="text" id="payroll_code" name="payroll_code"
                                       class="<?= invalid('payroll_code', $fieldErrors) ?>"
                                       value="<?= e($fields['payroll_code']) ?>"
                                       maxlength="20" placeholder="e.g. PAY-0001" required <?= $isLoaded ? 'readonly' : '' ?>>
                                <!-- Loads a saved payroll so it can be updated -->
                                <button type="submit" class="btn btn-search" id="btnLoadPayroll"
                                        name="action" value="load" formnovalidate
                                        title="Load a saved payroll to update it" <?= $isLoaded ? 'disabled' : '' ?>>Search</button>
                            </div>
                            <?= fieldError('payroll_code', $fieldErrors) ?>
                        </div>
                        <div class="form-group">
                            <label for="employee_code">Employee Number <span class="required">*</span></label>
                            <div class="input-group">
                                <input type="text" id="employee_code" name="employee_code"
                                       class="<?= invalid('employee_code', $fieldErrors) ?>"
                                       value="<?= e($fields['employee_code']) ?>"
                                       maxlength="20" placeholder="e.g. EMP-0001" required <?= $isLoaded ? 'readonly' : '' ?>>
                                <!-- formnovalidate: Search works even if other required fields are still empty -->
                                <button type="submit" class="btn btn-search" id="btnSearchEmployee"
                                        name="action" value="search" formnovalidate <?= $isLoaded ? 'disabled' : '' ?>>Search</button>
                            </div>
                            <?= fieldError('employee_code', $fieldErrors) ?>
                        </div>
                        <div class="form-group">
                            <label for="pay_date">Pay Date <span class="required">*</span></label>
                            <input type="date" id="pay_date" name="pay_date"
                                   class="<?= invalid('pay_date', $fieldErrors) ?>"
                                   value="<?= e($fields['pay_date']) ?>" required>
                            <?= fieldError('pay_date', $fieldErrors) ?>
                        </div>
                    </div>
                </section>

                <!-- Employee information (read-only, from the employee record) -->
                <section class="form-section">
                    <h3 class="form-section-title">Employee Information</h3>
                    <div class="photo-layout photo-layout-sm">
                        <div class="photo-upload">
                            <div class="photo-box">
                                <img id="empPhoto" src="<?= e($photo) ?>" alt="Employee photo" <?= $photo === '' ? 'hidden' : '' ?>>
                                <svg class="photo-icon" id="empPhotoIcon" viewBox="0 0 24 24" aria-hidden="true"
                                     <?= $photo !== '' ? 'style="display:none"' : '' ?>>
                                    <circle cx="12" cy="8" r="4.2"/>
                                    <path d="M3.5 21c0-4.4 3.8-7.5 8.5-7.5s8.5 3.1 8.5 7.5z"/>
                                </svg>
                            </div>
                        </div>

                        <div class="form-grid cols-4">
                            <div class="form-group span-2">
                                <label for="employee_name">Employee Name</label>
                                <input type="text" id="employee_name" name="employee_name" class="emp-info"
                                       value="<?= e($fields['employee_name']) ?>" placeholder="—" readonly>
                            </div>
                            <div class="form-group">
                                <label for="department">Department</label>
                                <input type="text" id="department" name="department" class="emp-info"
                                       value="<?= e($fields['department']) ?>" placeholder="—" readonly>
                            </div>
                            <div class="form-group">
                                <label for="position">Designation</label>
                                <input type="text" id="position" name="position" class="emp-info"
                                       value="<?= e($fields['position']) ?>" placeholder="—" readonly>
                            </div>

                            <div class="form-group">
                                <label for="civil_status">Civil Status</label>
                                <input type="text" id="civil_status" class="emp-info"
                                       value="<?= e(info($empInfo, 'civil_status')) ?>" placeholder="—" readonly>
                            </div>
                            <div class="form-group">
                                <label for="qualified_dependents">Qualified Dependents</label>
                                <input type="text" id="qualified_dependents" class="emp-info"
                                       value="<?= e(info($empInfo, 'qualified_dependents')) ?>" placeholder="—" readonly>
                            </div>
                            <div class="form-group">
                                <label for="employee_status">Employee Status</label>
                                <input type="text" id="employee_status" class="emp-info"
                                       value="<?= e(info($empInfo, 'employee_status')) ?>" placeholder="—" readonly>
                            </div>
                            <div class="form-group">
                                <label for="employee_pay_date">Employee Pay Date</label>
                                <input type="text" id="employee_pay_date" class="emp-info"
                                       value="<?= $empPayDate !== '' ? e(date('M j, Y', strtotime($empPayDate))) : '' ?>"
                                       placeholder="—" readonly>
                            </div>
                        </div>
                    </div>
                </section>

                <!-- Income: basic (+ overtime), honorarium and other income -->
                <section class="form-section">
                    <h3 class="form-section-title">Income (per Cut-off)</h3>

                    <div class="income-rows">
                        <div class="income-row">
                            <h4 class="income-label">Basic Income</h4>
                            <div class="form-group">
                                <label for="rate_per_hour">Rate per Hour (₱)</label>
                                <input type="text" id="rate_per_hour" name="rate_per_hour" class="emp-info"
                                       value="<?= e($fields['rate_per_hour']) ?>" placeholder="0.00" readonly>
                            </div>
                            <div class="form-group">
                                <label for="hours_worked">No. of Hours per Cut-off <span class="required">*</span></label>
                                <?= numberInput('hours_worked', $fields, $fieldErrors, MAX_HOURS, ' required') ?>
                            </div>
                            <div class="form-group">
                                <label for="basic_income">Income per Cut-off (₱)</label>
                                <?= outputBox('basic_income', $fields) ?>
                            </div>
                        </div>

                        <div class="income-row">
                            <h4 class="income-label">Overtime <span class="text-muted">(×1.25)</span></h4>
                            <div class="form-group">
                                <label for="overtime_rate">Overtime Rate per Hour (₱)</label>
                                <input type="text" id="overtime_rate" class="emp-info"
                                       value="<?= e($overtimeRate) ?>" placeholder="0.00" readonly>
                            </div>
                            <div class="form-group">
                                <label for="overtime_hours">Overtime Hours</label>
                                <?= numberInput('overtime_hours', $fields, $fieldErrors, MAX_HOURS) ?>
                            </div>
                            <div class="form-group">
                                <label for="overtime_pay">Overtime Pay (₱)</label>
                                <?= outputBox('overtime_pay', $fields) ?>
                            </div>
                        </div>

                        <div class="income-row">
                            <h4 class="income-label">Honorarium Income</h4>
                            <div class="form-group">
                                <label for="honorarium_rate">Rate per Hour (₱)</label>
                                <?= numberInput('honorarium_rate', $fields, $fieldErrors, MAX_AMOUNT) ?>
                            </div>
                            <div class="form-group">
                                <label for="honorarium_hours">No. of Hours per Cut-off</label>
                                <?= numberInput('honorarium_hours', $fields, $fieldErrors, MAX_HOURS) ?>
                            </div>
                            <div class="form-group">
                                <label for="honorarium_income">Income per Cut-off (₱)</label>
                                <?= outputBox('honorarium_income', $fields) ?>
                            </div>
                        </div>

                        <div class="income-row">
                            <h4 class="income-label">Other Income</h4>
                            <div class="form-group">
                                <label for="other_rate">Rate per Hour (₱)</label>
                                <?= numberInput('other_rate', $fields, $fieldErrors, MAX_AMOUNT) ?>
                            </div>
                            <div class="form-group">
                                <label for="other_hours">No. of Hours per Cut-off</label>
                                <?= numberInput('other_hours', $fields, $fieldErrors, MAX_HOURS) ?>
                            </div>
                            <div class="form-group">
                                <label for="other_income">Income per Cut-off (₱)</label>
                                <?= outputBox('other_income', $fields) ?>
                            </div>
                        </div>

                        <div class="income-row income-total">
                            <h4 class="income-label">Gross Income</h4>
                            <div class="form-group">
                                <label for="gross_income_view">Gross Income (₱)</label>
                                <input type="text" id="gross_income_view" class="output-field"
                                       value="<?= e($fields['gross_pay']) ?>" placeholder="0.00" readonly tabindex="-1">
                            </div>
                        </div>
                    </div>
                </section>

                <!-- Regular deductions: computed from the gross income -->
                <section class="form-section">
                    <h3 class="form-section-title">Regular Deductions</h3>
                    <div class="form-grid cols-4">
                        <div class="form-group">
                            <label for="sss_deduction">SSS (₱)</label>
                            <?= outputBox('sss_deduction', $fields) ?>
                        </div>
                        <div class="form-group">
                            <label for="philhealth_deduction">PhilHealth (₱)</label>
                            <?= outputBox('philhealth_deduction', $fields) ?>
                        </div>
                        <div class="form-group">
                            <label for="pagibig_deduction">Pag-IBIG (₱)</label>
                            <?= outputBox('pagibig_deduction', $fields) ?>
                        </div>
                        <div class="form-group">
                            <label for="income_tax">Income Tax (₱)</label>
                            <?= outputBox('income_tax', $fields) ?>
                        </div>
                    </div>
                    <p class="form-hint deduction-note">
                        Employee share per semi-monthly cut-off, 2025 rates: SSS 5% of the monthly salary credit
                        (₱5,000 to ₱35,000), PhilHealth 2.5% (₱10,000 to ₱100,000), Pag-IBIG 2% (up to ₱200 a month),
                        and withholding tax from the BIR semi-monthly table on gross income less these contributions.
                    </p>
                </section>

                <!-- Other deductions: typed in, optional -->
                <section class="form-section">
                    <h3 class="form-section-title">Other Deductions</h3>
                    <div class="form-grid cols-3">
                        <div class="form-group">
                            <label for="sss_loan">SSS Loan (₱)</label>
                            <?= numberInput('sss_loan', $fields, $fieldErrors, MAX_AMOUNT) ?>
                        </div>
                        <div class="form-group">
                            <label for="pagibig_loan">Pag-IBIG Loan (₱)</label>
                            <?= numberInput('pagibig_loan', $fields, $fieldErrors, MAX_AMOUNT) ?>
                        </div>
                        <div class="form-group">
                            <label for="faculty_savings_deposit">Faculty Savings Deposit (₱)</label>
                            <?= numberInput('faculty_savings_deposit', $fields, $fieldErrors, MAX_AMOUNT) ?>
                        </div>
                        <div class="form-group">
                            <label for="faculty_savings_loan">Faculty Savings Loan (₱)</label>
                            <?= numberInput('faculty_savings_loan', $fields, $fieldErrors, MAX_AMOUNT) ?>
                        </div>
                        <div class="form-group">
                            <label for="salary_loan">Salary Loan (₱)</label>
                            <?= numberInput('salary_loan', $fields, $fieldErrors, MAX_AMOUNT) ?>
                        </div>
                        <div class="form-group">
                            <label for="other_loans">Other Loans (₱)</label>
                            <?= numberInput('other_loans', $fields, $fieldErrors, MAX_AMOUNT) ?>
                        </div>
                    </div>
                </section>

                <!-- Summary (filled in by Gross Income / Net Income) -->
                <section class="form-section">
                    <h3 class="form-section-title">Payroll Summary</h3>
                    <div class="form-grid cols-3">
                        <div class="form-group">
                            <label for="gross_pay">Gross Income (₱)</label>
                            <?= outputBox('gross_pay', $fields) ?>
                        </div>
                        <div class="form-group">
                            <label for="total_deductions">Total Deductions (₱)</label>
                            <?= outputBox('total_deductions', $fields) ?>
                        </div>
                        <div class="form-group">
                            <label for="net_pay">Net Income (₱)</label>
                            <?= outputBox('net_pay', $fields, true, 'output-total') ?>
                        </div>
                    </div>
                </section>

                <div class="form-actions">
                    <button type="button" class="btn btn-secondary push-left" id="btnNew">New</button>
                    <button type="button" class="btn btn-compute" id="btnGross">Gross Income</button>
                    <button type="button" class="btn btn-compute" id="btnNet">Net Income</button>
                    <button type="submit" class="btn btn-search btn-update" id="btnUpdate"
                            name="action" value="update" <?= $isLoaded ? '' : 'disabled' ?>>Update</button>
                    <button type="submit" class="btn btn-primary" id="btnSave"
                            name="action" value="save" <?= $isLoaded ? 'disabled' : '' ?>>Save</button>
                </div>

            </div>
        </div>
    </form>

</main>

<!-- Success pop-up (opened with .is-open after a successful Save or Update) -->
<div class="modal-overlay<?= $popup !== '' ? ' is-open' : '' ?>" id="successModal"
     role="dialog" aria-modal="true" aria-labelledby="successTitle">
    <div class="modal">
        <div class="modal-header">
            <h3 id="successTitle">Saved</h3>
        </div>
        <div class="modal-body">
            <p><?= e($popup) ?></p>
        </div>
        <div class="modal-actions">
            <button type="button" class="btn btn-primary" id="btnModalOk">OK</button>
        </div>
    </div>
</div>

<script>
    // ---------- Payroll formulas: the same steps as payroll_compute.php ----------
    const OVERTIME_RATE     = 1.25;
    const CUTOFFS_PER_MONTH = 2;

    // Rounds to centavos (half a centavo rounds up), same steps as payroll_compute.php
    function round2(value) {
        return Math.floor((value + Number.EPSILON) * 100 + 0.5) / 100;
    }

    function sssMonthly(monthlyPay) {
        if (monthlyPay <= 0) { return 0; }
        let msc = 500 * Math.floor((monthlyPay + 250) / 500);    // nearest ₱500 bracket
        msc = Math.min(Math.max(msc, 5000), 35000);
        return msc * 0.05;
    }
    function philhealthMonthly(monthlyPay) {
        if (monthlyPay <= 0) { return 0; }
        return Math.min(Math.max(monthlyPay, 10000), 100000) * 0.025;
    }
    function pagibigMonthly(monthlyPay) {
        if (monthlyPay <= 0) { return 0; }
        const rate = monthlyPay <= 1500 ? 0.01 : 0.02;
        return Math.min(monthlyPay, 10000) * rate;
    }
    function incomeTaxSemiMonthly(taxable) {
        const table = [
            [333333, 91770.70, 0.35],
            [83333,  16770.70, 0.30],
            [33333,  4270.70,  0.25],
            [16667,  937.50,   0.20],
            [10417,  0,        0.15]
        ];
        for (let i = 0; i < table.length; i++) {
            if (taxable > table[i][0]) {
                return table[i][1] + (taxable - table[i][0]) * table[i][2];
            }
        }
        return 0;
    }

    function computePayroll(n) {
        const out = {};
        out.basic_income      = round2(n.rate_per_hour * n.hours_worked);
        out.overtime_pay      = round2(n.rate_per_hour * OVERTIME_RATE * n.overtime_hours);
        out.honorarium_income = round2(n.honorarium_rate * n.honorarium_hours);
        out.other_income      = round2(n.other_rate * n.other_hours);
        out.gross_pay         = round2(out.basic_income + out.overtime_pay
                                     + out.honorarium_income + out.other_income);

        const monthly = out.gross_pay * CUTOFFS_PER_MONTH;
        out.sss_deduction        = round2(sssMonthly(monthly) / CUTOFFS_PER_MONTH);
        out.philhealth_deduction = round2(philhealthMonthly(monthly) / CUTOFFS_PER_MONTH);
        out.pagibig_deduction    = round2(pagibigMonthly(monthly) / CUTOFFS_PER_MONTH);

        const contributions = out.sss_deduction + out.philhealth_deduction + out.pagibig_deduction;
        out.income_tax = round2(incomeTaxSemiMonthly(Math.max(out.gross_pay - contributions, 0)));

        const otherDeductions = n.sss_loan + n.pagibig_loan + n.faculty_savings_deposit
                              + n.faculty_savings_loan + n.salary_loan + n.other_loans;

        out.total_deductions = round2(contributions + out.income_tax + otherDeductions);
        out.net_pay          = round2(out.gross_pay - out.total_deductions);
        return out;
    }

    // ---------- Page ----------
    const $          = function (id) { return document.getElementById(id); };
    const form       = $('payrollForm');
    const formAlert  = $('formAlert');
    const formNotice = $('formNotice');
    const modal      = $('successModal');

    const MAX_HOURS  = 9999.99;
    const MAX_AMOUNT = 99999999.99;
    const INCOME_INPUTS = {
        hours_worked: MAX_HOURS, overtime_hours: MAX_HOURS,
        honorarium_rate: MAX_AMOUNT, honorarium_hours: MAX_HOURS,
        other_rate: MAX_AMOUNT, other_hours: MAX_HOURS
    };
    const DEDUCTION_INPUTS = {
        sss_loan: MAX_AMOUNT, pagibig_loan: MAX_AMOUNT, faculty_savings_deposit: MAX_AMOUNT,
        faculty_savings_loan: MAX_AMOUNT, salary_loan: MAX_AMOUNT, other_loans: MAX_AMOUNT
    };
    const GROSS_OUTPUTS     = ['basic_income', 'overtime_pay', 'honorarium_income', 'other_income', 'gross_pay'];
    const DEDUCTION_OUTPUTS = ['sss_deduction', 'philhealth_deduction', 'pagibig_deduction', 'income_tax',
                               'total_deductions', 'net_pay'];

    // Reads a box as a number; blank counts as 0. Commas are ignored.
    function numberOf(id) {
        const value = $(id).value.replace(/,/g, '').trim();
        return value === '' ? 0 : Number(value);
    }

    // 1234.5 -> "1,234.50"
    function peso(value) {
        return value.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    // ---- Inline error helpers ----
    function clearErrors() {
        form.querySelectorAll('.is-invalid').forEach(function (el) { el.classList.remove('is-invalid'); });
        form.querySelectorAll('.form-error').forEach(function (el) { el.remove(); });
        formAlert.hidden = true;
        formAlert.innerHTML = '';
    }
    function showFieldError(id, message) {
        const input = $(id);
        input.classList.add('is-invalid');
        const span = document.createElement('span');
        span.className = 'form-error';
        span.textContent = message;
        const anchor = input.closest('.input-group') || input;   // under the input + Search button
        anchor.insertAdjacentElement('afterend', span);
    }
    function showAlert(message) {
        formAlert.textContent = message;
        formAlert.hidden = false;
    }

    function clearOutputs(names) {
        names.forEach(function (id) { $(id).value = ''; });
        if (names.indexOf('gross_pay') !== -1) { $('gross_income_view').value = ''; }
    }

    // Checks the typed-in numbers. Returns the numbers, or null if something is wrong.
    function readNumbers(withDeductions) {
        clearErrors();
        formNotice.hidden = true;
        let ok = true;

        if ($('rate_per_hour').value.trim() === '') {
            showFieldError('employee_code', 'Search for an employee first so the Rate per Hour is filled in.');
            ok = false;
        }
        if ($('hours_worked').value.trim() === '') {
            showFieldError('hours_worked', 'No. of Hours per Cut-off is required.');
            ok = false;
        }

        const rules = Object.assign({}, INCOME_INPUTS, withDeductions ? DEDUCTION_INPUTS : {});
        const n = { rate_per_hour: numberOf('rate_per_hour') };
        Object.keys(rules).forEach(function (id) {
            const value = numberOf(id);
            if ($(id).validity.badInput || isNaN(value) || value < 0 || value > rules[id]) {
                if (!$(id).classList.contains('is-invalid')) {
                    showFieldError(id, 'Enter a number from 0 to ' + peso(rules[id]) + '.');
                }
                ok = false;
            }
            n[id] = value;
        });
        Object.keys(DEDUCTION_INPUTS).forEach(function (id) {
            if (!(id in n)) { n[id] = 0; }
        });
        return ok ? n : null;
    }

    // ---- Gross Income: income per cut-off and the gross ----
    $('btnGross').addEventListener('click', function () {
        const n = readNumbers(false);
        clearOutputs(DEDUCTION_OUTPUTS);
        if (!n) { clearOutputs(GROSS_OUTPUTS); return; }

        const r = computePayroll(n);
        GROSS_OUTPUTS.forEach(function (id) { $(id).value = peso(r[id]); });
        $('gross_income_view').value = peso(r.gross_pay);
    });

    // ---- Net Income: everything, including deductions and the net ----
    $('btnNet').addEventListener('click', function () {
        const n = readNumbers(true);
        if (!n) { clearOutputs(GROSS_OUTPUTS.concat(DEDUCTION_OUTPUTS)); return; }

        const r = computePayroll(n);
        GROSS_OUTPUTS.concat(DEDUCTION_OUTPUTS).forEach(function (id) { $(id).value = peso(r[id]); });
        $('gross_income_view').value = peso(r.gross_pay);

        if (r.net_pay < 0) {
            showAlert('Net Income is negative. Please check the other deductions.');
        }
    });

    // Changing an income number makes every result out of date;
    // changing a loan only makes the totals out of date
    Object.keys(INCOME_INPUTS).forEach(function (id) {
        $(id).addEventListener('input', function () { clearOutputs(GROSS_OUTPUTS.concat(DEDUCTION_OUTPUTS)); });
    });
    Object.keys(DEDUCTION_INPUTS).forEach(function (id) {
        $(id).addEventListener('input', function () { clearOutputs(['total_deductions', 'net_pay']); });
    });

    // ---- Employee details ----
    function clearEmployeeInfo() {
        form.querySelectorAll('.emp-info').forEach(function (input) { input.value = ''; });
        $('empPhoto').hidden = true;
        $('empPhoto').removeAttribute('src');
        $('empPhotoIcon').style.display = '';
    }
    // If the employee number changes after Search, the employee details are out of date
    $('employee_code').addEventListener('input', function () {
        clearEmployeeInfo();
        clearOutputs(GROSS_OUTPUTS.concat(DEDUCTION_OUTPUTS));
    });
    // A photo file that can't be shown falls back to the grey icon
    $('empPhoto').addEventListener('error', function () {
        this.hidden = true;
        $('empPhotoIcon').style.display = '';
    });

    // Enter: search from the two lookup boxes, and never submit from anywhere else
    form.addEventListener('keydown', function (event) {
        if (event.key !== 'Enter' || event.target.tagName === 'BUTTON') { return; }
        event.preventDefault();
        if (event.target.id === 'payroll_code' && !$('btnLoadPayroll').disabled) { $('btnLoadPayroll').click(); }
        if (event.target.id === 'employee_code' && !$('btnSearchEmployee').disabled) { $('btnSearchEmployee').click(); }
    });

    // ---- New: clear the form and start a new payroll ----
    function newPayroll() {
        form.querySelectorAll('input').forEach(function (input) { input.value = ''; });
        $('loaded_code').value = '';
        ['payroll_code', 'employee_code'].forEach(function (id) { $(id).readOnly = false; });
        $('btnLoadPayroll').disabled = false;
        $('btnSearchEmployee').disabled = false;
        $('btnSave').disabled = false;
        $('btnUpdate').disabled = true;
        clearEmployeeInfo();
        clearErrors();
        formNotice.hidden = true;
        history.replaceState(null, '', 'payroll.php');
        $('payroll_code').focus();
    }
    $('btnNew').addEventListener('click', newPayroll);

    // ---- OK on the success pop-up ----
    $('btnModalOk').addEventListener('click', function () {
        modal.classList.remove('is-open');
        newPayroll();   // also removes ?saved / ?updated so a refresh doesn't show the pop-up again
    });

    if (modal.classList.contains('is-open')) {
        $('btnModalOk').focus();
    }
</script>

</body>
</html>
