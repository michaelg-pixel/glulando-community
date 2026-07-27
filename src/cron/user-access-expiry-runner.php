<?php
/**
 * glulando.de — User Access Expiry Runner v2.1
 *
 * v2.1 27.07.2026: + Kurse laufen ab. Enrollments mit gesetztem expires_at
 *       (nur befristete Produkte, gesetzt vom TransformationAccessService)
 *       werden auf status='revoked' gestellt. Dauerhaft gekaufte Kurse haben
 *       expires_at = NULL und bleiben unangetastet.
 *
 * v2.0 27.07.2026: Trennung nach Rolle + Erinnerungen.
 *
 *   VORHER (v1.1): JEDER User mit abgelaufenem paid_access_until wurde
 *   auf status='suspended' gesetzt und paid_access_until geleert.
 *   Fuer Programm-Teilnehmerinnen (12-/24-Wochen-Angebote) ist das falsch:
 *   Ein gesperrter Account kann sich nicht einloggen -> kein Verlaengerungs-
 *   Angebot, kein Upsell, keine Rechnungseinsicht. Genau im wichtigsten
 *   Verkaufsmoment war die Tuer zu. Zusaetzlich loeschte NULL die Historie.
 *
 *   JETZT:
 *   - role member/free  -> Downgrade auf access_level='free'.
 *                          Account bleibt aktiv, Datum bleibt als Historie
 *                          stehen. Kurse/Spaces sind ueber Stufe und
 *                          payment_status gesperrt, der Login funktioniert.
 *   - role admin        -> Sperren wie bisher (Plattform-Abo gekuendigt).
 *   - role superadmin   -> NIE anfassen (v1.1 haette sich selbst aussperren
 *                          koennen, wenn dort je ein Datum gesetzt wird).
 *
 *   NEU: Erinnerungen 14 / 7 / 1 Tag(e) vor Ablauf, Dedup ueber
 *   access_expiry_notices (unique je user + stage + Ablaufdatum -> eine
 *   Verlaengerung startet automatisch einen neuen Zyklus).
 *
 *   NEU: Abgelaufene Space-Mitgliedschaften werden auf payment_status
 *   'cancelled' gesetzt. Der Zugriff wird projektweit ueber payment_status
 *   geprueft, nicht ueber expires_at -> so greifen alle vorhandenen Checks.
 *
 * Wird taeglich von cli/cron-daily.php aufgerufen. Funktionsname und Datei
 * unveraendert -> keine Anpassung in run.php noetig.
 */

use Glulando\Core\Database;
use Glulando\Services\MailService;

function runUserAccessExpiry(): void
{
    try {
        $db = Database::getInstance();

        glAccessExpiryReminders($db);
        $down = glAccessExpiryDowngradeMembers($db);
        $susp = glAccessExpirySuspendAdmins($db);
        $sp   = glAccessExpireSpaces($db);
        $en   = glAccessExpireEnrollments($db);

        error_log("[UserAccessExpiry] Fertig: {$down} Downgrades, {$susp} Admin-Sperren, "
            . "{$sp} Space-Zugaenge beendet, {$en} Kurs-Zugaenge beendet.");
    } catch (\Throwable $e) {
        error_log('[UserAccessExpiry] Fehler: ' . $e->getMessage());
    }
}

/* ═══════════════════════════════════════════════════════════
   1. Erinnerungen 14 / 7 / 1 Tage vor Ablauf
   ═══════════════════════════════════════════════════════════ */
function glAccessExpiryReminders(Database $db): void
{
    try {
        $rows = $db->query(
            "SELECT id, email, first_name, name, paid_access_until,
                    DATEDIFF(paid_access_until, CURDATE()) AS tage,
                    DATE(paid_access_until) AS bis
             FROM users
             WHERE paid_access_until IS NOT NULL
               AND status = 'active'
               AND role IN ('member','free')
               AND access_level <> 'free'
               AND DATEDIFF(paid_access_until, CURDATE()) IN (14, 7, 1)
             LIMIT 500"
        );
        if (empty($rows)) return;

        $url = glAccessRenewalUrl($db);
        $sent = 0;

        foreach ($rows as $u) {
            $stage = (int)$u->tage;
            $bis   = (string)$u->bis;

            $exists = $db->queryOne(
                "SELECT id FROM access_expiry_notices
                 WHERE user_id = ? AND stage = ? AND until_date = ? LIMIT 1",
                [(int)$u->id, $stage, $bis]
            );
            if ($exists) continue;

            $db->insert(
                "INSERT INTO access_expiry_notices (user_id, stage, until_date) VALUES (?, ?, ?)",
                [(int)$u->id, $stage, $bis]
            );

            if (glAccessSendReminder($u, $stage, $url)) $sent++;
        }

        if ($sent > 0) error_log("[UserAccessExpiry] {$sent} Erinnerung(en) versendet.");
    } catch (\Throwable $e) {
        error_log('[UserAccessExpiry] Reminder-Fehler: ' . $e->getMessage());
    }
}

/** Verlaengerungs-Link: aus platform_settings, sonst Fallback. */
function glAccessRenewalUrl(Database $db): string
{
    try {
        $row = $db->queryOne("SELECT `value` FROM platform_settings WHERE `key` = 'access_renewal_url' LIMIT 1");
        $v = trim((string)($row->value ?? ''));
        if ($v !== '') return $v;
    } catch (\Throwable $e) { /* Tabelle/Key fehlt -> Fallback */ }
    return 'https://community.glulando.de';
}

/** Eine Erinnerungsmail. Fail-silent. */
function glAccessSendReminder(object $u, int $stage, string $url): bool
{
    try {
        $ms = new MailService();
        if (!$ms->isConfigured()) return false;

        $name = trim((string)($u->first_name ?? '')) ?: (trim((string)($u->name ?? '')) ?: 'Hallo');

        if ($stage === 1) {
            $subject = 'Dein Zugang endet morgen';
            $head    = 'Morgen endet dein Zugang';
            $text    = 'ab morgen hast du keinen Zugriff mehr auf die Kurse, den Q&amp;A-Call und deine KI-Begleitung.';
        } elseif ($stage === 7) {
            $subject = 'Noch 7 Tage Zugang';
            $head    = 'Noch eine Woche';
            $text    = 'in sieben Tagen endet dein Zugang zu Kursen, Q&amp;A-Call und KI-Begleitung.';
        } else {
            $subject = 'Noch 14 Tage Zugang';
            $head    = 'Noch zwei Wochen';
            $text    = 'in zwei Wochen endet dein Zugang zu Kursen, Q&amp;A-Call und KI-Begleitung.';
        }

        $html = "<!DOCTYPE html><html><head><meta charset='utf-8'></head>
<body style='margin:0;padding:0;background:#f4f4f5;font-family:-apple-system,BlinkMacSystemFont,sans-serif;'>
<table width='100%' cellspacing='0' cellpadding='0' style='background:#f4f4f5;padding:32px 16px;'>
<tr><td align='center'>
<table width='560' cellspacing='0' cellpadding='0' style='background:#fff;border-radius:8px;overflow:hidden;max-width:560px;'>
  <tr><td style='background:#0f0f0f;padding:20px 24px;'><span style='color:#e8c97a;font-size:20px;font-weight:700;'>glulando</span></td></tr>
  <tr><td style='padding:32px 24px;'>
    <h1 style='margin:0 0 8px;font-size:22px;color:#1e293b;'>{$head}</h1>
    <p style='margin:0 0 16px;font-size:15px;color:#475569;line-height:1.6;'>Hallo {$name},<br>{$text}</p>
    <p style='margin:0 0 16px;font-size:15px;color:#475569;line-height:1.6;'>
      Wenn du weitermachen m&ouml;chtest, kannst du deinen Zugang jederzeit verl&auml;ngern.
      Deine bisherigen Fortschritte bleiben erhalten.
    </p>
    <table cellspacing='0' cellpadding='0' style='margin:24px 0;'><tr>
      <td style='background:#4f46e5;border-radius:8px;padding:14px 28px;'>
        <a href='{$url}' style='color:#fff;text-decoration:none;font-weight:600;font-size:16px;'>Zugang verl&auml;ngern</a>
      </td>
    </tr></table>
    <p style='margin:0;font-size:12px;color:#94a3b8;'>Wenn du nichts tust, endet der Zugang automatisch. Dein Konto bleibt bestehen.</p>
  </td></tr>
  <tr><td style='padding:16px 24px;background:#f8fafc;font-size:11px;color:#94a3b8;text-align:center;'>glulando.de</td></tr>
</table>
</td></tr>
</table>
</body></html>";

        $ms->send((string)$u->email, $name, $subject, $html);
        return true;
    } catch (\Throwable $e) {
        error_log('[UserAccessExpiry] Mail-Fehler: ' . $e->getMessage());
        return false;
    }
}

/* ═══════════════════════════════════════════════════════════
   2. Mitglieder: Downgrade statt Sperre
   ═══════════════════════════════════════════════════════════ */
function glAccessExpiryDowngradeMembers(Database $db): int
{
    $total = 0;
    try {
        for ($i = 0; $i < 50; $i++) {
            $rows = $db->query(
                "SELECT id FROM users
                 WHERE paid_access_until IS NOT NULL
                   AND paid_access_until < NOW()
                   AND status = 'active'
                   AND role IN ('member','free')
                   AND access_level <> 'free'
                 LIMIT 500"
            );
            if (empty($rows)) break;

            foreach ($rows as $u) {
                // paid_access_until bleibt als Historie stehen.
                // access_level='free' nimmt den Datensatz aus der Schleife.
                $db->execute("UPDATE users SET access_level = 'free' WHERE id = ?", [(int)$u->id]);
                $total++;
            }
            if (count($rows) < 500) break;
        }
    } catch (\Throwable $e) {
        error_log('[UserAccessExpiry] Downgrade-Fehler: ' . $e->getMessage());
    }
    return $total;
}

/* ═══════════════════════════════════════════════════════════
   3. Tenant-Admins: Sperre wie bisher (superadmin ausgenommen)
   ═══════════════════════════════════════════════════════════ */
function glAccessExpirySuspendAdmins(Database $db): int
{
    $total = 0;
    try {
        for ($i = 0; $i < 50; $i++) {
            $rows = $db->query(
                "SELECT id FROM users
                 WHERE paid_access_until IS NOT NULL
                   AND paid_access_until < NOW()
                   AND status = 'active'
                   AND role = 'admin'
                 LIMIT 500"
            );
            if (empty($rows)) break;

            foreach ($rows as $u) {
                $db->execute(
                    "UPDATE users SET status = 'suspended', paid_access_until = NULL WHERE id = ?",
                    [(int)$u->id]
                );
                $total++;
            }
            if (count($rows) < 500) break;
        }
    } catch (\Throwable $e) {
        error_log('[UserAccessExpiry] Admin-Sperr-Fehler: ' . $e->getMessage());
    }
    return $total;
}

/* ═══════════════════════════════════════════════════════════
   4. Abgelaufene Space-Mitgliedschaften beenden
   ═══════════════════════════════════════════════════════════ */
function glAccessExpireSpaces(Database $db): int
{
    try {
        $rows = $db->query(
            "SELECT id FROM community_space_members
             WHERE expires_at IS NOT NULL
               AND expires_at < NOW()
               AND payment_status = 'active'
             LIMIT 1000"
        );
        if (empty($rows)) return 0;

        $db->execute(
            "UPDATE community_space_members
             SET payment_status = 'cancelled'
             WHERE expires_at IS NOT NULL AND expires_at < NOW() AND payment_status = 'active'"
        );
        return count($rows);
    } catch (\Throwable $e) {
        error_log('[UserAccessExpiry] Space-Ablauf-Fehler: ' . $e->getMessage());
        return 0;
    }
}

/* ═══════════════════════════════════════════════════════════
   5. Befristete Kurs-Zugaenge beenden (v2.1)
   Nur Enrollments mit expires_at - dauerhafte Kaeufe haben NULL.
   ═══════════════════════════════════════════════════════════ */
function glAccessExpireEnrollments(Database $db): int
{
    try {
        $rows = $db->query(
            "SELECT id FROM course_enrollments
             WHERE expires_at IS NOT NULL
               AND expires_at < NOW()
               AND status = 'active'
             LIMIT 1000"
        );
        if (empty($rows)) return 0;

        $db->execute(
            "UPDATE course_enrollments
             SET status = 'revoked'
             WHERE expires_at IS NOT NULL AND expires_at < NOW() AND status = 'active'"
        );
        return count($rows);
    } catch (\Throwable $e) {
        error_log('[UserAccessExpiry] Kurs-Ablauf-Fehler: ' . $e->getMessage());
        return 0;
    }
}
