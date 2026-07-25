<?php
/**
 * glulando.de — Tool Promote Controller v1.0
 *
 * Veroeffentlicht ein generiertes Tool auf Knopfdruck als Feed-Post.
 * Muster uebernommen von AdminCoursePromoController v1.2 (Admin-Post,
 * space_id=NULL => Hauptfeed; expliziter Space wird validiert).
 *
 *   POST /api/v1/admin/tools/generated/{id}/promote
 *        Body: { content?: string, space_id?: int|null, ai_text?: bool }
 *   POST /api/v1/admin/tools/generated/{id}/promote-text
 *        -> { text } (KI-Vorschlag fuer den Feed-Post, wird NICHT gepostet)
 *
 * EU AI Act Art. 50: Wird der KI-Vorschlag uebernommen (ai_text=true), wird
 * is_ai_generated=1 gesetzt -> 🤖 KI-Badge im Feed.
 *
 * linked_type bleibt bewusst NULL: das ENUM der posts-Tabelle kennt keinen
 * Tool-Typ, und es gibt (noch) keine Tool-Karte im Feed-Renderer. Der Link
 * steht als absolute URL im Text.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiService;

class ToolPromoteController
{
    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    /** POST /api/v1/admin/tools/generated/{id}/promote */
    public function promote(array $params = []): void
    {
        $wid  = $this->wid();
        $uid  = $this->uid();
        $id   = (int)($params['id'] ?? 0);
        $tool = $this->tool($id, $wid);

        $in      = $this->json();
        $content = trim((string)($in['content'] ?? ''));
        if ($content === '') { $content = $this->defaultContent($tool); }
        if (mb_strlen($content) > 3000) { $content = mb_substr($content, 0, 3000); }

        $spaceId = null;
        if (isset($in['space_id']) && (int)$in['space_id'] > 0) {
            $spaceId = (int)$in['space_id'];
            $check = $this->db->queryOne(
                "SELECT id FROM community_spaces WHERE id = ? AND webapp_id = ?",
                [$spaceId, $wid]
            );
            if (!$check) { Response::error('Space nicht gefunden.', 422); return; }
        }

        $isAi = !empty($in['ai_text']) ? 1 : 0;

        $postId = (int)$this->db->insert(
            "INSERT INTO posts
                (webapp_id, space_id, user_id, content, media_type, is_ai_generated,
                 moderation_status, created_at, last_activity_at)
             VALUES (?, ?, ?, ?, 'none', ?, 'approved', NOW(), NOW())",
            [$wid, $spaceId, $uid, $content, $isAi]
        );

        Response::success(
            ['post_id' => $postId, 'space_id' => $spaceId],
            $spaceId ? 'Im Space veroeffentlicht.' : 'Im Community-Feed veroeffentlicht.',
            201
        );
    }

    /** POST /api/v1/admin/tools/generated/{id}/promote-text — KI-Vorschlag */
    public function promoteText(array $params = []): void
    {
        @set_time_limit(60);
        $wid  = $this->wid();
        $id   = (int)($params['id'] ?? 0);
        $tool = $this->tool($id, $wid);

        $ai     = new AiService();
        $model  = $ai->resolveModel($wid, 'coaching');
        $title  = (string)($tool->title ?? 'Tool');
        $desc   = (string)($tool->description ?? '');
        $url    = $this->toolUrl($tool);

        $system = "Du schreibst kurze, authentische Community-Posts fuer eine deutsche Online-Community. "
            . "Schreibe einen Feed-Post (max. 90 Woerter), der ein neues kostenloses Mini-Tool vorstellt. "
            . "Du-Ansprache, konkreter Nutzen im ersten Satz, 2-3 kurze Absaetze oder Stichpunkte, "
            . "am Ende eine klare Handlungsaufforderung mit dem Link. Kein Markdown, keine Hashtag-Flut "
            . "(max. 2 Emojis). Gib NUR den Post-Text aus.";
        $user = "Tool: {$title}\nBeschreibung: {$desc}\nLink: {$url}";

        try {
            $res = $ai->chat($system, [['role' => 'user', 'content' => $user]], $model, $wid, 0.7, 500);
        } catch (\Throwable $e) {
            error_log('[ToolPromote] KI-Fehler tool ' . $id . ': ' . $e->getMessage());
            Response::error('KI gerade nicht erreichbar. Du kannst den Text manuell schreiben.', 502);
            return;
        }

        $text = trim((string)($res['content'] ?? ''));
        if ($text === '') { $text = $this->defaultContent($tool); }
        if (!str_contains($text, $url)) { $text .= "\n\n" . $url; }

        Response::success(['text' => mb_substr($text, 0, 2000)]);
    }

    // ── Helpers ─────────────────────────────────────────────

    private function tool(int $id, int $wid): object
    {
        $t = $this->db->queryOne(
            "SELECT gt.id, gt.title, gt.description, gt.space_id, gt.is_paid, gt.price_eur,
                    gt.points_price, w.subdomain
             FROM generated_tools gt
             JOIN webapps w ON w.id = gt.webapp_id
             WHERE gt.id = ? AND gt.webapp_id = ? AND gt.status = 'active'",
            [$id, $wid]
        );
        if (!$t) { Response::error('Tool nicht gefunden.', 404); exit; }
        return $t;
    }

    /**
     * Zielt bewusst auf den Space (dort greifen Paywall + Punkte-Einloesung
     * sauber). Ohne Space-Zuordnung direkt auf die Tool-Seite.
     */
    private function toolUrl(object $tool): string
    {
        $sub = (string)($tool->subdomain ?: 'app');
        $base = 'https://' . rawurlencode($sub) . '.glulando.de';
        return !empty($tool->space_id)
            ? $base . '/dashboard?openSpace=' . (int)$tool->space_id
            : $base . '/tool/' . (int)$tool->id;
    }

    private function defaultContent(object $tool): string
    {
        $title = trim((string)($tool->title ?? 'Neues Tool'));
        $desc  = trim((string)($tool->description ?? ''));
        $pts   = isset($tool->points_price) ? (int)$tool->points_price : 0;

        $parts = ['🛠️ Neu: ' . $title];
        if ($desc !== '') { $parts[] = mb_substr($desc, 0, 200); }

        if (!empty($tool->is_paid) && !empty($tool->price_eur)) {
            $parts[] = 'Premium-Tool für ' . number_format((float)$tool->price_eur, 2, ',', '.') . ' €'
                . ($pts > 0 ? ' — oder für ' . $pts . ' Punkte freischalten.' : '.');
        } elseif ($pts > 0) {
            $parts[] = 'Schalte es mit ' . $pts . ' Punkten frei ⭐';
        } else {
            $parts[] = 'Kostenlos für alle Mitglieder.';
        }

        $parts[] = "\n👉 Hier ausprobieren: " . $this->toolUrl($tool);
        return implode("\n\n", $parts);
    }

    private function wid(): int
    {
        $w = (int)($GLOBALS['webapp_id'] ?? 0);
        if ($w <= 0) { Response::error('Webapp-Kontext fehlt.', 400); exit; }
        return $w;
    }

    private function uid(): int
    {
        $u  = $GLOBALS['auth_user'] ?? null;
        $id = (int)($u->id ?? $u->sub ?? 0);
        if ($id <= 0) { Response::error('Nicht autorisiert.', 401); exit; }
        return $id;
    }

    private function json(): array
    {
        return json_decode(file_get_contents('php://input'), true) ?: [];
    }
}
