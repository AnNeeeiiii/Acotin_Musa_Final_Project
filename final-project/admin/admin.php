<?php
/**
 * admin/admin.php
 * Admin shell: header bar, left tab sidebar, and the content_frame iframe.
 * Only logged-in users may see this page. The sidebar only lists the pages
 * the user's type may open (canOpen() in config/auth.php).
 */
require_once __DIR__ . '/../config/auth.php';   // session check + page access

$fullName = $_SESSION['full_name'] ?? 'User';
$userType = $_SESSION['role'] ?? '';

// Sidebar: section => [link text => page]
$menu = [
    'Main' => [
        'Home' => 'admin/home.php',
    ],
    'Employees' => [
        'Employee Registration' => 'employees/employee_registration.php',
        'Employee Report'       => 'employees/employee_report.php',
    ],
    'Payroll' => [
        'Payroll'        => 'payroll/payroll.php',
        'Payroll Report' => 'payroll/payroll_report.php',
    ],
    'Point of Sale' => [
        'POS'              => 'pos/pos.php',
        'POS Sales Report' => 'pos/pos_sales_report.php',
    ],
    'Users' => [
        'User Account'        => 'users/user_account.php',
        'User Account Report' => 'users/user_account_report.php',
    ],
];

// Keep only the links this user type may open, and drop sections left empty
foreach ($menu as $section => $links) {
    $menu[$section] = array_filter($links, function ($page) use ($userType) {
        return canOpen($page, $userType);
    });
    if (empty($menu[$section])) {
        unset($menu[$section]);
    }
}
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
            <?php foreach ($menu as $section => $links): ?>
                <p class="nav-section"><?= htmlspecialchars($section) ?></p>
                <ul class="nav-list">
                    <?php foreach ($links as $label => $page): ?>
                        <li><a href="../<?= htmlspecialchars($page) ?>" target="content_frame"
                               class="nav-link<?= $page === 'admin/home.php' ? ' active' : '' ?>"><?= htmlspecialchars($label) ?></a></li>
                    <?php endforeach; ?>
                </ul>
            <?php endforeach; ?>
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
