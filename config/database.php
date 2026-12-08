<?php
require_once __DIR__ . '/load_env.php';

$readConfig = static function (string $name, string $fallback): string {
    $value = $_ENV[$name] ?? $_SERVER[$name] ?? getenv($name);
    return is_string($value) && $value !== '' ? $value : $fallback;
};

$host = $readConfig('DB_HOST', '127.0.0.1');
$dbName = $readConfig('DB_NAME', 'online_nomination_demo');
$dbUser = $readConfig('DB_USER', 'root');
$dbPass = $readConfig('DB_PASSWORD', '');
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
catch (PDOException $e) {
    error_log('Database connection failed: ' . $e->getMessage());
    throw new RuntimeException('Unable to connect to the application database.', 0, $e);
}
