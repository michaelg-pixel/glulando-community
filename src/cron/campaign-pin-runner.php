<?php
/**
 * glulando.de — Campaign Pin Runner v1.1 (25.08.2026)
 *
 * Zwei Jobs rund um die Verkaufs-Posts einer Kampagne:
 *   runCampaignPin()          — Last Call bis Countdown-Ende oben halten
 *   runCampaignSalesCleanup() — v1.1: alten Verkaufs-Post archivieren
 *
 * ------------------------------------------------------------------
 * v1.1 — NUR EIN VERKAUFS-POST GLEICHZEITIG
 *
 * PROBLEM: Eine Kampagne enthaelt zwei Verkaufs-Posts (Beat 'offer' und
 * Beat 'lastcall'). Erscheint der Last Call, steht der Angebots-Post vom
 * Vortag weiter im Feed — zwei Pitches derselben Aktion untereinander.
 * Das wirkt aufdringlich und verwaessert den aktuellen CTA.
 *
 * LOESUNG: Sobald ein NEUERER Verkaufs-Post derselben Kampagne
 * veroeffentlicht ist, wird der aeltere archiviert
 * (archived_at = NOW(), is_pinned = 0, boost_until = NULL).
 * Gleiche Mechanik wie archive-countdown-runner.php: der Post bleibt in
 * der DB (inkl. Kommentare/Likes), der Feed-Filter blendet ihn nur aus.
 * Kein Hard-Delete — versehentliches Archivieren waere reversibel.
 *
 * ZUORDNUNG ZUR KAMPAGNE (ohne neue Spalte):
 *   scheduled_posts.seeding_source = 'campaign'
 *   AND cta_style IN ('sunset','fire')   -> nur Verkaufs-Posts
 *        ('sunset' = Beat 'offer', 'fire' = Beat 'lastcall'; Mehrwert-,
 *         Story- und Proof-Posts haben cta_style = NULL und bleiben immer
 *         unangetastet)
 *   AND gleiche cta_url                  -> selbe Kampagne / selbes Angebot
 *        (Kurs-Kampagne: DS24-Produktlink bzw. Kursseite,
 *         Produkt-Kampagne: /api/v1/affiliate/click/{id})
 *
 * SICHERHEIT / IDEMPOTENZ:
 *  - Es wird immer nur der AELTERE Post archiviert (sp2.id > sp.id), der
 *    neueste Verkaufs-Post bleibt garantiert stehen.
 *  - archived_at IS NULL -> laeuft pro Post genau einmal.
 *  - cta_url IS NOT NULL -> Posts ohne CTA koennen nie getroffen werden.
 *  - Der Cleanup laeuft NACH dem Pin: der frisch gepinnte neue Post ist
 *    zu dem Zeitpunkt schon gesetzt, der alte verliert seinen Pin sauber.
 *
 * ------------------------------------------------------------------
 * v1.0 — LAST-CALL-PIN
 *
 * PROBLEM: Der LAST-CALL-Post rutscht nach dem Veroeffentlichen innerhalb
 * weniger Stunden im Feed nach unten, waehrend der Countdown noch laeuft.
 *
 * LOESUNG: is_pinned = 1 + boost_until = countdown_target. Das Entpinnen
 * uebernimmt der bereits laufende runBoostCleanup() (minutely).
 *
 * IDENTIFIKATION: seeding_source = 'campaign' AND cta_style = 'fire'.
 *
 * ZEITZONE: countdown_target wird als UTC geschrieben, die DB laeuft auf
 * UTC -> Vergleich mit NOW() korrekt (wie boost-cleanup-runner.php).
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

/**
 * v1.1: Haelt pro Kampagne genau EINEN Verkaufs-Post im Feed.
 * Archiviert jeden veroeffentlichten Verkaufs-Post, zu dem es bereits einen
 * neueren veroeffentlichten Verkaufs-Post mit derselben cta_url gibt.
 *
 * Der Self-Join auf scheduled_posts ist zulaessig (Multi-Table-UPDATE);
 * die aktualisierte Tabelle posts kommt in keiner Subquery vor -> kein
 * MySQL-Fehler 1093.
 */
function runCampaignSalesCleanup(): void
{
    try {
        $db = Database::getInstance();

        $affected = $db->execute(
            "UPDATE posts p
               JOIN scheduled_posts sp  ON sp.published_post_id = p.id
               JOIN scheduled_posts sp2 ON sp2.webapp_id       = sp.webapp_id
                                       AND sp2.cta_url         = sp.cta_url
                                       AND sp2.id              > sp.id
                                       AND sp2.seeding_source  = 'campaign'
                                       AND sp2.cta_style IN ('sunset','fire')
                                       AND sp2.status          = 'published'
                                       AND sp2.published_post_id IS NOT NULL
                SET p.archived_at = NOW(),
                    p.is_pinned   = 0,
                    p.boost_until = NULL
              WHERE sp.seeding_source = 'campaign'
                AND sp.cta_style IN ('sunset','fire')
                AND sp.cta_url IS NOT NULL
                AND sp.cta_url <> ''
                AND p.archived_at IS NULL"
        );

        if ($affected > 0) {
            echo "  Kampagne-Cleanup: {$affected} alte(r) Verkaufs-Post(s) archiviert\n";
        }
    } catch (\Throwable $e) {
        error_log('[campaign-pin-runner] cleanup: ' . $e->getMessage());
        echo '  Kampagne-Cleanup Fehler: ' . $e->getMessage() . "\n";
    }
}
