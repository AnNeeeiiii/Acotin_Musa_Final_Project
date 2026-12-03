<?php
/**
 * payroll/payroll_report.php
 * Payroll Report: search filter + table of saved payroll records
 * (loads inside the admin iframe).
 */
require_once __DIR__ . '/../config/auth.php';   // session check
require_once __DIR__ . '/../config/db.php';     // $pdo
require_once __DIR__ . '/../includes/report_ui.php';   // summary cards and badges

// Search By options: form value => label (whitelist)
$searchOptions = [
    'all'           => 'All Fields',
    'payroll_code'  => 'Payroll Code',
    'employee_code' => 'Employee Code',
    'employee_name' => 'Employee Name',
    'department'    => 'Department',
    'pay_date'      => 'Pay Date',
];

// SQL expressions each option searches. Only these fixed strings ever reach the SQL.
// Pay Date matches both "2026-11-30" and the displayed "Nov 30, 2026".
$searchColumns = [
    'all'           => ['payroll_code', 'employee_code', 'employee_name', 'department'],
    'payroll_code'  => ['payroll_code'],
    'employee_code' => ['employee_code'],
    'employee_name' => ['employee_name'],
    'department'    => ['department'],
    'pay_date'      => ['pay_date', "DATE_FORMAT(pay_date, '%b %e, %Y')"],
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
$sql    = 'SELECT payroll_code, employee_code, employee_name, department, position, rate_per_hour,
                  hours_worked, overtime_hours, basic_income, overtime_pay, honorarium_income,
                  other_income, gross_pay, total_deductions, net_pay, pay_date
             FROM payroll';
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
$payrolls = $stmt->fetchAll();
$total    = count($payrolls);

// Summary cards (for the payrolls listed below)
$totalGross      = array_sum(array_column($payrolls, 'gross_pay'));
$totalDeductions = array_sum(array_column($payrolls, 'total_deductions'));
$totalNet        = array_sum(array_column($payrolls, 'net_pay'));
$employeeCount   = count(array_unique(array_column($payrolls, 'employee_code')));

// Display helpers
function peso($amount)
{
    return '₱' . number_format((float) $amount, 2);
}
function hours($value)
{
    return number_format((float) $value, 2);
}
function niceDate($date)
{
    return date('M j, Y', strtotime($date));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Payroll Report</title>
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
            <h1>PAYROLL REPORT</h1>
            <p class="subtitle">Search and view all saved payroll records.</p>
        </div>
    </div>

    <!-- Summary cards -->
    <section class="report-summary" aria-label="Payroll summary">
        <?= statCard('Payroll Records', number_format($total), 'file', '',
                     $employeeCount . ($employeeCount === 1 ? ' employee' : ' employees')) ?>
        <?= statCard('Total Gross Pay', peso($totalGross), 'trending', 'gold') ?>
        <?= statCard('Total Deductions', peso($totalDeductions), 'minus', 'plum') ?>
        <?= statCard('Total Net Pay', peso($totalNet), 'wallet', 'green') ?>
    </section>

    <!-- Filter card -->
    <div class="card">
        <div class="card-header">
            <h2>Search Payroll</h2>
        </div>
        <div class="card-body">
            <form id="searchForm" method="get" action="payroll_report.php" autocomplete="off">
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
            <h2>Payroll List</h2>
            <span class="table-meta">
                <?php if ($keyword !== ''): ?>
                    <?= $total ?> <?= $total === 1 ? 'record' : 'records' ?> found for
                    "<?= e($keyword) ?>" in <?= e($searchOptions[$searchBy]) ?>
                <?php else: ?>
                    Showing <?= $total ?> <?= $total === 1 ? 'record' : 'records' ?>
                <?php endif; ?>
            </span>
        </div>
        <div class="card-body">
            <div class="table-container">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Payroll Code</th>
                            <th>Employee Code</th>
                            <th>Employee Name</th>
                            <th>Department</th>
                            <th>Position</th>
                            <th class="num">Rate/Hr (₱)</th>
                            <th class="num">Hours</th>
                            <th class="num">OT Hours</th>
                            <th class="num">Basic Income (₱)</th>
                            <th class="num">OT Pay (₱)</th>
                            <th class="num">Honorarium Income (₱)</th>
                            <th class="num">Other Income (₱)</th>
                            <th class="num">Gross Pay (₱)</th>
                            <th class="num">Total Deductions (₱)</th>
                            <th class="num">Net Pay (₱)</th>
                            <th>Pay Date</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($total === 0): ?>
                            <tr>
                                <td colspan="16" class="table-empty">
                                    No payroll records were found.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($payrolls as $row): ?>
                                <tr>
                                    <td><?= e($row['payroll_code']) ?></td>
                                    <td><?= e($row['employee_code']) ?></td>
                                    <td><?= e($row['employee_name']) ?></td>
                                    <td><?= e($row['department']) ?></td>
                                    <td><?= e($row['position']) ?></td>
                                    <td class="num"><?= peso($row['rate_per_hour']) ?></td>
                                    <td class="num"><?= hours($row['hours_worked']) ?></td>
                                    <td class="num"><?= hours($row['overtime_hours']) ?></td>
                                    <td class="num"><?= peso($row['basic_income']) ?></td>
                                    <td class="num"><?= peso($row['overtime_pay']) ?></td>
                                    <td class="num"><?= peso($row['honorarium_income']) ?></td>
                                    <td class="num"><?= peso($row['other_income']) ?></td>
                                    <td class="num"><?= peso($row['gross_pay']) ?></td>
                                    <td class="num"><?= peso($row['total_deductions']) ?></td>
                                    <td class="num"><strong><?= peso($row['net_pay']) ?></strong></td>
                                    <td><?= e(niceDate($row['pay_date'])) ?></td>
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
        window.location.href = 'payroll_report.php';
    });
</script>

</body>
</html>
