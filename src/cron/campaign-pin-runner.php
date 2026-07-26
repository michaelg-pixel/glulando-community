<?php
/**
 * glulando.de — Campaign Pin Runner v1.0 (26.07.2026)
 *
 * PROBLEM: Der LAST-CALL-Post einer Kampagne (CommunityCampaignController)
 * rutscht nach dem Veroeffentlichen innerhalb weniger Stunden im Feed nach
 * unten, waehrend der Countdown noch laeuft. Das Angebot verschwindet in der
 * Masse -> Conversion-Verlust genau in der heissesten Phase.
 *
 * LOESUNG: Der Last-Call-Post wird direkt nach dem Publish oben gehalten,
 * bis der Countdown ablaeuft. Genutzt wird die BESTEHENDE Boost-Mechanik:
 *   is_pinned = 1 + boost_until = countdown_target
 * Das Entpinnen uebernimmt der bereits laufende runBoostCleanup()
 * (boost-cleanup-runner.php, minutely) -> kein eigener Unpin-Job noetig.
 *
 * IDENTIFIKATION des Last-Call-Posts (ohne neue Spalte):
 *   scheduled_posts.seeding_source = 'campaign'  (nur Kampagnen)
 *   AND cta_style = 'fire'                       (setzt der Controller nur
 *                                                 beim Beat 'lastcall';
 *                                                 'offer' bekommt 'sunset')
 *
 * SICHERHEIT / IDEMPOTENZ:
 *  - created_at innerhalb der letzten 15 Minuten -> greift nur einmal direkt
 *    nach dem Publish. Entpinnt der Admin manuell, wird NICHT neu gepinnt.
 *  - is_pinned = 0 AND boost_until IS NULL -> manuell gepinnte Posts
 *    (is_pinned=1, boost_until=NULL) werden nie angefasst.
 *  - countdown_target > NOW() -> abgelaufene Aktionen werden nicht gepinnt.
 *  - archived_at IS NULL -> archivierte Posts bleiben aussen vor.
 *
 * ZEITZONE: countdown_target wird vom Controller via gmdate() als UTC
 * geschrieben, die DB laeuft auf UTC -> Vergleich mit NOW() ist korrekt
 * (identisch zu boost-cleanup-runner.php und archive-countdown-runner.php).
 *
 * Aufruf: cli/cron-minutely.php (jede Minute).
 */

use Glulando\Core\Database;

function runCampaignPin(): void
{
    try {
        $db = Database::getInstance();

        $affected = $db->execute(
            "UPDATE posts p
               JOIN scheduled_posts sp ON sp.published_post_id = p.id
                SET p.is_pinned   = 1,
                    p.boost_until = sp.countdown_target
              WHERE sp.seeding_source    = 'campaign'
                AND sp.cta_style         = 'fire'
                AND sp.countdown_target IS NOT NULL
                AND sp.countdown_target  > NOW()
                AND p.created_at        >= DATE_SUB(NOW(), INTERVAL 15 MINUTE)
                AND p.is_pinned          = 0
                AND p.boost_until       IS NULL
                AND p.archived_at       IS NULL"
        );

        if ($affected > 0) {
            echo "  Kampagne-Pin: {$affected} Last-Call-Post(s) bis Countdown-Ende gepinnt\n";
        }
    } catch (\Throwable $e) {
        error_log('[campaign-pin-runner] ' . $e->getMessage());
        echo '  Kampagne-Pin Fehler: ' . $e->getMessage() . "\n";
    }
}
