<?php
/**
 * ProactiveAgentService v1.0
 * Der Agent meldet sich selbstaendig wenn der Admin/Member etwas tut.
 * 
 * Trigger-Events:
 *   funnel_created, funnel_published, funnel_low_score,
 *   page_published, webinar_created, course_created, vsl_created,
 *   credits_low, member_inactive, member_milestone,
 *   first_login, post_created, checkout_abandoned
 *
 * Aufruf: ProactiveAgentService::trigger('funnel_created', $userId, $wid, $ctx)
 * Delivery: Agent-Bubble pollt /api/v1/agent/proactive/pending
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class ProactiveAgentService
{
    /**
     * Queues a proactive agent message for the user.
     * Returns message ID or null if suppressed.
     */
    public static function trigger(string $event, int $userId, int $webappId, array $context = []): ?int
    {
        $db = Database::getInstance();

        // Cooldown: max 1 message per event per user per 6h
        $recent = $db->queryOne(
            "SELECT id FROM agent_proactive_queue 
             WHERE user_id = ? AND trigger_event = ? AND created_at > DATE_SUB(NOW(), INTERVAL 6 HOUR)
             LIMIT 1",
            [$userId, $event]
        );
        if ($recent) return null;

        // Max 3 undelivered messages per user (don't spam)
        $pending = $db->queryOne(
            "SELECT COUNT(*) as cnt FROM agent_proactive_queue 
             WHERE user_id = ? AND delivered = 0", [$userId]
        );
        if (($pending->cnt ?? 0) >= 3) return null;

        $msg = self::buildMessage($event, $context, $webappId);
        if (!$msg) return null;

        $id = $db->insert(
            "INSERT INTO agent_proactive_queue (webapp_id, user_id, trigger_event, message, context_json, priority)
             VALUES (?, ?, ?, ?, ?, ?)",
            [$webappId, $userId, $event, $msg['text'], json_encode($context), $msg['priority'] ?? 5]
        );

        // Push-Notification senden (kurze Version)
        self::sendPush($userId, $msg['push'] ?? $msg['text'], $msg['url'] ?? null);

        return $id;
    }

    /**
     * Pending messages fuer Agent-Bubble abrufen.
     */
    public static function getPending(int $userId): array
    {
        $db = Database::getInstance();
        return $db->query(
            "SELECT id, trigger_event, message, context_json, priority, created_at
             FROM agent_proactive_queue
             WHERE user_id = ? AND delivered = 0
             ORDER BY priority DESC, created_at ASC LIMIT 3",
            [$userId]
        );
    }

    /**
     * Message als delivered markieren.
     */
    public static function markDelivered(int $msgId, int $userId): void
    {
        $db = Database::getInstance();
        $db->execute(
            "UPDATE agent_proactive_queue SET delivered = 1, delivered_at = NOW()
             WHERE id = ? AND user_id = ?",
            [$msgId, $userId]
        );
    }

    /**
     * Baut die Nachricht basierend auf Event-Typ.
     */
    private static function buildMessage(string $event, array $ctx, int $wid): ?array
    {
        $title = $ctx['title'] ?? '';
        $name = $ctx['name'] ?? '';

        return match ($event) {
            // ── Admin Funnel Events ──
            'funnel_created' => [
                'text' => "Du hast den Funnel \"{$title}\" erstellt — super! Soll ich dir helfen die Steps aufzubauen? Ich kann Opt-in Seiten, E-Mail-Sequenzen und Checkout-Pages vorschlagen.",
                'push' => "Funnel \"{$title}\" erstellt — ich helfe beim Aufbau!",
                'url' => '/admin/funnels', 'priority' => 7,
            ],
            'funnel_published' => [
                'text' => "Dein Funnel \"{$title}\" ist jetzt live! Ich ueberwache die Performance und melde mich wenn ich Optimierungspotenzial sehe. Tipp: Teile den Link in deiner Community.",
                'push' => "Funnel \"{$title}\" ist live!",
                'url' => '/admin/funnels', 'priority' => 6,
            ],
            'funnel_low_score' => [
                'text' => "Dein Funnel \"{$title}\" hat einen Health-Score von nur {$ctx['score']}/100. Hauptproblem: {$ctx['issue']}. Soll ich Verbesserungsvorschlaege machen?",
                'push' => "Funnel \"{$title}\" braucht Aufmerksamkeit (Score: {$ctx['score']})",
                'url' => '/admin/funnels', 'priority' => 8,
            ],

            // ── Admin Content Events ──
            'page_published' => [
                'text' => "Deine Seite \"{$title}\" ist veroeffentlicht! Soll ich die Conversion-Elemente pruefen? Ich kann Headline, CTA und Social Proof analysieren.",
                'push' => "Seite \"{$title}\" live — soll ich sie analysieren?",
                'url' => '/admin/landing-pages', 'priority' => 5,
            ],
            'webinar_created' => [
                'text' => "Neues Webinar \"{$title}\" angelegt! Soll ich eine E-Mail-Serie erstellen? Bewaehrt: Einladung, Erinnerung 24h, Erinnerung 1h, Replay, Follow-up.",
                'push' => "Webinar erstellt — E-Mail-Serie noetig?",
                'url' => '/admin/webinars', 'priority' => 7,
            ],
            'course_created' => [
                'text' => "Kurs \"{$title}\" erstellt! Tipp: Erstelle eine Salespage mit dem Page Builder und verknuepfe sie im Funnel fuer maximale Conversion.",
                'push' => "Kurs erstellt — Salespage fehlt noch!",
                'url' => '/admin/courses', 'priority' => 5,
            ],
            'vsl_created' => [
                'text' => "VSL \"{$title}\" erstellt! Fuer beste Ergebnisse: Baue einen Funnel mit Opt-in vor dem VSL und einem Checkout danach.",
                'push' => "VSL erstellt — Funnel-Tipp verfuegbar",
                'url' => '/admin/vsls', 'priority' => 5,
            ],

            // ── Credits ──
            'credits_low' => [
                'text' => "Dein Credit-Guthaben ist niedrig ({$ctx['balance']} Credits). Damit deine KI-Features und Funnels weiterlaufen, solltest du Credits nachkaufen.",
                'push' => "Nur noch {$ctx['balance']} Credits uebrig!",
                'url' => '/admin/credits', 'priority' => 9,
            ],

            // ── Member Events ──
            'member_inactive' => [
                'text' => "Hey {$name}, ich habe dich vermisst! Es gibt neue Inhalte seit deinem letzten Besuch. Schau mal rein — ich helfe dir beim naechsten Schritt.",
                'push' => "Wir vermissen dich! Neue Inhalte warten.",
                'priority' => 4,
            ],
            'member_milestone' => [
                'text' => "Glueckwunsch {$name}! {$ctx['achievement']} — das ist ein echter Meilenstein. Weiter so!",
                'push' => "Meilenstein erreicht: {$ctx['achievement']}",
                'priority' => 6,
            ],
            'member_course_complete' => [
                'text' => "Wow {$name}, du hast den Kurs \"{$title}\" abgeschlossen! Was willst du als naechstes anpacken? Ich kann dir basierend auf deinem Fortschritt etwas empfehlen.",
                'push' => "Kurs abgeschlossen — was kommt als naechstes?",
                'priority' => 7,
            ],
            'first_login' => [
                'text' => "Willkommen! Ich bin dein persoenlicher KI-Coach. Ich helfe dir bei allem — von Kursen ueber Fragen bis hin zu deinen Zielen. Frag mich einfach!",
                'push' => "Dein KI-Coach ist bereit!",
                'priority' => 8,
            ],
            'post_created' => [
                'text' => "Guter Post! Tipp: Posts mit Fragen bekommen 3x mehr Kommentare. Soll ich dir helfen, eine Diskussionsfrage zu formulieren?",
                'push' => "Post veroeffentlicht — Engagement-Tipp",
                'priority' => 3,
            ],

            default => null,
        };
    }

    private static function sendPush(int $userId, string $message, ?string $url): void
    {
        try {
            $push = new PushService();
            $push->sendToUser($userId, 'KI-Coach', $message, $url);
        } catch (\Throwable $e) { /* silent */ }
    }
}
