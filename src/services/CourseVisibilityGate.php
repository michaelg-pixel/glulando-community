<?php
/**
 * glulando.de - Course Visibility Gate v1.0 (29.07.2026)
 *
 * Ein Kurs, der an einem aktiven DS24-Mapping haengt
 * (digistore_product_mappings.course_ids), ist ein PRODUKTBESTANDTEIL -
 * kein einzeln verkaufter Kurs. Er darf fuer Nicht-Teilnehmerinnen gar
 * nicht existieren: nicht in der Kursliste, nicht auf der Verkaufsseite,
 * nicht im Player.
 *
 * Ohne dieses Gate blockiert MemberCourseController::getPlayer() zwar die
 * NUTZUNG (403 ohne Enrollment), aber die Kurskachel und die Sales-View
 * blieben fuer alle Mitglieder sichtbar - inklusive Titel, Beschreibung
 * und Vorschau-Lektionen. Fuer ein 1.500-/2.500-EUR-Coaching-Bonusmaterial
 * ist das falsch.
 *
 * Aufbau bewusst analog zum bestehenden Plugin-Gate
 * (MemberCourseController::isPluginGatedWithoutAccess), damit im Controller
 * nur eine zweite Bedingung dazukommt und kein neues Muster entsteht.
 *
 * Fail-open: Kann die Mapping-Tabelle nicht gelesen werden, wird NICHT
 * gegated. Begruendung: ein DB-Fehler darf nicht dazu fuehren, dass alle
 * regulaeren Kurse verschwinden. Die tatsaechliche Nutzung bleibt in jedem
 * Fall durch das Enrollment geschuetzt (getPlayer -> 403/404) - offen ist
 * im Fehlerfall also hoechstens die Sichtbarkeit, nie der Zugriff.
 *
 * Der Lookup wird pro Request einmal ausgefuehrt und gecached
 * (die Tabelle hat eine Handvoll Zeilen).
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class CourseVisibilityGate
{
    /** @var int[]|null Request-Cache der gegateten Kurs-IDs */
    private static ?array $gatedIds = null;

    /**
     * IDs aller Kurse, die an mindestens einem AKTIVEN Mapping haengen.
     * Inaktive Mappings zaehlen nicht - so laesst sich ein Gate durch
     * Deaktivieren des Produkts wieder aufheben.
     *
     * @return int[]
     */
    public static function gatedCourseIds(): array
    {
        if (self::$gatedIds !== null) return self::$gatedIds;

        $ids = [];
        try {
            $rows = Database::getInstance()->query(
                "SELECT course_ids FROM digistore_product_mappings
                  WHERE active = 1 AND course_ids IS NOT NULL AND course_ids <> ''"
            );
            foreach (($rows ?: []) as $r) {
                $arr = json_decode((string)($r->course_ids ?? ''), true);
                if (!is_array($arr)) continue;
                foreach ($arr as $v) {
                    $i = (int)$v;
                    if ($i > 0) $ids[$i] = true;
                }
            }
        } catch (\Throwable $e) {
            error_log('[CourseGate] gatedCourseIds: ' . $e->getMessage());
            $ids = []; // fail-open, siehe Kopf
        }

        self::$gatedIds = array_map('intval', array_keys($ids));
        return self::$gatedIds;
    }

    /** Haengt dieser Kurs an einem aktiven Produkt-Mapping? */
    public static function isGated(int $courseId): bool
    {
        if ($courseId <= 0) return false;
        return in_array($courseId, self::gatedCourseIds(), true);
    }

    /**
     * Gegatet UND der User hat kein aktives Enrollment?
     * -> Kurs fuer diesen User wie nicht-existent behandeln.
     *
     * Fail-open bei Fehler (false), damit ein DB-Problem keinen regulaeren
     * Kurs sperrt.
     */
    public static function isGatedWithoutAccess(int $courseId, int $userId): bool
    {
        if (!self::isGated($courseId)) return false;
        if ($userId <= 0) return true; // gegated + kein User -> verstecken

        try {
            $row = Database::getInstance()->queryOne(
                "SELECT 1 AS ok FROM course_enrollments
                  WHERE course_id = ? AND user_id = ? AND status = 'active' LIMIT 1",
                [$courseId, $userId]
            );
            return $row === null;
        } catch (\Throwable $e) {
            error_log('[CourseGate] isGatedWithoutAccess Kurs#' . $courseId . ': ' . $e->getMessage());
            return false;
        }
    }

    /** Nur fuer Tests/Cron: Cache leeren. */
    public static function resetCache(): void
    {
        self::$gatedIds = null;
    }
}
