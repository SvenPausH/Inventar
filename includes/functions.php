<?php
require_once __DIR__ . '/db.php';

// ─── CSRF ──────────────────────────────────────────────────────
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
    $posted  = $_POST['csrf_token']    ?? '';
    $session = $_SESSION['csrf_token'] ?? '';
    if (empty($posted) || empty($session) || !hash_equals($session, $posted)) {
        flash('error', 'Sicherheitstoken ungültig. Bitte Seite neu laden und erneut versuchen.');
        // Token neu generieren damit nächster Versuch klappt
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        // Zurück zur Referrer-Seite oder Startseite
        $back = $_SERVER['HTTP_REFERER'] ?? 'index.php';
        header('Location: ' . $back);
        exit;
    }
}

// ─── ESCAPE ────────────────────────────────────────────────────
function e($v): string {
    return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

// ─── DATUM-FORMATIERUNG ────────────────────────────────────────
function fmtDate(?string $d): string {
    if (!$d || $d === '0000-00-00') return '–';
    $dt = DateTime::createFromFormat('Y-m-d', substr($d, 0, 10));
    return $dt ? $dt->format('d.m.Y') : e($d);
}
function fmtDatetime(?string $d): string {
    if (!$d || $d === '0000-00-00 00:00:00') return '–';
    $dt = DateTime::createFromFormat('Y-m-d H:i:s', $d)
       ?: DateTime::createFromFormat('Y-m-d H:i',   $d);
    return $dt ? $dt->format('d.m.Y H:i') : e($d);
}
function parseDate(string $d): ?string {
    $d = trim($d);
    if ($d === '') return null;

    // Bereits ISO-Format: yyyy-mm-dd
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) return $d;

    // Trennzeichen normalisieren (/ und - erlauben, alles auf . setzen)
    $d = str_replace(['/', '-'], '.', $d);

    // Muss jetzt d.m.y oder d.m.yy oder d.m.yyyy sein
    if (!preg_match('/^(\d{1,2})\.(\d{1,2})\.(\d{2,4})$/', $d, $m)) return null;

    $day  = (int)$m[1];
    $mon  = (int)$m[2];
    $year = (int)$m[3];

    // Zweistelliges Jahr → vierstellig
    // 00–49 → 2000–2049, 50–99 → 1950–1999
    if ($year < 100) {
        $year += ($year <= 49) ? 2000 : 1900;
    }

    // Plausibilitätsprüfung
    if ($mon  < 1 || $mon  > 12) return null;
    if ($day  < 1 || $day  > 31) return null;
    if ($year < 1900 || $year > 2100) return null;

    return sprintf('%04d-%02d-%02d', $year, $mon, $day);
}
function parseDatetime(string $d): string {
    $d = trim($d);
    if (preg_match('/^(\d{2})\.(\d{2})\.(\d{4})\s+(\d{2}:\d{2})/', $d, $m)) {
        return $m[3] . '-' . $m[2] . '-' . $m[1] . ' ' . $m[4] . ':00';
    }
    if (preg_match('/^(\d{4}-\d{2}-\d{2})[T ](\d{2}:\d{2})/', $d, $m)) {
        return $m[1] . ' ' . $m[2] . ':00';
    }
    return date('Y-m-d H:i:s');
}

// ─── FLASH MESSAGES ────────────────────────────────────────────
function flash(string $type, string $msg): void {
    if (!isset($_SESSION['flash'])) $_SESSION['flash'] = [];
    $_SESSION['flash'][] = ['type' => $type, 'msg' => $msg];
}
function renderFlash(): string {
    if (empty($_SESSION['flash'])) return '';
    $html = '';
    foreach ($_SESSION['flash'] as $f) {
        $icon = match($f['type']) {
            'success' => '✓', 'error' => '✕', 'warning' => '⚠', default => 'ℹ'
        };
        $html .= '<div class="alert alert-' . e($f['type']) . '">'
               . '<span>' . $icon . ' ' . e($f['msg']) . '</span>'
               . '<button class="alert-close" onclick="this.parentNode.remove()">×</button>'
               . '</div>';
    }
    unset($_SESSION['flash']);
    return $html;
}

// ─── ADMIN-MODUS ───────────────────────────────────────────────
function isAdmin(): bool {
    return !empty($_SESSION['admin_mode']);
}

// ─── AKTUELLEN RAUM ERMITTELN ──────────────────────────────────
function getCurrentRoom(int $geraeteId): ?array {
    $pdo  = getDB();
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

function isImLager(int $geraeteId): bool {
    return getCurrentRoom($geraeteId) === null;
}

// ─── GERÄTETYPEN ───────────────────────────────────────────────
function getGeraetetypen(): array {
    try {
        $pdo  = getDB();
        $stmt = $pdo->query(
            'SELECT DISTINCT geraetetyp FROM geraete
             WHERE geraetetyp IS NOT NULL AND geraetetyp != ""
             ORDER BY geraetetyp'
        );
        return array_column($stmt->fetchAll(PDO::FETCH_ASSOC), 'geraetetyp');
    } catch (Exception $e) {
        return [];
    }
}

// ─── RÄUME ─────────────────────────────────────────────────────
function getRaeume(): array {
    try {
        $pdo = getDB();
        return $pdo->query('SELECT * FROM raeume ORDER BY etage, bezeichnung')
                   ->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        return [];
    }
}

// ─── GARANTIE-STATUS ───────────────────────────────────────────
function garantieStatus(array $g): string {
    if (empty($g['kaufdatum']) || empty($g['garantiezeit_monate'])) return 'unbekannt';
    try {
        $end = new DateTime($g['kaufdatum']);
        $end->modify('+' . (int)$g['garantiezeit_monate'] . ' months');
        $now = new DateTime();
        if ($now < $end) {
            $diff = $now->diff($end);
            return 'aktiv (noch ' . ($diff->y * 12 + $diff->m) . ' Mon.)';
        }
        return 'abgelaufen';
    } catch (Exception $e) {
        return 'unbekannt';
    }
}
