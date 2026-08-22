<?php
/**
 * ContentNotificationService v1.4
 *
 * v1.4 22.08.2026: KURS-PUBLISH-BENACHRICHTIGUNG REAKTIVIERT — jetzt mit
 *      E-Mail. Veroeffentlicht der Admin einen Kurs (draft -> published),
 *      wird ein Job in course_publish_queue gelegt; der Minuten-Cron
 *      versendet daraus Push, Glocke UND eine E-Mail mit Cover + Direktlink
 *      (CoursePublishNotifyService).
 *      WARUM UEBER EINE QUEUE: Der Publish laeuft im PHP-FPM-Request des
 *      Admins. Ein synchroner Versand an 70+ Mitglieder wuerde die
 *      Oberflaeche minutenlang blockieren und bei Timeout mitten in der
 *      Liste abbrechen. Der Hook kostet jetzt einen INSERT; die Verzoegerung
 *      bis zum Versand betraegt maximal 60 Sekunden.
 *      Doppelversand ist ueber UNIQUE(webapp_id, course_id) ausgeschlossen.
 *      run() bleibt bewusst ein No-Op: der Cron-Einstieg fuer die Queue ist
 *      cli/cron-minutely.php. Wuerde run() ebenfalls senden, koennten zwei
 *      Cron-Ebenen denselben Batch parallel abarbeiten.
 *
 * v1.3 21.07.2026: Kurs-Publish-Push deaktiviert (durch v1.4 abgeloest).
 * v1.2 26.06.2026: Deep-Link-Fix (/courses/{slug}).
 * v1.1 25.06.2026: Webinar-Broadcast entfernt.
 */

namespace Glulando\Services;

class ContentNotificationService
{
    /**
     * Vom Cron aufgerufen (run.php::runContentNotifications).
     * No-Op — die Queue wird in cli/cron-minutely.php abgearbeitet.
     */
    public function run(): array
    {
        return ['courses' => 0, 'webinars' => 0, 'pushed' => 0, 'failed' => 0];
    }

    /**
     * Controller-Hook (AdminCourseController::updateCourse bei draft->published).
     * Legt fuer Kurse einen Benachrichtigungs-Job an. Andere Typen bleiben
     * bewusst unberuehrt (Webinare laufen ueber WebinarEmailService).
     */
    public function notifyNewContent(int $wid, string $type, int $entityId,
        string $title, ?string $thumb = null, ?string $scheduledAt = null,
        ?string $slug = null
    ): array {
        if ($type !== 'course' || $wid <= 0 || $entityId <= 0) {
            return ['sent' => 0, 'failed' => 0];
        }
        CoursePublishNotifyService::queue($wid, $entityId);
        return ['sent' => 0, 'failed' => 0, 'queued' => 1];
    }
}
