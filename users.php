<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';

requireLogin();
if (!isUserAdmin()) {
    flash('error', 'Kein Zugriff. Nur Administratoren dürfen Benutzer verwalten.');
    header('Location: ' . BASE_URL . '/index.php'); exit;
}

$pdo    = getDB();
$action = $_POST['action'] ?? $_GET['action'] ?? 'list';
$editId = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$me     = currentUser();
$errors = [];

// ── SPEICHERN (Neu/Bearbeiten) ───────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($action, ['save_add','save_edit'])) {
    csrfCheck();
    $username = trim($_POST['username']     ?? '');
    $dispname = trim($_POST['display_name'] ?? '');
    $email    = trim($_POST['email']        ?? '');
    $role     = in_array($_POST['role'] ?? '', ['admin','user']) ? $_POST['role'] : 'user';
    $active   = isset($_POST['active']) ? 1 : 0;
    $pw       = $_POST['password']     ?? '';
    $pw2      = $_POST['password2']    ?? '';

    if ($username === '')        $errors['username']  = 'Pflichtfeld';
    if ($action === 'save_add' && $pw === '') $errors['password'] = 'Pflichtfeld';
    if ($pw !== '' && $pw !== $pw2) $errors['password2'] = 'Passwörter stimmen nicht überein';
    if ($pw !== '' && strlen($pw) < 6) $errors['password'] = 'Mindestens 6 Zeichen';

    // Unique username
    if (empty($errors['username'])) {
        $chk = $pdo->prepare('SELECT id FROM users WHERE username = ? AND id != ?');
        $chk->execute([$username, $action === 'save_edit' ? $editId : 0]);
        if ($chk->fetch()) $errors['username'] = 'Benutzername bereits vergeben';
    }

    if (empty($errors)) {
        try {
            if ($action === 'save_add') {
                $pdo->prepare(
                    'INSERT INTO users (username, password_hash, display_name, email, role, active)
                     VALUES (?, ?, ?, ?, ?, ?)'
                )->execute([$username, password_hash($pw, PASSWORD_DEFAULT), $dispname, $email, $role, $active]);
                flash('success', 'Benutzer "' . $username . '" wurde angelegt.');
            } else {
                if ($pw !== '') {
                    $pdo->prepare(
                        'UPDATE users SET username=?, display_name=?, email=?, role=?, active=?, password_hash=? WHERE id=?'
                    )->execute([$username, $dispname, $email, $role, $active, password_hash($pw, PASSWORD_DEFAULT), $editId]);
                } else {
                    $pdo->prepare(
                        'UPDATE users SET username=?, display_name=?, email=?, role=?, active=? WHERE id=?'
                    )->execute([$username, $dispname, $email, $role, $active, $editId]);
                }
                // Eigene Session-Daten aktualisieren
                if ($editId === (int)$me['id']) unset($_SESSION['user_data']);
                flash('success', 'Benutzer "' . $username . '" wurde gespeichert.');
            }
            header('Location: users.php'); exit;
        } catch (PDOException $e) {
            flash('error', 'Datenbankfehler: ' . $e->getMessage());
        }
    }
    $action = $action === 'save_edit' ? 'edit' : 'add';
}

// ── LÖSCHEN ──────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'delete') {
    csrfCheck();
    if ($editId === (int)$me['id']) {
        flash('error', 'Sie können sich nicht selbst löschen.');
    } else {
        $cnt = (int)$pdo->query('SELECT COUNT(*) FROM users WHERE active=1')->fetchColumn();
        if ($cnt <= 1) {
            flash('error', 'Letzten aktiven Benutzer kann nicht gelöscht werden.');
        } else {
            $st = $pdo->prepare('SELECT username FROM users WHERE id=?'); $st->execute([$editId]);
            $uname = $st->fetchColumn();
            $pdo->prepare('DELETE FROM users WHERE id=?')->execute([$editId]);
            flash('success', 'Benutzer "' . $uname . '" gelöscht.');
        }
    }
    header('Location: users.php'); exit;
}

// ── Benutzer für Bearbeiten laden ─────────────────────────────
$editData = [];
if ($action === 'edit' && $editId) {
    $st = $pdo->prepare('SELECT * FROM users WHERE id=?'); $st->execute([$editId]);
    $editData = $st->fetch();
    if (!$editData) { flash('error','Benutzer nicht gefunden.'); header('Location: users.php'); exit; }
}

// ── EIGENES PASSWORT ÄNDERN ───────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'change_pw') {
    csrfCheck();
    $old = $_POST['old_password'] ?? '';
    $new = $_POST['new_password'] ?? '';
    $new2= $_POST['new_password2']?? '';
    $st  = $pdo->prepare('SELECT password_hash FROM users WHERE id=?');
    $st->execute([$me['id']]);
    $hash = $st->fetchColumn();
    if (!password_verify($old, $hash))    $errors['old_password']  = 'Aktuelles Passwort falsch';
    if (strlen($new) < 6)                 $errors['new_password']  = 'Mindestens 6 Zeichen';
    if ($new !== $new2)                   $errors['new_password2'] = 'Passwörter stimmen nicht überein';
    if (empty($errors)) {
        $pdo->prepare('UPDATE users SET password_hash=? WHERE id=?')
            ->execute([password_hash($new, PASSWORD_DEFAULT), $me['id']]);
        flash('success', 'Passwort wurde geändert.');
        header('Location: users.php'); exit;
    }
    $action = 'change_pw';
}

$users = $pdo->query(
    'SELECT * FROM users ORDER BY username'
)->fetchAll();

$pageTitle = 'Benutzerverwaltung';
require __DIR__ . '/includes/header.php';
?>

<?php if ($action === 'add' || $action === 'edit'): ?>
<div class="breadcrumb"><a href="users.php">Benutzer</a> / <span><?= $action==='add'?'Neu':'Bearbeiten' ?></span></div>
<div class="page-header">
    <h1><?= $action==='add'?'+ Neuer Benutzer':'Benutzer bearbeiten' ?></h1>
</div>
<?php
$fU = !empty($errors) ? ($_POST['username']     ?? '') : ($editData['username']     ?? '');
$fD = !empty($errors) ? ($_POST['display_name'] ?? '') : ($editData['display_name'] ?? '');
$fE = !empty($errors) ? ($_POST['email']        ?? '') : ($editData['email']        ?? '');
$fR = !empty($errors) ? ($_POST['role']         ?? 'user') : ($editData['role']     ?? 'user');
$fA = !empty($errors) ? isset($_POST['active']) : (bool)($editData['active']        ?? 1);
?>
<div class="card" style="max-width:560px">
<form method="post" action="users.php">
    <?= csrfField() ?>
    <input type="hidden" name="action" value="<?= $action==='add'?'save_add':'save_edit' ?>">
    <?php if ($action==='edit'): ?><input type="hidden" name="id" value="<?= $editId ?>"><?php endif; ?>
    <div class="card-header"><h2><?= $action==='add'?'Benutzerdaten':'Benutzer: '.e($editData['username']??'') ?></h2></div>
    <div class="card-body">
    <div class="form-grid">
        <div class="form-group">
            <label>Benutzername <span class="req">*</span></label>
            <input type="text" name="username" class="form-control mono-input <?= isset($errors['username'])?'field-error':'' ?>"
                   value="<?= e($fU) ?>" required autofocus autocomplete="off" placeholder="z.B. max.mustermann">
            <?php if (isset($errors['username'])): ?><div class="field-error-msg"><?= e($errors['username']) ?></div><?php endif; ?>
        </div>
        <div class="form-group">
            <label>Anzeigename</label>
            <input type="text" name="display_name" class="form-control" value="<?= e($fD) ?>" placeholder="Max Mustermann">
        </div>
        <div class="form-group form-full">
            <label>E-Mail</label>
            <input type="email" name="email" class="form-control" value="<?= e($fE) ?>" placeholder="max@example.de">
        </div>
        <div class="form-group">
            <label><?= $action==='add'?'Passwort <span class="req">*</span>':'Neues Passwort' ?></label>
            <input type="password" name="password" class="form-control <?= isset($errors['password'])?'field-error':'' ?>"
                   autocomplete="new-password" placeholder="<?= $action==='edit'?'Leer lassen = nicht ändern':'Mindestens 6 Zeichen' ?>">
            <?php if (isset($errors['password'])): ?><div class="field-error-msg"><?= e($errors['password']) ?></div><?php endif; ?>
        </div>
        <div class="form-group">
            <label>Passwort wiederholen</label>
            <input type="password" name="password2" class="form-control <?= isset($errors['password2'])?'field-error':'' ?>"
                   autocomplete="new-password" placeholder="Passwort bestätigen">
            <?php if (isset($errors['password2'])): ?><div class="field-error-msg"><?= e($errors['password2']) ?></div><?php endif; ?>
        </div>
        <div class="form-group">
            <label>Rolle</label>
            <select name="role" class="form-control" <?= $editId===(int)$me['id']?'disabled':'' ?>>
                <option value="user"  <?= $fR==='user' ?'selected':'' ?>>Benutzer</option>
                <option value="admin" <?= $fR==='admin'?'selected':'' ?>>Administrator</option>
            </select>
            <?php if ($editId===(int)$me['id']): ?>
                <input type="hidden" name="role" value="<?= e($fR) ?>">
                <div class="form-hint">Eigene Rolle kann nicht geändert werden</div>
            <?php endif; ?>
        </div>
        <div class="form-group">
            <label>&nbsp;</label>
            <label class="form-check" style="margin-top:8px">
                <input type="checkbox" name="active" <?= $fA?'checked':'' ?> <?= $editId===(int)$me['id']?'disabled':'' ?>>
                <span class="form-check-label">Benutzer aktiv</span>
            </label>
        </div>
    </div>
    </div>
    <div class="modal-footer" style="background:var(--bg-surface)">
        <a href="users.php" class="btn btn-secondary">Abbrechen</a>
        <button type="submit" class="btn btn-accent">Speichern</button>
    </div>
</form>
</div>

<?php elseif ($action === 'change_pw'): ?>
<div class="breadcrumb"><a href="users.php">Benutzer</a> / <span>Passwort ändern</span></div>
<div class="page-header"><h1>🔑 Passwort ändern</h1></div>
<div class="card" style="max-width:420px">
<form method="post" action="users.php">
    <?= csrfField() ?>
    <input type="hidden" name="action" value="change_pw">
    <div class="card-header"><h2>Eigenes Passwort</h2></div>
    <div class="card-body">
        <div class="form-group">
            <label>Aktuelles Passwort</label>
            <input type="password" name="old_password" class="form-control <?= isset($errors['old_password'])?'field-error':'' ?>" autofocus required>
            <?php if (isset($errors['old_password'])): ?><div class="field-error-msg"><?= e($errors['old_password']) ?></div><?php endif; ?>
        </div>
        <div class="form-group">
            <label>Neues Passwort</label>
            <input type="password" name="new_password" class="form-control <?= isset($errors['new_password'])?'field-error':'' ?>" required placeholder="Mindestens 6 Zeichen">
            <?php if (isset($errors['new_password'])): ?><div class="field-error-msg"><?= e($errors['new_password']) ?></div><?php endif; ?>
        </div>
        <div class="form-group">
            <label>Neues Passwort wiederholen</label>
            <input type="password" name="new_password2" class="form-control <?= isset($errors['new_password2'])?'field-error':'' ?>" required>
            <?php if (isset($errors['new_password2'])): ?><div class="field-error-msg"><?= e($errors['new_password2']) ?></div><?php endif; ?>
        </div>
    </div>
    <div class="modal-footer" style="background:var(--bg-surface)">
        <a href="users.php" class="btn btn-secondary">Abbrechen</a>
        <button type="submit" class="btn btn-accent">Passwort ändern</button>
    </div>
</form>
</div>

<?php else: ?>
<!-- LISTE -->
<div class="page-header">
    <h1>
        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
        Benutzerverwaltung
    </h1>
    <div class="actions">
        <a href="users.php?action=change_pw" class="btn btn-secondary">🔑 Passwort ändern</a>
        <a href="users.php?action=add" class="btn btn-accent">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
            Neuer Benutzer
        </a>
    </div>
</div>
<div class="card">
<div class="card-header"><h2>Alle Benutzer <span class="badge badge-blue"><?= count($users) ?></span></h2></div>
<div class="table-wrap">
<table class="table">
<thead><tr><th>Benutzername</th><th>Anzeigename</th><th>E-Mail</th><th>Rolle</th><th>Letzter Login</th><th>Status</th><th></th></tr></thead>
<tbody>
<?php foreach ($users as $u): ?>
<tr <?= !$u['active']?'style="opacity:.5"':'' ?>>
    <td class="mono"><?= e($u['username']) ?> <?= $u['id']==$me['id']?'<span class="badge badge-blue">Ich</span>':'' ?> <?= !empty($u['oidc_sub'])?'<span class="badge badge-gray" title="Meldet sich per SSO an">SSO</span>':'' ?></td>
    <td><?= e($u['display_name']??'–') ?></td>
    <td class="small text-muted"><?= e($u['email']??'–') ?></td>
    <td><?= $u['role']==='admin'?'<span class="badge badge-amber">Admin</span>':'<span class="badge badge-gray">Benutzer</span>' ?></td>
    <td class="small text-muted"><?= fmtDatetime($u['last_login']) ?></td>
    <td><?= $u['active']?'<span class="badge badge-green">Aktiv</span>':'<span class="badge badge-red">Inaktiv</span>' ?></td>
    <td>
        <div class="d-flex gap-1">
            <a href="users.php?action=edit&id=<?= $u['id'] ?>" class="btn btn-secondary btn-sm btn-icon">
                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 3a2.83 2.83 0 1 1 4 4L7.5 20.5 2 22l1.5-5.5L17 3z"/></svg>
            </a>
            <?php if ($u['id'] !== (int)$me['id']): ?>
            <form method="post" action="users.php" style="display:inline">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id"     value="<?= $u['id'] ?>">
                <button type="submit" class="btn btn-danger btn-sm btn-icon"
                        data-confirm="Benutzer &quot;<?= e($u['username']) ?>&quot; wirklich löschen?">
                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/><path d="M10 11v6M14 11v6"/><path d="M9 6V4h6v2"/></svg>
                </button>
            </form>
            <?php endif; ?>
        </div>
    </td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
</div>
</div>
<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>
