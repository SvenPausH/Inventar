<?php
require_once __DIR__ . '/config.php';

require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/sso.php';

$dsn = sprintf('mysql:host=%s;port=%s;charset=%s', DB_HOST, DB_PORT, DB_CHARSET);
try {
    $pdo = new PDO($dsn, DB_USER, DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
} catch (PDOException $e) {
    error_log('install: DB-Verbindung fehlgeschlagen: ' . $e->getMessage());
    http_response_code(503);
    die('DB-Verbindung fehlgeschlagen. Bitte Zugangsdaten in der Konfiguration prüfen; Details stehen im PHP-Fehlerlog.');
}

// Offen nur für die Erstinstallation. Sobald Benutzer existieren,
// darf nur noch ein angemeldeter Administrator das Setup öffnen.
$installed = true;
try {
    $installed = (int)$pdo->query('SELECT COUNT(*) FROM `' . DB_NAME . '`.`users`')->fetchColumn() > 0;
} catch (PDOException $e) {
    // 1049 = Datenbank fehlt, 1146 = Tabelle fehlt; alles andere: gesperrt lassen
    if (in_array((int)($e->errorInfo[1] ?? 0), [1049, 1146], true)) $installed = false;
}
if ($installed) {
    requireLogin();
    if (!isUserAdmin()) {
        http_response_code(403);
        die('Kein Zugriff. Die Installation ist abgeschlossen; nur Administratoren dürfen das Setup öffnen.');
    }
}

$errors = []; $success = [];

if (isset($_POST['install'])) {
    csrfCheck();
    try {
        $pdo->exec("CREATE DATABASE IF NOT EXISTS `" . DB_NAME . "` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $pdo->exec("USE `" . DB_NAME . "`");

        $pdo->exec("CREATE TABLE IF NOT EXISTS `raeume` (
            `id`          INT AUTO_INCREMENT PRIMARY KEY,
            `etage`       VARCHAR(50)  NOT NULL DEFAULT '',
            `bezeichnung` VARCHAR(150) NOT NULL,
            `created_at`  TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $pdo->exec("CREATE TABLE IF NOT EXISTS `geraete` (
            `id`                   INT AUTO_INCREMENT PRIMARY KEY,
            `inventarnummer`       VARCHAR(80)  NOT NULL UNIQUE,
            `paperless_asn`        VARCHAR(80)  DEFAULT NULL,
            `belegnummer`          VARCHAR(80)  DEFAULT NULL,
            `bezeichnung`          VARCHAR(255) NOT NULL,
            `geraetetyp`           VARCHAR(100) DEFAULT NULL,
            `kaufdatum`            DATE         DEFAULT NULL,
            `garantiezeit_monate`  SMALLINT     DEFAULT 0,
            `verkaeufer`           VARCHAR(255) DEFAULT NULL,
            `mac_adresse`          VARCHAR(20)  DEFAULT NULL,
            `ip_adresse`           VARCHAR(50)  DEFAULT '0.0.0.0',
            `seriennummer`         VARCHAR(100) DEFAULT NULL,
            `ausgemustert_am`      DATE         DEFAULT NULL,
            `defekt`               TINYINT(1)   NOT NULL DEFAULT 0,
            `bemerkung`            TEXT         DEFAULT NULL,
            `created_at`           TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            `updated_at`           TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $pdo->exec("CREATE TABLE IF NOT EXISTS `geraete_historie` (
            `id`          INT AUTO_INCREMENT PRIMARY KEY,
            `geraete_id`  INT NOT NULL,
            `datum`       DATETIME NOT NULL,
            `information` TEXT NOT NULL,
            `erstellt_am` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (`geraete_id`) REFERENCES `geraete`(`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $pdo->exec("CREATE TABLE IF NOT EXISTS `geraete_raum_historie` (
            `id`          INT AUTO_INCREMENT PRIMARY KEY,
            `raum_id`     INT DEFAULT NULL,
            `geraete_id`  INT NOT NULL,
            `datum_von`   DATETIME NOT NULL,
            `datum_bis`   DATETIME DEFAULT NULL,
            FOREIGN KEY (`raum_id`)    REFERENCES `raeume`(`id`) ON DELETE SET NULL,
            FOREIGN KEY (`geraete_id`) REFERENCES `geraete`(`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        
        $pdo->exec("CREATE TABLE IF NOT EXISTS `users` (
            `id`            INT AUTO_INCREMENT PRIMARY KEY,
            `username`      VARCHAR(80)  NOT NULL UNIQUE,
            `password_hash` VARCHAR(255) NOT NULL,
            `display_name`  VARCHAR(150) DEFAULT NULL,
            `email`         VARCHAR(255) DEFAULT NULL,
            `role`          ENUM('admin','user') NOT NULL DEFAULT 'user',
            `active`        TINYINT(1)   NOT NULL DEFAULT 1,
            `last_login`    DATETIME     DEFAULT NULL,
            `created_at`    TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        ensureSsoSchema($pdo);

        $success[] = 'Datenbank und Tabellen erfolgreich erstellt!';
    } catch (PDOException $e) {
        $errors[] = 'SQL-Fehler: ' . $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Installation – <?= APP_NAME ?></title>
<?php require __DIR__ . '/includes/icons.php'; ?>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Mono:wght@400;500&family=IBM+Plex+Sans:wght@300;400;500;600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/style.css">
</head>
<body>
<nav class="navbar"><div class="nav-brand"><a href="index.php">
<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="3" width="20" height="14" rx="2"/><path d="M8 21h8M12 17v4"/></svg>
<?= APP_NAME ?></a></div></nav>
<main class="main-content"><div class="container-narrow">
<div class="page-header"><h1>⚙ Installation / Setup</h1></div>
<?php foreach ($errors as $e): ?><div class="alert alert-error"><?= htmlspecialchars($e) ?></div><?php endforeach; ?>
<?php foreach ($success as $s): ?><div class="alert alert-success"><?= htmlspecialchars($s) ?> <a href="index.php" class="btn btn-primary btn-sm">→ Zur Anwendung</a></div><?php endforeach; ?>
<div class="card">
<div class="card-header"><h2>Datenbank einrichten</h2></div>
<div class="card-body">
<p class="mb-3" style="color:var(--text-secondary)">Dieses Script erstellt die Datenbank <code style="font-family:var(--mono);color:var(--accent)"><?= DB_NAME ?></code> und alle benötigten Tabellen. Es kann auch zur Aktualisierung erneut ausgeführt werden (CREATE IF NOT EXISTS).</p>
<div class="detail-grid mb-3">
<div class="detail-item"><div class="detail-label">Host</div><div class="detail-value mono"><?= e(DB_HOST) ?></div></div>
<div class="detail-item"><div class="detail-label">Datenbank</div><div class="detail-value mono"><?= e(DB_NAME) ?></div></div>
<div class="detail-item"><div class="detail-label">Benutzer</div><div class="detail-value mono"><?= e(DB_USER) ?></div></div>
<div class="detail-item"><div class="detail-label">Charset</div><div class="detail-value mono"><?= e(DB_CHARSET) ?></div></div>
</div>
<form method="post" action="install.php">
<?= csrfField() ?>
<input type="hidden" name="install" value="1">
<button type="submit" class="btn btn-accent btn-lg">Datenbank erstellen / aktualisieren</button>
</form>
</div></div>
<div class="card mt-3">
<div class="card-header"><h3>Tabellen-Übersicht</h3></div>
<div class="card-body">
<table class="table"><thead><tr><th>Tabelle</th><th>Beschreibung</th></tr></thead><tbody>
<tr><td class="mono">geraete</td><td>Haupttabelle aller Haushaltsgeräte</td></tr>
<tr><td class="mono">geraete_historie</td><td>Ereignis-Historie pro Gerät</td></tr>
<tr><td class="mono">raeume</td><td>Räume nach Etage</td></tr>
<tr><td class="mono">geraete_raum_historie</td><td>Standort-Historie (Buchungen)</td></tr>
<tr><td class="mono">users</td><td>Benutzerkonten (Authentifizierung)</td></tr>
</tbody></table>
</div></div>
</div></main>
</body></html>
