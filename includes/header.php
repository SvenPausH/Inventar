<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/functions.php';
$currentPage = basename($_SERVER['PHP_SELF'], '.php');
$adminMode = isAdmin();
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle ?? APP_NAME) ?> – <?= APP_NAME ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Mono:wght@400;500&family=IBM+Plex+Sans:wght@300;400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/style.css">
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
        <li>
            <?php if ($adminMode): ?>
                <a href="<?= BASE_URL ?>/index.php?action=admin_off" class="nav-admin active">⚙ Admin</a>
            <?php else: ?>
                <a href="#" class="nav-admin" id="adminToggle">⚙ Admin</a>
            <?php endif; ?>
        </li>
    </ul>
</nav>

<main class="main-content">
    <div class="container">
        <?= renderFlash() ?>
