<?php
/**
 * glulando.de — SEO-Lead Nurture-Runner v1.1 (23.05.2026)
 *
 * Versendet die Vertrauens-/Nurture-Mailstrecke an bestaetigte SEO-Leads:
 *   - alle 3 Tage 1 Mail, max. 10 Schritte
 *   - Inhalte je Silo aus seo_nurture_mails (Fallback: silo='default')
 *   - jede Mail endet mit Community-CTA (Funnel-Ziel)
 *
 * Start: SeoLeadController::confirm() setzt bei DOI-Bestaetigung
 *        nurture_next_at = NOW()+3 Tage, nurture_step = 0.
 *
 * Stop-Bedingungen: step >= 10, converted_to_user_id gesetzt (Lead wurde
 *        Member), oder Abmeldung (explizit geprueft → nurture_next_at=NULL).
 *
 * v1.1: + expliziter Unsub-Check (Abgemeldete sauber beenden statt taeglich
 *         neu zu versuchen). + Name im Body HTML-escaped. + naechster Termin
 *         DB-seitig (NOW()) statt PHP-date() → keine TZ-Differenz zum Confirm.
 *
 * Aufruf: daily aus src/cron/run.php (via seo-autopilot-runner.php) → runSeoNurture()
 * MailService::send() uebernimmt zusaetzlich Unsub-Check, Legal-Footer, List-Unsubscribe.
 */

use Glulando\Core\Database;
use Glulando\Services\MailService;
use Glulando\Services\UnsubscribeService;

function runSeoNurture(): void
{
    try {
        $db = Database::getInstance();

        $leads = $db->query(
            "SELECT id, email, name, silo, nurture_step
               FROM seo_leads
              WHERE confirmed_at IS NOT NULL
                AND converted_to_user_id IS NULL
                AND nurture_step < 10
                AND nurture_next_at IS NOT NULL
                AND nurture_next_at <= NOW()
              ORDER BY nurture_next_at ASC
              LIMIT 80"
        );

        if (empty($leads)) { return; }

        $mail = new MailService();
        $sent = 0; $skipped = 0; $stopped = 0;

        foreach ($leads as $l) {
            // Abgemeldete sauber beenden (statt taeglich erfolglos zu retryen).
            if (UnsubscribeService::isUnsubscribed($l->email)) {
                $db->execute("UPDATE seo_leads SET nurture_next_at = NULL WHERE id = ?", [$l->id]);
                $stopped++;
                continue;
            }

            $step = (int)$l->nurture_step + 1;
            $silo = $l->silo ?: 'default';

            // Silo-spezifische Mail, sonst Fallback auf 'default'
            $tpl = $db->queryOne(
                "SELECT subject, body_md FROM seo_nurture_mails WHERE silo = ? AND step = ? AND active = 1",
                [$silo, $step]
            );
            if (!$tpl && $silo !== 'default') {
                $tpl = $db->queryOne(
                    "SELECT subject, body_md FROM seo_nurture_mails WHERE silo = 'default' AND step = ? AND active = 1",
                    [$step]
                );
            }

            // Kein Inhalt fuer diesen Schritt → spaeter erneut versuchen (Step bleibt)
            if (!$tpl) {
                $db->execute(
                    "UPDATE seo_leads SET nurture_next_at = DATE_ADD(NOW(), INTERVAL 3 DAY) WHERE id = ?",
                    [$l->id]
                );
                $skipped++;
                continue;
            }

            $name     = $l->name ?: 'Hallo';
            $subject  = seoNurtureVars($tpl->subject, $name);
            $bodyHtml = seoNurtureRenderBody($tpl->body_md, $name, (string)$l->email);

            $ok = false;
            try {
                $ok = $mail->send($l->email, $name, $subject, $bodyHtml);
            } catch (\Throwable $e) {
                error_log('[SeoNurture] send failed #' . $l->id . ': ' . $e->getMessage());
            }

            if ($ok) {
                if ($step >= 10) {
                    $db->execute("UPDATE seo_leads SET nurture_step = ?, nurture_next_at = NULL WHERE id = ?", [$step, $l->id]);
                } else {
                    $db->execute("UPDATE seo_leads SET nurture_step = ?, nurture_next_at = DATE_ADD(NOW(), INTERVAL 3 DAY) WHERE id = ?", [$step, $l->id]);
                }
                $sent++;
            } else {
                // Transienter Fehler (z.B. Mailjet down) → in 1 Tag erneut, Step bleibt.
                $db->execute(
                    "UPDATE seo_leads SET nurture_next_at = DATE_ADD(NOW(), INTERVAL 1 DAY) WHERE id = ?",
                    [$l->id]
                );
                $skipped++;
            }
        }

        if ($sent > 0 || $skipped > 0 || $stopped > 0) {
            echo "  SEO-Nurture: {$sent} gesendet, {$skipped} verschoben, {$stopped} beendet\n";
        }
    } catch (\Throwable $e) {
        echo '  SEO-Nurture Error: ' . $e->getMessage() . "\n";
    }
}

/** Platzhalter ersetzen ({{name}} / {name}). */
function seoNurtureVars(string $text, string $name): string
{
    return str_replace(['{{name}}', '{name}'], $name, $text);
}

/**
 * Minimaler Markdown→HTML-Renderer fuer admin-verfasste Inhalte + Community-CTA.
 * Unterstuetzt: Absaetze (Leerzeile), **fett**, [text](url), Zeilenumbruch.
 * body_md ist vertrauenswuerdig (SuperAdmin) → Markup bleibt. Der {{name}}-Wert
 * stammt aus User-Input und wird daher VOR dem Einsetzen HTML-escaped.
 */
function seoNurtureRenderBody(string $md, string $name, string $email): string
{
    $md = seoNurtureVars($md, htmlspecialchars($name, ENT_QUOTES, 'UTF-8'));

    $blocks = preg_split('/\n\s*\n/', trim($md));
    $html = '';
    foreach ($blocks as $b) {
        $b = trim($b);
        if ($b === '') { continue; }
        $b = preg_replace('/\*\*(.+?)\*\*/s', '<strong>$1</strong>', $b);
        $b = preg_replace('/\[([^\]]+)\]\(([^)]+)\)/', '<a href="$2" style="color:#a48530;">$1</a>', $b);
        $b = nl2br($b);
        $html .= "<p style='margin:0 0 16px;font-size:15px;line-height:1.6;color:#475569;'>{$b}</p>";
    }

    // Community-CTA — Funnel-Ziel jeder Nurture-Mail.
    $cta = 'https://community.glulando.de/register?email=' . rawurlencode($email) . '&src=seo_nurture';
    $ctaBlock = "<table role='presentation' cellspacing='0' cellpadding='0' style='margin:24px 0;'><tr>"
        . "<td style='background-color:#a48530;border-radius:8px;padding:14px 28px;'>"
        . "<a href='{$cta}' style='color:#fff;text-decoration:none;font-weight:700;font-size:16px;'>Jetzt kostenlos der Community beitreten →</a>"
        . "</td></tr></table>";

    return "<!DOCTYPE html><html><head><meta charset='utf-8'></head>"
        . "<body style='margin:0;padding:0;background:#f4f4f5;font-family:-apple-system,sans-serif;'>"
        . "<table role='presentation' width='100%' cellpadding='0' cellspacing='0' style='background:#f4f4f5;padding:32px 16px;'><tr><td align='center'>"
        . "<table role='presentation' width='560' cellpadding='0' cellspacing='0' style='background:#fff;border-radius:8px;overflow:hidden;'>"
        . "<tr><td style='background:#0f0f0f;padding:20px 24px;'><span style='color:#e8c97a;font-size:20px;font-weight:700;'>glulando</span></td></tr>"
        . "<tr><td style='padding:32px 24px;'>{$html}{$ctaBlock}</td></tr>"
        . "</table></td></tr></table></body></html>";
}
