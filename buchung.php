<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';
requireLogin();

$pdo = getDB();

// ── AJAX: Gerätliste ─────────────────────────────────────────
if (isset($_GET['ajax']) && $_GET['ajax']==='devices') {
    header('Content-Type: application/json');
    $source = $_GET['source'] ?? 'lager';  // lager | raum
    $etage  = trim($_GET['etage'] ?? '');
    $raumId = (int)($_GET['raum'] ?? 0);
    $alte   = !empty($_GET['alte']);

    $where = ['g.defekt=0'];
    $params = [];

    if (!$alte) $where[] = 'g.ausgemustert_am IS NULL';

    if ($source === 'lager') {
        // Geräte die aktuell im Lager sind
        $where[] = 'NOT EXISTS (SELECT 1 FROM geraete_raum_historie grh WHERE grh.geraete_id=g.id AND grh.datum_bis IS NULL)';
    } elseif ($source === 'raum') {
        if ($raumId) {
            $where[] = 'EXISTS (SELECT 1 FROM geraete_raum_historie grh WHERE grh.geraete_id=g.id AND grh.raum_id=? AND grh.datum_bis IS NULL)';
            $params[] = $raumId;
        } elseif ($etage) {
            $where[] = 'EXISTS (SELECT 1 FROM geraete_raum_historie grh JOIN raeume rr ON rr.id=grh.raum_id WHERE grh.geraete_id=g.id AND grh.datum_bis IS NULL AND rr.etage=?)';
            $params[] = $etage;
        }
    }

    $whereStr = implode(' AND ', $where);
    $st = $pdo->prepare(
        "SELECT g.id, g.inventarnummer, g.bezeichnung, g.geraetetyp, g.seriennummer,
                (SELECT CONCAT(rr.etage, ' · ', rr.bezeichnung) FROM geraete_raum_historie grh2 JOIN raeume rr ON rr.id=grh2.raum_id WHERE grh2.geraete_id=g.id AND grh2.datum_bis IS NULL LIMIT 1) AS current_room
         FROM geraete g WHERE $whereStr ORDER BY g.bezeichnung"
    );
    $st->execute($params);
    echo json_encode($st->fetchAll()); exit;
}

// ── POST: Buchung speichern ───────────────────────────────────
if ($_SERVER['REQUEST_METHOD']==='POST') {
    csrfCheck();
    $buchType   = $_POST['buch_type']   ?? '';  // einbuchen | ausbuchen
    $geraeteId  = (int)($_POST['geraete_id']  ?? 0);
    $zielRaumId = (int)($_POST['ziel_raum_id'] ?? 0);
    $adminDate  = isAdmin() ? (parseDatetime($_POST['admin_datum'] ?? '') ?: date('Y-m-d H:i:s')) : date('Y-m-d H:i:s');

    if (!$geraeteId) { flash('error','Kein Gerät ausgewählt.'); header('Location: buchung.php'); exit; }

    try {
        // Aktuellen Eintrag schließen (datum_bis setzen)
        $pdo->prepare('UPDATE geraete_raum_historie SET datum_bis=? WHERE geraete_id=? AND datum_bis IS NULL')
            ->execute([$adminDate, $geraeteId]);

        if ($buchType === 'einbuchen' && $zielRaumId) {
            $pdo->prepare('INSERT INTO geraete_raum_historie (raum_id,geraete_id,datum_von) VALUES (?,?,?)')
                ->execute([$zielRaumId, $geraeteId, $adminDate]);
            $stR = $pdo->prepare('SELECT CONCAT(etage," · ",bezeichnung) FROM raeume WHERE id=?');
            $stR->execute([$zielRaumId]);
            $raumName = $stR->fetchColumn();
            flash('success', 'Gerät nach "' . $raumName . '" eingebucht.');
        } else {
            flash('success', 'Gerät ins Lager ausgebucht.');
        }
    } catch (PDOException $e) {
        flash('error', 'Datenbankfehler: ' . $e->getMessage());
    }
    header('Location: buchung.php'); exit;
}

// ── Räume für Dropdowns ──────────────────────────────────────
$raeume = getRaeume();
$etagen = array_unique(array_filter(array_column($raeume, 'etage')));
sort($etagen);

// Pre-select aus URL
$preGeraeteId = (int)($_GET['geraete_id'] ?? 0);
$preRaumId    = (int)($_GET['raum_id']    ?? 0);
$preGeraet    = null;
if ($preGeraeteId) {
    $st = $pdo->prepare('SELECT id,bezeichnung,inventarnummer FROM geraete WHERE id=?');
    $st->execute([$preGeraeteId]);
    $preGeraet = $st->fetch();
}

$pageTitle = 'Buchung';
require __DIR__ . '/includes/header.php';
?>

<div class="page-header">
    <h1>
        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 3a2.83 2.83 0 1 1 4 4L7.5 20.5 2 22l1.5-5.5L17 3z"/></svg>
        Buchung / Standort-Verwaltung
    </h1>
</div>

<div style="display:grid;grid-template-columns:1fr 1fr;gap:20px;align-items:start">

<!-- ── Linke Seite: Gerät wählen ── -->
<div>
<div class="card mb-3">
<div class="card-header">
    <h3>Schritt 1 – Gerät auswählen</h3>
</div>
<div class="card-body">

<!-- Filter -->
<div style="display:flex;flex-direction:column;gap:12px;margin-bottom:16px">
    <div class="form-group" style="margin:0">
        <label>Quelle</label>
        <select id="filter_source" class="form-control" onchange="filterBookingDevices()">
            <option value="lager">Lager (verfügbar)</option>
            <option value="raum">In einem Raum (aktuell)</option>
        </select>
    </div>
    <div class="d-flex gap-2 flex-wrap">
        <div class="form-group" style="flex:1;margin:0">
            <label>Etage</label>
            <select id="filter_etage" class="form-control" onchange="filterBookingDevices()">
                <option value="">Alle Etagen</option>
                <?php foreach ($etagen as $et): ?>
                <option value="<?= e($et) ?>"><?= e($et) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group" style="flex:1;margin:0">
            <label>Raum</label>
            <select id="filter_raum" class="form-control" onchange="filterBookingDevices()">
                <option value="">Alle Räume</option>
                <?php foreach ($raeume as $r): ?>
                <option value="<?= $r['id'] ?>" data-etage="<?= e($r['etage']) ?>"><?= e($r['etage']?$r['etage'].' · ':'') ?><?= e($r['bezeichnung']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
    </div>
    <div class="form-check">
        <input type="checkbox" id="filter_alte" onchange="filterBookingDevices()">
        <label for="filter_alte" class="form-check-label">Auch ausgemusterte Geräte anzeigen</label>
    </div>
</div>

<!-- Geräteliste -->
<div class="device-select-card" id="deviceList" style="max-height:320px;overflow-y:auto">
    <div class="empty-state" style="padding:20px"><p>Bitte oben Filter setzen oder Seite lädt…</p></div>
</div>

</div>
</div>
</div>

<!-- ── Rechte Seite: Buchungsformular ── -->
<div>
<div class="card">
<div class="card-header"><h3>Schritt 2 – Buchen</h3></div>
<div class="card-body">

<!-- Gerät noch nicht gewählt -->
<div id="deviceSelectArea">
    <div class="empty-state"><svg width="36" height="36" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg><p>Wählen Sie links ein Gerät aus</p></div>
</div>

<!-- Buchungsformular -->
<div id="bookingFormArea" style="display:none">
<form method="post" action="buchung.php">
<?= csrfField() ?>
<input type="hidden" name="geraete_id" id="selected_device_id" value="">

<div class="location-card mb-3" style="margin-bottom:16px">
    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="3" width="20" height="14" rx="2"/><path d="M8 21h8M12 17v4"/></svg>
    <div>
        <div class="loc-label">Ausgewähltes Gerät</div>
        <div class="loc-value" id="selected_device_name">–</div>
        <div class="text-muted small mono" id="selected_device_inv"></div>
    </div>
    <button type="button" class="btn btn-secondary btn-sm" onclick="document.getElementById('deviceSelectArea').style.display='';document.getElementById('bookingFormArea').style.display='none'">Ändern</button>
</div>

<!-- Buchungstyp -->
<div class="form-group">
    <label>Buchungsart</label>
    <div style="display:flex;gap:8px">
        <label style="flex:1;cursor:pointer">
            <input type="radio" name="buch_type" value="einbuchen" checked onchange="toggleBuchType(this)">
            <div class="card" style="padding:10px 14px;cursor:pointer;border-color:var(--blue);margin-top:4px">
                <div style="font-weight:600;color:var(--blue-light)">📍 Einbuchen</div>
                <div class="small text-muted">Gerät einem Raum zuweisen</div>
            </div>
        </label>
        <label style="flex:1;cursor:pointer">
            <input type="radio" name="buch_type" value="ausbuchen" onchange="toggleBuchType(this)">
            <div class="card" style="padding:10px 14px;cursor:pointer;margin-top:4px">
                <div style="font-weight:600;color:var(--text-secondary)">📦 Ausbuchen</div>
                <div class="small text-muted">Gerät ins Lager buchen</div>
            </div>
        </label>
    </div>
</div>

<!-- Zielraum -->
<div id="zielRaumSection">
    <div class="d-flex gap-2">
        <div class="form-group" style="flex:1">
            <label>Etage</label>
            <select id="booking_etage" class="form-control">
                <option value="">Alle</option>
                <?php foreach ($etagen as $et): ?>
                <option value="<?= e($et) ?>"><?= e($et) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group" style="flex:1">
            <label>Zielraum <span class="req">*</span></label>
            <select name="ziel_raum_id" id="booking_raum" class="form-control" required>
                <option value="">– Raum wählen –</option>
                <?php foreach ($raeume as $r): ?>
                <option value="<?= $r['id'] ?>" data-etage="<?= e($r['etage']) ?>"
                    <?= $preRaumId===$r['id']?'selected':'' ?>>
                    <?= e($r['etage']?$r['etage'].' · ':'') ?><?= e($r['bezeichnung']) ?>
                </option>
                <?php endforeach; ?>
            </select>
        </div>
    </div>
</div>

<!-- Admin: Datum -->
<?php if (isAdmin()): ?>
<div class="alert alert-warning mb-3">
    <div style="flex:1">
        <strong>Admin-Modus:</strong> Buchungsdatum manuell setzen
        <div class="form-group mt-2" style="margin:0">
            <input type="text" name="admin_datum" class="form-control" value="<?= date('d.m.Y H:i') ?>" placeholder="dd.mm.yyyy HH:MM">
        </div>
    </div>
</div>
<?php endif; ?>

<button type="submit" class="btn btn-accent btn-lg w-100">
    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
    Buchung speichern
</button>
</form>
</div><!-- /bookingFormArea -->

</div>
</div>
</div>

</div><!-- /grid -->

<script>
function toggleBuchType(el) {
    document.getElementById('zielRaumSection').style.display = el.value==='einbuchen' ? '' : 'none';
    const req = el.value==='einbuchen';
    document.getElementById('booking_raum').required = req;
}
// Initial laden
document.addEventListener('DOMContentLoaded', () => {
    filterBookingDevices();
    <?php if ($preGeraeteId && $preGeraet): ?>
    selectDevice(<?= $preGeraeteId ?>, '<?= e(addslashes($preGeraet['bezeichnung'])) ?>', '<?= e($preGeraet['inventarnummer']) ?>');
    <?php endif; ?>
});
</script>

<?php require __DIR__ . '/includes/footer.php'; ?>
