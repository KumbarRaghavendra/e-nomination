<?php
require_once __DIR__ . '/load_env.php';

$getEnv = static function (string $name, string $default = ''): string {
    foreach ([$_ENV[$name] ?? null, $_SERVER[$name] ?? null, getenv($name)] as $value) {
        if ($value !== null && $value !== false && $value !== '') {
            return (string) $value;
        }
    }
    return $default;
};

return [
    'host' => $getEnv('SMTP_HOST'),
    'port' => (int) $getEnv('SMTP_PORT', '587'),
    'username' => $getEnv('SMTP_USERNAME'),
    'password' => $getEnv('SMTP_PASSWORD'),
    'encryption' => $getEnv('SMTP_ENCRYPTION', 'tls'),
    'from_email' => $getEnv('SMTP_FROM_EMAIL', $getEnv('SMTP_USERNAME', 'easyNominationnoreply@gmail.com')),
    'from_name' => $getEnv('SMTP_FROM_NAME', 'Easy Nomination'),
];
