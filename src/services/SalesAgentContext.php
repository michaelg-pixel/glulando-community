<?php
/**
 * glulando.de — Sales Agent Context v1.0
 *
 * Baut den dynamischen Kontext-Block fuer den Sales-Agent:
 *  - Verfuegbare Produkte aus product_catalog (mit ai_pitch_hint, pain_points, benefits)
 *  - Kurse / Webinare / VSLs die der Admin anbietet
 *  - Member-Kontext: bereits gekaufte Produkte, aktuelle Kurse, Quiz-Antworten
 *  - Opt-out / Neue-Member-Guard
 *
 * Wird von AgentSystemPromptBuilder::build() aufgerufen wenn agent_type='sales'.
 * Pattern identisch zu FunnelAgentContext / ContentPerformanceAgentContext.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class SalesAgentContext
{
    /** Neue Member unter dieser Grenze bekommen KEIN aktives Pitching */
    private const TRUST_WINDOW_HOURS = 24;

    /** Max Produkte im Prompt um Token-Budget zu schonen */
    private const MAX_PRODUCTS = 8;

    public static function forAgent(int $webappId, ?int $userId): string
    {
        $db = Database::getInstance();

        // Nur fuer aktivierten sales_agent bauen
        $flag = $db->queryOne(
            "SELECT enabled FROM feature_flags WHERE webapp_id = ? AND feature = 'sales_agent'",
            [$webappId]
        );
        if (!$flag || (int)$flag->enabled !== 1) return '';

        $out = "\n\n## Sales-Kontext (automatisch aktuell)\n";

        // ====== MEMBER-GUARDS ======
        $memberBlock = self::buildMemberGuards($db, $webappId, $userId);
        if ($memberBlock !== null) {
            // Harter Guard: Opt-out oder zu jung -> Sales-Agent deaktiviert
            return $out . $memberBlock;
        }

        // ====== PRODUKTE ======
        $out .= self::buildProductCatalog($db, $webappId);

        // ====== MEMBER-HISTORY ======
        if ($userId) {
            $out .= self::buildMemberHistory($db, $webappId, $userId);
        }

        // ====== OPERATIONS-RULES ======
        $out .= "\n### Operations-Regeln\n"
              . "- Nutze IMMER sales_track_funnel NACH jeder Sales-Interaktion (stage=signal|pitched|objection|checkout|won|lost)\n"
              . "- Bei Produkt-Pitch: rufe sales_present_offer mit product_id + angle (pain/benefit/urgency/social_proof)\n"
              . "- Bei Kaufbereitschaft: rufe sales_create_checkout mit product_id + user_id\n"
              . "- High-Ticket (>500 EUR): BIETE Discovery-Call an (sales_schedule_call) statt direkten Checkout\n"
              . "- Nach Kauf: EXAKT 1 Upsell via sales_trigger_upsell (nur wenn upsell_product_id vorhanden)\n"
              . "- Bei Nichtkauf nach Pitch: sales_followup_sequence(sequence=warm)\n";

        return $out;
    }

    /**
     * Prueft Opt-out + New-Member-Trust-Window.
     * Returns string mit Guard-Block wenn Sales deaktiviert ist, sonst null.
     */
    private static function buildMemberGuards(Database $db, int $webappId, ?int $userId): ?string
    {
        if (!$userId) return null;

        // Opt-out Check
        $optout = $db->queryOne(
            "SELECT 1 FROM sales_user_optouts WHERE webapp_id = ? AND user_id = ?",
            [$webappId, $userId]
        );
        if ($optout) {
            return "\n### ⛔ Sales deaktiviert fuer diesen Member\n"
                 . "Member hat Opt-out. Biete KEINE Produkte an, pitche NICHT, auch nicht indirekt.\n"
                 . "Nur wenn Member explizit fragt 'was kostet X?' darfst du antworten.\n";
        }

        // New-Member-Trust-Window
        $u = $db->queryOne(
            "SELECT created_at, TIMESTAMPDIFF(HOUR, created_at, NOW()) AS age_hours
             FROM users WHERE id = ?",
            [$userId]
        );
        if ($u && (int)$u->age_hours < self::TRUST_WINDOW_HOURS) {
            return "\n### \u23f3 Neuer Member (< 24h)\n"
                 . "Member ist gerade erst beigetreten (vor {$u->age_hours}h). PITCHE NICHT AKTIV.\n"
                 . "Baue erst Vertrauen auf, hilf bei Onboarding. Sales erst nach 24h.\n";
        }

        return null;
    }

    /**
     * Liefert Produktkatalog im Markdown-Format mit Pitch-Hints.
     */
    private static function buildProductCatalog(Database $db, int $webappId): string
    {
        $products = $db->query(
            "SELECT id, name, price_eur, billing_type, category, description,
                    target_audience, pain_points, benefits, ai_pitch_hint,
                    purchase_url, upsell_product_id, ref_course_id, ref_webinar_id
             FROM product_catalog
             WHERE webapp_id = ? AND active = 1
               AND (valid_from IS NULL OR valid_from <= NOW())
               AND (valid_until IS NULL OR valid_until >= NOW())
             ORDER BY priority DESC, sort_order ASC
             LIMIT " . self::MAX_PRODUCTS,
            [$webappId]
        );

        if (empty($products)) {
            return "\n### Verfuegbare Produkte\n"
                 . "\u26a0\ufe0f Keine Produkte im Katalog. Sales-Agent kann nichts pitchen. "
                 . "Admin muss erst Produkte unter Produktkatalog anlegen.\n";
        }

        $out = "\n### Verfuegbare Produkte (" . count($products) . ")\n";
        foreach ($products as $p) {
            $price = $p->billing_type === 'free'
                ? 'KOSTENLOS'
                : '\u20ac' . number_format((float)$p->price_eur, 2, ',', '.')
                  . ($p->billing_type === 'recurring' ? ' / Monat' : '');

            $refTag = '';
            if ($p->ref_course_id)   $refTag = ' [Kurs #' . $p->ref_course_id . ']';
            if ($p->ref_webinar_id)  $refTag = ' [Webinar #' . $p->ref_webinar_id . ']';
            $upsellTag = $p->upsell_product_id ? ' \u2192 Upsell #' . $p->upsell_product_id : '';

            $out .= "\n**#{$p->id} — {$p->name}** ({$price}){$refTag}{$upsellTag}\n";
            if ($p->target_audience) $out .= "Zielgruppe: {$p->target_audience}\n";
            if ($p->pain_points)     $out .= "Pains: " . self::trim($p->pain_points, 200) . "\n";
            if ($p->benefits)        $out .= "Benefits: " . self::trim($p->benefits, 200) . "\n";
            if ($p->ai_pitch_hint)   $out .= "Pitch-Hint: " . self::trim($p->ai_pitch_hint, 300) . "\n";
        }

        return $out;
    }

    /**
     * Zeigt dem Agent was der Member schon besitzt / wofuer er sich interessiert.
     */
    private static function buildMemberHistory(Database $db, int $webappId, int $userId): string
    {
        $out = "\n### Member-History\n";

        // Bereits gekauft
        $purchased = $db->query(
            "SELECT DISTINCT pc.name, pc.id
             FROM product_catalog pc
             JOIN crm_activities ca ON ca.webapp_id = pc.webapp_id
             WHERE pc.webapp_id = ? AND ca.user_id = ?
               AND ca.activity_type = 'purchase'
               AND JSON_EXTRACT(ca.metadata, '$.product_id') = pc.id
             LIMIT 5",
            [$webappId, $userId]
        );
        if (!empty($purchased)) {
            $names = array_map(fn($p) => "#{$p->id} {$p->name}", $purchased);
            $out .= "Bereits gekauft: " . implode(', ', $names) . "\n";
        }

        // Aktive Kurse
        $courses = $db->query(
            "SELECT c.title, c.id
             FROM courses c
             JOIN course_enrollments ce ON ce.course_id = c.id
             WHERE c.webapp_id = ? AND ce.user_id = ?
             ORDER BY ce.created_at DESC LIMIT 3",
            [$webappId, $userId]
        );
        if (!empty($courses)) {
            $names = array_map(fn($c) => "#{$c->id} {$c->title}", $courses);
            $out .= "Aktive Kurse: " . implode(', ', $names) . "\n";
        }

        // Intent-Signale (falls Tabelle existiert)
        try {
            $signals = $db->query(
                "SELECT signal_type, course_id, created_at
                 FROM course_interest_signals
                 WHERE webapp_id = ? AND user_id = ?
                 ORDER BY created_at DESC LIMIT 3",
                [$webappId, $userId]
            );
            if (!empty($signals)) {
                $sig = array_map(fn($s) => "{$s->signal_type}(Kurs#{$s->course_id})", $signals);
                $out .= "Interesse-Signale: " . implode(', ', $sig) . "\n";
            }
        } catch (\Throwable $e) { /* Tabelle optional */ }

        // CRM-Stage
        $lead = $db->queryOne(
            "SELECT stage FROM crm_leads WHERE webapp_id = ? AND user_id = ? ORDER BY updated_at DESC LIMIT 1",
            [$webappId, $userId]
        );
        if ($lead) {
            $out .= "CRM-Stage: {$lead->stage}\n";
        }

        return $out === "\n### Member-History\n" ? "\n### Member-History\nKein Kauf / kein Kursbesuch bisher — Cold Lead.\n" : $out;
    }

    private static function trim(string $s, int $max): string
    {
        $s = trim(preg_replace('/\s+/', ' ', $s));
        return mb_strlen($s) > $max ? mb_substr($s, 0, $max) . '\u2026' : $s;
    }
}
