<?php
/**
 * FunnelHealthChecker v1.0
 * Erkennt was der Admin vergessen hat und generiert konkrete Tipps.
 * Wird vom ProactiveAgentService + FunnelAgentContext genutzt.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class FunnelHealthChecker
{
    /**
     * Prueft einen Funnel auf fehlende/problematische Elemente.
     * Returned array mit warnings, tips und missing_items.
     */
    public static function check(int $funnelId, int $webappId): array
    {
        $db = Database::getInstance();
        $funnel = $db->queryOne("SELECT * FROM funnels WHERE id = ? AND webapp_id = ?", [$funnelId, $webappId]);
        if (!$funnel) return [];

        $steps = $db->query("SELECT * FROM funnel_steps WHERE funnel_id = ?", [$funnelId]);
        $types = array_column($steps, 'step_type');
        $conns = $db->query("SELECT * FROM funnel_connections WHERE funnel_id = ?", [$funnelId]);
        $emails = $db->query("SELECT * FROM funnel_email_sequences WHERE funnel_id = ?", [$funnelId]);

        // Email-Provider konfiguriert?
        $emailConfig = $db->queryOne("SELECT email_provider FROM webapp_api_configs WHERE webapp_id = ?", [$webappId]);
        $hasEmailProvider = !empty($emailConfig->email_provider ?? '');

        // Zahlungsanbieter?
        $hasStripe = !empty(getenv('STRIPE_SECRET_KEY'));
        $hasDigistore = $db->queryOne("SELECT id FROM webapp_api_configs WHERE webapp_id = ? AND digistore_api_key IS NOT NULL AND digistore_api_key != ''", [$webappId]);

        $warnings = [];
        $tips = [];
        $missing = [];

        // ── Strukturelle Checks ────────────────────

        if (count($steps) < 3) {
            $warnings[] = 'Funnel hat nur ' . count($steps) . ' Steps — typische Funnels haben 4-7.';
            $tips[] = 'Fuege mindestens Opt-in, Content und Checkout hinzu.';
        }

        if (!in_array('optin', $types) && !in_array('salespage', $types)) {
            $missing[] = 'Opt-in oder Salespage';
            $warnings[] = 'Kein Einstiegspunkt — wie kommen Besucher rein?';
            $tips[] = 'Erstelle eine Opt-in Seite mit Lead-Magnet oder eine Salespage.';
        }

        if (!in_array('checkout', $types) && $funnel->template_type !== 'optin') {
            $missing[] = 'Checkout-Step';
            $warnings[] = 'Kein Checkout — der Funnel generiert keinen Umsatz.';
            $tips[] = 'Fuege einen Checkout-Node hinzu und verbinde Stripe oder Digistore24.';
        }

        if (in_array('checkout', $types) && !$hasStripe && !$hasDigistore) {
            $warnings[] = 'Checkout vorhanden aber kein Zahlungsanbieter konfiguriert.';
            $tips[] = 'Gehe zu Einstellungen → Zahlungen und verbinde Stripe oder Digistore24.';
        }

        if (!in_array('thankyou', $types) && in_array('checkout', $types)) {
            $missing[] = 'Danke-Seite';
            $tips[] = 'Nach dem Checkout sollte eine Danke-Seite mit naechsten Schritten kommen.';
        }

        // ── Email Checks ───────────────────────────

        if (!in_array('email_sequence', $types) && count($steps) >= 3) {
            $missing[] = 'E-Mail-Sequenz';
            $warnings[] = 'Keine Email-Follow-ups — 70% der Conversions passieren nach dem ersten Kontakt.';
            $tips[] = 'Fuege einen E-Mail-Sequenz-Node hinzu. 5 Mails sind Standard.';
        }

        if (in_array('email_sequence', $types) && empty($emails)) {
            $warnings[] = 'Email-Node vorhanden aber keine Mails geschrieben.';
            $tips[] = 'Klicke auf den Email-Node und nutze "KI generieren" fuer eine komplette Serie.';
        }

        if (in_array('email_sequence', $types) && !$hasEmailProvider) {
            $warnings[] = 'Email-Node vorhanden aber kein Autoresponder verbunden.';
            $tips[] = 'Gehe zu Einstellungen → Email und verbinde KlickTipp, ActiveCampaign, Brevo oder einen anderen Anbieter.';
        }

        // Leere Betreffzeilen
        foreach ($emails as $e) {
            if (empty(trim($e->subject ?? ''))) {
                $warnings[] = "E-Mail #{$e->id} hat keinen Betreff.";
                $tips[] = 'Jede Mail braucht einen Betreff. Nutze die KI um Vorschlaege zu generieren.';
                break;
            }
        }

        // ── Content Checks ─────────────────────────

        if (in_array('webinar', $types)) {
            $webinarStep = $db->queryOne("SELECT linked_webinar_id FROM funnel_steps WHERE funnel_id = ? AND step_type = 'webinar' LIMIT 1", [$funnelId]);
            if (!$webinarStep || !$webinarStep->linked_webinar_id) {
                $warnings[] = 'Webinar-Node ist nicht mit einem Webinar verknuepft.';
                $tips[] = 'Oeffne den Webinar-Node und waehle ein bestehendes Webinar oder erstelle ein neues.';
            }
        }

        // Seiten-Nodes ohne verknuepfte Landing Pages
        $pageTypes = ['optin', 'salespage', 'thankyou', 'downsell', 'vsl'];
        foreach ($steps as $s) {
            if (in_array($s->step_type, $pageTypes) && !$s->linked_page_id) {
                $missing[] = "Seite fuer \"{$s->title}\"";
                break; // Nur eine Warnung
            }
        }
        if (!empty($missing) && in_array("Seite fuer \"{$steps[0]->title}\"", $missing)) {
            $tips[] = 'Seiten-Nodes muessen mit Landing Pages verknuepft werden. Erstelle sie im Page Builder.';
        }

        // ── Connection Checks ──────────────────────

        $orphanSteps = [];
        foreach ($steps as $s) {
            $hasIncoming = false; $hasOutgoing = false;
            foreach ($conns as $c) {
                if ($c->to_step_id == $s->id) $hasIncoming = true;
                if ($c->from_step_id == $s->id) $hasOutgoing = true;
            }
            if (!$hasIncoming && !$hasOutgoing && count($steps) > 1) {
                $orphanSteps[] = $s->title;
            }
        }
        if (!empty($orphanSteps)) {
            $warnings[] = 'Nicht verbundene Steps: ' . implode(', ', array_slice($orphanSteps, 0, 3));
            $tips[] = 'Verbinde alle Steps miteinander damit der Funnel-Flow funktioniert.';
        }

        // ── Push/Telefon Empfehlungen ──────────────

        if (!in_array('push', $types) && in_array('checkout', $types)) {
            $tips[] = 'Tipp: Ein Push-Node nach Checkout-Abbruch kann 10-15% Recovery bringen.';
        }

        if (!in_array('phone_call', $types) && !in_array('call_booking', $types)) {
            $price = $funnel->settings ? json_decode($funnel->settings, true)['wizard_state']['price_range'] ?? '' : '';
            if (str_contains($price, '1.500') || str_contains($price, 'high')) {
                $tips[] = 'Bei High-Ticket-Angeboten (1.500+) steigert ein Telefon-Node die Conversion um 30-50%.';
            }
        }

        return [
            'funnel_id' => $funnelId,
            'funnel_title' => $funnel->title,
            'step_count' => count($steps),
            'warnings' => $warnings,
            'tips' => $tips,
            'missing' => $missing,
            'is_complete' => empty($warnings) && empty($missing),
            'completeness' => self::calcCompleteness($types, $emails, $conns, $steps, $hasEmailProvider),
        ];
    }

    private static function calcCompleteness(array $types, array $emails, array $conns, array $steps, bool $hasEmail): int
    {
        $score = 0; $max = 100;
        if (count($steps) >= 3) $score += 15;
        if (in_array('optin', $types) || in_array('salespage', $types)) $score += 15;
        if (in_array('checkout', $types)) $score += 15;
        if (in_array('email_sequence', $types)) $score += 10;
        if (!empty($emails)) $score += 10;
        if ($hasEmail) $score += 5;
        if (in_array('thankyou', $types)) $score += 5;
        if (!empty($conns)) $score += 10;
        if (count($conns) >= count($steps) - 1) $score += 5;
        if (in_array('push', $types)) $score += 5;
        if (in_array('phone_call', $types) || in_array('call_booking', $types)) $score += 5;
        return min($max, $score);
    }
}
