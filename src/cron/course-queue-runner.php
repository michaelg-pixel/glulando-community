<?php
/**
 * glulando.de — Course Queue Runner v1.3
 * Included von run.php (minutely)
 *
 * v1.3 31.07.2026: PUSH-DOPPLUNG VERMEIDEN. Seit CommunityCampaignController
 *      v1.9 setzt eine Kampagne courses.publish_at auf den Angebots-Post
 *      minus 5 Minuten. Ohne Gegenmassnahme feuerte hier die "Neuer Kurs"-Push
 *      und 5 Minuten spaeter die Push des Angebots-Posts (publishScheduledPosts)
 *      -> zwei Benachrichtigungen fuer dieselbe Sache, und bei 3 freien Pushes
 *      pro Tag zwei verbrannte Slots.
 *      Neu: coursePublishIsCampaign() prueft, ob zum Kurs ein Kampagnen-Verkaufspost
 *      (seeding_source='campaign', linked_type='course') im Fenster
 *      -15 Min bis +30 Min liegt. Wenn ja, wird die Kurs-Push uebersprungen —
 *      der Kampagnen-Post ist die Ankuendigung.
 *      Manuell geplante Kurse (AdminCourseScheduleController) haben keinen
 *      solchen Post und pushen unveraendert weiter.
 *      Kein Schema-Eingriff, rein additive Abfrage, fail-silent.
 * v1.2 25.07.2026: runCourseScheduledPublish() schaltet jetzt auch BUNDLES
 *      frei (course_bundles.publish_at -> active=1).
 * v1.1 25.07.2026: + runCourseScheduledPublish() — zeitgesteuerte
 *      Veroeffentlichung. Kurse mit courses.publish_at <= NOW() und
 *      status='draft' gehen automatisch live. Wird aus
 *      runCourseGenerationQueue() heraus aufgerufen, damit run.php
 *      unveraendert bleibt (minutely-Takt).
 *      Race-Schutz: Atomic Claim (UPDATE ... WHERE status='draft').
 *      Push fail-silent — ein Push-Fehler darf das Publish nie blockieren.
 */

function runCourseGenerationQueue(): void
{
    // v1.1: zuerst faellige geplante Kurse/Bundles veroeffentlichen
    runCourseScheduledPublish();

    try {
        $handler = new \Glulando\Cron\CourseGenerationQueueHandler();
        $handler->run();
    } catch (\Throwable $e) {
        echo "  CourseQueue Error: " . $e->getMessage() . "\n";
    }
}

/**
 * v1.3: Geht dieser Kurs im Rahmen einer Kampagne live? Erkennung ueber einen
 * Kampagnen-Verkaufspost (seeding_source='campaign') auf denselben Kurs, der
 * zeitlich unmittelbar anschliesst. Dann uebernimmt der Post die Ankuendigung
 * und die "Neuer Kurs"-Push entfaellt.
 * Fail-silent: im Zweifel false -> Push laeuft wie bisher.
 */
function coursePublishIsCampaign(int $webappId, int $courseId): bool
{
    try {
        $row = \Glulando\Core\Database::getInstance()->queryOne(
            "SELECT 1 AS x FROM scheduled_posts
             WHERE webapp_id = ? AND linked_type = 'course' AND linked_id = ?
               AND seeding_source = 'campaign'
               AND scheduled_at BETWEEN DATE_SUB(NOW(), INTERVAL 15 MINUTE)
                                    AND DATE_ADD(NOW(), INTERVAL 30 MINUTE)
             LIMIT 1",
            [$webappId, $courseId]
        );
        return (bool)$row;
    } catch (\Throwable $e) {
        error_log('[CoursePublish] campaign check: ' . $e->getMessage());
        return false;
    }
}

/**
 * v1.1/v1.2: Setzt faellige Kurse (publish_at <= NOW(), status='draft') auf
 * 'published' und faellige Bundles (publish_at <= NOW(), active=0) auf
 * active=1. publish_at wird danach geleert, damit nichts doppelt verarbeitet
 * wird, falls der Admin spaeter wieder auf Entwurf zurueckstellt.
 * Kurse feuern zusaetzlich die "Neuer Kurs"-Push (fail-silent) — ausser der
 * Kurs geht ueber eine Kampagne live (v1.3).
 */
function runCourseScheduledPublish(): void
{
    try {
        $db = \Glulando\Core\Database::getInstance();

        /* ---- Kurse ---- */
        $due = $db->query(
            "SELECT id, webapp_id, title, slug, thumbnail_url
             FROM courses
             WHERE status = 'draft'
               AND publish_at IS NOT NULL
               AND publish_at <= NOW()
             ORDER BY publish_at ASC
             LIMIT 25"
        );

        $published = 0;
        $muted     = 0;
        foreach (($due ?: []) as $c) {
            // Atomic Claim — nur ein Worker gewinnt die Zeile.
            $claimed = $db->execute(
                "UPDATE courses SET status = 'published', publish_at = NULL
                 WHERE id = ? AND status = 'draft' AND publish_at IS NOT NULL",
                [$c->id]
            );
            if ($claimed !== 1) continue;

            $published++;

            // v1.3: Kampagne kuendigt den Kurs selbst an -> keine zweite Push.
            if (coursePublishIsCampaign((int)$c->webapp_id, (int)$c->id)) {
                $muted++;
                continue;
            }

            // Push fail-silent (Duplikat-Schutz liegt im Service)
            try {
                (new \Glulando\Services\ContentNotificationService())->notifyNewContent(
                    (int)$c->webapp_id,
                    'course',
                    (int)$c->id,
                    (string)($c->title ?: 'Neuer Kurs'),
                    ($c->thumbnail_url ?: null),
                    null,
                    (string)($c->slug ?? '')
                );
            } catch (\Throwable $e) {
                error_log('[CoursePublish #' . $c->id . '] push: ' . $e->getMessage());
            }
        }

        /* ---- Bundles (v1.2) ---- */
        $dueB = $db->query(
            "SELECT id, name
             FROM course_bundles
             WHERE (active = 0 OR active IS NULL)
               AND publish_at IS NOT NULL
               AND publish_at <= NOW()
             ORDER BY publish_at ASC
             LIMIT 25"
        );

        $bundlesLive = 0;
        foreach (($dueB ?: []) as $b) {
            $claimed = $db->execute(
                "UPDATE course_bundles SET active = 1, publish_at = NULL
                 WHERE id = ? AND (active = 0 OR active IS NULL) AND publish_at IS NOT NULL",
                [$b->id]
            );
            if ($claimed === 1) $bundlesLive++;
        }

        if ($published > 0) {
            echo "  Kurs-Publish: {$published} veroeffentlicht"
               . ($muted > 0 ? " ({$muted}x Push unterdrueckt, Kampagne)" : '') . "\n";
        }
        if ($bundlesLive > 0) echo "  Bundle-Publish: {$bundlesLive} veroeffentlicht\n";
    } catch (\Throwable $e) {
        echo "  Kurs-Publish Error: " . $e->getMessage() . "\n";
    }
}
