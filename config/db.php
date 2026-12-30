<?php
/**
 * Database Connection Configuration (XAMPP Local Setup)
 */

// Database settings (edit db.local.php or these 4 variables for another server)
$db_host = 'localhost';
$db_name = 'se_dept_hub';
$db_user = 'root';
$db_pass = '';

// Load optional local override (for custom XAMPP port 3307 / local password)
if (file_exists(__DIR__ . '/db.local.php')) {
    require __DIR__ . '/db.local.php';
}

// Split host and port if written like "127.0.0.1:3307"
$host_parts = explode(':', $db_host);
$host_only  = $host_parts[0];
$port_part  = isset($host_parts[1]) ? ';port=' . $host_parts[1] : '';

$dsn = "mysql:host=$host_only$port_part;dbname=$db_name;charset=utf8mb4";

try {
    $pdo = new PDO($dsn, $db_user, $db_pass, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
        PDO::ATTR_TIMEOUT            => 5,
    ]);
} catch (PDOException $e) {
    die('Database connection failed. Please make sure XAMPP MySQL is running.');
}

// Helper function used by pages to get the database connection
function get_pdo()
{
    global $pdo;
    return $pdo;
}
