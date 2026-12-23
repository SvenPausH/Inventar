<?php
// ============================================================
//  Haushalts-Inventar – Konfiguration
//  Bitte anpassen vor dem ersten Start!
// ============================================================

// ── DATENBANK ────────────────────────────────────────────────
define('DB_HOST',    'localhost');
define('DB_PORT',    '3306');
define('DB_NAME',    'inventar');
define('DB_USER',    'inventar_user');    // DB-Benutzer
define('DB_PASS',    'bitte_aendern');   // DB-Passwort
define('DB_CHARSET', 'utf8mb4');

// ── ANWENDUNG ────────────────────────────────────────────────
define('APP_NAME',    'Haushalts-Inventar');
define('APP_VERSION', '1.1.0');

// BASE_URL: '' wenn im Webroot, sonst z.B. '/inventar'
define('BASE_URL', '');

// ── ADMIN-MODUS ──────────────────────────────────────────────
// Passwort zum Aktivieren des Admin-Modus (Buchungsdatum manipulieren)
define('ADMIN_MODE_PASSWORD', 'Admin1234!');  // BITTE ÄNDERN!

// ── ZEITZONE ─────────────────────────────────────────────────
date_default_timezone_set('Europe/Berlin');

// ── SSO (optional) ───────────────────────────────────────────
// Anleitung im README. Weiterleitungsadresse in EGroupware: PUBLIC_URL + /sso.php
// define('PUBLIC_URL',          'https://www.example.org/inventar');
// define('OIDC_EGROUPWARE_URL', 'https://egw.example.org/egroupware');
// define('OIDC_CLIENT_ID',      'inventar');
// define('OIDC_CLIENT_SECRET',  'geheimnis-aus-egroupware');

// ── SESSION ──────────────────────────────────────────────────
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
