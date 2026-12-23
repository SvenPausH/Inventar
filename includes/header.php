<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/auth.php';

// Alle Seiten außer login/logout brauchen Auth
$publicPages = ['login', 'logout'];
$currentPage = basename($_SERVER['PHP_SELF'], '.php');
if (!in_array($currentPage, $publicPages)) {
    requireLogin();
}

$adminMode = isAdmin();
$user      = currentUser();

// Theme aus Cookie lesen (dark/light), Default dark
$theme = isset($_COOKIE['theme']) && $_COOKIE['theme'] === 'light' ? 'light' : 'dark';

// Schriftgröße (Prozent) aus Cookie lesen, Default 100
$fontSteps = [80, 90, 100, 110, 120, 135, 150];
$fontScale = (int)($_COOKIE['fontscale'] ?? 100);
if (!in_array($fontScale, $fontSteps, true)) $fontScale = 100;
?>
<!DOCTYPE html>
<html lang="de" data-theme="<?= $theme ?>" data-fontscale="<?= $fontScale ?>" style="--font-scale:<?= sprintf('%.2F', $fontScale / 100) ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle ?? APP_NAME) ?> – <?= APP_NAME ?></title>
<?php require __DIR__ . '/icons.php'; ?>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Mono:wght@400;500&family=IBM+Plex+Sans:wght@300;400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/style.css?v=<?= @filemtime(__DIR__ . '/../assets/style.css') ?>">
</head>
<body class="<?= $adminMode ? 'admin-active' : '' ?>">

<?php if ($adminMode): ?>
<div class="admin-banner">
    <span>⚙ ADMIN-MODUS AKTIV – Buchungsdaten können manipuliert werden</span>
    <a href="<?= BASE_URL ?>/index.php?action=admin_off" class="btn-admin-off">Deaktivieren</a>
</div>
<?php endif; ?>

<nav class="navbar">
    <div class="nav-brand">
        <a href="<?= BASE_URL ?>/index.php">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="3" width="20" height="14" rx="2"/><path d="M8 21h8M12 17v4"/></svg>
            <span><?= APP_NAME ?></span>
        </a>
    </div>
    <button class="nav-toggle" id="navToggle" aria-label="Menü">
        <span></span><span></span><span></span>
    </button>
    <ul class="nav-links" id="navLinks">
        <li><a href="<?= BASE_URL ?>/index.php" class="<?= $currentPage==='index'?'active':'' ?>">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/></svg>
            Dashboard
        </a></li>
        <li><a href="<?= BASE_URL ?>/geraete.php" class="<?= in_array($currentPage,['geraete','geraete_detail'])?'active':'' ?>">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="3" width="20" height="14" rx="2"/><path d="M8 21h8M12 17v4"/></svg>
            Geräte
        </a></li>
        <li><a href="<?= BASE_URL ?>/raeume.php" class="<?= in_array($currentPage,['raeume','raum_detail'])?'active':'' ?>">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg>
            Räume
        </a></li>
        <li><a href="<?= BASE_URL ?>/buchung.php" class="<?= $currentPage==='buchung'?'active':'' ?>">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 3a2.83 2.83 0 1 1 4 4L7.5 20.5 2 22l1.5-5.5L17 3z"/></svg>
            Buchung
        </a></li>
        <li><a href="<?= BASE_URL ?>/lager.php" class="<?= $currentPage==='lager'?'active':'' ?>">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><line x1="12" y1="22" x2="12" y2="12"/><path d="M3 9h18"/></svg>
            Lager
        </a></li>

        <li class="nav-sep"></li>

        <!-- Schriftgröße -->
        <li>
            <div class="font-size-ctrl" data-steps="<?= implode(',', $fontSteps) ?>">
                <button type="button" class="btn-font" id="fontSmaller" title="Schrift kleiner" aria-label="Schrift kleiner">A<sup>−</sup></button>
                <button type="button" class="btn-font btn-font-val" id="fontReset" title="Auf 100 % zurücksetzen" aria-label="Schriftgröße zurücksetzen"><?= $fontScale ?>%</button>
                <button type="button" class="btn-font btn-font-lg" id="fontLarger" title="Schrift größer" aria-label="Schrift größer">A<sup>+</sup></button>
            </div>
        </li>

        <!-- Theme-Toggle -->
        <li>
            <button class="btn-theme-toggle" id="themeToggle" title="Design wechseln" aria-label="Theme wechseln">
                <svg class="icon-sun" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="5"/><line x1="12" y1="1" x2="12" y2="3"/><line x1="12" y1="21" x2="12" y2="23"/><line x1="4.22" y1="4.22" x2="5.64" y2="5.64"/><line x1="18.36" y1="18.36" x2="19.78" y2="19.78"/><line x1="1" y1="12" x2="3" y2="12"/><line x1="21" y1="12" x2="23" y2="12"/><line x1="4.22" y1="19.78" x2="5.64" y2="18.36"/><line x1="18.36" y1="5.64" x2="19.78" y2="4.22"/></svg>
                <svg class="icon-moon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/></svg>
            </button>
        </li>

        <!-- Admin-Modus -->
        <li>
            <?php if ($adminMode): ?>
                <a href="<?= BASE_URL ?>/index.php?action=admin_off" class="nav-admin active" title="Admin-Modus deaktivieren">⚙</a>
            <?php else: ?>
                <a href="#" class="nav-admin" id="adminToggle" title="Admin-Modus aktivieren">⚙</a>
            <?php endif; ?>
        </li>

        <!-- Benutzermenü -->
        <li class="nav-user-wrap">
            <button class="nav-user-btn" id="userMenuToggle" aria-label="Benutzermenü">
                <span class="nav-avatar"><?= e(mb_strtoupper(mb_substr($user['display_name'] ?: $user['username'], 0, 1))) ?></span>
                <span class="nav-username"><?= e($user['display_name'] ?: $user['username']) ?></span>
                <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 12 15 18 9"/></svg>
            </button>
            <div class="nav-user-menu" id="userMenu">
                <div class="user-menu-header">
                    <span class="mono small"><?= e($user['username']) ?></span>
                    <span class="badge <?= $user['role']==='admin'?'badge-amber':'badge-gray' ?>"><?= $user['role']==='admin'?'Admin':'Benutzer' ?></span>
                </div>
                <?php if (isUserAdmin()): ?>
                <a href="<?= BASE_URL ?>/users.php" class="user-menu-item <?= $currentPage==='users'?'active':'' ?>">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                    Benutzerverwaltung
                </a>
                <?php endif; ?>
                <a href="<?= BASE_URL ?>/users.php?action=change_pw" class="user-menu-item">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                    Passwort ändern
                </a>
                <div class="user-menu-sep"></div>
                <a href="<?= BASE_URL ?>/logout.php" class="user-menu-item user-menu-logout">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
                    Abmelden
                </a>
            </div>
        </li>
    </ul>
</nav>

<main class="main-content">
    <div class="container">
        <?= renderFlash() ?>
