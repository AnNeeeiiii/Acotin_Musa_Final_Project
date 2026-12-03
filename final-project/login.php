<?php
/**
 * login.php
 * Entry page. Checks the username and password against the users table.
 */
session_start();

// Already logged in: go straight to the admin shell
if (isset($_SESSION['user_id'])) {
    header('Location: admin/admin.php');
    exit;
}

require_once __DIR__ . '/config/db.php';

$error    = '';
$username = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($username === '' || $password === '') {
        $error = 'Please enter your username and password.';
    } else {
        $stmt = $pdo->prepare(
            'SELECT id, full_name, username, password, role, user_status
               FROM users
              WHERE username = ?
              LIMIT 1'
        );
        $stmt->execute([$username]);
        $user = $stmt->fetch();

        $passwordOk = $user && password_verify($password, $user['password']);

        if ($passwordOk && $user['user_status'] !== 'Active') {
            // Right password, but the account was set to Inactive on the User Account page
            $error = 'This account is inactive. Please ask an administrator to activate it.';

        } elseif ($passwordOk) {
            session_regenerate_id(true); // new session id after login
            $_SESSION['user_id']   = $user['id'];
            $_SESSION['full_name'] = $user['full_name'];
            $_SESSION['username']  = $user['username'];
            $_SESSION['role']      = $user['role'];

            header('Location: admin/admin.php');
            exit;

        } else {
            // Same message whether the username or the password was wrong
            $error = 'Invalid username or password.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login | Payroll &amp; POS Management System</title>
    <link rel="icon" type="image/svg+xml" href="assets/img/favicon.svg">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Poppins:wght@500;600;700&display=swap">
    <!-- ?v= changes whenever style.css changes, so browsers never keep an old copy -->
    <link rel="stylesheet" href="assets/css/style.css?v=<?= filemtime(__DIR__ . '/assets/css/style.css') ?>">
</head>
<body>

<main class="login-wrapper">
    <div class="card login-card">

        <div class="card-header">
            <h1>Payroll &amp; POS Management System</h1>
            <p>Sign in to your account to continue</p>
        </div>

        <div class="card-body">
            <div class="alert alert-error" role="alert" <?= $error === '' ? 'hidden' : '' ?>>
                <?= htmlspecialchars($error) ?>
            </div>

            <form method="post" action="login.php" autocomplete="off" novalidate>
                <div class="form-group">
                    <label for="username">Username</label>
                    <input type="text" id="username" name="username"
                           value="<?= htmlspecialchars($username) ?>"
                           placeholder="Enter your username" required autofocus>
                </div>

                <div class="form-group">
                    <label for="password">Password</label>
                    <div class="password-field">
                        <input type="password" id="password" name="password"
                               placeholder="Enter your password" required>
                        <button type="button" class="password-toggle" id="togglePassword"
                                aria-label="Show password" aria-pressed="false">Show</button>
                    </div>
                </div>

                <button type="submit" class="btn btn-primary btn-block">Login</button>
            </form>
        </div>

        <div class="login-footer">
            &copy; <?= date('Y') ?> Musa &amp; Acotin
        </div>

    </div>
</main>

<script>
    // If the session ran out while a module page was open, the session check
    // sends the iframe here. Load the login page in the full window instead.
    if (window.top !== window.self) {
        window.top.location.href = window.location.href;
    }

    // Show / hide the password
    const passwordInput = document.getElementById('password');
    const toggleButton  = document.getElementById('togglePassword');

    toggleButton.addEventListener('click', function () {
        const isHidden = passwordInput.type === 'password';
        passwordInput.type = isHidden ? 'text' : 'password';
        toggleButton.textContent = isHidden ? 'Hide' : 'Show';
        toggleButton.setAttribute('aria-label', isHidden ? 'Hide password' : 'Show password');
        toggleButton.setAttribute('aria-pressed', isHidden ? 'true' : 'false');
        passwordInput.focus();
    });
</script>

</body>
</html>
