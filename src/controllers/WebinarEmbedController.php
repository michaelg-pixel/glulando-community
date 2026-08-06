<?php
/**
 * glulando.de — WebinarEmbedController v1.4
 *
 * API fuer das einbettbare Webinar-Anmeldeformular (webinar-embed.js).
 * Erlaubt eigene Anmeldeseiten + Splittest (variant) + WhatsApp-Weg (DMChamp).
 *
 * Endpoints (api.php, public, CORS offen fuer Embed auf Fremdseiten):
 *   GET  /api/v1/webinar-embed/{slug}            → config() Slots, Titel, WA-Link, mode
 *   POST /api/v1/webinar-embed/{slug}/register   → register() E-Mail-Anmeldung
 *   POST /api/v1/webinar-embed/{slug}/wa-click   → waClick() WhatsApp-Klick-Tracking
 *
 * v1.4 06.08.2026: FIX Einwilligungs-Nachweis (DSGVO Art. 7 Abs. 1). Der
 *      consent_log-Eintrag fuer 'marketing_email' wurde mit user_id = 0 und
 *      tenant_id = 0 geschrieben — im Streitfall war damit NICHT belegbar,
 *      WER eingewilligt hat. Die Rechenschaftspflicht verlangt genau das.
 *      Seit v1.3 entsteht bei der Anmeldung ohnehin ein User, dessen ID jetzt
 *      durchgereicht und zusammen mit der tenant_id gespeichert wird.
 *      Zusaetzlich wird die Datenschutz-Zustimmung des Pflicht-Hakens
 *      protokolliert (bisher gar nicht erfasst).
 * v1.3 06.08.2026: + Community-Zugang bei der Anmeldung
 *      (WsfLeadOnboardService). Vorher entstand nur eine Zeile in
 *      webinar_registrations — kein User, keine Mitgliedschaft. Der
 *      Teilnehmer haette sich ein ZWEITES Mal registrieren muessen
 *      (Passwort + Double-Opt-in), um den Feed und damit seinen
 *      Workshop-Post zu sehen. Jetzt: passwortloser Zugang + Mitgliedschaft +
 *      Einschreibung in den Workshop-Funnel, alles in einem Schritt.
 *      Die zurueckgegebene URL zeigt auf /zugang?t=…&to=room — der erste
 *      Klick loggt ein UND fuehrt in den Raum. Ohne Zugang (Fehler oder
 *      keine Sequenz) faellt es auf den bisherigen Direkt-Link zurueck.
 * v1.2 25.06.2026: FIX "Verbindung fehlgeschlagen" — afterRegister() lief
 *      synchron VOR der JSON-Antwort; blockierender Mailjet-/Autoresponder-
 *      Call liess den fetch im Browser ins Timeout laufen. Jetzt: Response
 *      flushen → fastcgi_finish_request() → Mails im Hintergrund.
 * v1.1 25.06.2026: buildSlots() nutzt pro-Tag-Slots (schedule.slots{mon:[...]})
 *      + show_days_ahead (0..7). Alt-Format days[]+times[] bleibt Fallback.
 * v1.0 25.06.2026: Initial.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Services\AutoresponderService;
use Glulando\Services\WebinarEmailService;
use Glulando\Services\WsfLeadOnboardService;

class WebinarEmbedController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /** CORS fuer Embed auf Fremd-Domains. */
    private function cors(): void
    {
        header('Access-Control-Allow-Origin: *');
        header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
        header('Access-Control-Allow-Headers: Content-Type');
        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') { http_response_code(204); exit; }
    }

    /** JSON senden + Request beenden. */
    private function json($data, int $code = 200): void
    {
        http_response_code($code);
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode($data, JSON_UNESCAPED_UNICODE);
        exit;
    }

    /**
     * JSON senden, Verbindung zum Browser schliessen, ABER PHP weiterlaufen
     * lassen (fuer Background-Tasks wie Mailversand). Kein exit.
     */
    private function jsonFlush($data, int $code = 200): void
    {
        http_response_code($code);
        header('Content-Type: application/json; charset=UTF-8');
        header('Connection: close');
        $payload = json_encode($data, JSON_UNESCAPED_UNICODE);
        header('Content-Length: ' . strlen($payload));
        echo $payload;
        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        } else {
            while (ob_get_level() > 0) { @ob_end_flush(); }
            @flush();
        }
    }

    private function loadWebinar(string $slug): ?object
    {
        return $this->db->queryOne(
            "SELECT * FROM webinars WHERE slug = ? AND status != 'ended' LIMIT 1",
            [$slug]
        );
    }

    /** Naechste Termine aus evergreen_schedule berechnen (pro-Tag-Slots + JIT). */
    private function buildSlots(object $w): array
    {
        $slots = [];
        $sched = [];
        if (!empty($w->evergreen_schedule)) {
            $d = json_decode($w->evergreen_schedule, true);
            if (is_array($d)) $sched = $d;
        }

        $dayMap = ['sun'=>0,'mon'=>1,'tue'=>2,'wed'=>3,'thu'=>4,'fri'=>5,'sat'=>6];

        $bySlots = (isset($sched['slots']) && is_array($sched['slots'])) ? $sched['slots'] : [];
        if (empty($bySlots)) {
            $days  = is_array($sched['days'] ?? null) ? $sched['days'] : [];
            $times = is_array($sched['times'] ?? null) ? $sched['times'] : [];
            foreach ($days as $dk) { if (is_string($dk) && $times) $bySlots[$dk] = $times; }
        }

        $daysAhead = max(0, min(7, (int)($sched['show_days_ahead'] ?? 2)));

        // JIT: "naechster Start in X Min"
        if (!empty($sched['jit']['enabled'])) {
            $interval = max(5, (int)($sched['jit']['interval'] ?? 15));
            $next = new \DateTime('now', new \DateTimeZone('Europe/Berlin'));
            $min = (int)$next->format('i');
            $add = $interval - ($min % $interval);
            if ($add === 0) $add = $interval;
            $next->modify("+{$add} minutes");
            $next->setTime((int)$next->format('H'), (int)$next->format('i'), 0);
            $slots[] = [
                'type'  => 'jit',
                'label' => 'Jetzt gleich — in ' . $add . ' Min (' . $next->format('H:i') . ' Uhr)',
                'date'  => $next->format('Y-m-d'),
                'time'  => $next->format('H:i'),
            ];
        }

        // Feste Slots: heute bis +daysAhead Tage
        if (!empty($bySlots)) {
            $now = new \DateTime('now', new \DateTimeZone('Europe/Berlin'));
            $weekdays = ['So','Mo','Di','Mi','Do','Fr','Sa'];
            for ($i = 0; $i <= $daysAhead && count($slots) < 12; $i++) {
                $day = (clone $now)->modify("+{$i} days");
                $dow = (int)$day->format('w');
                $dayKey = array_search($dow, $dayMap, true);
                if ($dayKey === false || empty($bySlots[$dayKey]) || !is_array($bySlots[$dayKey])) continue;
                $times = $bySlots[$dayKey];
                sort($times);
                foreach ($times as $t) {
                    $t = trim((string)$t);
                    if (!preg_match('/^([01]?\d|2[0-3]):[0-5]\d$/', $t)) continue;
                    [$h, $m] = array_pad(explode(':', $t), 2, '0');
                    $slot = (clone $day)->setTime((int)$h, (int)$m, 0);
                    if ($slot <= $now) continue;
                    $label = ($i === 0) ? 'Heute' : (($i === 1) ? 'Morgen' : $weekdays[$dow] . '. ' . $slot->format('d.m.'));
                    $slots[] = [
                        'type'  => 'fixed',
                        'label' => $label . ' um ' . $slot->format('H:i') . ' Uhr',
                        'date'  => $slot->format('Y-m-d'),
                        'time'  => $slot->format('H:i'),
                    ];
                }
            }
        }

        if (empty($slots)) {
            $slots[] = ['type' => 'now', 'label' => 'Sofort starten', 'date' => date('Y-m-d'), 'time' => date('H:i')];
        }

        return $slots;
    }

    /** GET config: Daten fuers Embed-Rendering. */
    public function config(array $params): void
    {
        $this->cors();
        $slug = preg_replace('/[^a-z0-9\-]/i', '', (string)($params['slug'] ?? ''));
        $w = $this->loadWebinar($slug);
        if (!$w) $this->json(['success' => false, 'message' => 'Webinar nicht gefunden'], 404);

        $waUrl = trim((string)($w->whatsapp_optin_url ?? ''));
        $mode = ($waUrl === '') ? 'email' : 'both';

        $this->json([
            'success' => true,
            'data' => [
                'slug'         => $slug,
                'title'        => $w->title,
                'subtitle'     => $w->description ?? '',
                'slots'        => $this->buildSlots($w),
                'whatsapp_url' => $waUrl,
                'mode'         => $mode,
                'newsletter_label' => 'Ja, ich möchte zusätzlich den kostenlosen Newsletter erhalten (jederzeit abbestellbar).',
            ],
        ]);
    }

    /** POST register: E-Mail-Anmeldung. Gibt sofort Login-/Raum-Link zurueck. */
    public function register(array $params): void
    {
        $this->cors();
        $slug = preg_replace('/[^a-z0-9\-]/i', '', (string)($params['slug'] ?? ''));
        $w = $this->loadWebinar($slug);
        if (!$w) $this->json(['success' => false, 'message' => 'Webinar nicht gefunden'], 404);

        $body = json_decode(file_get_contents('php://input'), true) ?: [];
        $name  = trim((string)($body['name'] ?? ''));
        $email = trim((string)($body['email'] ?? ''));
        $date  = preg_replace('/[^0-9\-]/', '', (string)($body['date'] ?? ''));
        $time  = preg_replace('/[^0-9:]/', '', (string)($body['time'] ?? ''));
        $variant = substr(preg_replace('/[^a-zA-Z0-9_\-]/', '', (string)($body['variant'] ?? '')), 0, 20);
        $datenschutz = !empty($body['datenschutz']);
        $newsletter  = !empty($body['newsletter']);

        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->json(['success' => false, 'message' => 'Bitte Name und gültige E-Mail angeben.'], 422);
        }
        if (!$datenschutz) {
            $this->json(['success' => false, 'message' => 'Bitte stimme dem Datenschutz zu.'], 422);
        }

        $token = bin2hex(random_bytes(16));
        $wid = (int)$w->webapp_id;

        try {
            $regId = (int)$this->db->insert(
                "INSERT INTO webinar_registrations
                 (webinar_id, webapp_id, name, email, optin_token, token_expires_at,
                  confirmed, selected_date, selected_time, variant, newsletter_optin, source)
                 VALUES (?, ?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL 30 DAY), 1, ?, ?, ?, ?, 'email')",
                [(int)$w->id, $wid, $name, $email, $token,
                 ($date ?: null), ($time ?: null), ($variant ?: null), $newsletter ? 1 : 0]
            );
        } catch (\Throwable $e) {
            error_log('[WebinarEmbed] register insert failed: ' . $e->getMessage());
            $this->json(['success' => false, 'message' => 'Anmeldung konnte nicht gespeichert werden. Bitte erneut versuchen.'], 500);
        }

        // v1.3: Community-Zugang + Funnel-Einschreibung. Synchron, weil der
        // Antwort-Link davon abhaengt — sind aber nur DB-Writes. Schlaegt es
        // fehl, faellt der Link auf den bisherigen Direkt-Weg zurueck.
        $userId = null;
        try {
            $userId = (new WsfLeadOnboardService())->onboard(
                $w, $wid, $regId, $name, $email, ($date ?: null), ($time ?: null)
            );
        } catch (\Throwable $e) {
            error_log('[WebinarEmbed] lead onboarding failed: ' . $e->getMessage());
        }

        $host = $this->host($wid);
        $roomUrl = $userId
            ? "https://{$host}/zugang?t={$token}&to=room"
            : $this->roomUrl($wid, $slug, $token);

        // 1) Response SOFORT raus + Verbindung schliessen (Browser leitet weiter).
        $this->jsonFlush([
            'success' => true,
            'data' => ['room_url' => $roomUrl, 'newsletter' => $newsletter],
        ]);

        // 2) Erst JETZT die langsamen Tasks (Mailjet, Autoresponder).
        $this->afterRegister($w, $wid, $name, $email, $newsletter, $userId);
    }

    /** POST wa-click: WhatsApp-Weg-Tracking (Splittest). */
    public function waClick(array $params): void
    {
        $this->cors();
        $slug = preg_replace('/[^a-z0-9\-]/i', '', (string)($params['slug'] ?? ''));
        $w = $this->loadWebinar($slug);
        if (!$w) $this->json(['success' => false], 404);

        $body = json_decode(file_get_contents('php://input'), true) ?: [];
        $variant = substr(preg_replace('/[^a-zA-Z0-9_\-]/', '', (string)($body['variant'] ?? '')), 0, 20);

        try {
            $this->db->insert(
                "INSERT INTO webinar_registrations
                 (webinar_id, webapp_id, name, email, confirmed, variant, source)
                 VALUES (?, ?, 'WhatsApp-Klick', '', 0, ?, 'whatsapp_click')",
                [(int)$w->id, (int)$w->webapp_id, ($variant ?: null)]
            );
        } catch (\Throwable $e) {
            error_log('[WebinarEmbed] wa-click insert failed: ' . $e->getMessage());
        }

        $this->json(['success' => true]);
    }

    /** Tenant-Host (Subdomain) ermitteln. */
    private function host(int $webappId): string
    {
        $wa = $this->db->queryOne("SELECT subdomain FROM webapps WHERE id = ?", [$webappId]);
        $sub = strtolower(trim((string)($wa->subdomain ?? '')));
        return ($sub === '' || $sub === 'glulando' || $sub === 'www') ? 'glulando.de' : "{$sub}.glulando.de";
    }

    /** Raum-URL je Tenant-Subdomain bauen (Fallback ohne Community-Zugang). */
    private function roomUrl(int $webappId, string $slug, string $token): string
    {
        return "https://" . $this->host($webappId) . "/webinarraum/{$slug}/live?reg={$token}";
    }

    /**
     * Bestaetigungsmail + Einwilligungs-Protokoll (fail-silent).
     * Laeuft NACH der Response (Hintergrund) — darf nichts mehr ausgeben.
     */
    private function afterRegister(object $w, int $webappId, string $name, string $email, bool $newsletter, ?int $userId = null): void
    {
        // Webinar-Bestaetigungsmail (transaktional) via bestehenden Service.
        try {
            if (class_exists('\\Glulando\\Services\\WebinarEmailService')) {
                (new WebinarEmailService())->onConfirm($webappId, (int)$w->id, $email, $name);
            }
        } catch (\Throwable $e) {
            error_log('[WebinarEmbed] confirm mail failed: ' . $e->getMessage());
        }

        // v1.4: Einwilligungen zuordenbar protokollieren (Art. 7 Abs. 1).
        // Ohne user_id/tenant_id war der Eintrag als Nachweis wertlos.
        $tenantId = 0;
        try {
            $wa = $this->db->queryOne("SELECT tenant_id FROM webapps WHERE id = ?", [$webappId]);
            $tenantId = (int)($wa->tenant_id ?? 0);
        } catch (\Throwable $e) { /* Default 0 */ }

        $ip = $_SERVER['REMOTE_ADDR'] ?? '';
        $ua = mb_substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 500);

        // Datenschutz-Pflichthaken — wurde bisher gar nicht erfasst.
        // WsfLeadOnboardService schreibt ihn bereits, wenn ein Zugang entstand;
        // hier nur nachziehen, falls das Onboarding ausgefallen ist.
        if ($userId === null) {
            try {
                $this->db->insert(
                    "INSERT INTO consent_log (user_id, tenant_id, consent_type, version, action, ip_address, user_agent)
                     VALUES (0, ?, 'datenschutz', '1.0', 'accepted', ?, ?)",
                    [$tenantId, $ip, $ua]
                );
            } catch (\Throwable $e) {
                error_log('[WebinarEmbed] consent datenschutz: ' . $e->getMessage());
            }
        }

        // Newsletter NUR bei Opt-in: consent_log + Autoresponder
        if ($newsletter) {
            try {
                $this->db->insert(
                    "INSERT INTO consent_log (user_id, tenant_id, consent_type, version, action, ip_address, user_agent)
                     VALUES (?, ?, 'marketing_email', '1.0', 'accepted', ?, ?)",
                    [(int)($userId ?? 0), $tenantId, $ip, $ua]
                );
                if (class_exists('\\Glulando\\Services\\AutoresponderService')) {
                    (new AutoresponderService())->subscribe($webappId, $email, $name);
                }
            } catch (\Throwable $e) {
                error_log('[WebinarEmbed] newsletter optin failed: ' . $e->getMessage());
            }
        }
    }
}
