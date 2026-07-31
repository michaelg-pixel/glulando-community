<?php
/**
 * CourseDisclaimerController v1.0 (31.07.2026)
 *
 * Dokumentierte Kenntnisnahme vor dem Start eines Kurses.
 *
 * Abgrenzung: Das Erfolgs-Tagebuch braucht eine Einwilligung nach Art. 9
 * DSGVO, weil dort Gesundheitsdaten VERARBEITET werden. Beim Videokurs
 * werden keine Gesundheitsdaten erhoben — hier geht es um Aufklaerung und
 * Haftungsabgrenzung: Erfahrungswissen, kein medizinischer Rat, keine
 * Heilversprechen. Rechtlich ist das eine Kenntnisnahme, kein Consent.
 * Der Nachweis ist aber derselbe (Zeitpunkt, Textversion, IP, UA), deshalb
 * laeuft er ueber dieselbe Tabelle consent_log (Typ 'course_disclaimer',
 * ref_id = Kurs-ID, ref_label = Kurstitel als Momentaufnahme).
 *
 * ref_label wird bewusst mitgeschrieben: wird der Kurs spaeter umbenannt
 * oder geloescht, muss trotzdem nachweisbar bleiben, WORAUF sich die
 * Bestaetigung bezog.
 *
 * Gate greift nur bei courses.disclaimer_required = 1 (pro Kurs, damit
 * White-Label-Tenants ohne Gesundheitsbezug nicht betroffen sind).
 *
 * Endpoints (Auth):
 *   GET  /courses/{slug}/disclaimer         Status + Text
 *   POST /courses/{slug}/disclaimer/accept  Kenntnisnahme protokollieren
 */
namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class CourseDisclaimerController
{
    private const TYPE = 'course_disclaimer';

    /** Fallback, wenn der Kurs keinen eigenen Text hinterlegt hat. */
    private const DEFAULT_TITLE = 'Kurz vorab — bitte einmal lesen';
    private const DEFAULT_BODY  = <<<'TXT'
Dieser Kurs gibt Erfahrungswissen weiter. Er ersetzt keine ärztliche, therapeutische oder ernährungsmedizinische Beratung und stellt keine Diagnose und keine Behandlung dar.

- Ergebnisse sind individuell. Es wird kein bestimmter Erfolg zugesichert.
- Bei Vorerkrankungen, Medikamenteneinnahme, Essstörungen, in Schwangerschaft und Stillzeit sowie bei Minderjährigen bitte vorher ärztlich abklären.
- Beschwerden während der Umsetzung: abbrechen und ärztlichen Rat einholen.
- Bei akuten Beschwerden oder in einer Notlage wende dich an ärztliche Hilfe oder den Notruf 112.

Du entscheidest selbst, was du umsetzt, und trägst dafür die Verantwortung.
TXT;

    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    // ── STATUS + TEXT ──
    public function show(array $params): void
    {
        $uid    = $this->uid();
        $course = $this->course($params);
        if (!$course) return;

        $required = (int)($course->disclaimer_required ?? 0) === 1;
        $version  = (string)($course->disclaimer_version ?: '1.0');
        $accepted = $required ? $this->accepted($uid, (int)$course->id, $version) : true;

        $body = trim((string)($course->disclaimer_text ?? ''));
        if ($body === '') $body = self::DEFAULT_BODY;

        Response::success([
            'required'    => $required,
            'accepted'    => $accepted,
            'version'     => $version,
            'course_id'   => (int)$course->id,
            'title'       => self::DEFAULT_TITLE,
            'body'        => $body,
            'accepted_at' => $required ? $this->acceptedAt($uid, (int)$course->id, $version) : null,
        ]);
    }

    // ── KENNTNISNAHME PROTOKOLLIEREN ──
    public function accept(array $params): void
    {
        $uid    = $this->uid();
        $course = $this->course($params);
        if (!$course) return;

        if ((int)($course->disclaimer_required ?? 0) !== 1) {
            Response::success(['accepted' => true]);
            return;
        }

        $version = (string)($course->disclaimer_version ?: '1.0');

        // Doppelklick / Reload darf keine Doppeleintraege erzeugen.
        if ($this->accepted($uid, (int)$course->id, $version)) {
            Response::success(['accepted' => true]);
            return;
        }

        $tenantId = null;
        try {
            $w = $this->db->queryOne("SELECT tenant_id FROM webapps WHERE id = ?", [$this->wid()]);
            if ($w && !empty($w->tenant_id)) $tenantId = (int)$w->tenant_id;
        } catch (\Throwable $e) { /* optional */ }

        try {
            $this->db->execute(
                "INSERT INTO consent_log
                   (user_id, tenant_id, consent_type, ref_id, ref_label, version, action, ip_address, user_agent)
                 VALUES (?, ?, ?, ?, ?, ?, 'accepted', ?, ?)",
                [
                    $uid,
                    $tenantId,
                    self::TYPE,
                    (int)$course->id,
                    mb_substr((string)($course->title ?? ''), 0, 190),
                    $version,
                    mb_substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45) ?: null,
                    mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 500) ?: null,
                ]
            );
        } catch (\Throwable $e) {
            error_log('[CourseDisclaimer] ' . $e->getMessage());
            Response::error('Bestätigung konnte nicht gespeichert werden.', 500);
            return;
        }

        Response::success(['accepted' => true], 'Danke — viel Erfolg mit dem Kurs!');
    }

    // ── HELFER ──

    /** Kurs anhand Slug ODER numerischer ID, immer webapp-gescoped. */
    private function course(array $params): ?object
    {
        $slug = (string)($params['slug'] ?? '');
        if ($slug === '') { Response::error('Kurs fehlt.', 400); return null; }

        try {
            $row = $this->db->queryOne(
                "SELECT id, title, disclaimer_required, disclaimer_text, disclaimer_version
                 FROM courses
                 WHERE webapp_id = ? AND (slug = ? OR id = ?)
                 LIMIT 1",
                [$this->wid(), $slug, (int)$slug]
            );
        } catch (\Throwable $e) {
            error_log('[CourseDisclaimer] lookup: ' . $e->getMessage());
            Response::error('Kurs konnte nicht geladen werden.', 500);
            return null;
        }

        if (!$row) { Response::error('Kurs nicht gefunden.', 404); return null; }
        return $row;
    }

    /** Textversion zaehlt mit: neuer Text -> erneute Bestaetigung noetig. */
    private function accepted(int $uid, int $courseId, string $version): bool
    {
        try {
            $r = $this->db->queryOne(
                "SELECT id FROM consent_log
                 WHERE user_id = ? AND consent_type = ? AND ref_id = ?
                   AND version = ? AND action = 'accepted'
                 LIMIT 1",
                [$uid, self::TYPE, $courseId, $version]
            );
            return (bool)$r;
        } catch (\Throwable $e) { return false; }
    }

    private function acceptedAt(int $uid, int $courseId, string $version): ?string
    {
        try {
            $r = $this->db->queryOne(
                "SELECT created_at FROM consent_log
                 WHERE user_id = ? AND consent_type = ? AND ref_id = ?
                   AND version = ? AND action = 'accepted'
                 ORDER BY id DESC LIMIT 1",
                [$uid, self::TYPE, $courseId, $version]
            );
            return $r ? (string)$r->created_at : null;
        } catch (\Throwable $e) { return null; }
    }

    private function uid(): int
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert', 401); exit; }
        $uid = (int)($user->sub ?? $user->id ?? 0);
        if ($uid <= 0) { Response::error('Nicht autorisiert', 401); exit; }
        return $uid;
    }

    private function wid(): int
    {
        $wid = (int)($GLOBALS['webapp_id'] ?? 0);
        if ($wid > 0) return $wid;
        try {
            $w = $this->db->queryOne(
                "SELECT w.id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id
                 WHERE u.id = ? AND w.status = 'active' LIMIT 1",
                [$this->uid()]
            );
            if ($w) return (int)$w->id;
        } catch (\Throwable $e) { /* fallthrough */ }
        Response::error('Keine WebApp.', 404); exit;
    }
}
