<?php
// Startet die SSO-Anmeldung und nimmt die Rückkehr vom SSO-Server entgegen.
// Diese Adresse ist als Weiterleitungsadresse beim SSO-Server einzutragen.
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/sso.php';

function ssoFail(string $code): never {
    header('Location: ' . BASE_URL . '/login.php?sso_error=' . $code);
    exit;
}

if (!ssoEnabled()) ssoFail('aus');

if (!isset($_GET['code']) && !isset($_GET['error'])) {
    header('Location: ' . ssoStart(safeRedirect($_GET['redirect'] ?? null)));
    exit;
}

try {
    ensureAdminExists();
    [$user, $redirect] = ssoFinish($_GET);
} catch (Throwable $e) {
    error_log('sso: Anmeldung fehlgeschlagen: ' . $e->getMessage());
    ssoFail('fehler');
}
if (!$user['active']) ssoFail('gesperrt');

startUserSession($user);
header('Location: ' . safeRedirect($redirect));
