<?php
require_once __DIR__ . '/db.php';

// ─── CSRF ────────────────────────────────────────────────────
function csrfToken(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}
function csrfField(): string {
    return '<input type="hidden" name="csrf_token" value="' . csrfToken() . '">';
}
function csrfCheck(): void {
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== ($_SESSION['csrf_token'] ?? '')) {
        die('CSRF-Fehler. Bitte neu laden.');
    }
}

// ─── ESCAPE ──────────────────────────────────────────────────
function e(mixed $v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }

// ─── DATUM FORMATIERUNG ──────────────────────────────────────
function fmtDate(?string $d): string {
    if (!$d) return '–';
    $dt = DateTime::createFromFormat('Y-m-d', $d);
    return $dt ? $dt->format('d.m.Y') : e($d);
}
function fmtDatetime(?string $d): string {
    if (!$d) return '–';
    $dt = DateTime::createFromFormat('Y-m-d H:i:s', $d);
    return $dt ? $dt->format('d.m.Y H:i') : e($d);
}
function parseDate(string $d): ?string {
    // accepts dd.mm.yyyy or yyyy-mm-dd
    if (preg_match('/^(\d{2})\.(\d{2})\.(\d{4})$/', trim($d), $m)) {
        return $m[3] . '-' . $m[2] . '-' . $m[1];
    }
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', trim($d))) return trim($d);
    return null;
}
function parseDatetime(string $d): ?string {
    if (preg_match('/^(\d{2})\.(\d{2})\.(\d{4})\s+(\d{2}:\d{2})$/', trim($d), $m)) {
        return $m[3].'-'.$m[2].'-'.$m[1].' '.$m[4].':00';
    }
    if (preg_match('/^(\d{4}-\d{2}-\d{2})\s+(\d{2}:\d{2})/', trim($d), $m)) {
        return $m[1].' '.$m[2].':00';
    }
    return date('Y-m-d H:i:s');
}

// ─── FLASH MESSAGES ──────────────────────────────────────────
function flash(string $type, string $msg): void { $_SESSION['flash'][] = ['type'=>$type,'msg'=>$msg]; }
function renderFlash(): string {
    if (empty($_SESSION['flash'])) return '';
    $html = '';
    foreach ($_SESSION['flash'] as $f) {
        $html .= '<div class="alert alert-'.$f['type'].'">'
               . '<span>'.e($f['msg']).'</span>'
               . '<button class="alert-close" onclick="this.parentNode.remove()">×</button>'
               . '</div>';
    }
    unset($_SESSION['flash']);
    return $html;
}

// ─── ADMIN MODUS ─────────────────────────────────────────────
function isAdmin(): bool { return !empty($_SESSION['admin_mode']); }

// ─── GERÄT: aktuellen Raum ermitteln ─────────────────────────
function getCurrentRoom(int $geraeteId): ?array {
    $pdo = getDB();
    $stmt = $pdo->prepare(
        'SELECT grh.*, r.bezeichnung AS raum_name, r.etage
         FROM geraete_raum_historie grh
         JOIN raeume r ON r.id = grh.raum_id
         WHERE grh.geraete_id = ? AND grh.datum_bis IS NULL
         ORDER BY grh.datum_von DESC LIMIT 1'
    );
    $stmt->execute([$geraeteId]);
    return $stmt->fetch() ?: null;
}

// ─── GERÄT: im Lager? ────────────────────────────────────────
function isImLager(int $geraeteId): bool {
    return getCurrentRoom($geraeteId) === null;
}

// ─── GERÄTETYPEN (für Dropdown) ──────────────────────────────
function getGeraetetypen(): array {
    $pdo = getDB();
    $stmt = $pdo->query('SELECT DISTINCT geraetetyp FROM geraete WHERE geraetetyp IS NOT NULL AND geraetetyp != "" ORDER BY geraetetyp');
    return array_column($stmt->fetchAll(), 'geraetetyp');
}

// ─── RÄUME ───────────────────────────────────────────────────
function getRaeume(): array {
    $pdo = getDB();
    return $pdo->query('SELECT * FROM raeume ORDER BY etage, bezeichnung')->fetchAll();
}

// ─── GARANTIE-STATUS ─────────────────────────────────────────
function garantieStatus(array $g): string {
    if (!$g['kaufdatum'] || !$g['garantiezeit_monate']) return 'unbekannt';
    $end = new DateTime($g['kaufdatum']);
    $end->modify('+' . $g['garantiezeit_monate'] . ' months');
    $now = new DateTime();
    if ($now < $end) {
        $diff = $now->diff($end);
        return 'aktiv (noch ' . ($diff->y * 12 + $diff->m) . ' Mon.)';
    }
    return 'abgelaufen';
}
