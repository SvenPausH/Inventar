<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';
requireLogin();

$pdo = getDB();
$id  = (int)($_GET['id'] ?? 0);
if (!$id) { header('Location: geraete.php'); exit; }

$stmt = $pdo->prepare('SELECT * FROM geraete WHERE id=?');
$stmt->execute([$id]);
$g = $stmt->fetch();
if (!$g) { flash('error','Gerät nicht gefunden.'); header('Location: geraete.php'); exit; }

// ── Historien-Eintrag speichern ──
if ($_SERVER['REQUEST_METHOD']==='POST' && ($_POST['action']??'')==='add_hist') {
    csrfCheck();
    $datum = parseDatetime($_POST['datum'] ?? date('d.m.Y H:i'));
    $info  = trim($_POST['information'] ?? '');
    if ($info) {
        $pdo->prepare('INSERT INTO geraete_historie (geraete_id,datum,information) VALUES (?,?,?)')->execute([$id, $datum, $info]);
        flash('success','Historien-Eintrag gespeichert.');
    }
    header('Location: geraete_detail.php?id='.$id.'#hist'); exit;
}
// ── Historien-Eintrag löschen ──
if ($_SERVER['REQUEST_METHOD']==='POST' && ($_POST['action']??'')==='del_hist') {
    csrfCheck();
    $hid = (int)$_POST['hist_id'];
    $pdo->prepare('DELETE FROM geraete_historie WHERE id=? AND geraete_id=?')->execute([$hid,$id]);
    flash('success','Eintrag gelöscht.');
    header('Location: geraete_detail.php?id='.$id.'#hist'); exit;
}

// ── Daten laden ──
$geraeteHistorie = $pdo->prepare('SELECT * FROM geraete_historie WHERE geraete_id=? ORDER BY datum DESC');
$geraeteHistorie->execute([$id]);
$geraeteHistorie = $geraeteHistorie->fetchAll();

$raumHistorie = $pdo->prepare(
    'SELECT grh.*, r.bezeichnung AS raum_name, r.etage FROM geraete_raum_historie grh
     LEFT JOIN raeume r ON r.id=grh.raum_id
     WHERE grh.geraete_id=? ORDER BY grh.datum_von DESC'
);
$raumHistorie->execute([$id]);
$raumHistorie = $raumHistorie->fetchAll();

$currentRoom = getCurrentRoom($id);
$garSt       = garantieStatus($g);

$pageTitle = e($g['bezeichnung']);
require __DIR__ . '/includes/header.php';
?>

<div class="breadcrumb">
    <a href="geraete.php">Geräte</a> /
    <span><?= e($g['bezeichnung']) ?></span>
</div>

<div class="page-header">
    <h1>
        <?php if ($g['defekt']): ?>
            <span class="badge badge-red">⚠ Defekt</span>
        <?php elseif ($g['ausgemustert_am']): ?>
            <span class="badge badge-gray">Ausgemustert</span>
        <?php else: ?>
            <span class="badge badge-green">Aktiv</span>
        <?php endif; ?>
        <?= e($g['bezeichnung']) ?>
    </h1>
    <div class="actions">
        <a href="buchung.php?geraete_id=<?= $id ?>" class="btn btn-primary btn-sm">📍 Buchen</a>
        <a href="geraete.php?action=edit&id=<?= $id ?>" class="btn btn-secondary btn-sm">Bearbeiten</a>
    </div>
</div>

<!-- Standort -->
<div class="location-card <?= $currentRoom?'':'lager' ?>">
    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>
    <div>
        <div class="loc-label">Aktueller Standort</div>
        <div class="loc-value">
            <?php if ($currentRoom): ?>
                <?= e($currentRoom['etage']) ?> · <?= e($currentRoom['raum_name']) ?>
                <span class="text-muted small"> seit <?= fmtDatetime($currentRoom['datum_von']) ?></span>
            <?php else: ?>
                📦 Lager
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Detail Grid -->
<div class="card mb-3">
<div class="card-header"><h2>Gerätedaten</h2></div>
<div class="card-body" style="padding:0">
<div class="detail-grid">
    <div class="detail-item"><div class="detail-label">Inventarnummer</div><div class="detail-value mono"><?= e($g['inventarnummer']) ?></div></div>
    <div class="detail-item"><div class="detail-label">Gerätetyp</div><div class="detail-value"><?= e($g['geraetetyp']??'–') ?></div></div>
    <div class="detail-item"><div class="detail-label">Paperless ASN</div><div class="detail-value mono"><?= e($g['paperless_asn']??'–') ?></div></div>
    <div class="detail-item"><div class="detail-label">Belegnummer</div><div class="detail-value mono"><?= e($g['belegnummer']??'–') ?></div></div>
    <div class="detail-item"><div class="detail-label">Seriennummer</div><div class="detail-value mono"><?= e($g['seriennummer']??'–') ?></div></div>
    <div class="detail-item"><div class="detail-label">Verkäufer</div><div class="detail-value"><?= e($g['verkaeufer']??'–') ?></div></div>
    <div class="detail-item"><div class="detail-label">Kaufdatum</div><div class="detail-value"><?= fmtDate($g['kaufdatum']) ?></div></div>
    <div class="detail-item"><div class="detail-label">Garantie</div><div class="detail-value">
        <?php if ($g['garantiezeit_monate']): ?>
            <?= $g['garantiezeit_monate'] ?> Monate
            <?php $end = new DateTime($g['kaufdatum']??'today'); $end->modify('+'.$g['garantiezeit_monate'].' months'); ?>
            · bis <?= $end->format('d.m.Y') ?>
            <span class="badge <?= $garSt==='abgelaufen'?'badge-gray':'badge-green' ?>"><?= e($garSt) ?></span>
        <?php else: ?>–<?php endif; ?>
    </div></div>
    <div class="detail-item"><div class="detail-label">MAC-Adresse</div><div class="detail-value mono"><?= e($g['mac_adresse']??'–') ?></div></div>
    <div class="detail-item"><div class="detail-label">IP-Adresse</div><div class="detail-value mono">
        <?= e($g['ip_adresse']??'0.0.0.0') ?>
        <?php if (($g['ip_adresse']??'')==='0.0.0.0'): ?><span class="badge badge-gray">DHCP</span><?php endif; ?>
    </div></div>
    <?php if ($g['ausgemustert_am']): ?>
    <div class="detail-item"><div class="detail-label">Ausgemustert am</div><div class="detail-value text-muted"><?= fmtDate($g['ausgemustert_am']) ?></div></div>
    <?php endif; ?>
    <?php if ($g['bemerkung']): ?>
    <div class="detail-item full"><div class="detail-label">Bemerkung</div><div class="detail-value"><?= nl2br(e($g['bemerkung'])) ?></div></div>
    <?php endif; ?>
    <div class="detail-item"><div class="detail-label">Erfasst am</div><div class="detail-value small text-muted"><?= fmtDatetime($g['created_at']) ?></div></div>
    <div class="detail-item"><div class="detail-label">Zuletzt geändert</div><div class="detail-value small text-muted"><?= fmtDatetime($g['updated_at']) ?></div></div>
</div>
</div>
</div>

<!-- Tabs: Geräte-Historie + Raum-Historie -->
<div data-tabs>
<div class="tabs">
    <button class="tab-btn active" data-tab="tab-gerhist">
        Geräthistorie <span class="badge badge-gray"><?= count($geraeteHistorie) ?></span>
    </button>
    <button class="tab-btn" data-tab="tab-raumhist">
        Standortverlauf <span class="badge badge-gray"><?= count($raumHistorie) ?></span>
    </button>
</div>

<!-- Tab: Gerät-Historie -->
<div class="tab-panel active" id="tab-gerhist">
<div class="card" id="hist">
<div class="card-header">
    <h3>Geräthistorie</h3>
    <button class="btn btn-primary btn-sm" onclick="openModal('addHistModal')">
        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
        Eintrag hinzufügen
    </button>
</div>
<div class="card-body">
<?php if (empty($geraeteHistorie)): ?>
<div class="empty-state"><p>Noch keine Historieneinträge vorhanden</p></div>
<?php else: ?>
<div class="history-list">
<?php foreach ($geraeteHistorie as $h): ?>
<div class="history-item">
    <div class="history-dot"></div>
    <div class="history-content">
        <div class="history-date"><?= fmtDatetime($h['datum']) ?> · Erfasst: <?= fmtDatetime($h['erstellt_am']) ?></div>
        <div class="history-text"><?= nl2br(e($h['information'])) ?></div>
    </div>
    <form method="post" action="geraete_detail.php?id=<?= $id ?>" style="flex-shrink:0">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="del_hist">
        <input type="hidden" name="hist_id" value="<?= $h['id'] ?>">
        <button type="submit" class="btn btn-danger btn-sm btn-icon" data-confirm="Eintrag löschen?">
            <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/></svg>
        </button>
    </form>
</div>
<?php endforeach; ?>
</div>
<?php endif; ?>
</div>
</div>
</div>

<!-- Tab: Raum-Historie -->
<div class="tab-panel" id="tab-raumhist">
<div class="card">
<div class="card-header"><h3>Standortverlauf</h3></div>
<div class="table-wrap">
<table class="table">
<thead><tr><th>Von</th><th>Bis</th><th>Etage</th><th>Raum</th><th>Dauer</th></tr></thead>
<tbody>
<?php if (empty($raumHistorie)): ?>
<tr><td colspan="5"><div class="empty-state" style="padding:20px"><p>Keine Standorthistorie</p></div></td></tr>
<?php else: foreach ($raumHistorie as $r):
    $von  = new DateTime($r['datum_von']);
    $bis  = $r['datum_bis'] ? new DateTime($r['datum_bis']) : new DateTime();
    $diff = $von->diff($bis);
    $dauer = ($diff->days > 0 ? $diff->days.'T ' : '') . ($diff->h > 0 ? $diff->h.'h ' : '') . $diff->i.'min';
?>
<tr>
    <td class="mono small"><?= fmtDatetime($r['datum_von']) ?></td>
    <td class="mono small"><?= $r['datum_bis'] ? fmtDatetime($r['datum_bis']) : '<span class="badge badge-green">Aktuell</span>' ?></td>
    <td><?= e($r['etage']??'–') ?></td>
    <td><?= e($r['raum_name']??'Lager') ?></td>
    <td class="text-muted small"><?= $dauer ?></td>
</tr>
<?php endforeach; endif; ?>
</tbody>
</table>
</div>
</div>
</div>
</div><!-- /data-tabs -->

<!-- Modal: Historien-Eintrag hinzufügen -->
<div class="modal-overlay" id="addHistModal" style="display:none">
<div class="modal">
    <div class="modal-header">
        <h3>Historien-Eintrag hinzufügen</h3>
        <button class="modal-close" onclick="closeModal('addHistModal')">×</button>
    </div>
    <form method="post" action="geraete_detail.php?id=<?= $id ?>">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="add_hist">
        <div class="modal-body">
            <div class="form-group">
                <label>Datum & Uhrzeit</label>
                <input type="text" name="datum" class="form-control" value="<?= date('d.m.Y H:i') ?>" placeholder="dd.mm.yyyy HH:MM">
            </div>
            <div class="form-group">
                <label>Information <span class="req">*</span></label>
                <textarea name="information" class="form-control" rows="4" required placeholder="z.B. Gerät hatte einen Ausfall. Netzteil ausgetauscht. Reparatur erfolgreich." autofocus></textarea>
            </div>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-secondary" onclick="closeModal('addHistModal')">Abbrechen</button>
            <button type="submit" class="btn btn-accent">Speichern</button>
        </div>
    </form>
</div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
