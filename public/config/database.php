<?php
$host = getenv('DB_HOST') ?: 'sql203.infinityfree.com';
$dbName = getenv('DB_NAME') ?: 'if0_43679304_online_nomination_demo';
$dbUser = getenv('DB_USER') ?: 'if0_43679304';
$dbPass = getenv('DB_PASSWORD') ?: 'thePassword121'; 
// $host = 'localhost';
// $dbUser = 'root';
// $dbPass = 'YOUR_PASSWORD';
// $dbName = 'your_database_name';

try {
    $GLOBALS['pdo'] = new PDO('mysql:host=' . $host . ';dbname=' . $dbName . ';charset=utf8mb4', $dbUser, $dbPass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
} catch (PDOException $e) {
    die('Database connection failed: ' . htmlspecialchars($e->getMessage()));
}
