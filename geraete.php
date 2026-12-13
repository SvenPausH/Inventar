<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';
requireLogin();

$pdo    = getDB();
$action = $_POST['action'] ?? $_GET['action'] ?? 'list';
$editId = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$errors = [];

// ── SAVE (Neu / Bearbeiten) ───────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST'
    && in_array($action, ['save_add', 'save_edit'])) {

    csrfCheck();
    $d = $_POST;

    // Validierung
    if (empty(trim($d['inventarnummer'] ?? ''))) $errors['inventarnummer'] = 'Pflichtfeld';
    if (empty(trim($d['bezeichnung']    ?? ''))) $errors['bezeichnung']    = 'Pflichtfeld';

    // Eindeutigkeit Inventarnummer prüfen
    if (empty($errors['inventarnummer'])) {
        $chk = $pdo->prepare('SELECT id FROM geraete WHERE inventarnummer = ? AND id != ?');
        $chk->execute([
            trim($d['inventarnummer']),
            $action === 'save_edit' ? (int)($d['edit_id'] ?? 0) : 0
        ]);
        if ($chk->fetch()) {
            $errors['inventarnummer'] = 'Diese Inventarnummer ist bereits vergeben';
        }
    }

    if (empty($errors)) {
        $fields = [
            'inventarnummer'      => trim($d['inventarnummer']),
            'paperless_asn'       => trim($d['paperless_asn']        ?? '') ?: null,
            'belegnummer'         => trim($d['belegnummer']           ?? '') ?: null,
            'bezeichnung'         => trim($d['bezeichnung']),
            'geraetetyp'          => trim($d['geraetetyp']            ?? '') ?: null,
            'kaufdatum'           => parseDate($d['kaufdatum']        ?? '') ?: null,
            'garantiezeit_monate' => (int)($d['garantiezeit_monate'] ?? 0),
            'verkaeufer'          => trim($d['verkaeufer']            ?? '') ?: null,
            'mac_adresse'         => trim($d['mac_adresse']           ?? '') ?: null,
            'ip_adresse'          => trim($d['ip_adresse']            ?? '') ?: '0.0.0.0',
            'seriennummer'        => trim($d['seriennummer']          ?? '') ?: null,
            'ausgemustert_am'     => parseDate($d['ausgemustert_am']  ?? '') ?: null,
            'defekt'              => isset($d['defekt']) ? 1 : 0,
            'bemerkung'           => trim($d['bemerkung']             ?? '') ?: null,
        ];
        try {
            if ($action === 'save_add') {
                $cols = implode(', ', array_keys($fields));
                $phs  = implode(', ', array_fill(0, count($fields), '?'));
                $pdo->prepare("INSERT INTO geraete ($cols) VALUES ($phs)")
                    ->execute(array_values($fields));
                $newId = (int)$pdo->lastInsertId();
                flash('success', 'Gerät "' . $fields['bezeichnung'] . '" wurde hinzugefügt.');
                header('Location: geraete_detail.php?id=' . $newId);
                exit;
            } else {
                $id  = (int)($d['edit_id'] ?? 0);
                $set = implode(' = ?, ', array_keys($fields)) . ' = ?';
                $pdo->prepare("UPDATE geraete SET $set WHERE id = ?")
                    ->execute([...array_values($fields), $id]);
                flash('success', 'Gerät "' . $fields['bezeichnung'] . '" wurde gespeichert.');
                header('Location: geraete_detail.php?id=' . $id);
                exit;
            }
        } catch (PDOException $e) {
            flash('error', 'Datenbankfehler: ' . $e->getMessage());
        }
    }
    $action = ($action === 'save_edit') ? 'edit' : 'add';
}

// ── LÖSCHEN ──────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'delete') {
    csrfCheck();
    try {
        $st = $pdo->prepare('SELECT bezeichnung FROM geraete WHERE id = ?');
        $st->execute([$editId]);
        $name = $st->fetchColumn();
        $pdo->prepare('DELETE FROM geraete WHERE id = ?')->execute([$editId]);
        flash('success', 'Gerät "' . $name . '" wurde gelöscht.');
    } catch (PDOException $e) {
        flash('error', 'Datenbankfehler: ' . $e->getMessage());
    }
    header('Location: geraete.php');
    exit;
}

// ── Bearbeitungs-Daten laden ──────────────────────────────────
$editData = [];
if ($action === 'edit' && $editId) {
    $st = $pdo->prepare('SELECT * FROM geraete WHERE id = ?');
    $st->execute([$editId]);
    $editData = $st->fetch();
    if (!$editData) {
        flash('error', 'Gerät nicht gefunden.');
        header('Location: geraete.php');
        exit;
    }
}

// ── Liste mit Filter ──────────────────────────────────────────
$filter = [
    'q'    => trim($_GET['q']    ?? ''),
    'typ'  => trim($_GET['typ']  ?? ''),
    'stat' => trim($_GET['stat'] ?? ''),
];
$where  = ['1=1'];
$params = [];
if ($filter['q']) {
    $where[] = '(bezeichnung LIKE ? OR inventarnummer LIKE ? OR seriennummer LIKE ? OR geraetetyp LIKE ? OR verkaeufer LIKE ?)';
    $q = '%' . $filter['q'] . '%';
    array_push($params, $q, $q, $q, $q, $q);
}
if ($filter['typ'])  { $where[] = 'geraetetyp = ?'; $params[] = $filter['typ']; }
switch ($filter['stat']) {
    case 'aktiv':        $where[] = 'defekt = 0 AND ausgemustert_am IS NULL'; break;
    case 'defekt':       $where[] = 'defekt = 1'; break;
    case 'ausgemustert': $where[] = 'ausgemustert_am IS NOT NULL'; break;
}
$whereStr = implode(' AND ', $where);
$stList   = $pdo->prepare("SELECT * FROM geraete WHERE $whereStr ORDER BY bezeichnung");
$stList->execute($params);
$geraete  = $stList->fetchAll();
$typen    = getGeraetetypen();

$pageTitle = 'Geräte';
require __DIR__ . '/includes/header.php';
?>

<?php if ($action === 'add' || $action === 'edit'): ?>
<!-- ── FORMULAR ── -->
<div class="breadcrumb">
    <a href="geraete.php">Geräte</a> / <span><?= $action === 'add' ? 'Neues Gerät' : 'Bearbeiten' ?></span>
</div>
<div class="page-header">
    <h1><?= $action === 'add' ? '+ Neues Gerät' : 'Gerät bearbeiten' ?></h1>
</div>

<?php
// Formular-Werte: bei Validation-Fehler POST-Daten, sonst DB-Daten
function fv(string $key, array $editData, array $errors): string {
    if (!empty($errors) && isset($_POST[$key])) return htmlspecialchars($_POST[$key], ENT_QUOTES, 'UTF-8');
    return htmlspecialchars((string)($editData[$key] ?? ''), ENT_QUOTES, 'UTF-8');
}
?>
<div class="card">
<form method="post" action="geraete.php">
    <?= csrfField() ?>
    <input type="hidden" name="action"  value="<?= $action === 'add' ? 'save_add' : 'save_edit' ?>">
    <?php if ($action === 'edit'): ?>
        <input type="hidden" name="edit_id" value="<?= (int)$editId ?>">
    <?php endif; ?>

    <div class="card-header">
        <h2><?= $action === 'add' ? 'Gerätedaten eingeben' : 'Gerät: ' . e($editData['bezeichnung'] ?? '') ?></h2>
    </div>
    <div class="card-body">
    <div class="form-grid">

        <div class="form-group">
            <label>Inventarnummer <span class="req">*</span></label>
            <input type="text" name="inventarnummer"
                   class="form-control mono-input <?= isset($errors['inventarnummer']) ? 'field-error' : '' ?>"
                   value="<?= fv('inventarnummer', $editData, $errors) ?>"
                   required placeholder="z.B. INV-0001">
            <?php if (isset($errors['inventarnummer'])): ?>
                <div class="field-error-msg"><?= e($errors['inventarnummer']) ?></div>
            <?php endif; ?>
        </div>

        <div class="form-group">
            <label>Bezeichnung <span class="req">*</span></label>
            <input type="text" name="bezeichnung"
                   class="form-control <?= isset($errors['bezeichnung']) ? 'field-error' : '' ?>"
                   value="<?= fv('bezeichnung', $editData, $errors) ?>"
                   required autofocus placeholder="z.B. Samsung TV 55 Zoll">
            <?php if (isset($errors['bezeichnung'])): ?>
                <div class="field-error-msg"><?= e($errors['bezeichnung']) ?></div>
            <?php endif; ?>
        </div>

        <div class="form-group">
            <label>Paperless ASN</label>
            <input type="text" name="paperless_asn" class="form-control mono-input"
                   value="<?= fv('paperless_asn', $editData, $errors) ?>"
                   placeholder="z.B. ASN0001">
        </div>

        <div class="form-group">
            <label>Belegnummer</label>
            <input type="text" name="belegnummer" class="form-control mono-input"
                   value="<?= fv('belegnummer', $editData, $errors) ?>"
                   placeholder="Kaufbeleg-Nr.">
        </div>

        <div class="form-group">
            <label>Gerätetyp</label>
            <input type="text" name="geraetetyp" class="form-control"
                   value="<?= fv('geraetetyp', $editData, $errors) ?>"
                   list="typen-list"
                   placeholder="z.B. Fernseher, Kühlschrank, Waschmaschine">
            <datalist id="typen-list">
                <?php foreach ($typen as $t): ?>
                    <option value="<?= e($t) ?>">
                <?php endforeach; ?>
            </datalist>
        </div>

        <div class="form-group">
            <label>Seriennummer</label>
            <input type="text" name="seriennummer" class="form-control mono-input"
                   value="<?= fv('seriennummer', $editData, $errors) ?>"
                   placeholder="Seriennummer des Geräts">
        </div>

        <div class="form-group">
            <label>Kaufdatum</label>
            <input type="text" name="kaufdatum" class="form-control"
                   value="<?= fv('kaufdatum', $editData, $errors)
                        ? fmtDate(fv('kaufdatum', $editData, $errors)) : '' ?>"
                   placeholder="z.B. 1.1.24 oder 01.01.2024">
            <div class="form-hint">Format: TT.MM.JJJJ</div>
        </div>

        <div class="form-group">
            <label>Garantiezeit (Monate)</label>
            <input type="number" name="garantiezeit_monate" class="form-control"
                   value="<?= (int)fv('garantiezeit_monate', $editData, $errors) ?>"
                   min="0" max="600">
        </div>

        <div class="form-group">
            <label>Verkäufer / Händler</label>
            <input type="text" name="verkaeufer" class="form-control"
                   value="<?= fv('verkaeufer', $editData, $errors) ?>"
                   placeholder="z.B. Media Markt, Amazon, Saturn">
        </div>

        <div class="form-group">
            <label>MAC-Adresse</label>
            <input type="text" name="mac_adresse" class="form-control mono-input"
                   value="<?= fv('mac_adresse', $editData, $errors) ?>"
                   placeholder="AA:BB:CC:DD:EE:FF">
        </div>

        <div class="form-group">
            <label>IP-Adresse</label>
            <input type="text" name="ip_adresse" class="form-control mono-input"
                   value="<?= fv('ip_adresse', $editData, $errors) ?: '0.0.0.0' ?>"
                   placeholder="0.0.0.0 = Dynamisch / DHCP">
            <div class="form-hint">0.0.0.0 = Dynamisch / DHCP</div>
        </div>

        <div class="form-group">
            <label>Ausgemustert am</label>
            <input type="text" name="ausgemustert_am" class="form-control"
                   value="<?= fv('ausgemustert_am', $editData, $errors)
                        ? fmtDate(fv('ausgemustert_am', $editData, $errors)) : '' ?>"
                   placeholder="z.B. 1.1.24 (leer = aktiv)">
        </div>

        <div class="form-group form-full">
            <label>Bemerkung</label>
            <textarea name="bemerkung" class="form-control" rows="3"
                      placeholder="Allgemeine Notizen zum Gerät"><?= fv('bemerkung', $editData, $errors) ?></textarea>
        </div>

        <div class="form-group form-full">
            <label class="form-check">
                <input type="checkbox" name="defekt"
                       <?= (isset($errors['defekt']) ? !empty($_POST['defekt']) : !empty($editData['defekt'])) ? 'checked' : '' ?>>
                <span class="form-check-label text-red">⚠ Gerät als DEFEKT kennzeichnen</span>
            </label>
        </div>

    </div><!-- /form-grid -->
    </div><!-- /card-body -->
    <div class="modal-footer" style="background:var(--bg-surface)">
        <a href="geraete.php" class="btn btn-secondary">Abbrechen</a>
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
        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="3" width="20" height="14" rx="2"/><path d="M8 21h8M12 17v4"/></svg>
        Geräte
    </h1>
    <div class="actions">
        <a href="geraete.php?action=add" class="btn btn-accent">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
            Neues Gerät
        </a>
    </div>
</div>

<!-- Filter -->
<form method="get" action="geraete.php" class="filter-bar">
    <div class="form-group filter-search">
        <label>Suche</label>
        <input type="text" id="globalSearch" name="q" class="form-control"
               value="<?= e($filter['q']) ?>"
               placeholder="Bezeichnung, Inv.-Nr., Seriennummer…">
    </div>
    <div class="form-group">
        <label>Typ</label>
        <select name="typ" id="filterTyp" class="form-control">
            <option value="">Alle Typen</option>
            <?php foreach ($typen as $t): ?>
            <option value="<?= e($t) ?>" <?= $filter['typ'] === $t ? 'selected' : '' ?>><?= e($t) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="form-group">
        <label>Status</label>
        <select name="stat" id="filterStatus" class="form-control">
            <option value="">Alle</option>
            <option value="aktiv"        <?= $filter['stat'] === 'aktiv'        ? 'selected' : '' ?>>Aktiv</option>
            <option value="defekt"       <?= $filter['stat'] === 'defekt'       ? 'selected' : '' ?>>Defekt</option>
            <option value="ausgemustert" <?= $filter['stat'] === 'ausgemustert' ? 'selected' : '' ?>>Ausgemustert</option>
        </select>
    </div>
    <div class="form-group" style="min-width:auto">
        <label>&nbsp;</label>
        <button type="submit" class="btn btn-primary">Filtern</button>
    </div>
    <?php if (array_filter($filter)): ?>
    <div class="form-group" style="min-width:auto">
        <label>&nbsp;</label>
        <a href="geraete.php" class="btn btn-secondary">Reset</a>
    </div>
    <?php endif; ?>
</form>

<div class="card">
<div class="card-header">
    <h2>Alle Geräte <span class="badge badge-blue"><?= count($geraete) ?></span></h2>
</div>
<div class="table-wrap">
<table class="table" id="mainTable">
<thead>
<tr>
    <th>Inv.-Nr.</th>
    <th>Bezeichnung</th>
    <th>Typ</th>
    <th>Seriennr.</th>
    <th>Kaufdatum</th>
    <th>Garantie</th>
    <th>Standort</th>
    <th>Status</th>
    <th></th>
</tr>
</thead>
<tbody>
<?php if (empty($geraete)): ?>
<tr><td colspan="9">
    <div class="empty-state">
        <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1"><rect x="2" y="3" width="20" height="14" rx="2"/><path d="M8 21h8M12 17v4"/></svg>
        <p>Keine Geräte gefunden. <a href="geraete.php?action=add">Erstes Gerät anlegen →</a></p>
    </div>
</td></tr>
<?php else: foreach ($geraete as $g):
    $room  = getCurrentRoom((int)$g['id']);
    $garSt = garantieStatus($g);
?>
<tr class="<?= $g['defekt'] ? 'row-defect' : '' ?> <?= $g['ausgemustert_am'] ? 'row-retired' : '' ?>">
    <td><a href="geraete_detail.php?id=<?= (int)$g['id'] ?>" class="mono"><?= e($g['inventarnummer']) ?></a></td>
    <td><a href="geraete_detail.php?id=<?= (int)$g['id'] ?>"><?= e($g['bezeichnung']) ?></a></td>
    <td><span class="text-muted small"><?= e($g['geraetetyp'] ?? '–') ?></span></td>
    <td class="mono small"><?= e($g['seriennummer'] ?? '–') ?></td>
    <td class="small"><?= fmtDate($g['kaufdatum'] ?? '') ?></td>
    <td>
        <?php if ($garSt === 'abgelaufen'): ?>
            <span class="badge badge-gray">abgelaufen</span>
        <?php elseif ($garSt !== 'unbekannt'): ?>
            <span class="badge badge-green"><?= e($garSt) ?></span>
        <?php else: ?>
            <span class="text-muted small">–</span>
        <?php endif; ?>
    </td>
    <td>
        <?php if ($room): ?>
            <span class="badge badge-blue"><?= e($room['etage']) ?> · <?= e($room['raum_name']) ?></span>
        <?php else: ?>
            <span class="badge badge-gray">📦 Lager</span>
        <?php endif; ?>
    </td>
    <td>
        <?php if ($g['defekt']): ?>
            <span class="badge badge-red">⚠ Defekt</span>
        <?php elseif ($g['ausgemustert_am']): ?>
            <span class="badge badge-gray">Ausgemustert</span>
        <?php else: ?>
            <span class="badge badge-green">Aktiv</span>
        <?php endif; ?>
    </td>
    <td>
        <div class="d-flex gap-1">
            <a href="geraete.php?action=edit&id=<?= (int)$g['id'] ?>"
               class="btn btn-secondary btn-sm btn-icon" title="Bearbeiten">
                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 3a2.83 2.83 0 1 1 4 4L7.5 20.5 2 22l1.5-5.5L17 3z"/></svg>
            </a>
            <form method="post" action="geraete.php" style="display:inline">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id"     value="<?= (int)$g['id'] ?>">
                <button type="submit"
                        class="btn btn-danger btn-sm btn-icon"
                        data-confirm="Gerät &quot;<?= e($g['bezeichnung']) ?>&quot; wirklich löschen?"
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
