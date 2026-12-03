<?php
/**
 * admin/admin.php
 * Admin shell: header bar, left tab sidebar, and the content_frame iframe.
 * Only logged-in users may see this page.
 */
session_start();

if (!isset($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit;
}

$fullName = $_SESSION['full_name'] ?? 'User';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin | Payroll &amp; POS Management System</title>
    <link rel="icon" type="image/svg+xml" href="../assets/img/favicon.svg">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Poppins:wght@500;600;700&display=swap">
    <!-- ?v= changes whenever style.css changes, so browsers never keep an old copy -->
    <link rel="stylesheet" href="../assets/css/style.css?v=<?= filemtime(__DIR__ . '/../assets/css/style.css') ?>">
</head>
<body class="admin-body">

    <!-- Header bar -->
    <header class="admin-header">
        <button type="button" class="hamburger" id="menuToggle"
                aria-label="Toggle menu" aria-controls="sidebar" aria-expanded="true">
            <span></span>
            <span></span>
            <span></span>
        </button>

        <h1 class="portal-title">Payroll &amp; POS Management System</h1>

        <div class="header-user">
            <span class="welcome-text">Welcome, <span class="user-name"><?= htmlspecialchars($fullName) ?></span></span>
            <a href="../logout.php" class="logout-link">Logout</a>
        </div>
    </header>

    <div class="admin-main">

        <!-- Left tab sidebar: every link opens inside content_frame -->
        <nav class="sidebar" id="sidebar">
            <p class="nav-section">Main</p>
            <ul class="nav-list">
                <li><a href="home.php" target="content_frame" class="nav-link active">Home</a></li>
            </ul>

            <p class="nav-section">Employees</p>
            <ul class="nav-list">
                <li><a href="../employees/employee_registration.php" target="content_frame" class="nav-link">Employee Registration</a></li>
                <li><a href="../employees/employee_report.php" target="content_frame" class="nav-link">Employee Report</a></li>
            </ul>

            <p class="nav-section">Payroll</p>
            <ul class="nav-list">
                <li><a href="../payroll/payroll.php" target="content_frame" class="nav-link">Payroll</a></li>
                <li><a href="../payroll/payroll_report.php" target="content_frame" class="nav-link">Payroll Report</a></li>
            </ul>

            <p class="nav-section">Point of Sale</p>
            <ul class="nav-list">
                <li><a href="../pos/pos.php" target="content_frame" class="nav-link">POS</a></li>
                <li><a href="../pos/pos_sales_report.php" target="content_frame" class="nav-link">POS Sales Report</a></li>
            </ul>

            <p class="nav-section">Users</p>
            <ul class="nav-list">
                <li><a href="../users/user_account.php" target="content_frame" class="nav-link">User Account</a></li>
                <li><a href="../users/user_account_report.php" target="content_frame" class="nav-link">User Account Report</a></li>
            </ul>
        </nav>

        <!-- Main content: every module loads here -->
        <main class="content-area">
            <iframe name="content_frame" id="content_frame" class="content-frame"
                    src="home.php" title="Content"></iframe>
        </main>

    </div>

<script>
    const body       = document.body;
    const menuToggle = document.getElementById('menuToggle');
    const navLinks   = document.querySelectorAll('.sidebar .nav-link');
    const frame      = document.getElementById('content_frame');

    // 1. Highlight the clicked tab (Home is active by default in the HTML)
    function setActive(link) {
        navLinks.forEach(function (l) { l.classList.remove('active'); });
        link.classList.add('active');
    }

    navLinks.forEach(function (link) {
        link.addEventListener('click', function () {
            setActive(link);
        });
    });

    // Keep the highlight correct if the iframe changes page some other way
    // (for example, a link or form inside a module page)
    frame.addEventListener('load', function () {
        let framePath;
        try {
            framePath = frame.contentWindow.location.pathname;
        } catch (e) {
            return; // page is not from this site; leave the highlight alone
        }
        navLinks.forEach(function (link) {
            if (new URL(link.href).pathname === framePath) {
                setActive(link);
            }
        });
    });

    // 2. Hamburger: collapse / expand the left tab
    menuToggle.addEventListener('click', function () {
        const collapsed = body.classList.toggle('sidebar-collapsed');
        menuToggle.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
    });
</script>

</body>
</html>
