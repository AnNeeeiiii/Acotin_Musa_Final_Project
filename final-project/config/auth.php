<?php
/**
 * config/auth.php
 * Session check for every protected page.
 * Put this as the first line of any page inside admin/, employees/,
 * payroll/, pos/ or users/:
 *     require_once __DIR__ . '/../config/auth.php';
 *
 * Anyone who is not logged in is sent back to ../login.php.
 */
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit;
}
