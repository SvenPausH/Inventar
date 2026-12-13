<?php
// ============================================================
//  Authentifizierung
// ============================================================
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/functions.php';

/**
 * Wird von jeder geschützten Seite aufgerufen.
 * Leitet zur Login-Seite weiter wenn nicht eingeloggt.
 * Erstellt automatisch admin/admin wenn noch kein Benutzer existiert.
 */
function requireLogin(): void {
    ensureAdminExists();

    if (empty($_SESSION['user_id'])) {
        $target = $_SERVER['REQUEST_URI'] ?? '';
        $redir  = $target ? '?redirect=' . urlencode($target) : '';
        header('Location: ' . BASE_URL . '/login.php' . $redir);
        exit;
    }
}

/**
 * Gibt den aktuell eingeloggten Benutzer zurück (gecacht in Session).
 */
function currentUser(): ?array {
    if (empty($_SESSION['user_id'])) return null;
    // Daten bereits in Session gecacht?
    if (!empty($_SESSION['user_data'])) return $_SESSION['user_data'];
    try {
        $pdo  = getDB();
        $stmt = $pdo->prepare('SELECT * FROM users WHERE id = ? AND active = 1');
        $stmt->execute([$_SESSION['user_id']]);
        $user = $stmt->fetch();
        if ($user) {
            unset($user['password_hash']); // Passwort nie im Speicher halten
            $_SESSION['user_data'] = $user;
            return $user;
        }
    } catch (Exception $e) {}
    return null;
}

/**
 * Ist der aktuelle Benutzer ein Admin?
 */
function isUserAdmin(): bool {
    $u = currentUser();
    return $u && $u['role'] === 'admin';
}

/**
 * Legt admin/admin an wenn noch keine Benutzer vorhanden sind.
 */
function ensureAdminExists(): void {
    try {
        $pdo  = getDB();
        $cnt  = $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
        if ((int)$cnt === 0) {
            $pdo->prepare(
                'INSERT INTO users (username, password_hash, display_name, role, active)
                 VALUES (?, ?, ?, ?, 1)'
            )->execute([
                'admin',
                password_hash('admin', PASSWORD_DEFAULT),
                'Administrator',
                'admin'
            ]);
        }
    } catch (Exception $e) {
        // Tabelle existiert noch nicht → install.php aufrufen
    }
}

/**
 * Login versuchen. Gibt User-Array zurück oder null.
 */
function attemptLogin(string $username, string $password): ?array {
    try {
        $pdo  = getDB();
        $stmt = $pdo->prepare('SELECT * FROM users WHERE username = ? AND active = 1');
        $stmt->execute([trim($username)]);
        $user = $stmt->fetch();
        if ($user && password_verify($password, $user['password_hash'])) {
            // last_login aktualisieren
            $pdo->prepare('UPDATE users SET last_login = NOW() WHERE id = ?')
                ->execute([$user['id']]);
            unset($user['password_hash']);
            return $user;
        }
    } catch (Exception $e) {}
    return null;
}
