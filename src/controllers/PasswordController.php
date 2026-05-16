<?php
/**
 * glulando.de — Password Controller v1.0
 * Dedizierte Passwort-Änderung mit Sicherheits-Features:
 * - Verifiziert aktuelles Passwort
 * - Setzt neues Passwort (Argon2/bcrypt via Auth::hashPassword)
 * - Widerruft alle anderen Refresh-Tokens (Sicherheit: andere Devices ausloggen)
 * - Behält aktuelle Session aktiv (User bleibt eingeloggt)
 * - Audit-Log Eintrag
 *
 * Route: PATCH /api/v1/users/me/password
 * Body:  { current_password, new_password }
 */

namespace Glulando\Controllers;

use Glulando\Core\Auth;
use Glulando\Core\Database;
use Glulando\Core\Response;

class PasswordController
{
    private Auth $auth;
    private Database $db;

    public function __construct()
    {
        $this->auth = new Auth();
        $this->db = Database::getInstance();
    }

    public function change(array $params = []): void
    {
        $authUser = $GLOBALS['auth_user'] ?? null;
        if (!$authUser) { Response::error('Nicht autorisiert', 401); return; }

        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $current = (string)($input['current_password'] ?? '');
        $new = (string)($input['new_password'] ?? '');

        if ($current === '') { Response::error('Aktuelles Passwort ist erforderlich', 422); return; }
        if ($new === '') { Response::error('Neues Passwort ist erforderlich', 422); return; }
        if (strlen($new) < 8) { Response::error('Neues Passwort muss mindestens 8 Zeichen lang sein', 422); return; }
        if ($current === $new) { Response::error('Neues Passwort muss sich vom aktuellen unterscheiden', 422); return; }

        $user = $this->auth->getUserById((int)$authUser->sub);
        if (!$user) { Response::error('Benutzer nicht gefunden', 404); return; }

        if (!$this->auth->verifyPassword($current, $user->password)) {
            Response::error('Aktuelles Passwort ist falsch', 422);
            return;
        }

        // Passwort updaten
        $newHash = $this->auth->hashPassword($new);
        $this->db->execute("UPDATE users SET password = ? WHERE id = ?", [$newHash, $user->id]);

        // Sicherheit: Alle anderen Refresh-Tokens widerrufen (andere Devices ausloggen)
        // Aktuellen Token (aus Cookie) ausschliessen damit User selbst eingeloggt bleibt
        $currentRefresh = $_COOKIE['gl_refresh'] ?? null;
        if ($currentRefresh) {
            $currentHash = hash('sha256', $currentRefresh);
            $this->db->execute(
                "UPDATE refresh_tokens SET revoked = TRUE WHERE user_id = ? AND token != ? AND revoked = FALSE",
                [$user->id, $currentHash]
            );
        } else {
            // Kein Cookie vorhanden — alle widerrufen
            $this->auth->revokeAllUserTokens((int)$user->id);
        }

        // Audit-Log
        try {
            $this->db->insert(
                "INSERT INTO audit_log (admin_user_id, action, entity_type, entity_id, ip_address, created_at) VALUES (?, 'password_changed', 'user', ?, ?, NOW())",
                [$user->id, $user->id, $_SERVER['REMOTE_ADDR'] ?? null]
            );
        } catch (\Throwable $e) {
            error_log("[PasswordController] audit_log insert failed: " . $e->getMessage());
        }

        Response::success(['other_sessions_revoked' => true], 'Passwort erfolgreich geändert. Andere Geräte wurden abgemeldet.');
    }
}
