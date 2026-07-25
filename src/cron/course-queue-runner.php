<?php
/**
 * glulando.de — Course Queue Runner v1.1
 * Included von run.php (minutely)
 *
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
    // v1.1: zuerst faellige geplante Kurse veroeffentlichen (guenstig, 1 Query)
    runCourseScheduledPublish();

    try {
        $handler = new \Glulando\Cron\CourseGenerationQueueHandler();
        $handler->run();
    } catch (\Throwable $e) {
        echo "  CourseQueue Error: " . $e->getMessage() . "\n";
    }
}

/**
 * v1.1: Setzt faellige Kurse (publish_at <= NOW(), status='draft') auf
 * 'published' und feuert die "Neuer Kurs"-Push mit Deep-Link.
 * publish_at wird danach geleert, damit der Kurs nicht erneut verarbeitet
 * wird, wenn ein Admin ihn spaeter wieder auf Entwurf setzt.
 */
function runCourseScheduledPublish(): void
{
    try {
        $db = \Glulando\Core\Database::getInstance();

        $due = $db->query(
            "SELECT id, webapp_id, title, slug, thumbnail_url
             FROM courses
             WHERE status = 'draft'
               AND publish_at IS NOT NULL
               AND publish_at <= NOW()
             ORDER BY publish_at ASC
             LIMIT 25"
        );
        if (empty($due)) return;

        $published = 0;
        foreach ($due as $c) {
            // Atomic Claim — nur ein Worker gewinnt die Zeile.
            $claimed = $db->execute(
                "UPDATE courses SET status = 'published', publish_at = NULL
                 WHERE id = ? AND status = 'draft' AND publish_at IS NOT NULL",
                [$c->id]
            );
            if ($claimed !== 1) continue;

            $published++;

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

        if ($published > 0) echo "  Kurs-Publish: {$published} veroeffentlicht\n";
    } catch (\Throwable $e) {
        echo "  Kurs-Publish Error: " . $e->getMessage() . "\n";
    }
}
