<?php
/**
 * glulando.de — WP-Plugin Lizenz-Ablauf-Erinnerungen v1.1 (06.08.2026)
 *
 * Aufruf: standalone via src/cron/wp-license-reminder.php (taeglich).
 *
 * Drei Stufen je Lizenz-Laufzeit:
 *   t14  — 14 bis 4 Tage vor Ablauf  ("laeuft bald ab")
 *   t3   —  3 bis 0 Tage vor Ablauf  ("letzte Chance")
 *   post —  1 bis 3 Tage nach Ablauf ("jetzt gesperrt")
 *
 * Dedup: wp_plugin_license_reminders (license_id, stage, expires_at).
 * Weil expires_at Teil des Unique-Keys ist, startet nach jeder Verlaengerung
 * automatisch ein frischer Erinnerungs-Zyklus fuer die neue Laufzeit.
 *
 * Ausgenommen: Trials, refunded/suspended, Lizenzen ohne expires_at UND
 * Plugins ohne ds24_product_id (siehe v1.1).
 *
 * v1.1: KEINE Erinnerung fuer Plugins ohne ds24_product_id. Ohne DS24-Produkt
 *       gibt es keinen Checkout — eine Mail "Jetzt verlaengern" waere eine
 *       Zahlungsaufforderung ohne Bezahlmoeglichkeit. Solche Faelle werden
 *       stattdessen als Warnung geloggt, damit das Produkt nachgetragen wird.
 * v1.0.2: Eigener flock entfernt — Lock liegt im Entry-File (glCronLock).
 * v1.0.1: Umlaut-Escapes gefixt + expireDueLicenses() vorgeschaltet.
 */

use Glulando\Core\Database;

if (!function_exists('runWpLicenseReminders')) {

function runWpLicenseReminders(): void
{
    try {
        $db = Database::getInstance();

        // Faellige Lizenzen auf 'expired' setzen (haelt die Admin-Sicht sauber).
        try { (new \Glulando\Services\WpPluginRenewalService())->expireDueLicenses(); }
        catch (\Throwable $e) { error_log('[WpLicenseReminder] expireDue: ' . $e->getMessage()); }

        // v1.1: Warnen, wenn faellige Lizenzen zu Plugins ohne DS24-Produkt gehoeren.
        wpLicenseReminderWarnMissingProduct($db);

        $rows = $db->query(
            "SELECT l.id, l.license_key, l.customer_email, l.expires_at,
                    DATEDIFF(l.expires_at, NOW()) AS days_left,
                    p.name AS plugin_name, p.slug AS plugin_slug,
                    p.ds24_product_id
               FROM wp_plugin_licenses l
               JOIN wp_plugins p ON p.id = l.plugin_id
              WHERE l.status IN ('active','expired')
                AND (l.plan IS NULL OR l.plan <> 'trial')
                AND l.expires_at IS NOT NULL
                AND l.customer_email IS NOT NULL AND l.customer_email <> ''
                AND p.ds24_product_id IS NOT NULL AND p.ds24_product_id <> ''
                AND l.expires_at BETWEEN DATE_SUB(NOW(), INTERVAL 3 DAY)
                                     AND DATE_ADD(NOW(), INTERVAL 14 DAY)
              ORDER BY l.expires_at ASC
              LIMIT 300"
        );

        if (empty($rows)) { echo "  WP-Lizenz-Reminder: keine faelligen\n"; return; }

        $sent = 0; $skipped = 0; $failed = 0;

        foreach ($rows as $r) {
            $days  = (int)$r->days_left;
            $stage = wpLicenseReminderStage($days);
            if ($stage === null) { $skipped++; continue; }

            // Dedup-Claim VOR dem Versand — Unique-Key verhindert Doppel-Mails
            try {
                $db->insert(
                    "INSERT INTO wp_plugin_license_reminders (license_id, stage, expires_at)
                     VALUES (?, ?, ?)",
                    [(int)$r->id, $stage, (string)$r->expires_at]
                );
            } catch (\Throwable $e) {
                $skipped++; // schon verschickt
                continue;
            }

            $ok = wpLicenseReminderSend($r, $stage, $days);
            if ($ok) { $sent++; } else { $failed++; }
        }

        echo "  WP-Lizenz-Reminder: {$sent} gesendet, {$skipped} uebersprungen, {$failed} Fehler\n";
    } catch (\Throwable $e) {
        echo "  WP-Lizenz-Reminder Error: " . $e->getMessage() . "\n";
    }
}

/**
 * v1.1: Meldet Lizenzen, die eine Erinnerung braeuchten, deren Plugin aber
 * kein DS24-Produkt hat. Es wird KEINE Mail verschickt — der Kunde koennte
 * gar nicht verlaengern. Der Log-Eintrag ist der Hinweis, die ds24_product_id
 * in wp_plugins nachzutragen.
 */
function wpLicenseReminderWarnMissingProduct(Database $db): void
{
    try {
        $rows = $db->query(
            "SELECT p.slug, COUNT(*) AS cnt
               FROM wp_plugin_licenses l
               JOIN wp_plugins p ON p.id = l.plugin_id
              WHERE l.status IN ('active','expired')
                AND (l.plan IS NULL OR l.plan <> 'trial')
                AND l.expires_at IS NOT NULL
                AND l.customer_email IS NOT NULL AND l.customer_email <> ''
                AND (p.ds24_product_id IS NULL OR p.ds24_product_id = '')
                AND l.expires_at BETWEEN DATE_SUB(NOW(), INTERVAL 3 DAY)
                                     AND DATE_ADD(NOW(), INTERVAL 14 DAY)
              GROUP BY p.slug"
        );
        if (empty($rows)) return;

        foreach ($rows as $r) {
            $msg = "[WpLicenseReminder] WARNUNG: {$r->cnt} Lizenz(en) von '{$r->slug}' "
                 . "laufen ab, aber das Plugin hat keine ds24_product_id — "
                 . "keine Erinnerung verschickt (kein Checkout moeglich).";
            echo '  ' . $msg . "\n";
            error_log($msg);
        }
    } catch (\Throwable $e) {
        error_log('[WpLicenseReminder] Warn-Query-Fehler: ' . $e->getMessage());
    }
}

/** @return string|null t14 | t3 | post — null = ausserhalb der Fenster */
function wpLicenseReminderStage(int $daysLeft): ?string
{
    if ($daysLeft >= 4 && $daysLeft <= 14)  return 't14';
    if ($daysLeft >= 0 && $daysLeft <= 3)   return 't3';
    if ($daysLeft <= -1 && $daysLeft >= -3) return 'post';
    return null;
}

function wpLicenseReminderUrl(?string $ds24ProductId, string $slug): string
{
    $pid = trim((string)($ds24ProductId ?? ''));
    if ($pid !== '') return 'https://www.digistore24.com/product/' . rawurlencode($pid);
    // Sollte ab v1.1 nicht mehr erreicht werden (Query filtert leere IDs raus).
    return 'https://glulando.de/plugin/' . rawurlencode($slug);
}

function wpLicenseReminderSend(object $r, string $stage, int $daysLeft): bool
{
    try {
        $ms = new \Glulando\Services\MailService();
        if (!$ms->isConfigured()) return false;

        $plugin = htmlspecialchars((string)$r->plugin_name, ENT_QUOTES, 'UTF-8');
        $key    = htmlspecialchars((string)$r->license_key, ENT_QUOTES, 'UTF-8');
        $till   = htmlspecialchars(date('d.m.Y', strtotime((string)$r->expires_at)), ENT_QUOTES, 'UTF-8');
        $url    = wpLicenseReminderUrl($r->ds24_product_id ?? null, (string)$r->plugin_slug);
        $urlEsc = htmlspecialchars($url, ENT_QUOTES, 'UTF-8');
        $nameTx = str_replace(["\r", "\n"], '', (string)$r->plugin_name);

        if ($stage === 'post') {
            $color   = '#dc2626';
            $subject = "\u{26A0} {$nameTx} ist gesperrt \u{2014} Lizenz abgelaufen";
            $head    = "Lizenz abgelaufen";
            $intro   = "deine Jahreslizenz ist am <strong>{$till}</strong> abgelaufen. "
                     . "Die Premium-Funktionen sind seitdem gesperrt.";
            $cta     = "Lizenz jetzt verl&auml;ngern";
        } elseif ($stage === 't3') {
            $color   = '#ea580c';
            $tage    = $daysLeft <= 0 ? "heute" : ($daysLeft === 1 ? "morgen" : "in {$daysLeft} Tagen");
            $subject = "\u{23F3} {$nameTx} l\u{00e4}uft {$tage} ab";
            $head    = "Letzte Erinnerung";
            $intro   = "deine Jahreslizenz l\u{00e4}uft <strong>{$tage}</strong> ab ({$till}). "
                     . "Danach sperren sich die Premium-Funktionen automatisch.";
            $cta     = "Jetzt verl&auml;ngern";
        } else {
            $color   = '#1E40AF';
            $subject = "\u{1F514} {$nameTx}: Lizenz l\u{00e4}uft in {$daysLeft} Tagen ab";
            $head    = "Deine Lizenz l\u{00e4}uft bald ab";
            $intro   = "deine Jahreslizenz l\u{00e4}uft am <strong>{$till}</strong> ab "
                     . "(noch {$daysLeft} Tage). Verl\u{00e4}ngere rechtzeitig, dann bleibt alles aktiv.";
            $cta     = "Lizenz verl&auml;ngern";
        }

        $html = "<!DOCTYPE html><html><body style='margin:0;background:#f4f4f5;font-family:sans-serif'>"
            . "<table width='100%' style='background:#f4f4f5;padding:32px 16px'><tr><td align='center'>"
            . "<table width='100%' style='max-width:560px;background:#fff;border-radius:8px;overflow:hidden'>"
            . "<tr><td style='background:{$color};padding:20px 24px;color:#fff;font-size:20px;font-weight:700'>{$head}</td></tr>"
            . "<tr><td style='padding:32px 24px;font-size:15px;line-height:1.6;color:#475569'>"
            . "<h1 style='margin:0 0 16px;font-size:22px;color:#1e293b'>{$plugin}</h1>"
            . "<p>Hallo, {$intro}</p>"
            . "<div style='text-align:center;margin:24px 0'>"
            . "<a href='{$urlEsc}' style='display:inline-block;background:{$color};color:#fff;text-decoration:none;"
            . "font-weight:700;font-size:15px;padding:14px 28px;border-radius:8px'>{$cta} \u{2192}</a></div>"
            . "<div style='background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;padding:14px;margin:20px 0;text-align:center'>"
            . "<div style='font-size:11px;color:#94a3b8;text-transform:uppercase'>Dein Lizenz-Key</div>"
            . "<code style='font-size:16px;font-weight:700;color:#1e293b;font-family:monospace'>{$key}</code></div>"
            . "<p style='font-size:13px;color:#64748b'>Nach der Verl\u{00e4}ngerung bleibt <strong>dieser Key g\u{00fc}ltig</strong> \u{2014} "
            . "du musst in WordPress nichts neu eintragen. Einmal auf "
            . "<em>Einstellungen \u{2192} Lizenz \u{2192} Jetzt erneut pr\u{00fc}fen</em> klicken, fertig.</p>"
            . "<p style='font-size:13px;color:#64748b'>Fragen? <a href='mailto:support@glulando.de'>support@glulando.de</a></p>"
            . "</td></tr></table></td></tr></table></body></html>";

        return (bool)$ms->send((string)$r->customer_email, 'Hallo', $subject, $html);
    } catch (\Throwable $e) {
        error_log('[WpLicenseReminder] Mail-Fehler (Lizenz ' . (int)$r->id . '): ' . $e->getMessage());
        return false;
    }
}

} // function_exists
