<?php
/**
 * ContentNotificationService v1.3
 *
 * v1.3 21.07.2026: KURS-PUBLISH-PUSH DEAKTIVIERT.
 *      Es wird KEIN Push mehr gesendet, wenn ein Kurs veroeffentlicht wird —
 *      weder durch den Cron (run()) noch durch den Controller-Hook
 *      (AdminCourseController v1.7 -> notifyNewContent). Beide Pfade sind
 *      jetzt No-Ops. Member werden stattdessen benachrichtigt, wenn eine
 *      KI-KAMPAGNE (CommunityCampaignController) ihre Posts veroeffentlicht:
 *      run.php::publishScheduledPosts() ruft pro publiziertem Post
 *      ScheduledPostController::sendPublishPush() auf (Push + In-App-
 *      Notification an alle Member). Dieser Service bleibt als Huelle
 *      bestehen, damit bestehende Aufrufer (Cron runContentNotifications,
 *      AdminCourseController) ohne Aenderung weiterlaufen.
 *
 * v1.2 26.06.2026: Deep-Link-Fix (/courses/{slug}).
 * v1.1 25.06.2026: Webinar-Broadcast entfernt.
 */

namespace Glulando\Services;

class ContentNotificationService
{
    /**
     * Vom Cron aufgerufen (run.php::runContentNotifications).
     * v1.3: No-Op — Kurs-Publish loest keinen Push mehr aus.
     */
    public function run(): array
    {
        return ['courses' => 0, 'webinars' => 0, 'pushed' => 0, 'failed' => 0];
    }

    /**
     * Controller-Hook (AdminCourseController::updateCourse bei draft->published).
     * v1.3: No-Op fuer ALLE Typen — kein Content-Publish-Push mehr.
     */
    public function notifyNewContent(int $wid, string $type, int $entityId,
        string $title, ?string $thumb = null, ?string $scheduledAt = null,
        ?string $slug = null
    ): array {
        return ['sent' => 0, 'failed' => 0];
    }
}
