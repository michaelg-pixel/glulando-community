<?php
/**
 * glulando.de — WsfLeadOnboardService v1.2 (07.09.2026)
 *
 * Macht aus einer Webinar-Anmeldung sofort einen Community-Zugang.
 *
 * v1.2: FIX Zweitanmeldung blieb unverknuepft. webinar_registrations traegt
 *       UNIQUE (webinar_id, user_id). Meldete sich jemand ein ZWEITES Mal
 *       zum selben Webinar an, lief linkRegistration() in einen
 *       Duplicate-Key, der hier fail-silent geschluckt wurde — die neue
 *       Zeile behielt user_id = NULL. Folgen: der Zugangslink war tot
 *       (bis WsfJoinController v1.7) und Reporting/Segmente zaehlten diese
 *       Leads nicht. Jetzt gilt: die AKTUELLSTE Anmeldung gewinnt. Aeltere
 *       Zeilen desselben Webinars werden entkoppelt, danach wird die neue
 *       verknuepft. Kein Zugangsverlust — eine Zeile ohne user_id loest
 *       WsfJoinController ueber die hinterlegte E-Mail auf.
 * v1.1: + Tag 'workshop-angemeldet' (TagService). Der Einstiegspunkt jeder
 *       spaeteren Segmentierung — ohne ihn liesse sich nicht unterscheiden,
 *       wer ueber den Workshop kam und wer regulaer beigetreten ist.
 *
 * WARUM: Bisher erzeugte die Anmeldung nur eine Zeile in
 * webinar_registrations — kein User, keine Mitgliedschaft. Der Lead haette
 * sich ein ZWEITES Mal registrieren muessen (Passwort + Double-Opt-in), um
 * den Feed und damit seinen Workshop-Post zu sehen. Genau diese zweite
 * Huerde faellt hier weg. Das Formular bleibt wie es ist — vereinfacht wird
 * der Schritt DANACH.
 *
 * PASSWORTLOS: Der User bekommt einen Zufalls-Hash als Passwort, den niemand
 * kennt. Login laeuft ueber den Magic-Link (WsfJoinController). Setzt der
 * Nutzer spaeter selbst ein Passwort, funktioniert der normale Login zusaetzlich.
 *
 * DOUBLE-OPT-IN: email_verified_at bleibt bewusst NULL. Der Community-Zugang
 * ist eine Service-Leistung zur gebuchten Anmeldung und braucht kein DOI;
 * die Marketing-Einwilligung wird davon GETRENNT im consent_log gefuehrt.
 * Verifiziert wird beim ersten Magic-Link-Klick.
 *
 * Fail-silent nach aussen: schlaegt hier etwas fehl, darf die Webinar-
 * Anmeldung NIE scheitern — der Teilnehmer kommt in jedem Fall in den Raum.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class WsfLeadOnboardService
{
    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    /**
     * @return int|null user_id, oder null wenn kein Zugang angelegt werden konnte
     */
    public function onboard(
        object $webinar,
        int $webappId,
        int $registrationId,
        string $name,
        string $email,
        ?string $selectedDate,
        ?string $selectedTime
    ): ?int {
        $email = strtolower(trim($email));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) return null;

        $wa = $this->db->queryOne("SELECT id, tenant_id FROM webapps WHERE id = ? LIMIT 1", [$webappId]);
        if (!$wa || empty($wa->tenant_id)) return null;
        $tenantId = (int)$wa->tenant_id;

        $userId = $this->findOrCreateUser($tenantId, $webappId, $name, $email);
        if (!$userId) return null;

        $this->ensureMembership($userId, $webappId);
        $this->linkRegistration($registrationId, $userId, (int)($webinar->id ?? 0));
        $this->logConsent($userId, $tenantId);
        $this->applyTags($userId, $webappId, $webinar);
        $this->enrollFunnel($webinar, $webappId, $userId, $registrationId, $selectedDate, $selectedTime);

        return $userId;
    }

    // ────────────────────────────────────────────────── User

    private function findOrCreateUser(int $tenantId, int $webappId, string $name, string $email): ?int
    {
        $existing = $this->db->queryOne(
            "SELECT id FROM users WHERE email = ? AND tenant_id = ? LIMIT 1",
            [$email, $tenantId]
        );
        if ($existing) return (int)$existing->id;

        $name = trim($name) !== '' ? mb_substr(trim($name), 0, 120) : 'Teilnehmer';
        $parts = explode(' ', $name, 2);
        $firstName = $parts[0];
        $lastName  = $parts[1] ?? '';

        // Passwortloser Zugang: unerratbarer Hash, kein Klartext existiert.
        $placeholder = password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT);
        $ip = $_SERVER['REMOTE_ADDR'] ?? null;

        try {
            return (int)$this->db->insert(
                "INSERT INTO users
                   (tenant_id, email, password, name, first_name, last_name,
                    role, access_level, status, email_verified_at, tos_accepted_at,
                    registration_ip, active_webapp_id, signup_webapp_id, signup_utm_source, created_at)
                 VALUES (?,?,?,?,?,?, 'free','free','active', NULL, NOW(), ?, ?, ?, 'webinar', NOW())",
                [$tenantId, $email, $placeholder, $name, $firstName, $lastName, $ip, $webappId, $webappId]
            );
        } catch (\Throwable $e) {
            // Race: parallele Anmeldung mit derselben Adresse -> erneut lesen.
            error_log('[WsfLeadOnboard] user insert: ' . $e->getMessage());
            $again = $this->db->queryOne(
                "SELECT id FROM users WHERE email = ? AND tenant_id = ? LIMIT 1",
                [$email, $tenantId]
            );
            return $again ? (int)$again->id : null;
        }
    }

    private function ensureMembership(int $userId, int $webappId): void
    {
        try {
            $this->db->execute(
                "INSERT INTO user_community_memberships (user_id, webapp_id, role, joined_at)
                 VALUES (?, ?, 'member', NOW())
                 ON DUPLICATE KEY UPDATE role = IF(role='moderator','moderator',role)",
                [$userId, $webappId]
            );
        } catch (\Throwable $e) {
            error_log('[WsfLeadOnboard] membership: ' . $e->getMessage());
        }
    }

    /**
     * v1.2: Registrierung verknuepfen — auch bei Zweitanmeldung.
     *
     * Erst der direkte Weg. Greift er nicht (Duplicate-Key wegen
     * UNIQUE (webinar_id, user_id)), wird getauscht: aeltere Zeilen
     * desselben Webinars verlieren die Verknuepfung, die neue bekommt sie.
     * NULL kollidiert in InnoDB nicht mit sich selbst — der Index bleibt
     * unangetastet und muss nicht geaendert werden.
     *
     * Beides in einer Transaktion: bricht der zweite Schritt ab, bleibt die
     * alte Verknuepfung bestehen statt beide Zeilen unverknuepft zu lassen.
     */
    private function linkRegistration(int $registrationId, int $userId, int $webinarId): void
    {
        if ($registrationId <= 0 || $userId <= 0) return;

        try {
            $this->db->execute(
                "UPDATE webinar_registrations SET user_id = ? WHERE id = ? AND user_id IS NULL",
                [$userId, $registrationId]
            );
        } catch (\Throwable $e) {
            // Duplicate-Key ist hier der Regelfall bei Zweitanmeldung.
            error_log('[WsfLeadOnboard] link direkt: ' . $e->getMessage());
        }

        if ($this->isLinked($registrationId, $userId)) return;
        if ($webinarId <= 0) return;

        try {
            $this->db->beginTransaction();
            $this->db->execute(
                "UPDATE webinar_registrations SET user_id = NULL
                 WHERE webinar_id = ? AND user_id = ? AND id <> ?",
                [$webinarId, $userId, $registrationId]
            );
            $this->db->execute(
                "UPDATE webinar_registrations SET user_id = ? WHERE id = ? AND user_id IS NULL",
                [$userId, $registrationId]
            );
            $this->db->commit();
        } catch (\Throwable $e) {
            try { $this->db->rollBack(); } catch (\Throwable $e2) { /* nichts offen */ }
            error_log('[WsfLeadOnboard] link tausch: ' . $e->getMessage());
        }
    }

    /** Prueft, ob die Zeile bereits am erwarteten Konto haengt. */
    private function isLinked(int $registrationId, int $userId): bool
    {
        try {
            $row = $this->db->queryOne(
                "SELECT user_id FROM webinar_registrations WHERE id = ? LIMIT 1",
                [$registrationId]
            );
            return $row && (int)($row->user_id ?? 0) === $userId;
        } catch (\Throwable $e) {
            error_log('[WsfLeadOnboard] isLinked: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Datenschutz-Zustimmung dokumentieren (Pflicht-Haken im Formular).
     * Marketing-Einwilligung wird hier BEWUSST nicht gesetzt — die haengt am
     * separaten Newsletter-Haken und wird woanders protokolliert.
     */
    private function logConsent(int $userId, int $tenantId): void
    {
        try {
            $ip = $_SERVER['REMOTE_ADDR'] ?? '';
            $ua = mb_substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 500);
            $this->db->insert(
                "INSERT INTO consent_log (user_id, tenant_id, consent_type, version, action, ip_address, user_agent)
                 VALUES (?, ?, 'datenschutz', '1.0', 'accepted', ?, ?)",
                [$userId, $tenantId, $ip, $ua]
            );
        } catch (\Throwable $e) {
            error_log('[WsfLeadOnboard] consent: ' . $e->getMessage());
        }
    }

    /**
     * v1.1: Herkunfts-Tags. Zusaetzlich zum allgemeinen 'workshop-angemeldet'
     * ein Tag pro Webinar-Slug — so laesst sich spaeter unterscheiden, aus
     * welchem Workshop jemand kam, ohne die Registrierungen zu joinen.
     */
    private function applyTags(int $userId, int $webappId, object $webinar): void
    {
        try {
            $keys = ['workshop-angemeldet'];
            $slug = trim((string)($webinar->slug ?? ''));
            if ($slug !== '') $keys[] = 'workshop-' . $slug;
            TagService::tagMany($userId, $webappId, $keys, 'system');
        } catch (\Throwable $e) {
            error_log('[WsfLeadOnboard] tags: ' . $e->getMessage());
        }
    }

    // ──────────────────────────────────────────────── Funnel

    private function enrollFunnel(
        object $webinar,
        int $webappId,
        int $userId,
        int $registrationId,
        ?string $selectedDate,
        ?string $selectedTime
    ): void {
        try {
            $svc = new WsfRunService();
            $seq = $svc->activeSequence($webappId, (int)$webinar->id);
            if (!$seq) return; // keine aktive Sequenz -> nur Community-Zugang

            $startAt = $svc->startAtUtc($selectedDate, $selectedTime);
            if ($startAt === null) {
                // Kein Termin gewaehlt (Fallback "Sofort starten"): jetzt als T0.
                $startAt = gmdate('Y-m-d H:i:s');
            }
            $svc->enroll($webappId, (int)$seq->id, $userId, $registrationId, $startAt);
        } catch (\Throwable $e) {
            error_log('[WsfLeadOnboard] enroll: ' . $e->getMessage());
        }
    }
}
