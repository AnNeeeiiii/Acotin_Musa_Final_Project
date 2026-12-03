<?php
/**
 * config/auth.php
 * Session and page-access check for every protected page.
 * Put this as the first line of any page inside admin/, employees/,
 * payroll/, pos/ or users/:
 *     require_once __DIR__ . '/../config/auth.php';
 *
 *  1. Anyone who is not logged in is sent back to ../login.php.
 *  2. A logged-in user may only open the pages their user type allows
 *     (PAGE_ACCESS below). Any other page shows "Access denied" instead,
 *     inside the iframe, and nothing else on that page runs.
 */
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit;
}

// Pages each user type may open, as "folder/file.php".
// Admin may open every page, so it isn't listed.
// User Account and User Account Report are Admin only.
const PAGE_ACCESS = [
    'Staff' => [
        'admin/admin.php',
        'admin/home.php',
        'employees/employee_registration.php',
        'employees/employee_report.php',
        'payroll/payroll.php',
        'payroll/payroll_report.php',
    ],
    'Cashier' => [
        'admin/admin.php',
        'admin/home.php',
        'pos/pos.php',
        'pos/pos_sales_report.php',
    ],
];

// Can this user type open this page? ("pos/pos.php", "users/user_account.php", ...)
function canOpen($page, $role)
{
    if ($role === 'Admin') {
        return true;
    }
    return in_array($page, PAGE_ACCESS[$role] ?? [], true);
}

// The page being opened right now, e.g. "pos/pos.php"
// (works with both / and \ in the path, so XAMPP on Windows is fine)
$currentPage = basename(dirname($_SERVER['SCRIPT_FILENAME'])) . '/' . basename($_SERVER['SCRIPT_FILENAME']);
$currentRole = $_SESSION['role'] ?? '';

if (!canOpen($currentPage, $currentRole)) {
    http_response_code(403);
    $roleLabel = $currentRole !== '' ? $currentRole : 'Unknown';
    $cssFile   = __DIR__ . '/../assets/css/style.css';
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Access Denied</title>
    <link rel="icon" type="image/svg+xml" href="../assets/img/favicon.svg">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Poppins:wght@500;600;700&display=swap">
    <link rel="stylesheet" href="../assets/css/style.css?v=<?= is_file($cssFile) ? filemtime($cssFile) : 1 ?>">
</head>
<body>

<main class="page access-denied">
    <div class="card access-card">
        <div class="card-body">
            <span class="access-icon" aria-hidden="true">
                <!-- Padlock -->
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                     stroke-linecap="round" stroke-linejoin="round">
                    <rect x="4" y="11" width="16" height="10" rx="2"></rect>
                    <path d="M8 11V7a4 4 0 0 1 8 0v4"></path>
                    <path d="M12 15v2"></path>
                </svg>
            </span>
            <h1>Access Denied</h1>
            <p>
                Your user type (<strong><?= htmlspecialchars($roleLabel, ENT_QUOTES, 'UTF-8') ?></strong>)
                is not allowed to open this page.
            </p>
            <p class="text-muted text-small">Please choose a page from the menu, or ask an administrator for access.</p>
            <a href="../admin/home.php" class="btn btn-primary">Go to Home</a>
        </div>
    </div>
</main>

</body>
</html>
    <?php
    exit;
}
