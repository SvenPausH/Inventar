<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';
requireLogin();

$pdo    = getDB();
// POST-Aktion hat immer Vorrang vor GET-Parameter
$action = $_POST['action'] ?? $_GET['action'] ?? 'list';
$editId = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$errors = [];

// ── SAVE (Neu/Bearbeiten) ─────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST'
    && in_array($action, ['save_add', 'save_edit'])) {

    csrfCheck();

    $etage = trim($_POST['etage']        ?? '');
    $bez   = trim($_POST['bezeichnung']  ?? '');

    if ($bez === '') {
        $errors['bezeichnung'] = 'Pflichtfeld';
    }

    if (empty($errors)) {
        try {
            if ($action === 'save_add') {
                $pdo->prepare('INSERT INTO raeume (etage, bezeichnung) VALUES (?, ?)')
                    ->execute([$etage, $bez]);
                flash('success', 'Raum "' . $bez . '" wurde hinzugefügt.');
            } else {
                $pdo->prepare('UPDATE raeume SET etage = ?, bezeichnung = ? WHERE id = ?')
                    ->execute([$etage, $bez, $editId]);
                flash('success', 'Raum "' . $bez . '" wurde gespeichert.');
            }
            header('Location: raeume.php');
            exit;
        } catch (PDOException $e) {
            flash('error', 'Datenbankfehler: ' . $e->getMessage());
        }
    }
    // Bei Fehler: Formular wieder anzeigen
    $action = ($action === 'save_edit') ? 'edit' : 'add';
}

// ── LÖSCHEN ──────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'delete') {
    csrfCheck();
    try {
        $st = $pdo->prepare(
            'SELECT COUNT(*) FROM geraete_raum_historie
             WHERE raum_id = ? AND datum_bis IS NULL'
        );
        $st->execute([$editId]);
        if ($st->fetchColumn() > 0) {
            flash('error', 'Raum kann nicht gelöscht werden – es sind noch Geräte dort eingebucht.');
        } else {
            $pdo->prepare('DELETE FROM raeume WHERE id = ?')->execute([$editId]);
            flash('success', 'Raum wurde gelöscht.');
        }
    } catch (PDOException $e) {
        flash('error', 'Datenbankfehler: ' . $e->getMessage());
    }
    header('Location: raeume.php');
    exit;
}

// ── Bearbeitungs-Daten laden ──────────────────────────────────
$editData = [];
if (in_array($action, ['edit']) && $editId) {
    $st = $pdo->prepare('SELECT * FROM raeume WHERE id = ?');
    $st->execute([$editId]);
    $editData = $st->fetch();
    if (!$editData) {
        flash('error', 'Raum nicht gefunden.');
        header('Location: raeume.php');
        exit;
    }
}

// ── Liste mit Suche ────────────────────────────────────────────
$filter = [
    'q'     => trim($_GET['q']     ?? ''),
    'etage' => trim($_GET['etage'] ?? ''),
];
$where  = ['1=1'];
$params = [];
if ($filter['q'] !== '') {
    // Raum-Name, Etage oder ein aktuell dort eingebuchtes Gerät
    $where[] = '(r.bezeichnung LIKE ? OR r.etage LIKE ? OR EXISTS (
                    SELECT 1 FROM geraete_raum_historie h2
                    JOIN geraete g2 ON g2.id = h2.geraete_id
                    WHERE h2.raum_id = r.id AND h2.datum_bis IS NULL
                      AND (g2.bezeichnung LIKE ? OR g2.inventarnummer LIKE ? OR g2.seriennummer LIKE ?)))';
    $q = '%' . $filter['q'] . '%';
    array_push($params, $q, $q, $q, $q, $q);
}
if ($filter['etage'] !== '') { $where[] = 'r.etage = ?'; $params[] = $filter['etage']; }
$whereStr = implode(' AND ', $where);

$st = $pdo->prepare(
    "SELECT r.*,
            COUNT(DISTINCT grh.geraete_id) AS geraete_count
     FROM raeume r
     LEFT JOIN geraete_raum_historie grh
            ON grh.raum_id = r.id AND grh.datum_bis IS NULL
     WHERE $whereStr
     GROUP BY r.id
     ORDER BY r.etage, r.bezeichnung"
);
$st->execute($params);
$raeume = $st->fetchAll();

$etagen = $pdo->query("SELECT DISTINCT etage FROM raeume WHERE etage <> '' ORDER BY etage")
              ->fetchAll(PDO::FETCH_COLUMN);

$pageTitle = 'Räume';
require __DIR__ . '/includes/header.php';
?>

<?php if ($action === 'add' || $action === 'edit'): ?>
<!-- ── FORMULAR ── -->
<div class="breadcrumb">
    <a href="raeume.php">Räume</a> / <span><?= $action === 'add' ? 'Neuer Raum' : 'Bearbeiten' ?></span>
</div>
<div class="page-header">
    <h1><?= $action === 'add' ? '+ Neuer Raum' : 'Raum bearbeiten' ?></h1>
</div>

<?php
// Werte für Formular: bei Fehler POST-Daten, sonst DB-Daten
$fEtage = !empty($errors) ? ($_POST['etage'] ?? '') : ($editData['etage'] ?? '');
$fBez   = !empty($errors) ? ($_POST['bezeichnung'] ?? '') : ($editData['bezeichnung'] ?? '');
?>
<div class="card" style="max-width:500px">
<form method="post" action="raeume.php">
    <?= csrfField() ?>
    <input type="hidden" name="action" value="<?= $action === 'add' ? 'save_add' : 'save_edit' ?>">
    <?php if ($action === 'edit'): ?>
        <input type="hidden" name="id" value="<?= (int)$editId ?>">
    <?php endif; ?>

    <div class="card-header">
        <h2><?= $action === 'add' ? 'Raumdaten eingeben' : 'Raum: ' . e($editData['bezeichnung'] ?? '') ?></h2>
    </div>
    <div class="card-body">
        <div class="form-group">
            <label>Etage</label>
            <input type="text" name="etage" class="form-control"
                   value="<?= e($fEtage) ?>"
                   list="etagen-list"
                   placeholder="z.B. EG, OG1, OG2, Keller, UG">
            <datalist id="etagen-list">
                <?php foreach ($etagen as $et): ?>
                    <option value="<?= e($et) ?>">
                <?php endforeach; ?>
            </datalist>
        </div>
        <div class="form-group">
            <label>Bezeichnung <span class="req">*</span></label>
            <input type="text" name="bezeichnung"
                   class="form-control <?= isset($errors['bezeichnung']) ? 'field-error' : '' ?>"
                   value="<?= e($fBez) ?>"
                   required
                   autofocus
                   placeholder="z.B. Wohnzimmer, Küche, Badezimmer">
            <?php if (isset($errors['bezeichnung'])): ?>
                <div class="field-error-msg"><?= e($errors['bezeichnung']) ?></div>
            <?php endif; ?>
        </div>
    </div>
    <div class="modal-footer" style="background:var(--bg-surface)">
        <a href="raeume.php" class="btn btn-secondary">Abbrechen</a>
        <button type="submit" class="btn btn-accent">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"/><polyline points="17 21 17 13 7 13 7 21"/><polyline points="7 3 7 8 15 8"/></svg>
            Speichern
        </button>
    </div>
</form>
</div>

<?php else: ?>
<!-- ── LISTE ── -->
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

<!-- Filter -->
<form method="get" action="raeume.php" class="filter-bar">
    <div class="form-group filter-search">
        <label>Suche</label>
        <input type="text" id="globalSearch" name="q" class="form-control"
               value="<?= e($filter['q']) ?>"
               placeholder="Raum, Etage oder Gerät im Raum…">
    </div>
    <div class="form-group">
        <label>Etage</label>
        <select name="etage" id="filterEtage" class="form-control">
            <option value="">Alle Etagen</option>
            <?php foreach ($etagen as $et): ?>
            <option value="<?= e($et) ?>" <?= $filter['etage'] === $et ? 'selected' : '' ?>><?= e($et) ?></option>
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
        <a href="raeume.php" class="btn btn-secondary">Reset</a>
    </div>
    <?php endif; ?>
</form>

<div class="card">
<div class="card-header">
    <h2><?= array_filter($filter) ? 'Gefundene Räume' : 'Alle Räume' ?> <span class="badge badge-blue"><?= count($raeume) ?></span></h2>
</div>
<div class="table-wrap">
<table class="table" id="raeumeTable" data-table-key="raeume" data-sortable>
<thead>
    <tr>
        <th data-col="id" data-type="num">#</th>
        <th data-col="etage">Etage</th>
        <th data-col="bez">Bezeichnung</th>
        <th data-col="count" data-type="num">Geräte aktuell</th>
        <th data-nosort></th>
    </tr>
</thead>
<tbody>
<?php if (empty($raeume)): ?>
<tr><td colspan="5">
    <div class="empty-state">
        <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg>
        <?php if (array_filter($filter)): ?>
        <p>Keine Räume gefunden.</p>
        <?php else: ?>
        <p>Noch keine Räume angelegt. <a href="raeume.php?action=add">Jetzt ersten Raum anlegen →</a></p>
        <?php endif; ?>
    </div>
</td></tr>
<?php else: foreach ($raeume as $r): ?>
<tr>
    <td class="mono text-muted small"><?= (int)$r['id'] ?></td>
    <td data-sort="<?= e($r['etage']) ?>">
        <?php if ($r['etage']): ?>
            <span class="badge badge-blue"><?= e($r['etage']) ?></span>
        <?php else: ?>
            <span class="text-muted small">–</span>
        <?php endif; ?>
    </td>
    <td>
        <a href="raum_detail.php?id=<?= (int)$r['id'] ?>">
            <strong><?= e($r['bezeichnung']) ?></strong>
        </a>
    </td>
    <td data-sort="<?= (int)$r['geraete_count'] ?>">
        <?php if ($r['geraete_count'] > 0): ?>
            <span class="badge badge-green"><?= (int)$r['geraete_count'] ?> Gerät<?= $r['geraete_count'] != 1 ? 'e' : '' ?></span>
        <?php else: ?>
            <span class="text-muted small">leer</span>
        <?php endif; ?>
    </td>
    <td>
        <div class="d-flex gap-1">
            <a href="buchung.php?raum_id=<?= (int)$r['id'] ?>" class="btn btn-secondary btn-sm" title="Buchung">📍</a>
            <a href="raeume.php?action=edit&id=<?= (int)$r['id'] ?>" class="btn btn-secondary btn-sm btn-icon" title="Bearbeiten">
                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 3a2.83 2.83 0 1 1 4 4L7.5 20.5 2 22l1.5-5.5L17 3z"/></svg>
            </a>
            <form method="post" action="raeume.php" style="display:inline">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id"     value="<?= (int)$r['id'] ?>">
                <button type="submit"
                        class="btn btn-danger btn-sm btn-icon"
                        data-confirm="Raum &quot;<?= e($r['bezeichnung']) ?>&quot; wirklich löschen?"
                        title="Löschen">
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
