 <?php

require_once __DIR__ . '/config/db.php';

try {
    $pdo = get_pdo();

    echo "Database connection successful!";
    
} catch (PDOException $e) {
    echo "Connection error: " . $e->getMessage();
}