<?php
/**
 * glulando.de — TargetedExpertReplyService v1.3
 *
 * v1.3 (2026-06-07): KI-Experten kennen + verlinken jetzt echte PDF-Resources
 *      auch bei gezielten @-Mention-Antworten (AutoReply-Queue mit
 *      target_fake_member_id).
 *      1) + AntiHallucinationGuard::block() im Prompt -> echte /resources/{id}-PDFs
 *         (aus /admin/courses -> pdf_resources, is_public=1) + Kurse + Affiliates.
 *      2) AdvertLabelEnforcer::enforce() mit $webappId -> v1.3/v1.4
 *         autoLinkNamedResources(): genannter Resource-Titel ohne Link wird
 *         automatisch verlinkt (kein toter PDF-Verweis + Werbe-Label).
 * v1.2 (2026-05-30): + CommunityEventContextService. Bei Event-/Termin-Fragen
 *      (auch per @-Mention) bekommt der Experte echte Kalenderdaten -> keine
 *      Termin-Halluzination.
 * v1.1 (2026-05-30): FIX fehlender Kontext bei Reply auf Kommentar. Wenn der
 *      User auf einen bestehenden Kommentar antwortet (parent_id gesetzt) und
 *      sich darauf bezieht ("erklaer mir step 3"), wurde bisher NUR der
 *      Original-Post + die kurze Rueckfrage an die KI gegeben -> KI kannte die
 *      nummerierte Liste aus dem Parent-Kommentar nicht und erfand eine neue.
 *      Jetzt wird der Parent-Kommentar als KONTEXT mitgegeben.
 * v1.0 (2026-05-10): Wird vom AutoReply-Cron-Worker aufgerufen wenn ein
 *      Queue-Eintrag 'target_fake_member_id' gesetzt hat.
 *
 * Wiederverwendet AiService + AdvertLabelEnforcer + AiComplianceTextRules
 * + AntiHallucinationGuard.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class TargetedExpertReplyService
{
    private Database $db;
    public function __construct() { $this->db = Database::getInstance(); }

    /**
     * Antwortet als Experte $agentId auf Kommentar $commentId.
     * Insertet KEIN Comment selbst — gibt nur das Reply-Tupel zurueck.
     *
     * @return array{reply:string, agent:object}|null
     */
    public function buildReply(int $webappId, int $agentId, int $postId, int $commentId): ?array
    {
        $agent = $this->db->queryOne(
            "SELECT id, display_name, avatar_url, bio, interests, persona_type, writing_style,
                    specialty, expertise_prompt, agent_role, max_response_chars, country
             FROM fake_community_members
             WHERE id = ? AND webapp_id = ? AND is_active = 1",
            [$agentId, $webappId]
        );
        if (!$agent) return null;

        $comment = $this->db->queryOne(
            "SELECT c.content, c.user_id, c.parent_id, COALESCE(c.display_name_override, u.name) as asker_name,
                    p.content as post_content
             FROM comments c JOIN users u ON u.id = c.user_id JOIN posts p ON p.id = c.post_id
             WHERE c.id = ? AND p.id = ?",
            [$commentId, $postId]
        );
        if (!$comment) return null;

        // v1.1: Parent-Kommentar laden (Kontext, auf den sich der User bezieht).
        $parentContext = '';
        if (!empty($comment->parent_id)) {
            $parent = $this->db->queryOne(
                "SELECT content, COALESCE(display_name_override, (SELECT name FROM users WHERE id = comments.user_id)) AS author_name
                 FROM comments WHERE id = ?",
                [(int)$comment->parent_id]
            );
            if ($parent && trim((string)$parent->content) !== '') {
                $parentContext = trim((string)$parent->content);
            }
        }

        $isDE = in_array($agent->country ?? 'DE', ['DE','AT','CH'], true);
        $askerFirst = explode(' ', trim($comment->asker_name))[0] ?? '';
        $maxChars = max(1500, (int)($agent->max_response_chars ?: 2000));

        $sys = $this->buildPrompt($agent, $isDE, $webappId, $askerFirst, $maxChars);

        try {
            $sys .= OfferContextHelper::getOfferBlock($webappId);
        } catch (\Throwable $e) {}

        // v1.2: Echte Eventtermine bei Event-/Termin-Fragen (gegen Halluzination).
        try {
            if (CommunityEventContextService::isEventQuestion((string)$comment->content)) {
                $sys .= (new CommunityEventContextService())->buildEventBlock($webappId);
            }
        } catch (\Throwable $e) { error_log("[TargetedExpertReply] EventContext: " . $e->getMessage()); }

        try {
            $personaType = ($agent->agent_role === 'coach' || $agent->agent_role === 'main_coach') ? 'coach' : 'expert';
            $sys .= AiComplianceTextRules::block($personaType, '', $isDE);
        } catch (\Throwable $e) {}

        // v1.3: Echte PDF-Resources/Kurse/Affiliates in den Prompt geben, damit
        // der Experte echte Downloads korrekt nennt UND verlinkt. Gleiche Schicht
        // wie im Auto-Post- + Expert-Reply-Pfad.
        try { $sys .= AntiHallucinationGuard::block($webappId, $isDE); } catch (\Throwable $e) { error_log("[TargetedExpertReply] AntiHalluc: " . $e->getMessage()); }

        try {
            $ai = new AiService();
            $model = $ai->resolveModel($webappId, 'coaching');

            // v1.1: Parent-Kommentar als vorheriger Beitrag mit in den Kontext.
            $parentBlock = '';
            if ($parentContext !== '') {
                $parentBlock = $isDE
                    ? "\n\nVORHERIGER BEITRAG (auf den sich {$askerFirst} bezieht):\n\"{$parentContext}\"\n\nWICHTIG: Beziehe dich GENAU auf diesen vorherigen Beitrag. Wenn nach \"Schritt 3\"/\"Step 3\" o.ae. gefragt wird, erklaere den dritten Punkt AUS DIESEM Beitrag — erfinde keine neue Liste."
                    : "\n\nPREVIOUS POST (referenced by {$askerFirst}):\n\"{$parentContext}\"\n\nIMPORTANT: Refer EXACTLY to this previous post. If asked about \"step 3\" etc., explain the third point FROM THIS post — do not invent a new list.";
            }

            $userMsg = $isDE
                ? "Im Post '{$comment->post_content}' hat dich {$comment->asker_name} direkt angesprochen:\n\"{$comment->content}\"{$parentBlock}\n\nAntworte als {$agent->display_name} persoenlich, freundlich und kompakt."
                : "In the post '{$comment->post_content}' {$comment->asker_name} mentioned you directly:\n\"{$comment->content}\"{$parentBlock}\n\nReply as {$agent->display_name} personally, friendly and compact.";

            $r = $ai->chat($sys, [['role'=>'user','content'=>$userMsg]], $model, $webappId, 0.75, 1800);
            $reply = trim($r['content'] ?? '');
            if ($reply === '') return null;
            $reply = $this->stripMarkdown($reply);
            $reply = $this->enforceCharLimit($reply, $maxChars);

            // v1.3: $webappId mitgeben -> autoLinkNamedResources() + Werbe-Label.
            $lang = $isDE ? 'de' : 'en';
            try { $reply = AdvertLabelEnforcer::enforce($reply, $lang, $webappId); } catch (\Throwable $e) {}

            return ['reply' => $reply, 'agent' => $agent];
        } catch (\Throwable $e) {
            error_log("[TargetedExpertReply] wid={$webappId} agent={$agentId}: " . $e->getMessage());
            return null;
        }
    }

    private function buildPrompt(object $agent, bool $isDE, int $webappId, string $askerFirst, int $maxChars): string
    {
        $specLabel = $isDE ? $this->specialtyLabelDE($agent->specialty ?? '') : ($agent->specialty ?? '');
        $base = !empty($agent->expertise_prompt)
            ? $agent->expertise_prompt
            : ($isDE
                ? "Du bist {$agent->display_name}, Experte fuer {$specLabel}."
                : "You are {$agent->display_name}, expert in {$specLabel}.");

        $prompt = "{$base}\nROLLE: Community-Experte\nFACHGEBIET: {$specLabel}"
            . (!empty($agent->bio) ? "\nBIO: {$agent->bio}" : '')
            . (!empty($agent->writing_style) ? "\nSTIL: {$agent->writing_style}" : '');

        if ($isDE) {
            $prompt .= "\n\nKONTEXT: Du wurdest direkt mit @{$agent->display_name} angesprochen."
                . " Antworte persoenlich an @{$askerFirst}."
                . "\n\nSTRUKTUR: 1-3 kurze Absaetze ODER 2-4 nummerierte Schritte."
                . "\nKein Markdown (kein **bold**, kein ##, kein - Bullet). Plain text."
                . "\nMAX {$maxChars} Zeichen. Antwort MUSS vollstaendig abgeschlossen sein."
                . "\nDu-Form, konkret, hilfreich. KEINE Floskeln, keine Signatur."
                . "\nBei externen Links: direkt dahinter \" (Werbung)\".";
        } else {
            $prompt .= "\n\nCONTEXT: You were @mentioned directly. Reply to @{$askerFirst} personally."
                . "\nStructure: 1-3 short paragraphs or 2-4 numbered steps. Plain text, no markdown."
                . "\nMax {$maxChars} chars. Must be complete. No filler. Append \" (Ad)\" after external links.";
        }
        return $prompt;
    }

    private function specialtyLabelDE(string $s): string
    {
        return match($s) {
            'seo'=>'SEO','copywriting'=>'Copywriting','ads'=>'Bezahlte Werbung',
            'analytics'=>'Datenanalyse','finance'=>'Finanzen','mindset'=>'Mindset',
            'tech'=>'Technik & KI','design'=>'Design & Branding','sales'=>'Vertrieb',
            'strategy'=>'Business-Strategie','content'=>'Content & Social Media',
            'email'=>'E-Mail-Marketing', default => $s
        };
    }

    private function stripMarkdown(string $text): string
    {
        $text = preg_replace('/\*\*(.+?)\*\*/s', '$1', $text);
        $text = preg_replace('/__(.+?)__/s', '$1', $text);
        $text = preg_replace('/(?<!\*)\*(?!\*)(.+?)(?<!\*)\*(?!\*)/s', '$1', $text);
        $text = preg_replace('/^#+\s+/m', '', $text);
        $text = preg_replace('/^[\*\-]\s+/m', '- ', $text);
        $text = preg_replace('/\[([^\]]+)\]\(([^)]+)\)/', '$1: $2', $text);
        return $text;
    }

    private function enforceCharLimit(string $text, int $max): string
    {
        $text = trim($text, "\"'\xE2\x80\x9C\xE2\x80\x9D");
        if (mb_strlen($text) <= $max) return $text;
        $cut = mb_substr($text, 0, $max);
        $lastDot = max((int)mb_strrpos($cut, '.'), (int)mb_strrpos($cut, '!'), (int)mb_strrpos($cut, '?'));
        return $lastDot > 40 ? mb_substr($cut, 0, $lastDot + 1) : $cut;
    }
}
