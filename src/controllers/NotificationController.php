<?php
/**
 * glulando.de — Notification Controller
 * Block 6: In-App Notifications + E-Mail-Trigger.
 *
 * Endpunkte:
 * - GET    /notifications                → Notifications laden (paginiert)
 * - PATCH  /notifications/{id}/read      → Als gelesen markieren
 * - POST   /notifications/read-all       → Alle als gelesen markieren
 * - GET    /notifications/unread-count    → Ungelesene Anzahl
 *
 * Trigger-Endpunkte (Admin/System):
 * - POST   /admin/mail/welcome           → Willkommens-E-Mail manuell senden
 * - POST   /admin/mail/nurture           → Nurture-Sequenz triggern (Cronjob)
 * - POST   /admin/mail/credit-warning    → Credit-Warnung triggern (Cronjob)
 * - POST   /admin/mail/re-engage         → Re-Engagement triggern (Cronjob)
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\MailService;
use Glulando\Services\CreditService;

class NotificationController
{
    private Database $db;
    private MailService $mail;
    private CreditService $credits;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->mail = new MailService();
        $this->credits = new CreditService();
    }

    // ─── In-App Notifications ───────────────────────────────

    /**
     * GET /api/v1/notifications?page=1&limit=20
     */
    public function index(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);

        $page = max(1, (int) ($_GET['page'] ?? 1));
        $limit = min((int) ($_GET['limit'] ?? 20), 50);
        $offset = ($page - 1) * $limit;

        $total = $this->db->queryOne(
            "SELECT COUNT(*) as cnt FROM notifications WHERE user_id = ? AND webapp_id = ?",
            [$user->sub, $webapp->id]
        );

        $rows = $this->db->query(
            "SELECT id, type, title, message, link, is_read, created_at
             FROM notifications
             WHERE user_id = ? AND webapp_id = ?
             ORDER BY created_at DESC
             LIMIT ? OFFSET ?",
            [$user->sub, $webapp->id, $limit, $offset]
        );

        $items = array_map(fn($r) => [
            'id'         => $r->id,
            'type'       => $r->type,
            'title'      => $r->title,
            'message'    => $r->message,
            'link'       => $r->link,
            'is_read'    => (bool) $r->is_read,
            'created_at' => $r->created_at,
        ], $rows);

        Response::success([
            'notifications' => $items,
            'pagination'    => [
                'page'        => $page,
                'limit'       => $limit,
                'total'       => (int) $total->cnt,
                'total_pages' => ceil((int) $total->cnt / $limit),
            ],
        ]);
    }

    /**
     * PATCH /api/v1/notifications/{id}/read
     */
    public function markRead(array $params): void
    {
        $user = $this->getAuthUser();
        $id = (int) ($params['id'] ?? 0);

        $this->db->execute(
            "UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?",
            [$id, $user->sub]
        );

        Response::success(null, 'Als gelesen markiert.');
    }

    /**
     * POST /api/v1/notifications/read-all
     */
    public function markAllRead(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);

        $updated = $this->db->execute(
            "UPDATE notifications SET is_read = 1 WHERE user_id = ? AND webapp_id = ? AND is_read = 0",
            [$user->sub, $webapp->id]
        );

        Response::success(['updated' => $updated], 'Alle als gelesen markiert.');
    }

    /**
     * GET /api/v1/notifications/unread-count
     */
    public function unreadCount(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);

        $count = $this->db->queryOne(
            "SELECT COUNT(*) as cnt FROM notifications WHERE user_id = ? AND webapp_id = ? AND is_read = 0",
            [$user->sub, $webapp->id]
        );

        Response::success([
            'unread' => (int) $count->cnt,
        ]);
    }

    // ─── Admin E-Mail Trigger ───────────────────────────────

    /**
     * POST /api/v1/admin/mail/welcome
     * Body: { "user_id": 5 }
     */
    public function sendWelcome(array $params): void
    {
        $input = $this->getJsonInput();
        $userId = (int) ($input['user_id'] ?? 0);

        if (!$userId) {
            Response::error('user_id ist erforderlich.', 422);
        }

        $user = $this->db->queryOne("SELECT id, email, name FROM users WHERE id = ?", [$userId]);
        if (!$user) {
            Response::error('User nicht gefunden.', 404);
        }

        $sent = $this->mail->sendWelcome($user->email, $user->name);

        Response::success([
            'sent'  => $sent,
            'email' => $user->email,
        ], $sent ? 'Willkommens-E-Mail gesendet.' : 'Fehler beim Senden (Mailjet nicht konfiguriert?).');
    }

    /**
     * POST /api/v1/admin/mail/nurture
     * Triggert Nurture-E-Mails für alle fälligen User.
     * Gedacht für Cronjob: curl -X POST .../admin/mail/nurture
     */
    public function triggerNurture(array $params): void
    {
        $webapp = $this->db->queryOne("SELECT id FROM webapps WHERE status = 'active' LIMIT 1");
        if (!$webapp) {
            Response::error('Keine aktive WebApp.', 500);
        }

        $sent = 0;
        $errors = 0;

        // Tag 1, 2, 3, 5, 7 nach Registrierung
        $nurtureDays = [1, 2, 3, 5, 7];

        foreach ($nurtureDays as $day) {
            // User die vor genau $day Tagen registriert wurden
            $users = $this->db->query(
                "SELECT u.id, u.email, u.name, uip.niche
                 FROM users u
                 LEFT JOIN user_intent_profiles uip ON uip.user_id = u.id
                 WHERE u.tenant_id = (SELECT tenant_id FROM webapps WHERE id = ?)
                   AND DATE(u.created_at) = DATE(NOW() - INTERVAL ? DAY)
                   AND u.role != 'superadmin'",
                [$webapp->id, $day]
            );

            foreach ($users as $u) {
                $success = $this->mail->sendNurture($u->email, $u->name, $day, $u->niche ?? '');
                if ($success) {
                    $sent++;
                    // Notification erstellen
                    $this->createNotification(
                        $u->id, $webapp->id, 'nurture',
                        "Tag {$day}: Neuer Tipp für dich",
                        "Schau in deine E-Mails — dein Coach hat einen neuen Tipp für Tag {$day}.",
                        '/chat'
                    );
                } else {
                    $errors++;
                }
            }
        }

        Response::success([
            'sent'   => $sent,
            'errors' => $errors,
            'mailjet_configured' => $this->mail->isConfigured(),
        ], "{$sent} Nurture-E-Mails versendet.");
    }

    /**
     * POST /api/v1/admin/mail/credit-warning
     * Warnt User mit weniger als 10 Credits.
     */
    public function triggerCreditWarning(array $params): void
    {
        $webapp = $this->db->queryOne("SELECT id FROM webapps WHERE status = 'active' LIMIT 1");
        if (!$webapp) {
            Response::error('Keine aktive WebApp.', 500);
        }

        $users = $this->db->query(
            "SELECT u.id, u.email, u.name, uc.balance
             FROM users u
             JOIN user_credits uc ON uc.user_id = u.id AND uc.webapp_id = ?
             WHERE uc.balance > 0 AND uc.balance < 10
               AND u.role != 'superadmin'",
            [$webapp->id]
        );

        $sent = 0;
        foreach ($users as $u) {
            $success = $this->mail->sendCreditWarning($u->email, $u->name, (int) $u->balance);
            if ($success) {
                $sent++;
                $this->createNotification(
                    $u->id, $webapp->id, 'credit_warning',
                    "Nur noch {$u->balance} Credits übrig",
                    "Lade Credits nach, damit dein Coach weiterarbeiten kann.",
                    '/credits'
                );
            }
        }

        Response::success(['sent' => $sent], "{$sent} Credit-Warnungen versendet.");
    }

    /**
     * POST /api/v1/admin/mail/re-engage
     * E-Mail an User die > 7 Tage inaktiv sind.
     */
    public function triggerReEngage(array $params): void
    {
        $webapp = $this->db->queryOne("SELECT id FROM webapps WHERE status = 'active' LIMIT 1");
        if (!$webapp) {
            Response::error('Keine aktive WebApp.', 500);
        }

        // User die sich vor > 7 Tagen zuletzt eingeloggt haben
        $users = $this->db->query(
            "SELECT u.id, u.email, u.name, u.last_login_at
             FROM users u
             WHERE u.tenant_id = (SELECT tenant_id FROM webapps WHERE id = ?)
               AND u.last_login_at IS NOT NULL
               AND u.last_login_at < NOW() - INTERVAL 7 DAY
               AND u.last_login_at > NOW() - INTERVAL 30 DAY
               AND u.role != 'superadmin'",
            [$webapp->id]
        );

        $sent = 0;
        foreach ($users as $u) {
            $success = $this->mail->sendReEngagement($u->email, $u->name, $u->last_login_at ?? '');
            if ($success) {
                $sent++;
                $this->createNotification(
                    $u->id, $webapp->id, 're_engagement',
                    "Dein Coach wartet auf dich",
                    "Es sind 7 Tage vergangen — dein Fortschritt ist gespeichert.",
                    '/chat'
                );
            }
        }

        Response::success(['sent' => $sent], "{$sent} Re-Engagement-E-Mails versendet.");
    }

    // ─── Helpers ────────────────────────────────────────────

    /**
     * In-App Notification erstellen.
     */
    private function createNotification(int $userId, int $webappId, string $type, string $title, string $message, string $link = ''): void
    {
        $this->db->insert(
            "INSERT INTO notifications (user_id, webapp_id, type, title, message, link, is_read, created_at)
             VALUES (?, ?, ?, ?, ?, ?, 0, NOW())",
            [$userId, $webappId, $type, $title, $message, $link]
        );
    }

    private function getAuthUser(): object
    {
        $authUser = $GLOBALS['auth_user'] ?? null;
        if (!$authUser) { Response::error('Nicht autorisiert', 401); exit; }
        return $authUser;
    }

    private function getWebApp(object $user): object
    {
        $webapp = $this->db->queryOne(
            "SELECT w.id, w.tenant_id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id WHERE u.id = ? AND w.status = 'active' LIMIT 1",
            [$user->sub]
        );
        if (!$webapp) { Response::error('Keine aktive WebApp gefunden.', 404); exit; }
        return $webapp;
    }

    private function getJsonInput(): array
    {
        return json_decode(file_get_contents('php://input'), true) ?: [];
    }
}
