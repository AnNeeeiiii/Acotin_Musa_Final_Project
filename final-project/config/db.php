<?php
/**
 * config/db.php
 * Creates one PDO connection ($pdo) to the MySQL database.
 * Include it at the top of any page that needs the database:
 *     require_once __DIR__ . '/../config/db.php';
 *
 * On the AWS EC2 server, change DB_USER and DB_PASS to the MySQL
 * account you created there.
 */

define('DB_HOST', 'localhost');
define('DB_PORT', '3306');
define('DB_NAME', 'final_project_db');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_CHARSET', 'utf8mb4');

// Philippine time for date()/time() on the PHP side
date_default_timezone_set('Asia/Manila');

$dsn = 'mysql:host=' . DB_HOST
     . ';port=' . DB_PORT
     . ';dbname=' . DB_NAME
     . ';charset=' . DB_CHARSET;

$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION, // throw errors instead of failing silently
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,       // rows come back as ['column' => value]
    PDO::ATTR_EMULATE_PREPARES   => false,                  // real prepared statements (prevents SQL injection)
];

try {
    $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
    // Match MySQL's NOW()/CURRENT_TIMESTAMP to Philippine time
    $pdo->exec("SET time_zone = '+08:00'");
} catch (PDOException $e) {
    // Log the real error for the developer, show a plain message to the user
    error_log('Database connection failed: ' . $e->getMessage());
    http_response_code(500);
    exit('Unable to connect to the database. Please try again later.');
}
