<?php
// Konfiguration im Container: alle Werte kommen aus Umgebungsvariablen.
function envValue(string $name, string $default = ''): string {
    $v = getenv($name);
    return $v === false || $v === '' ? $default : $v;
}

define('DB_HOST',    envValue('DB_HOST', 'localhost'));   // localhost = MariaDB-Socket
define('DB_PORT',    envValue('DB_PORT', '3306'));
define('DB_NAME',    envValue('DB_NAME', 'inventar'));
define('DB_USER',    envValue('DB_USER', 'inventar_user'));
define('DB_PASS',    envValue('DB_PASS'));
define('DB_CHARSET', 'utf8mb4');

define('APP_NAME',    envValue('APP_NAME', 'Haushalts-Inventar'));
define('APP_VERSION', '1.1.0');
define('BASE_URL',    '');

// Ohne gesetztes Passwort bleibt der Admin-Modus aus (Zufallswert).
define('ADMIN_MODE_PASSWORD', envValue('ADMIN_MODE_PASSWORD', bin2hex(random_bytes(16))));

date_default_timezone_set(envValue('TZ', 'Europe/Berlin'));

if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => str_starts_with(envValue('PUBLIC_URL'), 'https://'),
    ]);
    session_start();
}
