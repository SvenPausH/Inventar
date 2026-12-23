<?php
// ============================================================
//  SSO: OAuth2 / OpenID Connect (Authorization Code + PKCE)
//  Gleiche Regeln und Einstellungsnamen wie in Azulejo.
//  Die Benutzerdaten kommen vom Userinfo-Endpunkt, denn
//  EGroupware bietet kein Discovery-Dokument.
// ============================================================
require_once __DIR__ . '/auth.php';

/** Einstellung aus config.php (Konstante) oder Umgebungsvariable (Docker). */
function ssoEnv(string $name, string $default = ''): string {
    $v = defined($name) ? constant($name) : getenv($name);
    if (is_bool($v) && defined($name)) $v = $v ? 'true' : 'false';
    return $v === false || $v === null || $v === '' ? $default : trim((string)$v);
}

function ssoBool(string $name, bool $default): bool {
    $v = strtolower(ssoEnv($name, $default ? 'true' : 'false'));
    return in_array($v, ['1', 'true', 'yes', 'on'], true);
}

function ssoConfig(): array {
    static $c = null;
    if ($c !== null) return $c;
    $egw  = rtrim(ssoEnv('OIDC_EGROUPWARE_URL'), '/');
    $base = $egw !== '' ? $egw . '/openid/endpoint.php' : '';
    $url  = rtrim(ssoEnv('PUBLIC_URL'), '/');
    $c = [
        'name'          => ssoEnv('OIDC_NAME', 'EGroupware'),
        'auth_url'      => ssoEnv('OIDC_AUTH_URL',     $base ? $base . '/authorize'    : ''),
        'token_url'     => ssoEnv('OIDC_TOKEN_URL',    $base ? $base . '/access_token' : ''),
        'userinfo_url'  => ssoEnv('OIDC_USERINFO_URL', $base ? $base . '/userinfo'     : ''),
        'client_id'     => ssoEnv('OIDC_CLIENT_ID'),
        'client_secret' => ssoEnv('OIDC_CLIENT_SECRET'),
        'redirect_url'  => ssoEnv('OIDC_REDIRECT_URL', $url ? $url . '/sso.php' : ''),
        'scopes'        => preg_split('/[\s,]+/', ssoEnv('OIDC_SCOPES', 'openid,profile,email'), -1, PREG_SPLIT_NO_EMPTY),
        'username_claim'=> ssoEnv('OIDC_USERNAME_CLAIM', 'preferred_username'),
        'groups_claim'  => ssoEnv('OIDC_GROUPS_CLAIM', 'groups'),
        'admin_group'   => ssoEnv('OIDC_ADMIN_GROUP'),
        'auto_create'   => ssoBool('OIDC_AUTO_CREATE', true),
        'link_email'    => ssoBool('OIDC_LINK_EMAIL', true),
        'link_username' => ssoBool('OIDC_LINK_USERNAME', true),
    ];
    return $c;
}

function ssoEnabled(): bool {
    $c = ssoConfig();
    return $c['client_id'] !== '' && $c['auth_url'] !== '' && $c['token_url'] !== ''
        && $c['userinfo_url'] !== '' && $c['redirect_url'] !== '';
}

/** Ergänzt die Spalte users.oidc_sub in bestehenden Datenbanken. */
function ensureSsoSchema(PDO $pdo): void {
    if ($pdo->query("SHOW COLUMNS FROM users LIKE 'oidc_sub'")->fetch()) return;
    try {
        $pdo->exec('ALTER TABLE users ADD COLUMN oidc_sub VARCHAR(255)
                    CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL UNIQUE');
    } catch (PDOException $e) {
        // 1060 = Spalte wurde gleichzeitig von einem anderen Aufruf angelegt
        if ((int)($e->errorInfo[1] ?? 0) !== 1060) throw $e;
    }
}

function ssoRandom(int $bytes = 32): string {
    return rtrim(strtr(base64_encode(random_bytes($bytes)), '+/', '-_'), '=');
}

/** Startet die Anmeldung und liefert die Adresse beim SSO-Server. */
function ssoStart(string $redirect): string {
    $c = ssoConfig();
    $flow = ['state' => ssoRandom(), 'verifier' => ssoRandom(48), 'redirect' => $redirect, 'time' => time()];
    $_SESSION['sso_flow'] = $flow;
    $challenge = rtrim(strtr(base64_encode(hash('sha256', $flow['verifier'], true)), '+/', '-_'), '=');
    $query = http_build_query([
        'response_type'         => 'code',
        'client_id'             => $c['client_id'],
        'redirect_uri'          => $c['redirect_url'],
        'scope'                 => implode(' ', $c['scopes']),
        'state'                 => $flow['state'],
        'nonce'                 => ssoRandom(16),
        'code_challenge'        => $challenge,
        'code_challenge_method' => 'S256',
    ], '', '&', PHP_QUERY_RFC3986);
    return $c['auth_url'] . (str_contains($c['auth_url'], '?') ? '&' : '?') . $query;
}

/** HTTP-Aufruf mit JSON-Antwort. Folgt bewusst keinen Weiterleitungen. */
function ssoHttp(string $url, array $headers = [], ?array $post = null): array {
    $http = [
        'method'          => $post === null ? 'GET' : 'POST',
        'header'          => array_merge(['Accept: application/json'], $headers),
        'timeout'         => 10,
        'ignore_errors'   => true,
        'follow_location' => 0,
    ];
    if ($post !== null) {
        $http['header'][] = 'Content-Type: application/x-www-form-urlencoded';
        $http['content']  = http_build_query($post);
    }
    $body = @file_get_contents($url, false, stream_context_create(['http' => $http]), 0, 1 << 20);
    if ($body === false) {
        throw new RuntimeException('keine Verbindung: ' . (error_get_last()['message'] ?? 'unbekannt'));
    }
    preg_match('~^HTTP/\S+ (\d{3})~', $http_response_header[0] ?? '', $m);
    $status = (int)($m[1] ?? 0);
    $data = json_decode($body, true);
    if ($status !== 200) {
        $err = is_array($data) && is_string($data['error'] ?? null) ? ' (' . $data['error'] . ')' : '';
        throw new RuntimeException('HTTP ' . $status . $err);
    }
    if (!is_array($data)) throw new RuntimeException('Antwort ist kein JSON');
    return $data;
}

/** Verarbeitet die Rückkehr vom SSO-Server. Liefert [Benutzer, Weiterleitungsziel]. */
function ssoFinish(array $query): array {
    $c    = ssoConfig();
    $flow = $_SESSION['sso_flow'] ?? null;
    unset($_SESSION['sso_flow']);      // jeder Versuch gilt nur einmal
    $state = $query['state'] ?? '';
    if (!is_array($flow) || !is_string($state) || !hash_equals($flow['state'], $state) || time() - $flow['time'] > 600) {
        throw new RuntimeException('state ungültig oder abgelaufen');
    }
    if (isset($query['error'])) {
        throw new RuntimeException('SSO-Server meldet: ' . json_encode($query['error']));
    }
    if (!is_string($query['code'] ?? null) || $query['code'] === '') {
        throw new RuntimeException('kein code erhalten');
    }
    $token = ssoHttp($c['token_url'], [], [
        'grant_type'    => 'authorization_code',
        'code'          => $query['code'],
        'redirect_uri'  => $c['redirect_url'],
        'client_id'     => $c['client_id'],
        'client_secret' => $c['client_secret'],
        'code_verifier' => $flow['verifier'],
    ]);
    if (!is_string($token['access_token'] ?? null) || $token['access_token'] === '') {
        throw new RuntimeException('kein access_token erhalten');
    }
    $claims = ssoHttp($c['userinfo_url'], ['Authorization: Bearer ' . $token['access_token']]);
    return [ssoUpsertUser(getDB(), $claims), $flow['redirect']];
}

function ssoClaim(array $claims, string ...$keys): string {
    foreach ($keys as $k) {
        $v = $claims[$k] ?? null;
        if (is_scalar($v) && !is_bool($v) && trim((string)$v) !== '') return trim((string)$v);
    }
    return '';
}

/** Gruppenliste oder null, wenn der SSO-Server keine Gruppen schickt. */
function ssoGroups(array $claims, string $key): ?array {
    $v = $claims[$key] ?? null;
    if (is_string($v)) $v = explode(',', $v);
    if (!is_array($v)) return null;
    return array_values(array_map(fn($g) => trim((string)$g), array_filter($v, 'is_scalar')));
}

/** Darf die E-Mail-Adresse zum Verknüpfen benutzt werden? */
function ssoEmailUsable(array $claims): bool {
    // Fehlt die Angabe (EGroupware), wird dem selbst eingetragenen Server vertraut.
    if (!array_key_exists('email_verified', $claims)) return true;
    return in_array($claims['email_verified'], [true, 1, '1', 'true'], true);
}

/** Sucht beim ersten SSO-Login ein vorhandenes, noch nicht verknüpftes Konto. */
function ssoFindLinkable(PDO $pdo, array $claims, string $email): ?int {
    $c = ssoConfig();
    if ($c['link_email'] && $email !== '' && ssoEmailUsable($claims)) {
        $st = $pdo->prepare('SELECT id, oidc_sub FROM users WHERE TRIM(email) = ?');
        $st->execute([$email]);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows) === 1 && $rows[0]['oidc_sub'] === null) return (int)$rows[0]['id'];
        if ($rows) error_log('sso: nicht per E-Mail verknüpft, Adresse ist mehrfach vergeben oder schon verknüpft');
    }
    $name = ssoClaim($claims, $c['username_claim'], 'preferred_username');
    if ($c['link_username'] && $name !== '') {
        $st = $pdo->prepare('SELECT id, role, email FROM users WHERE username = ? AND oidc_sub IS NULL');
        $st->execute([$name]);
        if ($row = $st->fetch(PDO::FETCH_ASSOC)) {
            $old = trim((string)$row['email']);
            if ($row['role'] === 'admin') {
                error_log('sso: nicht per Benutzername verknüpft, das Konto ist Administrator');
            } elseif ($old !== '' && $email !== '' && mb_strtolower($old) !== mb_strtolower($email)) {
                error_log('sso: nicht per Benutzername verknüpft, andere E-Mail-Adresse');
            } else {
                return (int)$row['id'];
            }
        }
    }
    return null;
}

/** Findet oder erstellt das lokale Konto und gleicht Name, E-Mail und Rolle ab. */
function ssoUpsertUser(PDO $pdo, array $claims): array {
    $c   = ssoConfig();
    $sub = ssoClaim($claims, 'sub');
    if ($sub === '' || strlen($sub) > 255) throw new RuntimeException('keine gültige Benutzer-ID (sub) erhalten');
    $display = mb_substr(ssoClaim($claims, 'name', 'given_name'), 0, 150);
    $email   = ssoClaim($claims, 'email');
    if (mb_strlen($email) > 255) $email = '';

    ensureSsoSchema($pdo);   // vor der Transaktion: ALTER TABLE beendet sie sonst
    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare('SELECT id FROM users WHERE oidc_sub = ?');
        $st->execute([$sub]);
        $id  = $st->fetchColumn();
        $how = 'bekanntes SSO-Konto';
        if ($id === false) {
            $id = ssoFindLinkable($pdo, $claims, $email);
            if ($id !== null) {
                $how = 'vorhandenes Konto verknüpft';
                $pdo->prepare('UPDATE users SET oidc_sub = ? WHERE id = ?')->execute([$sub, $id]);
            } else {
                if (!$c['auto_create']) throw new RuntimeException('Benutzer unbekannt und OIDC_AUTO_CREATE=false');
                $how  = 'neues Konto';
                $name = mb_substr(ssoClaim($claims, $c['username_claim'], 'preferred_username', 'email', 'sub'), 0, 70);
                $chk  = $pdo->prepare('SELECT COUNT(*) FROM users WHERE username = ?');
                for ($try = $name, $i = 2; ; $try = $name . '-' . $i++) {
                    $chk->execute([$try]);
                    if ((int)$chk->fetchColumn() === 0) break;
                }
                // Zufallspasswort: Anmeldung zunächst nur per SSO möglich
                $pdo->prepare('INSERT INTO users (username, password_hash, display_name, email, role, active, oidc_sub)
                               VALUES (?, ?, ?, ?, \'user\', 1, ?)')
                    ->execute([$try, password_hash(ssoRandom(), PASSWORD_DEFAULT), $display, $email, $sub]);
                $id = (int)$pdo->lastInsertId();
            }
        }
        $pdo->prepare("UPDATE users SET display_name = COALESCE(NULLIF(?, ''), display_name),
                              email = COALESCE(NULLIF(?, ''), email) WHERE id = ?")
            ->execute([$display, $email, $id]);

        $groups = ssoGroups($claims, $c['groups_claim']);
        if ($groups !== null && $c['admin_group'] !== '') {
            $isAdmin = in_array(mb_strtolower($c['admin_group']), array_map('mb_strtolower', $groups), true);
            $pdo->prepare('UPDATE users SET role = ? WHERE id = ?')->execute([$isAdmin ? 'admin' : 'user', $id]);
        }
        $pdo->prepare('UPDATE users SET last_login = NOW() WHERE id = ? AND active = 1')->execute([$id]);
        $st = $pdo->prepare('SELECT * FROM users WHERE id = ?');
        $st->execute([$id]);
        $user = $st->fetch(PDO::FETCH_ASSOC);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
    error_log('sso: Login ' . json_encode($user['username'], JSON_UNESCAPED_UNICODE) . " ($how), erhaltene Felder: "
        . json_encode(array_keys($claims)) . ($groups === null ? ', keine Gruppen' : ', Gruppen erhalten'));
    return $user;
}
