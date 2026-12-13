<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';
requireLogin();

$pdo = getDB();

$filter = [
    'q'   => trim($_GET['q']   ?? ''),
    'typ' => trim($_GET['typ'] ?? ''),
];

$where  = ['g.defekt=0', 'g.ausgemustert_am IS NULL'];
$params = [];
// Im Lager = kein aktiver Raum-Eintrag
$where[] = 'NOT EXISTS (SELECT 1 FROM geraete_raum_historie grh WHERE grh.geraete_id=g.id AND grh.datum_bis IS NULL)';

if ($filter['q']) {
    $where[] = '(g.bezeichnung LIKE ? OR g.inventarnummer LIKE ? OR g.seriennummer LIKE ? OR g.geraetetyp LIKE ?)';
    $q = '%' . $filter['q'] . '%';
    array_push($params, $q, $q, $q, $q);
}
if ($filter['typ']) { $where[] = 'g.geraetetyp=?'; $params[] = $filter['typ']; }

$whereStr = implode(' AND ', $where);
$st = $pdo->prepare("SELECT g.* FROM geraete g WHERE $whereStr ORDER BY g.bezeichnung");
$st->execute($params);
$geraete = $st->fetchAll();
$typen   = getGeraetetypen();

// Statistik
$totalLager    = count($geraete);
$defektImLager = $pdo->query("SELECT COUNT(*) FROM geraete g WHERE g.defekt=1 AND NOT EXISTS (SELECT 1 FROM geraete_raum_historie grh WHERE grh.geraete_id=g.id AND grh.datum_bis IS NULL)")->fetchColumn();

$pageTitle = 'Lager';
require __DIR__ . '/includes/header.php';
?>

<div class="page-header">
    <h1>
        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><line x1="12" y1="22" x2="12" y2="12"/><path d="M3 9h18"/></svg>
        Lager
    </h1>
    <div class="actions">
        <a href="buchung.php" class="btn btn-primary">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 3a2.83 2.83 0 1 1 4 4L7.5 20.5 2 22l1.5-5.5L17 3z"/></svg>
            Buchung
        </a>
    </div>
</div>

<div class="stats-grid" style="grid-template-columns:repeat(auto-fit,minmax(140px,1fr));margin-bottom:20px">
    <div class="stat-card amber">
        <div class="stat-label">Im Lager</div>
        <div class="stat-value"><?= $totalLager ?></div>
        <div class="stat-sub">verfügbare Geräte</div>
    </div>
    <div class="stat-card red">
        <div class="stat-label">Defekt im Lager</div>
        <div class="stat-value"><?= $defektImLager ?></div>
        <div class="stat-sub">nicht buchbar</div>
    </div>
</div>

<form method="get" class="filter-bar">
    <div class="form-group filter-search">
        <label>Suche</label>
        <input type="text" id="globalSearch" name="q" class="form-control" value="<?= e($filter['q']) ?>" placeholder="Bezeichnung, Inv.-Nr., Seriennr.…">
    </div>
    <div class="form-group">
        <label>Gerätetyp</label>
        <select name="typ" id="filterTyp" class="form-control">
            <option value="">Alle</option>
            <?php foreach ($typen as $t): ?>
            <option value="<?= e($t) ?>" <?= $filter['typ']===$t?'selected':'' ?>><?= e($t) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="form-group" style="min-width:auto">
        <label>&nbsp;</label>
        <button type="submit" class="btn btn-primary">Filtern</button>
    </div>
    <?php if (array_filter($filter)): ?>
    <div class="form-group" style="min-width:auto">
        <label>&nbsp;</label>
        <a href="lager.php" class="btn btn-secondary">Reset</a>
    </div>
    <?php endif; ?>
</form>

<div class="card">
<div class="card-header">
    <h2>Geräte im Lager <span class="badge badge-amber"><?= count($geraete) ?></span></h2>
</div>
<div class="table-wrap">
<table class="table" id="lagerTable">
<thead>
<tr>
    <th>Inv.-Nr.</th>
    <th>Bezeichnung</th>
    <th>Typ</th>
    <th>Seriennr.</th>
    <th>Kaufdatum</th>
    <th>Garantie</th>
    <th>Zuletzt gebucht</th>
    <th></th>
</tr>
</thead>
<tbody>
<?php if (empty($geraete)): ?>
<tr><td colspan="8">
    <div class="empty-state">
        <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><path d="M3 9h18"/></svg>
        <p>Keine Geräte im Lager</p>
    </div>
</td></tr>
<?php else: foreach ($geraete as $g):
    // Letzten Raum-Eintrag finden
    $lastRoom = $pdo->prepare('SELECT grh.datum_bis, r.etage, r.bezeichnung FROM geraete_raum_historie grh LEFT JOIN raeume r ON r.id=grh.raum_id WHERE grh.geraete_id=? ORDER BY grh.datum_von DESC LIMIT 1');
    $lastRoom->execute([$g['id']]);
    $lastRoom = $lastRoom->fetch();
    $garSt = garantieStatus($g);
?>
<tr>
    <td><a href="geraete_detail.php?id=<?= $g['id'] ?>" class="mono"><?= e($g['inventarnummer']) ?></a></td>
    <td><a href="geraete_detail.php?id=<?= $g['id'] ?>"><?= e($g['bezeichnung']) ?></a></td>
    <td><span class="text-muted small"><?= e($g['geraetetyp']??'–') ?></span></td>
    <td class="mono small"><?= e($g['seriennummer']??'–') ?></td>
    <td class="small"><?= fmtDate($g['kaufdatum']) ?></td>
    <td>
        <?php if ($g['garantiezeit_monate'] && $g['kaufdatum']): ?>
            <span class="badge <?= $garSt==='abgelaufen'?'badge-gray':'badge-green' ?>"><?= e($garSt) ?></span>
        <?php else: ?><span class="text-muted small">–</span><?php endif; ?>
    </td>
    <td class="small text-muted">
        <?php if ($lastRoom): ?>
            <?= fmtDatetime($lastRoom['datum_bis']) ?>
            <br><span class="text-muted" style="font-size:10px">aus: <?= e($lastRoom['etage']?$lastRoom['etage'].' · ':'') ?><?= e($lastRoom['bezeichnung']??'–') ?></span>
        <?php else: ?>–<?php endif; ?>
    </td>
    <td>
        <a href="buchung.php?geraete_id=<?= $g['id'] ?>" class="btn btn-primary btn-sm">📍 Einbuchen</a>
    </td>
</tr>
<?php endforeach; endif; ?>
</tbody>
</table>
</div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
