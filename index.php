<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';
requireLogin();

// Admin-Modus toggle
if (isset($_GET['action'])) {
    if ($_GET['action'] === 'admin_off') { unset($_SESSION['admin_mode']); }
}
if (isset($_POST['action']) && $_POST['action'] === 'admin_on') {
    if (isset($_POST['admin_pass']) && $_POST['admin_pass'] === ADMIN_MODE_PASSWORD) {
        $_SESSION['admin_mode'] = true;
        flash('success', 'Admin-Modus aktiviert.');
    } else {
        flash('error', 'Falsches Passwort.');
    }
    header('Location: index.php'); exit;
}

$pdo = getDB();
$stats = [];
try {
    $stats['gesamt']       = $pdo->query('SELECT COUNT(*) FROM geraete')->fetchColumn();
    $stats['aktiv']        = $pdo->query('SELECT COUNT(*) FROM geraete WHERE ausgemustert_am IS NULL AND defekt=0')->fetchColumn();
    $stats['defekt']       = $pdo->query('SELECT COUNT(*) FROM geraete WHERE defekt=1')->fetchColumn();
    $stats['ausgemustert'] = $pdo->query('SELECT COUNT(*) FROM geraete WHERE ausgemustert_am IS NOT NULL')->fetchColumn();
    $stats['im_lager']     = $pdo->query('SELECT COUNT(*) FROM geraete g WHERE ausgemustert_am IS NULL AND defekt=0 AND NOT EXISTS (SELECT 1 FROM geraete_raum_historie grh WHERE grh.geraete_id=g.id AND grh.datum_bis IS NULL)')->fetchColumn();
    $stats['raeume']       = $pdo->query('SELECT COUNT(*) FROM raeume')->fetchColumn();

    $recentGeraete = $pdo->query('SELECT id,inventarnummer,bezeichnung,geraetetyp,defekt,ausgemustert_am,created_at FROM geraete ORDER BY created_at DESC LIMIT 8')->fetchAll();
    $ablaufGarantie = $pdo->query("SELECT id,inventarnummer,bezeichnung,kaufdatum,garantiezeit_monate FROM geraete WHERE kaufdatum IS NOT NULL AND garantiezeit_monate>0 AND ausgemustert_am IS NULL AND DATE_ADD(kaufdatum, INTERVAL garantiezeit_monate MONTH) > CURDATE() AND DATE_ADD(kaufdatum, INTERVAL garantiezeit_monate MONTH) < DATE_ADD(CURDATE(), INTERVAL 3 MONTH) ORDER BY DATE_ADD(kaufdatum, INTERVAL garantiezeit_monate MONTH) ASC LIMIT 5")->fetchAll();
} catch (PDOException $e) {
    flash('warning', 'Datenbank noch nicht eingerichtet. Bitte Setup ausführen.');
    $stats = array_fill_keys(['gesamt','aktiv','defekt','ausgemustert','im_lager','raeume'], 0);
    $recentGeraete = []; $ablaufGarantie = [];
}

$pageTitle = 'Dashboard';
require __DIR__ . '/includes/header.php';
?>
<div class="page-header">
    <h1>
        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/></svg>
        Dashboard
    </h1>
    <div class="actions">
        <a href="geraete.php?action=add" class="btn btn-accent">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
            Gerät hinzufügen
        </a>
    </div>
</div>

<div class="stats-grid">
    <div class="stat-card blue">
        <div class="stat-label">Geräte gesamt</div>
        <div class="stat-value"><?= $stats['gesamt'] ?></div>
    </div>
    <div class="stat-card green">
        <div class="stat-label">Aktiv</div>
        <div class="stat-value"><?= $stats['aktiv'] ?></div>
    </div>
    <div class="stat-card red">
        <div class="stat-label">Defekt</div>
        <div class="stat-value"><?= $stats['defekt'] ?></div>
    </div>
    <div class="stat-card amber">
        <div class="stat-label">Im Lager</div>
        <div class="stat-value"><?= $stats['im_lager'] ?></div>
        <div class="stat-sub">verfügbar zur Buchung</div>
    </div>
    <div class="stat-card purple">
        <div class="stat-label">Ausgemustert</div>
        <div class="stat-value"><?= $stats['ausgemustert'] ?></div>
    </div>
    <div class="stat-card blue">
        <div class="stat-label">Räume</div>
        <div class="stat-value"><?= $stats['raeume'] ?></div>
    </div>
</div>

<div style="display:grid;grid-template-columns:1fr 1fr;gap:16px">

<div class="card">
    <div class="card-header">
        <h3><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 20h9"/><path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"/></svg> Zuletzt hinzugefügt</h3>
        <a href="geraete.php" class="btn btn-secondary btn-sm">Alle →</a>
    </div>
    <div class="table-wrap">
    <table class="table">
    <thead><tr><th>Inv.-Nr.</th><th>Bezeichnung</th><th>Typ</th><th>Status</th></tr></thead>
    <tbody>
    <?php if (empty($recentGeraete)): ?>
    <tr><td colspan="4"><div class="empty-state" style="padding:20px"><p>Noch keine Geräte vorhanden</p></div></td></tr>
    <?php else: foreach ($recentGeraete as $g): ?>
    <tr class="<?= $g['defekt']?'row-defect':'' ?> <?= $g['ausgemustert_am']?'row-retired':'' ?>">
        <td><a href="geraete_detail.php?id=<?= $g['id'] ?>" class="mono"><?= e($g['inventarnummer']) ?></a></td>
        <td><?= e($g['bezeichnung']) ?></td>
        <td><span class="text-muted small"><?= e($g['geraetetyp'] ?? '–') ?></span></td>
        <td>
            <?php if ($g['defekt']): ?>
                <span class="badge badge-red">Defekt</span>
            <?php elseif ($g['ausgemustert_am']): ?>
                <span class="badge badge-gray">Ausgemustert</span>
            <?php else: ?>
                <span class="badge badge-green">Aktiv</span>
            <?php endif; ?>
        </td>
    </tr>
    <?php endforeach; endif; ?>
    </tbody>
    </table>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <h3><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg> Garantie läuft bald ab</h3>
        <span class="badge badge-orange">3 Monate</span>
    </div>
    <?php if (empty($ablaufGarantie)): ?>
    <div class="empty-state"><p>Keine auslaufende Garantie in den nächsten 3 Monaten</p></div>
    <?php else: ?>
    <div class="table-wrap">
    <table class="table">
    <thead><tr><th>Gerät</th><th>Kaufdatum</th><th>Garantie bis</th></tr></thead>
    <tbody>
    <?php foreach ($ablaufGarantie as $g):
        $end = new DateTime($g['kaufdatum']);
        $end->modify('+' . $g['garantiezeit_monate'] . ' months');
        $diff = (new DateTime())->diff($end);
    ?>
    <tr>
        <td><a href="geraete_detail.php?id=<?= $g['id'] ?>"><?= e($g['bezeichnung']) ?></a></td>
        <td class="mono small"><?= fmtDate($g['kaufdatum']) ?></td>
        <td>
            <span class="badge badge-orange"><?= $end->format('d.m.Y') ?></span>
            <span class="text-muted small"> noch <?= $diff->days ?> T.</span>
        </td>
    </tr>
    <?php endforeach; ?>
    </tbody></table>
    </div>
    <?php endif; ?>
</div>

</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
