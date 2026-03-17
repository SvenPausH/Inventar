<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';

$pdo    = getDB();
$action = $_GET['action'] ?? $_POST['action'] ?? 'list';
$editId = (int)($_GET['id'] ?? 0);
$errors = [];

// ── SAVE ────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD']==='POST' && in_array($action,['save_add','save_edit'])) {
    csrfCheck();
    $etage = trim($_POST['etage']??'');
    $bez   = trim($_POST['bezeichnung']??'');
    if (empty($bez)) $errors['bezeichnung']='Pflichtfeld';
    if (empty($errors)) {
        if ($action==='save_add') {
            $pdo->prepare('INSERT INTO raeume (etage,bezeichnung) VALUES (?,?)')->execute([$etage,$bez]);
            flash('success','Raum hinzugefügt.');
        } else {
            $pdo->prepare('UPDATE raeume SET etage=?,bezeichnung=? WHERE id=?')->execute([$etage,$bez,$editId]);
            flash('success','Raum gespeichert.');
        }
        header('Location: raeume.php'); exit;
    }
    $action = $action==='save_edit' ? 'edit' : 'add';
}

// ── DELETE ───────────────────────────────────────────────────
if ($action==='delete' && $editId) {
    csrfCheck();
    // Check ob Geräte noch drin
    $cnt = $pdo->prepare('SELECT COUNT(*) FROM geraete_raum_historie WHERE raum_id=? AND datum_bis IS NULL')->execute([$editId]) ? $pdo->prepare('SELECT COUNT(*) FROM geraete_raum_historie WHERE raum_id=? AND datum_bis IS NULL') : null;
    $st  = $pdo->prepare('SELECT COUNT(*) FROM geraete_raum_historie WHERE raum_id=? AND datum_bis IS NULL');
    $st->execute([$editId]);
    if ($st->fetchColumn() > 0) {
        flash('error','Raum kann nicht gelöscht werden – es sind noch Geräte dort eingebucht.');
    } else {
        $pdo->prepare('DELETE FROM raeume WHERE id=?')->execute([$editId]);
        flash('success','Raum gelöscht.');
    }
    header('Location: raeume.php'); exit;
}

// ── LOAD EDIT ────────────────────────────────────────────────
$editData = [];
if (in_array($action,['edit','save_edit']) && $editId) {
    $st = $pdo->prepare('SELECT * FROM raeume WHERE id=?'); $st->execute([$editId]);
    $editData = $st->fetch() ?: [];
    if (!$editData) { flash('error','Raum nicht gefunden.'); header('Location: raeume.php'); exit; }
}

// ── LIST ─────────────────────────────────────────────────────
$raeume = $pdo->query(
    'SELECT r.*, COUNT(DISTINCT grh.geraete_id) AS geraete_count
     FROM raeume r
     LEFT JOIN geraete_raum_historie grh ON grh.raum_id=r.id AND grh.datum_bis IS NULL
     GROUP BY r.id ORDER BY r.etage, r.bezeichnung'
)->fetchAll();

// Etagen-Liste
$etagen = array_unique(array_filter(array_column($raeume, 'etage')));
sort($etagen);

$pageTitle = 'Räume';
require __DIR__ . '/includes/header.php';
?>

<?php if ($action==='add' || $action==='edit'): ?>
<div class="breadcrumb"><a href="raeume.php">Räume</a> / <span><?= $action==='add'?'Neu':'Bearbeiten' ?></span></div>
<div class="page-header"><h1><?= $action==='add'?'+ Neuer Raum':'Raum bearbeiten' ?></h1></div>
<div class="card" style="max-width:500px">
<form method="post">
<?= csrfField() ?>
<input type="hidden" name="action" value="<?= $action==='add'?'save_add':'save_edit' ?>">
<?php if ($action==='edit'): ?><input type="hidden" name="id" value="<?= $editId ?>"><?php endif; ?>
<div class="card-header"><h2>Raumdaten</h2></div>
<div class="card-body">
    <div class="form-group">
        <label>Etage</label>
        <input type="text" name="etage" class="form-control" value="<?= e($editData['etage']??'') ?>" list="etagen-list" placeholder="z.B. EG, OG1, Keller, UG">
        <datalist id="etagen-list"><?php foreach ($etagen as $et): ?><option value="<?= e($et) ?>"><?php endforeach; ?></datalist>
    </div>
    <div class="form-group">
        <label>Bezeichnung <span class="req">*</span></label>
        <input type="text" name="bezeichnung" class="form-control <?= isset($errors['bezeichnung'])?'field-error':'' ?>" value="<?= e($editData['bezeichnung']??'') ?>" required placeholder="z.B. Wohnzimmer, Küche, Bad">
        <?php if (isset($errors['bezeichnung'])): ?><div class="field-error-msg"><?= e($errors['bezeichnung']) ?></div><?php endif; ?>
    </div>
</div>
<div class="modal-footer" style="background:var(--bg-surface)">
    <a href="raeume.php" class="btn btn-secondary">Abbrechen</a>
    <button type="submit" class="btn btn-accent">Speichern</button>
</div>
</form>
</div>

<?php else: ?>
<div class="page-header">
    <h1>
        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg>
        Räume
    </h1>
    <div class="actions">
        <a href="raeume.php?action=add" class="btn btn-accent">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
            Neuer Raum
        </a>
    </div>
</div>

<div class="card">
<div class="card-header"><h2>Alle Räume <span class="badge badge-blue"><?= count($raeume) ?></span></h2></div>
<div class="table-wrap">
<table class="table" id="mainTable">
<thead><tr><th>#</th><th>Etage</th><th>Bezeichnung</th><th>Geräte aktuell</th><th></th></tr></thead>
<tbody>
<?php if (empty($raeume)): ?>
<tr><td colspan="5"><div class="empty-state"><p>Noch keine Räume angelegt</p></div></td></tr>
<?php else: foreach ($raeume as $r): ?>
<tr>
    <td class="mono text-muted small"><?= $r['id'] ?></td>
    <td><span class="badge badge-blue"><?= e($r['etage']?:'–') ?></span></td>
    <td><a href="raum_detail.php?id=<?= $r['id'] ?>"><strong><?= e($r['bezeichnung']) ?></strong></a></td>
    <td>
        <?php if ($r['geraete_count'] > 0): ?>
            <span class="badge badge-green"><?= $r['geraete_count'] ?> Gerät<?= $r['geraete_count']!==1?'e':'' ?></span>
        <?php else: ?>
            <span class="text-muted small">leer</span>
        <?php endif; ?>
    </td>
    <td>
        <div class="d-flex gap-1">
            <a href="buchung.php?raum_id=<?= $r['id'] ?>" class="btn btn-secondary btn-sm" title="Buchung für diesen Raum">📍</a>
            <a href="raeume.php?action=edit&id=<?= $r['id'] ?>" class="btn btn-secondary btn-sm btn-icon">
                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 3a2.83 2.83 0 1 1 4 4L7.5 20.5 2 22l1.5-5.5L17 3z"/></svg>
            </a>
            <form method="post" style="display:inline">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" value="<?= $r['id'] ?>">
                <button type="submit" class="btn btn-danger btn-sm btn-icon" data-confirm="Raum '<?= e(addslashes($r['bezeichnung'])) ?>' löschen?">
                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/><path d="M10 11v6M14 11v6"/><path d="M9 6V4h6v2"/></svg>
                </button>
            </form>
        </div>
    </td>
</tr>
<?php endforeach; endif; ?>
</tbody>
</table>
</div>
</div>
<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>
