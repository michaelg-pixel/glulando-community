<?php
/**
 * AdminCourseDisclaimerController v1.0 (01.08.2026)
 *
 * Admin-Seite des Kurs-Disclaimers. Gegenstueck zu CourseDisclaimerController
 * (Member-Seite, Kenntnisnahme in consent_log).
 *
 * Warum eigener Controller statt Erweiterung von AdminCourseController:
 * additiv, kleiner Blast-Radius, keine Aenderung an bestehenden Kurs-Feldern.
 *
 * Versionierung: aendert der Admin den Text, wird disclaimer_version
 * automatisch hochgezaehlt (1.0 -> 1.1 -> ...). CourseDisclaimerController
 * prueft die Version mit — Mitglieder muessen den neuen Text erneut
 * bestaetigen. Ohne Bump waere die alte Bestaetigung faelschlich weiter
 * gueltig, obwohl der Inhalt ein anderer ist.
 *
 * Endpoints (Auth + Admin, Gruppe /api/v1/admin/courses):
 *   GET /{id}/disclaimer   Status + Text + Default-Text
 *   PUT /{id}/disclaimer   { required: 0|1, text: string }
 */
namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class AdminCourseDisclaimerController
{
    /** Muss identisch zu CourseDisclaimerController::DEFAULT_BODY bleiben. */
    private const DEFAULT_BODY = <<<'TXT'
Dieser Kurs gibt Erfahrungswissen weiter. Er ersetzt keine ärztliche, therapeutische oder ernährungsmedizinische Beratung und stellt keine Diagnose und keine Behandlung dar.

- Ergebnisse sind individuell. Es wird kein bestimmter Erfolg zugesichert.
- Bei Vorerkrankungen, Medikamenteneinnahme, Essstörungen, in Schwangerschaft und Stillzeit sowie bei Minderjährigen bitte vorher ärztlich abklären.
- Beschwerden während der Umsetzung: abbrechen und ärztlichen Rat einholen.
- Bei akuten Beschwerden oder in einer Notlage wende dich an ärztliche Hilfe oder den Notruf 112.

Du entscheidest selbst, was du umsetzt, und trägst dafür die Verantwortung.
TXT;

    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    // ── STATUS LADEN ──
    public function show(array $params): void
    {
        $row = $this->course($params);
        if (!$row) return;

        $accepted = 0;
        try {
            $c = $this->db->queryOne(
                "SELECT COUNT(*) AS n FROM consent_log
                 WHERE consent_type = 'course_disclaimer' AND ref_id = ? AND action = 'accepted'",
                [(int)$row->id]
            );
            $accepted = (int)($c->n ?? 0);
        } catch (\Throwable $e) { /* optional */ }

        Response::success([
            'course_id'    => (int)$row->id,
            'required'     => (int)($row->disclaimer_required ?? 0),
            'text'         => (string)($row->disclaimer_text ?? ''),
            'version'      => (string)($row->disclaimer_version ?: '1.0'),
            'default_text' => self::DEFAULT_BODY,
            'accept_count' => $accepted,
        ]);
    }

    // ── SPEICHERN ──
    public function save(array $params): void
    {
        $row = $this->course($params);
        if (!$row) return;

        $in       = json_decode(file_get_contents('php://input'), true) ?: [];
        $required = (int)(bool)($in['required'] ?? 0);
        $text     = trim((string)($in['text'] ?? ''));
        if (mb_strlen($text) > 5000) $text = mb_substr($text, 0, 5000);

        $oldText    = trim((string)($row->disclaimer_text ?? ''));
        $oldVersion = (string)($row->disclaimer_version ?: '1.0');

        // Textaenderung -> neue Version -> erneute Kenntnisnahme noetig.
        $version = ($text !== $oldText) ? $this->bump($oldVersion) : $oldVersion;

        try {
            $this->db->execute(
                "UPDATE courses
                 SET disclaimer_required = ?, disclaimer_text = ?, disclaimer_version = ?
                 WHERE id = ?",
                [$required, ($text !== '' ? $text : null), $version, (int)$row->id]
            );
        } catch (\Throwable $e) {
            error_log('[AdminCourseDisclaimer] ' . $e->getMessage());
            Response::error('Speichern fehlgeschlagen.', 500);
            return;
        }

        $msg = 'Gespeichert.';
        if ($version !== $oldVersion) {
            $msg = 'Gespeichert — neue Textversion ' . $version
                 . ': Mitglieder bestaetigen erneut.';
        }
        Response::success(['required' => $required, 'version' => $version], $msg);
    }

    // ── HELFER ──

    /** "1.0" -> "1.1", "1.9" -> "2.0". Fallback bei krummen Werten: "1.1". */
    private function bump(string $v): string
    {
        if (!preg_match('/^(\d+)\.(\d+)$/', $v, $m)) return '1.1';
        $major = (int)$m[1];
        $minor = (int)$m[2] + 1;
        if ($minor > 9) { $major++; $minor = 0; }
        return $major . '.' . $minor;
    }

    /** Kurs immer webapp-gescoped laden. */
    private function course(array $params): ?object
    {
        $id  = (int)($params['id'] ?? 0);
        $wid = (int)($GLOBALS['webapp_id'] ?? 0);
        if ($id <= 0)  { Response::error('Kurs fehlt.', 400); return null; }
        if ($wid <= 0) { Response::error('Webapp-Kontext fehlt.', 400); return null; }

        try {
            $row = $this->db->queryOne(
                "SELECT id, title, disclaimer_required, disclaimer_text, disclaimer_version
                 FROM courses WHERE id = ? AND webapp_id = ? LIMIT 1",
                [$id, $wid]
            );
        } catch (\Throwable $e) {
            error_log('[AdminCourseDisclaimer] lookup: ' . $e->getMessage());
            Response::error('Kurs konnte nicht geladen werden.', 500);
            return null;
        }

        if (!$row) { Response::error('Kurs nicht gefunden.', 404); return null; }
        return $row;
    }
}
