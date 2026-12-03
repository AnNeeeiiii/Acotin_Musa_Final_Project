<?php
/**
 * admin/home.php
 * Dashboard shown inside the admin iframe (content_frame).
 */
require_once __DIR__ . '/../config/auth.php';   // session check
require_once __DIR__ . '/../config/db.php';     // $pdo

// Summary counts
$totalEmployees = (int) $pdo->query('SELECT COUNT(*) FROM employees')->fetchColumn();
$totalPayrolls  = (int) $pdo->query('SELECT COUNT(*) FROM payroll')->fetchColumn();
// One sale = one transaction (a transaction can have several item rows)
$totalSales     = (int) $pdo->query('SELECT COUNT(DISTINCT transaction_id) FROM pos_sales')->fetchColumn();
$totalUsers     = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Home</title>
    <link rel="icon" type="image/svg+xml" href="../assets/img/favicon.svg">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Poppins:wght@500;600;700&display=swap">
    <!-- ?v= changes whenever style.css changes, so browsers never keep an old copy -->
    <link rel="stylesheet" href="../assets/css/style.css?v=<?= filemtime(__DIR__ . '/../assets/css/style.css') ?>">
</head>
<body>

<main class="home">

    <!-- Banner with the bookshelf background: title and clock -->
    <div class="home-banner">

    <!-- Top: badge, system title, subtitle -->
    <section class="home-hero">
        <div class="home-badge" aria-hidden="true">
            <!-- Building icon -->
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"
                 stroke-linecap="round" stroke-linejoin="round">
                <rect x="4" y="3" width="16" height="18" rx="1.5"></rect>
                <path d="M9 21v-4h6v4"></path>
                <path d="M8 7h2M14 7h2M8 11h2M14 11h2"></path>
            </svg>
        </div>
        <h1 class="home-title">Payroll &amp; POS Management System</h1>
        <p class="home-subtitle">Employee, payroll and point-of-sale records in one place</p>
    </section>

    <!-- Middle: greeting, digital clock, today's date -->
    <section class="card greeting-card">
        <div class="card-body">
            <p class="greeting-label">GOOD DAY</p>
            <p class="digital-clock" id="clock">
                <span class="clock-time"><?= date('h:i:s') ?></span><span class="clock-period"><?= date('A') ?></span>
            </p>
            <p class="today-date" id="todayDate"><?= date('l, F j, Y') ?></p>
        </div>
    </section>

    </div><!-- /.home-banner -->

    <!-- Bottom: summary cards -->
    <section class="summary-grid">

        <div class="card summary-card">
            <span class="summary-icon" aria-hidden="true">
                <!-- People icon -->
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                     stroke-linecap="round" stroke-linejoin="round">
                    <circle cx="9" cy="8" r="3.5"></circle>
                    <path d="M2.5 20a6.5 6.5 0 0 1 13 0"></path>
                    <path d="M16 4.5a3.5 3.5 0 0 1 0 7M18 14a6.5 6.5 0 0 1 3.5 6"></path>
                </svg>
            </span>
            <p class="summary-label">Employees</p>
            <p class="summary-value"><?= number_format($totalEmployees) ?></p>
        </div>

        <div class="card summary-card">
            <span class="summary-icon" aria-hidden="true">
                <!-- Wallet icon -->
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                     stroke-linecap="round" stroke-linejoin="round">
                    <rect x="3" y="6" width="18" height="13" rx="2"></rect>
                    <path d="M3 10h18M16 14.5h2"></path>
                </svg>
            </span>
            <p class="summary-label">Payrolls</p>
            <p class="summary-value"><?= number_format($totalPayrolls) ?></p>
        </div>

        <div class="card summary-card">
            <span class="summary-icon" aria-hidden="true">
                <!-- Cart icon -->
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                     stroke-linecap="round" stroke-linejoin="round">
                    <circle cx="9" cy="20" r="1.3"></circle>
                    <circle cx="18" cy="20" r="1.3"></circle>
                    <path d="M2 3h3l2.5 12h11.5l2-8H6.2"></path>
                </svg>
            </span>
            <p class="summary-label">POS Sales</p>
            <p class="summary-value"><?= number_format($totalSales) ?></p>
        </div>

        <div class="card summary-card">
            <span class="summary-icon" aria-hidden="true">
                <!-- User icon -->
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                     stroke-linecap="round" stroke-linejoin="round">
                    <circle cx="12" cy="8" r="4"></circle>
                    <path d="M4 21a8 8 0 0 1 16 0"></path>
                </svg>
            </span>
            <p class="summary-label">Users</p>
            <p class="summary-value"><?= number_format($totalUsers) ?></p>
        </div>

    </section>

</main>

<script>
    // Live digital clock and today's date
    const clockTime   = document.querySelector('#clock .clock-time');
    const clockPeriod = document.querySelector('#clock .clock-period');
    const todayDate   = document.getElementById('todayDate');

    function pad(n) {
        return String(n).padStart(2, '0');
    }

    function updateClock() {
        const now = new Date();
        let hours = now.getHours();
        const period = hours >= 12 ? 'PM' : 'AM';
        hours = hours % 12 || 12;   // 0 -> 12 for midnight / noon

        clockTime.textContent   = pad(hours) + ':' + pad(now.getMinutes()) + ':' + pad(now.getSeconds());
        clockPeriod.textContent = period;
        todayDate.textContent   = now.toLocaleDateString('en-US', {
            weekday: 'long', month: 'long', day: 'numeric', year: 'numeric'
        });
    }

    updateClock();                    // show the time right away
    setInterval(updateClock, 1000);   // then tick every second
</script>

</body>
</html>
