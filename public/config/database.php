<?php
$host = '127.0.0.1';
$dbName = 'online_nomination_demo';
$dbUser = 'root';
$dbPass = '';

try {
    $GLOBALS['pdo'] = new PDO('mysql:host=' . $host . ';dbname=' . $dbName . ';charset=utf8mb4', $dbUser, $dbPass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
} catch (PDOException $e) {
    die('Database connection failed: ' . htmlspecialchars($e->getMessage()));
}
