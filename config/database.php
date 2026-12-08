<?php
require_once __DIR__ . '/load_env.php';

$host = getenv('DB_HOST') ?: '127.0.0.1';
$dbName = getenv('DB_NAME') ?: 'online_nomination_demo';
$dbUser = getenv('DB_USER') ?: 'root';
$dbPass = getenv('DB_PASSWORD') ?: '';

// $host = getenv('DB_HOST') ?: 'sql209.infinityfree.com';
// $dbName = getenv('DB_NAME') ?: 'if0_43600768_online_nomination_demo';
// $dbUser = getenv('DB_USER') ?: 'if0_43600768';
// $dbPass = getenv('DB_PASSWORD') ?: 'Appolycet3';  
$host = 'localhost';
$dbUser = 'root';
$dbPass = '';
$dbName = 'online_nomination_demo';
try {
    $GLOBALS['pdo'] = new PDO(
        'mysql:host=' . $host . ';dbname=' . $dbName . ';charset=utf8mb4',
        $dbUser,
        $dbPass,
        [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_STRINGIFY_FETCHES => false,
        ]
    );
}
// catch (PDOException $e) {
//     error_log('Database connection failed: ' . $e->getMessage());
//     throw new RuntimeException('Unable to connect to the application database.', 0, $e);
// }
catch (PDOException $e) {
    error_log('Database connection failed: ' . $e->getMessage());

    die('Actual Database Error: ' .
        htmlspecialchars($e->getMessage()));
}
