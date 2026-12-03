<?php
/**
 * employees/employee_report.php
 * Employee Report: search filter + table of registered employees
 * (loads inside the admin iframe).
 */
require_once __DIR__ . '/../config/auth.php';   // session check
require_once __DIR__ . '/../config/db.php';     // $pdo
require_once __DIR__ . '/../includes/report_ui.php';   // summary cards and badges

// Search By options: form value => label.
// Only these column names can ever reach the SQL (whitelist).
$searchOptions = [
    'all'           => 'All Fields',
    'employee_code' => 'Employee Number',
    'last_name'     => 'Last Name',
    'first_name'    => 'First Name',
    'department'    => 'Department',
    'position'      => 'Designation',
];
$allFieldColumns = ['employee_code', 'first_name', 'last_name', 'department', 'position'];

// Read the filter (kept in the form after searching)
$searchBy = $_GET['search_by'] ?? 'all';
if (!array_key_exists($searchBy, $searchOptions)) {
    $searchBy = 'all';
}
$keyword = trim($_GET['keyword'] ?? '');

// Shorthand for safe output inside HTML
function e($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

// Build the query
$sql    = 'SELECT employee_code, first_name, middle_name, last_name, suffix, gender, birth_date,
                  civil_status, contact_number, email, address, department, position,
                  qualified_dependents, employee_status, rate_per_hour, date_hired, photo_path
             FROM employees';
$params = [];

if ($keyword !== '') {
    // Treat % and _ typed by the user as normal characters, not wildcards
    $like = '%' . addcslashes($keyword, '%_\\') . '%';

    $columns    = ($searchBy === 'all') ? $allFieldColumns : [$searchBy];
    $conditions = [];
    foreach ($columns as $i => $column) {
        $conditions[]       = "$column LIKE :kw$i";
        $params[":kw$i"]    = $like;
    }
    $sql .= ' WHERE ' . implode(' OR ', $conditions);
}

$sql .= ' ORDER BY id DESC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$employees = $stmt->fetchAll();
$total     = count($employees);

// Summary cards (for the employees listed below)
$regularCount    = count(array_filter($employees, function ($row) {
    return $row['employee_status'] === 'Regular';
}));
$departmentCount = count(array_unique(array_column($employees, 'department')));
$averageRate     = $total > 0 ? array_sum(array_column($employees, 'rate_per_hour')) / $total : 0;

// Badge color for each employee status
$statusBadges = [
    'Regular'      => 'green',
    'Probationary' => 'gold',
    'Contractual'  => 'blue',
    'Part Time'    => 'plum',
];

// Display helpers
function fullName($row)
{
    $name = $row['last_name'] . ', ' . $row['first_name'];
    if (!empty($row['suffix'])) {
        $name .= ' ' . $row['suffix'];
    }
    if (!empty($row['middle_name'])) {
        $name .= ' ' . mb_substr($row['middle_name'], 0, 1) . '.';
    }
    return $name;
}
function niceDate($date)
{
    return date('M j, Y', strtotime($date));
}
// Shows "—" for columns that older records don't have yet
function orDash($value)
{
    return ($value !== null && $value !== '') ? e($value) : '—';
}
// Photo URL only for a saved file in uploads/employees/ that still exists
function photoUrl($path)
{
    if ($path === null || !preg_match('#^uploads/employees/[A-Za-z0-9_]+\.(jpg|png|webp)$#', $path)) {
        return null;
    }
    return is_file(__DIR__ . '/../' . $path) ? '../' . $path : null;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Employee Report</title>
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
            <h1>EMPLOYEE REPORT</h1>
            <p class="subtitle">Search and view all registered employees.</p>
        </div>
    </div>

    <!-- Summary cards -->
    <section class="report-summary" aria-label="Employee summary">
        <?= statCard('Total Employees', number_format($total), 'users', '', $keyword !== '' ? 'Matching your search' : 'All registered') ?>
        <?= statCard('Regular Employees', number_format($regularCount), 'user-check', 'green',
                     $total > 0 ? round($regularCount / $total * 100) . '% of the list' : '') ?>
        <?= statCard('Departments', number_format($departmentCount), 'building', 'gold') ?>
        <?= statCard('Average Rate/Hr', '₱' . number_format($averageRate, 2), 'clock', 'plum') ?>
    </section>

    <!-- Filter card -->
    <div class="card">
        <div class="card-header">
            <h2>Search Employees</h2>
        </div>
        <div class="card-body">
            <form id="searchForm" method="get" action="employee_report.php" autocomplete="off">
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
            <h2>Employee List</h2>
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
                            <th>Photo</th>
                            <th>Employee No.</th>
                            <th>Full Name</th>
                            <th>Gender</th>
                            <th>Birth Date</th>
                            <th>Civil Status</th>
                            <th>Contact No.</th>
                            <th>Email</th>
                            <th>Address</th>
                            <th>Department</th>
                            <th>Designation</th>
                            <th>Qualified Dependents</th>
                            <th>Employee Status</th>
                            <th class="num">Rate/Hr (₱)</th>
                            <th>Date Hired</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($total === 0): ?>
                            <tr>
                                <td colspan="15" class="table-empty">
                                    No employee records were found.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($employees as $row): ?>
                                <?php $photo = photoUrl($row['photo_path']); ?>
                                <tr>
                                    <td class="photo-cell">
                                        <?php if ($photo !== null): ?>
                                            <img class="avatar" src="<?= e($photo) ?>" alt="Photo of <?= e(fullName($row)) ?>" loading="lazy">
                                        <?php else: ?>
                                            <span class="avatar avatar-empty" title="No photo">
                                                <svg viewBox="0 0 24 24" aria-hidden="true">
                                                    <circle cx="12" cy="8" r="4.2"/>
                                                    <path d="M3.5 21c0-4.4 3.8-7.5 8.5-7.5s8.5 3.1 8.5 7.5z"/>
                                                </svg>
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?= e($row['employee_code']) ?></td>
                                    <td><?= e(fullName($row)) ?></td>
                                    <td><?= e($row['gender']) ?></td>
                                    <td><?= e(niceDate($row['birth_date'])) ?></td>
                                    <td><?= orDash($row['civil_status']) ?></td>
                                    <td><?= e($row['contact_number']) ?></td>
                                    <td><?= $row['email'] !== null && $row['email'] !== '' ? e($row['email']) : '—' ?></td>
                                    <td class="wrap"><?= e($row['address']) ?></td>
                                    <td><?= e($row['department']) ?></td>
                                    <td><?= e($row['position']) ?></td>
                                    <td><?= orDash($row['qualified_dependents']) ?></td>
                                    <td><?= badge($row['employee_status'], $statusBadges) ?></td>
                                    <td class="num">₱<?= number_format((float) $row['rate_per_hour'], 2) ?></td>
                                    <td><?= e(niceDate($row['date_hired'])) ?></td>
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
        window.location.href = 'employee_report.php';
    });
</script>

</body>
</html>
