<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';
requireLogin();

$pdo   = getDB();
$raumId= (int)($_GET['id'] ?? 0);
if (!$raumId) { header('Location: raeume.php'); exit; }

$stmt = $pdo->prepare('SELECT * FROM raeume WHERE id=?');
$stmt->execute([$raumId]);
$raum = $stmt->fetch();
if (!$raum) { flash('error','Raum nicht gefunden.'); header('Location: raeume.php'); exit; }

$zeigeAlle = !empty($_GET['alle']);  // auch alte Geräte anzeigen

// Aktuell im Raum
$sqlAktuell = 'SELECT g.*, grh.datum_von
    FROM geraete_raum_historie grh
    JOIN geraete g ON g.id=grh.geraete_id
    WHERE grh.raum_id=? AND grh.datum_bis IS NULL
    ORDER BY g.bezeichnung';
$stAkt = $pdo->prepare($sqlAktuell);
$stAkt->execute([$raumId]);
$geraeteAktuell = $stAkt->fetchAll();

// Alle historischen Geräte (nur wenn gewünscht)
$geraeteHistorisch = [];
if ($zeigeAlle) {
    $sqlHist = 'SELECT g.*, grh.datum_von, grh.datum_bis
        FROM geraete_raum_historie grh
        JOIN geraete g ON g.id=grh.geraete_id
        WHERE grh.raum_id=? AND grh.datum_bis IS NOT NULL
        ORDER BY grh.datum_bis DESC';
    $stH = $pdo->prepare($sqlHist);
    $stH->execute([$raumId]);
    $geraeteHistorisch = $stH->fetchAll();
}

$pageTitle = e($raum['etage'].' · '.$raum['bezeichnung']);
require __DIR__ . '/includes/header.php';
?>
<div class="breadcrumb">
    <a href="raeume.php">Räume</a> /
    <?php if ($raum['etage']): ?><span><?= e($raum['etage']) ?></span> / <?php endif; ?>
    <span><?= e($raum['bezeichnung']) ?></span>
</div>
<div class="page-header">
    <h1>
        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg>
        <?= e($raum['etage'] ? $raum['etage'].' · ' : '') ?><?= e($raum['bezeichnung']) ?>
    </h1>
    <div class="actions">
        <a href="buchung.php?raum_id=<?= $raumId ?>" class="btn btn-primary">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
            Gerät einbuchen
        </a>
        <a href="raeume.php?action=edit&id=<?= $raumId ?>" class="btn btn-secondary">Bearbeiten</a>
    </div>
</div>

<!-- Aktuell im Raum -->
<div class="card mb-3">
<div class="card-header">
    <h2>Aktuell in diesem Raum <span class="badge badge-green"><?= count($geraeteAktuell) ?></span></h2>
</div>
<div class="table-wrap">
<table class="table">
<thead><tr><th>Inv.-Nr.</th><th>Bezeichnung</th><th>Typ</th><th>Eingebucht am</th><th>Status</th><th></th></tr></thead>
<tbody>
<?php if (empty($geraeteAktuell)): ?>
<tr><td colspan="6"><div class="empty-state" style="padding:20px"><p>Aktuell keine Geräte in diesem Raum</p></div></td></tr>
<?php else: foreach ($geraeteAktuell as $g): ?>
<tr class="<?= $g['defekt']?'row-defect':'' ?>">
    <td><a href="geraete_detail.php?id=<?= $g['id'] ?>" class="mono"><?= e($g['inventarnummer']) ?></a></td>
    <td><a href="geraete_detail.php?id=<?= $g['id'] ?>"><?= e($g['bezeichnung']) ?></a></td>
    <td><span class="text-muted small"><?= e($g['geraetetyp']??'–') ?></span></td>
    <td class="small"><?= fmtDatetime($g['datum_von']) ?></td>
    <td>
        <?php if ($g['defekt']): ?>
            <span class="badge badge-red">⚠ Defekt</span>
        <?php else: ?>
            <span class="badge badge-green">OK</span>
        <?php endif; ?>
    </td>
    <td>
        <a href="buchung.php?geraete_id=<?= $g['id'] ?>" class="btn btn-secondary btn-sm">Umbuchen</a>
    </td>
</tr>
<?php endforeach; endif; ?>
</tbody>
</table>
</div>
</div>

<!-- Toggle: Alte Geräte -->
<div class="mb-3">
    <?php if (!$zeigeAlle): ?>
        <a href="raum_detail.php?id=<?= $raumId ?>&alle=1" class="btn btn-secondary btn-sm">
            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
            Frühere Geräte auch anzeigen
        </a>
    <?php else: ?>
        <a href="raum_detail.php?id=<?= $raumId ?>" class="btn btn-secondary btn-sm">
            Frühere Geräte ausblenden
        </a>
    <?php endif; ?>
</div>

<!-- Historische Geräte -->
<?php if ($zeigeAlle && !empty($geraeteHistorisch)): ?>
<div class="card">
<div class="card-header">
    <h3>Frühere Geräte in diesem Raum <span class="badge badge-gray"><?= count($geraeteHistorisch) ?></span></h3>
</div>
<div class="table-wrap">
<table class="table">
<thead><tr><th>Inv.-Nr.</th><th>Bezeichnung</th><th>Typ</th><th>Von</th><th>Bis</th></tr></thead>
<tbody>
<?php foreach ($geraeteHistorisch as $g): ?>
<tr class="<?= $g['ausgemustert_am']?'row-retired':'' ?>">
    <td><a href="geraete_detail.php?id=<?= $g['id'] ?>" class="mono"><?= e($g['inventarnummer']) ?></a></td>
    <td><a href="geraete_detail.php?id=<?= $g['id'] ?>"><?= e($g['bezeichnung']) ?></a>
        <?php if ($g['ausgemustert_am']): ?><span class="badge badge-gray">ausgemustert</span><?php endif; ?>
    </td>
    <td><span class="text-muted small"><?= e($g['geraetetyp']??'–') ?></span></td>
    <td class="mono small"><?= fmtDatetime($g['datum_von']) ?></td>
    <td class="mono small"><?= fmtDatetime($g['datum_bis']) ?></td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
</div>
</div>
<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>
