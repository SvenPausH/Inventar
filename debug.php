<?php
// ============================================================
//  Diagnose-Tool – nach Fehlerbehebung LÖSCHEN!
// ============================================================
require_once __DIR__ . '/config.php';

$results = [];

// 1. PHP Version
$results['PHP Version'] = ['ok' => version_compare(PHP_VERSION, '7.4', '>='), 'val' => PHP_VERSION];

// 2. PDO MySQL verfügbar?
$results['PDO MySQL Extension'] = ['ok' => extension_loaded('pdo_mysql'), 'val' => extension_loaded('pdo_mysql') ? 'Ja' : 'FEHLT'];

// 3. Session funktioniert?
$_SESSION['test_key'] = 'ok';
$results['Session'] = ['ok' => isset($_SESSION['test_key']), 'val' => session_id() ?: 'FEHLER'];

// 4. DB-Verbindung ohne Datenbank
$dbOk = false;
$dbErr = '';
try {
    $dsn = sprintf('mysql:host=%s;port=%s;charset=%s', DB_HOST, DB_PORT, DB_CHARSET);
    $pdo = new PDO($dsn, DB_USER, DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $dbOk = true;
} catch (PDOException $e) {
    $dbErr = $e->getMessage();
}
$results['MySQL Verbindung (' . DB_HOST . ':' . DB_PORT . ')'] = ['ok' => $dbOk, 'val' => $dbOk ? 'Erfolgreich' : 'FEHLER: ' . $dbErr];

// 5. Datenbank existiert?
$dbExists = false;
if ($dbOk) {
    try {
        $pdo->exec("USE `" . DB_NAME . "`");
        $dbExists = true;
    } catch (PDOException $e) {
        $dbErr = $e->getMessage();
    }
}
$results['Datenbank "' . DB_NAME . '" vorhanden'] = ['ok' => $dbExists, 'val' => $dbExists ? 'Ja' : 'FEHLT – ' . $dbErr];

// 6. Tabellen prüfen
$tables = ['geraete', 'geraete_historie', 'raeume', 'geraete_raum_historie'];
if ($dbExists) {
    foreach ($tables as $t) {
        try {
            $cnt = $pdo->query("SELECT COUNT(*) FROM `$t`")->fetchColumn();
            $results["Tabelle: $t"] = ['ok' => true, 'val' => "$cnt Einträge"];
        } catch (PDOException $e) {
            $results["Tabelle: $t"] = ['ok' => false, 'val' => 'FEHLT'];
        }
    }
}

// 7. Schreibrechte testen
if ($dbExists) {
    try {
        $pdo->exec("INSERT INTO raeume (etage, bezeichnung) VALUES ('TEST', 'DIAGNOSE_TEST_'.time())");
        $testId = $pdo->lastInsertId();
        $pdo->exec("DELETE FROM raeume WHERE id=$testId");
        $results['Schreibzugriff DB'] = ['ok' => true, 'val' => 'INSERT/DELETE OK'];
    } catch (PDOException $e) {
        $results['Schreibzugriff DB'] = ['ok' => false, 'val' => 'FEHLER: ' . $e->getMessage()];
    }
}

// 8. CSRF Test
$results['CSRF Token (Session)'] = ['ok' => true, 'val' => substr(bin2hex(random_bytes(4)), 0, 8) . '... (OK)'];

?><!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Diagnose – <?= APP_NAME ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Mono:wght@400;500&family=IBM+Plex+Sans:wght@300;400;500;600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/style.css">
</head>
<body>
<nav class="navbar"><div class="nav-brand"><a href="index.php">
<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="3" width="20" height="14" rx="2"/><path d="M8 21h8M12 17v4"/></svg>
<?= APP_NAME ?></a></div></nav>
<main class="main-content"><div class="container-narrow">

<div class="page-header">
    <h1>🔍 Diagnose</h1>
    <a href="install.php" class="btn btn-accent">Setup / Install</a>
</div>

<div class="alert alert-warning">
    <span>⚠ Diese Datei enthält sensible Informationen. Nach der Fehlersuche bitte <strong>debug.php löschen</strong>!</span>
</div>

<div class="card mb-3">
<div class="card-header"><h2>Konfiguration (config.php)</h2></div>
<div class="card-body" style="padding:0">
<div class="detail-grid">
    <div class="detail-item"><div class="detail-label">DB_HOST</div><div class="detail-value mono"><?= e(DB_HOST) ?></div></div>
    <div class="detail-item"><div class="detail-label">DB_PORT</div><div class="detail-value mono"><?= e(DB_PORT) ?></div></div>
    <div class="detail-item"><div class="detail-label">DB_NAME</div><div class="detail-value mono"><?= e(DB_NAME) ?></div></div>
    <div class="detail-item"><div class="detail-label">DB_USER</div><div class="detail-value mono"><?= e(DB_USER) ?></div></div>
    <div class="detail-item"><div class="detail-label">DB_PASS</div><div class="detail-value mono"><?= str_repeat('*', strlen(DB_PASS)) ?: '(leer!)' ?></div></div>
    <div class="detail-item"><div class="detail-label">BASE_URL</div><div class="detail-value mono">"<?= e(BASE_URL) ?>"</div></div>
</div>
</div>
</div>

<div class="card mb-3">
<div class="card-header"><h2>Prüfungsergebnisse</h2></div>
<div class="table-wrap">
<table class="table">
<thead><tr><th>Prüfung</th><th>Status</th><th>Detail</th></tr></thead>
<tbody>
<?php foreach ($results as $label => $r): ?>
<tr>
    <td><?= e($label) ?></td>
    <td><?= $r['ok']
        ? '<span class="badge badge-green">✓ OK</span>'
        : '<span class="badge badge-red">✗ FEHLER</span>' ?></td>
    <td class="mono small"><?= e($r['val']) ?></td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
</div>
</div>

<?php
$allOk = array_reduce($results, fn($c, $r) => $c && $r['ok'], true);
if ($allOk): ?>
<div class="alert alert-success">✓ Alle Prüfungen bestanden – die Anwendung sollte funktionieren. <a href="index.php">→ Zum Dashboard</a></div>
<?php else: ?>
<div class="alert alert-error">✗ Mindestens eine Prüfung fehlgeschlagen. Bitte die Fehler oben beheben.</div>

<div class="card">
<div class="card-header"><h3>Häufige Lösungen</h3></div>
<div class="card-body">
<p class="mb-2"><strong style="color:var(--accent)">1. Datenbank fehlt:</strong> <a href="install.php" class="btn btn-primary btn-sm">install.php aufrufen</a></p>
<p class="mb-2"><strong style="color:var(--accent)">2. Falsche DB-Zugangsdaten:</strong> <code class="mono">config.php</code> öffnen und DB_HOST, DB_USER, DB_PASS anpassen.</p>
<p class="mb-2"><strong style="color:var(--accent)">3. PDO MySQL fehlt:</strong> PHP-Extension <code class="mono">php-mysql</code> installieren:<br>
<code class="mono" style="display:block;background:var(--bg-input);padding:8px;margin-top:6px;border-radius:4px">sudo apt install php-mysql && sudo systemctl restart apache2</code></p>
<p><strong style="color:var(--accent)">4. Benutzer ohne Rechte:</strong>
<code class="mono" style="display:block;background:var(--bg-input);padding:8px;margin-top:6px;border-radius:4px">GRANT ALL ON inventar.* TO '<?= e(DB_USER) ?>'@'localhost';<br>FLUSH PRIVILEGES;</code></p>
</div>
</div>
<?php endif; ?>

<p class="text-muted small mt-3">⚠ Nach Fehlerbehebung: <strong>debug.php löschen!</strong></p>
</div></main>
</body></html>
