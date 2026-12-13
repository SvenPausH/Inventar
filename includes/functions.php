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

// ─── GARANTIE-ENDE (ISO-Datum, für Sortierung) ─────────────────
function garantieEnde(array $g): ?string {
    if (empty($g['kaufdatum']) || empty($g['garantiezeit_monate'])) return null;
    try {
        $end = new DateTime($g['kaufdatum']);
        $end->modify('+' . (int)$g['garantiezeit_monate'] . ' months');
        return $end->format('Y-m-d');
    } catch (Exception $e) {
        return null;
    }
}

// ─── GERÄTE-LISTEN: gemeinsames SQL ────────────────────────────
// Liefert g.* plus aktuellen Raum (raum_id, raum_name, raum_etage) ohne N+1-Abfragen.
function geraeteListSql(): string {
    return "SELECT g.*, r.id AS raum_id, r.bezeichnung AS raum_name, r.etage AS raum_etage
            FROM geraete g
            LEFT JOIN raeume r ON r.id = (
                SELECT grh.raum_id FROM geraete_raum_historie grh
                WHERE grh.geraete_id = g.id AND grh.datum_bis IS NULL
                ORDER BY grh.datum_von DESC LIMIT 1
            )";
}

// Volltextsuche über alle relevanten Gerätefelder (inkl. Verkäufer, Paperless ASN, Belegnummer)
function geraeteSucheWhere(string $q, array &$params): string {
    $cols = [
        'g.bezeichnung', 'g.inventarnummer', 'g.seriennummer', 'g.geraetetyp',
        'g.verkaeufer', 'g.paperless_asn', 'g.belegnummer',
        'g.mac_adresse', 'g.ip_adresse', 'g.bemerkung',
        'r.bezeichnung', 'r.etage',
    ];
    $like = '%' . $q . '%';
    foreach ($cols as $_) $params[] = $like;
    return '(' . implode(' LIKE ? OR ', $cols) . ' LIKE ?)';
}

// ─── GERÄTE-SPALTEN (für Sortierung / Spaltenauswahl) ──────────
// key => [Label, Typ (text|num|date)]
function geraeteSpalten(): array {
    return [
        'inv'      => ['Inv.-Nr.',        'text'],
        'bez'      => ['Bezeichnung',     'text'],
        'typ'      => ['Typ',             'text'],
        'sn'       => ['Seriennr.',       'text'],
        'asn'      => ['Paperless ASN',   'text'],
        'beleg'    => ['Belegnr.',        'text'],
        'kauf'     => ['Kaufdatum',       'date'],
        'garmon'   => ['Garantie (Mon.)', 'num'],
        'garantie' => ['Garantie',        'date'],
        'verk'     => ['Verkäufer',       'text'],
        'mac'      => ['MAC-Adresse',     'text'],
        'ip'       => ['IP-Adresse',      'text'],
        'standort' => ['Standort',        'text'],
        'status'   => ['Status',          'text'],
        'ausg'     => ['Ausgemustert am', 'date'],
        'bem'      => ['Bemerkung',       'text'],
        'created'  => ['Angelegt',        'date'],
        'updated'  => ['Geändert',        'date'],
    ];
}

// <th>-Zeile; $sichtbar = standardmäßig sichtbare Spalten
function geraeteSpaltenKopf(array $sichtbar): string {
    $html = '';
    foreach (geraeteSpalten() as $key => [$label, $type]) {
        $html .= '<th data-col="' . $key . '" data-type="' . $type . '"'
               . (in_array($key, $sichtbar, true) ? '' : ' data-hidden')
               . '>' . e($label) . "</th>\n";
    }
    return $html;
}

function _td(string $html, ?string $sort = null, string $class = ''): string {
    return '<td' . ($class !== '' ? ' class="' . $class . '"' : '')
         . ($sort !== null ? ' data-sort="' . e($sort) . '"' : '')
         . '>' . $html . '</td>';
}

// Eine Zelle für Spalte $col eines Geräts (erwartet Zeile aus geraeteListSql())
function geraetZelle(string $col, array $g): string {
    $link  = 'geraete_detail.php?id=' . (int)$g['id'];
    $dash  = '<span class="text-muted small">–</span>';
    $txt   = fn($v) => ($v === null || $v === '') ? null : (string)$v;
    switch ($col) {
        case 'inv':
            return _td('<a href="' . $link . '" class="mono">' . e($g['inventarnummer']) . '</a>', $g['inventarnummer']);
        case 'bez':
            return _td('<a href="' . $link . '">' . e($g['bezeichnung']) . '</a>', $g['bezeichnung']);
        case 'typ':
            $v = $txt($g['geraetetyp']);
            return _td($v === null ? $dash : '<span class="text-muted small">' . e($v) . '</span>', $v ?? '');
        case 'sn': case 'asn': case 'beleg': case 'mac':
            $field = ['sn' => 'seriennummer', 'asn' => 'paperless_asn', 'beleg' => 'belegnummer', 'mac' => 'mac_adresse'][$col];
            $v = $txt($g[$field]);
            return _td($v === null ? '–' : e($v), $v ?? '', 'mono small');
        case 'verk':
            $v = $txt($g['verkaeufer']);
            return _td($v === null ? $dash : e($v), $v ?? '', 'small');
        case 'kauf': case 'ausg':
            $field = $col === 'kauf' ? 'kaufdatum' : 'ausgemustert_am';
            $v = $txt($g[$field]);
            return _td(fmtDate($v), $v ?? '', 'small');
        case 'created': case 'updated':
            $field = $col === 'created' ? 'created_at' : 'updated_at';
            $v = $txt($g[$field] ?? null);
            return _td(fmtDatetime($v), $v ?? '', 'small text-muted');
        case 'garmon':
            $m = (int)$g['garantiezeit_monate'];
            return _td($m ? (string)$m : '–', $m ? (string)$m : '', 'small');
        case 'garantie':
            $st = garantieStatus($g);
            if ($st === 'abgelaufen')     $h = '<span class="badge badge-gray">abgelaufen</span>';
            elseif ($st !== 'unbekannt')  $h = '<span class="badge badge-green">' . e($st) . '</span>';
            else                          $h = $dash;
            return _td($h, garantieEnde($g) ?? '');
        case 'ip':
            $v = $txt($g['ip_adresse']);
            if ($v === null || $v === '0.0.0.0') return _td('<span class="text-muted small">DHCP</span>', '');
            // IPv4 für korrekte Sortierung auffüllen
            $sort = preg_match('/^\d{1,3}(\.\d{1,3}){3}$/', $v)
                  ? implode('.', array_map(fn($p) => str_pad($p, 3, '0', STR_PAD_LEFT), explode('.', $v)))
                  : $v;
            return _td(e($v), $sort, 'mono small');
        case 'standort':
            if (!empty($g['raum_id'])) {
                $label = ($g['raum_etage'] !== '' && $g['raum_etage'] !== null ? $g['raum_etage'] . ' · ' : '') . $g['raum_name'];
                return _td('<a href="raum_detail.php?id=' . (int)$g['raum_id'] . '" class="badge badge-blue">' . e($label) . '</a>', $label);
            }
            return _td('<span class="badge badge-gray">📦 Lager</span>', 'Lager');
        case 'status':
            if ($g['defekt'])              return _td('<span class="badge badge-red">⚠ Defekt</span>', 'Defekt');
            if ($g['ausgemustert_am'])     return _td('<span class="badge badge-gray">Ausgemustert</span>', 'Ausgemustert');
            return _td('<span class="badge badge-green">Aktiv</span>', 'Aktiv');
        case 'bem':
            $v = $txt($g['bemerkung']);
            if ($v === null) return _td($dash, '');
            $short = mb_strlen($v) > 60 ? mb_substr($v, 0, 60) . '…' : $v;
            return '<td class="small text-muted" title="' . e($v) . '">' . e($short) . '</td>';
    }
    return '<td></td>';
}
