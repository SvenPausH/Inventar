<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/sso.php';

// Bereits eingeloggt?
if (!empty($_SESSION['user_id'])) {
    header('Location: ' . BASE_URL . '/index.php');
    exit;
}

ensureAdminExists();

$ssoErrors = [
    'aus'      => 'SSO ist nicht eingerichtet.',
    'gesperrt' => 'Dieses Benutzerkonto ist deaktiviert.',
    'fehler'   => 'Die SSO-Anmeldung ist fehlgeschlagen. Details stehen im Fehlerlog des Servers.',
];
$ssoError = $_GET['sso_error'] ?? '';
$error    = is_string($ssoError) ? ($ssoErrors[$ssoError] ?? '') : '';
$redirect = safeRedirect($_GET['redirect'] ?? null);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $error = '';
    // Kein CSRF beim Login nötig (kein State geändert), aber brute-force Schutz
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($username === '' || $password === '') {
        $error = 'Bitte Benutzername und Passwort eingeben.';
    } else {
        // Einfaches Rate-Limiting per Session
        $_SESSION['login_attempts'] = ($_SESSION['login_attempts'] ?? 0) + 1;
        if ($_SESSION['login_attempts'] > 10) {
            $error = 'Zu viele Versuche. Bitte Browser neu starten.';
        } else {
            $user = attemptLogin($username, $password);
            if ($user) {
                startUserSession($user);

                // Passwort-Änderung erzwingen wenn noch Standard-Passwort
                if ($username === 'admin' && $password === 'admin') {
                    flash('warning', 'Sicherheitshinweis: Bitte ändern Sie das Standard-Passwort des Admin-Accounts!');
                }

                header('Location: ' . $redirect);
                exit;
            } else {
                $error = 'Benutzername oder Passwort falsch.';
                sleep(1); // Brute-Force verlangsamen
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="de" data-theme="<?= isset($_COOKIE['theme']) && $_COOKIE['theme']==='light' ? 'light' : 'dark' ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Anmelden – <?= APP_NAME ?></title>
<?php require __DIR__ . '/includes/icons.php'; ?>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Mono:wght@400;500&family=IBM+Plex+Sans:wght@300;400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/style.css">
    <style>
        body { display:flex; align-items:center; justify-content:center; min-height:100vh; }
        .login-wrap { width:100%; max-width:400px; padding:20px; }
        .login-brand { text-align:center; margin-bottom:32px; }
        .login-brand svg { color:var(--accent); }
        .login-brand h1 { font-size:22px; font-weight:600; margin-top:10px; letter-spacing:-0.5px; }
        .login-brand p  { color:var(--text-muted); font-size:13px; margin-top:4px; }
        .login-card { background:var(--bg-card); border:1px solid var(--border); border-radius:var(--radius-lg); padding:28px; box-shadow:var(--shadow-lg); }
        .login-or { display:flex; align-items:center; gap:10px; margin:18px 0; font-size:12px; color:var(--text-muted); }
        .login-or::before, .login-or::after { content:''; flex:1; border-top:1px solid var(--border); }
        .login-footer { text-align:center; margin-top:20px; font-size:12px; color:var(--text-muted); }
    </style>
</head>
<body>
<div class="login-wrap">
    <div class="login-brand">
        <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><rect x="2" y="3" width="20" height="14" rx="2"/><path d="M8 21h8M12 17v4"/></svg>
        <h1><?= APP_NAME ?></h1>
        <p>Haushaltsgeräte-Inventar</p>
    </div>
    <div class="login-card">
        <h2 style="font-size:16px;font-weight:600;margin-bottom:20px">Anmelden</h2>
        <?php if ($error): ?>
            <div class="alert alert-error" style="margin-bottom:16px">
                <span>✕ <?= e($error) ?></span>
            </div>
        <?php endif; ?>
        <?php if (ssoEnabled()): ?>
        <a href="sso.php?redirect=<?= e(urlencode($redirect)) ?>" class="btn btn-accent w-100" style="justify-content:center">
            Mit <?= e(ssoConfig()['name']) ?> anmelden
        </a>
        <div class="login-or">oder mit lokalem Konto</div>
        <?php endif; ?>
        <form method="post" action="login.php<?= $redirect !== BASE_URL.'/index.php' ? '?redirect='.urlencode($redirect) : '' ?>">
            <div class="form-group">
                <label>Benutzername</label>
                <input type="text" name="username" class="form-control"
                       value="<?= e($_POST['username'] ?? '') ?>"
                       autofocus autocomplete="username" required
                       placeholder="Benutzername eingeben">
            </div>
            <div class="form-group">
                <label>Passwort</label>
                <div style="position:relative">
                    <input type="password" name="password" id="pwField" class="form-control"
                           autocomplete="current-password" required
                           placeholder="Passwort eingeben"
                           style="padding-right:44px">
                    <button type="button" onclick="togglePw()" style="position:absolute;right:10px;top:50%;transform:translateY(-50%);background:none;border:none;color:var(--text-muted);cursor:pointer;padding:4px" title="Passwort anzeigen">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                    </button>
                </div>
            </div>
            <button type="submit" class="btn <?= ssoEnabled() ? 'btn-secondary' : 'btn-accent' ?> w-100" style="margin-top:8px;justify-content:center">
                Anmelden
            </button>
        </form>
    </div>
    <div class="login-footer">
        <?= APP_NAME ?> v<?= APP_VERSION ?>
    </div>
</div>
<script>
function togglePw() {
    const f = document.getElementById('pwField');
    f.type = f.type === 'password' ? 'text' : 'password';
}
</script>
</body>
</html>
