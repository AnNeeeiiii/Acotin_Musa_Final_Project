<?php
/**
 * users/user_account_report.php
 * User Account Report: search filter + table of login accounts
 * (loads inside the admin iframe).
 * The password column is never read from the database; the table only shows a mask.
 */
require_once __DIR__ . '/../config/auth.php';   // session check
require_once __DIR__ . '/../config/db.php';     // $pdo
require_once __DIR__ . '/../includes/report_ui.php';   // summary cards and badges

// Search By options: form value => label (whitelist)
$searchOptions = [
    'all'           => 'All Fields',
    'employee_code' => 'Employee Number',
    'full_name'     => 'Full Name',
    'username'      => 'Username',
    'role'          => 'User Type',
    'user_status'   => 'User Status',
];

// Columns each option searches. Only these fixed names ever reach the SQL.
$searchColumns = [
    'all'           => ['employee_code', 'full_name', 'username', 'role', 'user_status'],
    'employee_code' => ['employee_code'],
    'full_name'     => ['full_name'],
    'username'      => ['username'],
    'role'          => ['role'],
    'user_status'   => ['user_status'],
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

// Build the query (no password column on purpose)
$sql    = 'SELECT id, employee_code, full_name, username, role, user_status, date_created FROM users';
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
$users = $stmt->fetchAll();
$total = count($users);

// Summary cards (for the accounts listed below)
$countWhere = function ($column, $value) use ($users) {
    return count(array_filter($users, function ($row) use ($column, $value) {
        return $row[$column] === $value;
    }));
};
$activeCount   = $countWhere('user_status', 'Active');
$inactiveCount = $countWhere('user_status', 'Inactive');
$adminCount    = $countWhere('role', 'Admin');

// Badge colors
$typeBadges   = ['Admin' => 'maroon', 'Staff' => 'blue', 'Cashier' => 'gold'];
$statusBadges = ['Active' => 'green', 'Inactive' => 'grey'];

function niceDateTime($datetime)
{
    return date('M j, Y g:i A', strtotime($datetime));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>User Account Report</title>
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
            <h1>USER ACCOUNT REPORT</h1>
            <p class="subtitle">Search and view all login accounts in the system.</p>
        </div>
    </div>

    <!-- Summary cards -->
    <section class="report-summary" aria-label="Account summary">
        <?= statCard('Total Accounts', number_format($total), 'users', '',
                     $keyword !== '' ? 'Matching your search' : 'All login accounts') ?>
        <?= statCard('Active', number_format($activeCount), 'user-check', 'green', 'Can log in') ?>
        <?= statCard('Inactive', number_format($inactiveCount), 'user-x', 'gold', 'Blocked from login') ?>
        <?= statCard('Admins', number_format($adminCount), 'shield', 'plum') ?>
    </section>

    <!-- Filter card -->
    <div class="card">
        <div class="card-header">
            <h2>Search Accounts</h2>
        </div>
        <div class="card-body">
            <form id="searchForm" method="get" action="user_account_report.php" autocomplete="off">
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
            <h2>Account List</h2>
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
                            <th class="num">User ID</th>
                            <th>Employee No.</th>
                            <th>Full Name</th>
                            <th>Username</th>
                            <th>Password</th>
                            <th>User Type</th>
                            <th>User Status</th>
                            <th>Date Created</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($total === 0): ?>
                            <tr>
                                <td colspan="8" class="table-empty">
                                    No user account records were found.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($users as $row): ?>
                                <tr>
                                    <td class="num"><?= (int) $row['id'] ?></td>
                                    <td><?= $row['employee_code'] !== null ? e($row['employee_code']) : '—' ?></td>
                                    <td><?= e($row['full_name']) ?></td>
                                    <td><?= e($row['username']) ?></td>
                                    <td class="text-muted">••••••••</td>
                                    <td><?= badge($row['role'], $typeBadges) ?></td>
                                    <td><?= badge($row['user_status'], $statusBadges) ?></td>
                                    <td><?= e(niceDateTime($row['date_created'])) ?></td>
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
        window.location.href = 'user_account_report.php';
    });
</script>

</body>
</html>
