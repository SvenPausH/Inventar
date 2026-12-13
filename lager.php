<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';
requireLogin();

$pdo = getDB();

$filter = [
    'q'      => trim($_GET['q']      ?? ''),
    'typ'    => trim($_GET['typ']    ?? ''),
    'ansicht'=> trim($_GET['ansicht'] ?? ''),
];
$ansichten = [
    ''            => 'Verfügbar (im Lager, nicht defekt)',
    'defekt'      => 'Defekt im Lager',
    'alle'        => 'Alles im Lager (inkl. defekt)',
    'defekt_alle' => 'Alle defekten Geräte (auch in Räumen)',
];
if (!isset($ansichten[$filter['ansicht']])) $filter['ansicht'] = '';

$where  = ['g.ausgemustert_am IS NULL'];
$params = [];
// Im Lager = kein aktiver Raum-Eintrag
$imLager = 'NOT EXISTS (SELECT 1 FROM geraete_raum_historie grh WHERE grh.geraete_id=g.id AND grh.datum_bis IS NULL)';
switch ($filter['ansicht']) {
    case 'defekt':      $where[] = 'g.defekt=1'; $where[] = $imLager; break;
    case 'alle':        $where[] = $imLager; break;
    case 'defekt_alle': $where[] = 'g.defekt=1'; break;
    default:            $where[] = 'g.defekt=0'; $where[] = $imLager;
}

if ($filter['q'])   { $where[] = geraeteSucheWhere($filter['q'], $params); }
if ($filter['typ']) { $where[] = 'g.geraetetyp=?'; $params[] = $filter['typ']; }

$whereStr = implode(' AND ', $where);
$st = $pdo->prepare(geraeteListSql() . " WHERE $whereStr ORDER BY g.bezeichnung");
$st->execute($params);
$geraete = $st->fetchAll();
$typen   = getGeraetetypen();

// Statistik
$totalLager    = $pdo->query("SELECT COUNT(*) FROM geraete g WHERE g.defekt=0 AND g.ausgemustert_am IS NULL AND $imLager")->fetchColumn();
$defektImLager = $pdo->query("SELECT COUNT(*) FROM geraete g WHERE g.defekt=1 AND g.ausgemustert_am IS NULL AND $imLager")->fetchColumn();

$stLast = $pdo->prepare('SELECT grh.datum_von, grh.datum_bis, r.etage, r.bezeichnung FROM geraete_raum_historie grh LEFT JOIN raeume r ON r.id=grh.raum_id WHERE grh.geraete_id=? ORDER BY grh.datum_von DESC LIMIT 1');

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
        <div class="stat-sub"><a href="lager.php">verfügbare Geräte</a></div>
    </div>
    <div class="stat-card red">
        <div class="stat-label">Defekt im Lager</div>
        <div class="stat-value"><?= $defektImLager ?></div>
        <div class="stat-sub"><a href="lager.php?ansicht=defekt">nicht buchbar</a></div>
    </div>
</div>

<form method="get" class="filter-bar">
    <div class="form-group filter-search">
        <label>Suche</label>
        <input type="text" id="globalSearch" name="q" class="form-control" value="<?= e($filter['q']) ?>" placeholder="Bezeichnung, Inv.-Nr., Seriennr., Verkäufer, ASN, Beleg-Nr.…">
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
    <div class="form-group">
        <label>Anzeige</label>
        <select name="ansicht" class="form-control" onchange="this.form.submit()">
            <?php foreach ($ansichten as $k => $lbl): ?>
            <option value="<?= e($k) ?>" <?= $filter['ansicht']===$k?'selected':'' ?>><?= e($lbl) ?></option>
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
    <h2><?= e($ansichten[$filter['ansicht']]) ?> <span class="badge badge-amber"><?= count($geraete) ?></span></h2>
</div>
<div class="table-wrap">
<table class="table" id="lagerTable" data-table-key="lager" data-sortable data-columns>
<thead>
<tr>
<?= geraeteSpaltenKopf(['inv', 'bez', 'typ', 'sn', 'kauf', 'garantie', 'status']) ?>
    <th data-col="zuletzt" data-type="date">Zuletzt gebucht</th>
    <th data-nosort data-columns-menu class="th-menu"></th>
</tr>
</thead>
<tbody>
<?php $spalten = array_keys(geraeteSpalten()); ?>
<?php if (empty($geraete)): ?>
<tr><td colspan="<?= count($spalten) + 2 ?>">
    <div class="empty-state">
        <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><path d="M3 9h18"/></svg>
        <p>Keine Geräte gefunden</p>
    </div>
</td></tr>
<?php else: foreach ($geraete as $g):
    // Letzten Raum-Eintrag finden
    $stLast->execute([$g['id']]);
    $lastRoom = $stLast->fetch();
    $lastSort = $lastRoom ? ($lastRoom['datum_bis'] ?? $lastRoom['datum_von']) : '';
?>
<tr class="<?= $g['defekt'] ? 'row-defect' : '' ?>">
    <?php foreach ($spalten as $col) echo geraetZelle($col, $g); ?>
    <td class="small text-muted" data-sort="<?= e($lastSort) ?>">
        <?php if ($lastRoom && $lastRoom['datum_bis']): ?>
            <?= fmtDatetime($lastRoom['datum_bis']) ?>
            <br><span class="text-muted" style="font-size:10px">aus: <?= e($lastRoom['etage']?$lastRoom['etage'].' · ':'') ?><?= e($lastRoom['bezeichnung']??'–') ?></span>
        <?php elseif ($lastRoom): ?>
            seit <?= fmtDatetime($lastRoom['datum_von']) ?>
            <br><span class="text-muted" style="font-size:10px">in: <?= e($lastRoom['etage']?$lastRoom['etage'].' · ':'') ?><?= e($lastRoom['bezeichnung']??'–') ?></span>
        <?php else: ?>–<?php endif; ?>
    </td>
    <td>
        <?php if ($g['defekt']): ?>
            <a href="geraete.php?action=edit&id=<?= (int)$g['id'] ?>" class="btn btn-secondary btn-sm">Bearbeiten</a>
        <?php elseif (empty($g['raum_id'])): ?>
            <a href="buchung.php?geraete_id=<?= (int)$g['id'] ?>" class="btn btn-primary btn-sm">📍 Einbuchen</a>
        <?php endif; ?>
    </td>
</tr>
<?php endforeach; endif; ?>
</tbody>
</table>
</div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
