<?php
/**
 * glulando.de — WebinarEmbedController v1.8
 *
 * API fuer das einbettbare Webinar-Anmeldeformular (webinar-embed.js).
 * Erlaubt eigene Anmeldeseiten + Splittest (variant) + WhatsApp-Weg (DMChamp).
 *
 * Endpoints (api.php, public, CORS offen fuer Embed auf Fremdseiten):
 *   GET  /api/v1/webinar-embed/{slug}            → config() Slots, Titel, WA-Link, mode
 *   POST /api/v1/webinar-embed/{slug}/register   → register() E-Mail-Anmeldung
 *   POST /api/v1/webinar-embed/{slug}/wa-click   → waClick() WhatsApp-Klick-Tracking
 *
 * v1.8 01.09.2026: TRIPWIRE ZWISCHEN ANMELDUNG UND RAUM.
 *   Bisher sprang der Angemeldete unmittelbar in den Webinarraum. Damit war
 *   der Moment mit der hoechsten Aufmerksamkeit — direkt nach der Zusage —
 *   ungenutzt. Ist an einem Webinar thank_you_config.tripwire_url gesetzt,
 *   liefert register() jetzt diese Seite als room_url zurueck; der echte
 *   Zugangslink haengt url-kodiert als ?r= daran und wird dort als
 *   "Nein danke"-Weg angeboten — niemand wird ausgesperrt.
 *   Bewusst PRO WEBINAR konfiguriert und nicht global: fremde Tenants, die
 *   das Embed nutzen, duerfen davon nichts merken. Ohne Eintrag bleibt das
 *   Verhalten exakt wie vorher. Nur https-Ziele werden akzeptiert, damit
 *   ueber die Konfiguration kein unsicheres Ziel eingeschleust werden kann.
 *   Kein Eingriff in webinar-embed.js noetig — das Feld heisst weiterhin
 *   room_url, es zeigt nur auf die vorgeschaltete Seite.
 * v1.7.1 13.08.2026: FIX lockReferral() nutzte query() — das ist im
 *   Database-Wrapper der SELECT-Weg (fetchAll auf einem UPDATE). Fuer
 *   schreibende Statements ist execute() vorgesehen.
 * v1.7 13.08.2026: AFFILIATE-ZUORDNUNG SERVERSEITIG.
 *   Bisher lebte die DS24-Affiliate-ID nur im Browser-Cookie. Loescht der
 *   Interessent seine Cookies, wechselt er das Geraet oder greift Safari-ITP,
 *   war die Zuordnung weg — und das faellt im Workshop-Funnel besonders ins
 *   Gewicht, weil der Kauf-Link erst Tage spaeter in der Community erscheint.
 *   Jetzt wird die ID bei der Anmeldung mitgeschickt (gl-ds24-aff.js) und
 *   dauerhaft gespeichert:
 *     - webinar_registrations.ds24_aff / .ds24_cam  → Lead-Ebene, jede Anmeldung
 *     - users.referral_digistore_id + referral_locked_at → User-Ebene
 *       (bestehende Felder, die der Superadmin-Partner-Chip bereits auswertet)
 *   Auf User-Ebene gilt FIRST TOUCH: ein bereits gesetzter Partner wird nicht
 *   ueberschrieben. Sonst koennte ein zweiter Affiliate einen fremden Lead
 *   einfach uebernehmen, indem er ihn ein zweites Mal anmeldet.
 * v1.6 11.08.2026: JIT-Vorlauf auf 60 s + Antwort nicht mehr cachebar.
 *   (1) Der Mindestvorlauf von 90 s liess den JIT-Slot zu frueh auf den
 *       naechsten Rasterpunkt springen: um 09:44:30 war 09:45 nur 30 s
 *       entfernt, angezeigt wurde deshalb 09:50 — also "in 6 Min", obwohl
 *       das Raster auf 5 Minuten steht. Der Vorlauf ist jetzt 60 s. Wer sich
 *       drei Minuten vor dem Start anmeldet, bekommt auch den Start in drei
 *       Minuten; erst in der letzten Minute rueckt der Termin weiter.
 *   (2) resolveStart() nutzte 30 s Puffer, der JIT-Slot 90 s — zwei
 *       verschiedene Grenzen fuer dieselbe Frage. Beide jetzt 60 s.
 *   (3) Die Antworten trugen keine Cache-Header. Die Slot-Liste ist
 *       sekundengenau zeitabhaengig; Cloudflare/Browser/Proxy durften sie
 *       trotzdem aufbewahren und damit laengst abgelaufene Termine
 *       ausliefern. Jetzt durchgaengig no-store.
 * v1.5 07.08.2026: ZWEI FIXES an der Terminlogik.
 *   (1) loadWebinar() ignorierte die webapp_id. Slugs sind nur PRO TENANT
 *       eindeutig ("test" existiert in webapp 1 und 138) — das Formular zog
 *       also je nach Zeilenreihenfolge die Termine des falschen Webinars,
 *       und die Anmeldung landete am falschen Datensatz. Jetzt zuerst
 *       Tenant-Treffer (TenantMiddleware), erst dann eindeutiger Fallback.
 *   (2) JIT ("Jetzt gleich") wurde nur beim SEITENAUFBAU berechnet. Lag das
 *       Formular ein paar Minuten offen, war der gewaehlte Start bereits
 *       vorbei → im Raum Countdown auf den naechsten Tag bzw. Sperrseite
 *       "Einlass geschlossen". register() prueft den Termin jetzt server-
 *       seitig und korrigiert abgelaufene Slots auf den naechsten gueltigen
 *       Start.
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
    /**
     * v1.6: Mindestvorlauf fuer den JIT-Termin in Sekunden. Innerhalb dieser
     * Spanne vor dem Start ist eine Anmeldung auf genau diesen Termin nicht
     * mehr moeglich — sie wuerde waehrend des Absendens ablaufen. Gilt fuer
     * die Anzeige (buildSlots) UND die Gegenpruefung (resolveStart), damit
     * beide dieselbe Grenze verwenden.
     */
    private const MIN_LEAD_SEC = 60;

    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * CORS fuer Embed auf Fremd-Domains.
     * v1.6: zusaetzlich no-store — die Slot-Liste ist zeitabhaengig und darf
     * an keiner Stelle (Cloudflare, Browser, Proxy) zwischengespeichert
     * werden, sonst zeigt das Formular abgelaufene Termine.
     */
    private function cors(): void
    {
        header('Access-Control-Allow-Origin: *');
        header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
        header('Access-Control-Allow-Headers: Content-Type');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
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

    /**
     * v1.7: DS24-Kennungen saeubern. Erlaubt sind die Zeichen, die
     * Digistore24 fuer Affiliate-IDs und campaignkeys zulaesst; alles andere
     * fliegt raus, damit nichts Fremdes in die Kauf-URL wandern kann.
     */
    private function cleanDs24(string $v): string
    {
        $v = preg_replace('/[^A-Za-z0-9._@\-]/', '', trim($v));
        return substr((string)$v, 0, 64);
    }

    /**
     * Webinar laden. v1.5: Slugs sind nur pro Tenant eindeutig — deshalb
     * zuerst im aktuellen Tenant suchen (TenantMiddleware setzt webapp_id
     * anhand des Hosts, auch bei CORS-Embeds auf Fremdseiten, weil die API
     * immer ueber die Tenant-Subdomain laeuft). Nur wenn dort nichts liegt,
     * greift der eindeutige Fallback (aeltester Treffer).
     */
    private function loadWebinar(string $slug): ?object
    {
        $wid = (int)($GLOBALS['webapp_id'] ?? 0);
        if ($wid > 0) {
            $w = $this->db->queryOne(
                "SELECT * FROM webinars
                 WHERE slug = ? AND webapp_id = ? AND status != 'ended' LIMIT 1",
                [$slug, $wid]
            );
            if ($w) return $w;
        }
        return $this->db->queryOne(
            "SELECT * FROM webinars
             WHERE slug = ? AND status != 'ended' ORDER BY id ASC LIMIT 1",
            [$slug]
        );
    }

    /**
     * Naechster JIT-Start ab jetzt (Raster = interval Minuten).
     * $minLeadSec verhindert Starts, die schon waehrend des Ausfuellens
     * ablaufen. v1.6: 60 s statt 90 s — bei einem 5-Minuten-Raster sprang
     * der Termin sonst schon 1,5 Minuten vorher auf den naechsten Punkt.
     */
    private function nextJitStart(int $interval, ?int $minLeadSec = null): \DateTime
    {
        $minLeadSec = $minLeadSec ?? self::MIN_LEAD_SEC;
        $interval = max(5, $interval);
        $now  = new \DateTime('now', new \DateTimeZone('Europe/Berlin'));
        $next = (clone $now)->setTime((int)$now->format('H'), (int)$now->format('i'), 0);
        $guard = 0;
        do {
            $add = $interval - ((int)$next->format('i') % $interval);
            if ($add <= 0) $add = $interval;
            $next->modify("+{$add} minutes");
            $guard++;
        } while (($next->getTimestamp() - $now->getTimestamp()) < $minLeadSec && $guard < 20);
        return $next;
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
            $next = $this->nextJitStart((int)($sched['jit']['interval'] ?? 15));
            $mins = max(1, (int)ceil(($next->getTimestamp() - time()) / 60));
            $slots[] = [
                'type'  => 'jit',
                'label' => 'Jetzt gleich — in ' . $mins . ' Min (' . $next->format('H:i') . ' Uhr)',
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
                    if (count($slots) >= 12) break;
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

    /**
     * v1.5: Gewaehlten Termin serverseitig gegenpruefen.
     * Das Formular berechnet die Slots beim Seitenaufbau. Wird es erst
     * Minuten spaeter abgeschickt, ist der Termin (v.a. der JIT-Slot) laengst
     * vorbei — der Teilnehmer landet dann im Countdown auf den naechsten Tag
     * oder auf der Sperrseite. Abgelaufene Termine werden deshalb auf den
     * naechsten gueltigen Start korrigiert.
     *
     * v1.6: Grenze ist jetzt MIN_LEAD_SEC (60 s) statt 30 s — dieselbe
     * Schwelle wie in der Anzeige. Ein Termin, der in weniger als einer
     * Minute startet, wird also nicht mehr angenommen und rueckt weiter.
     *
     * @return array{0:string,1:string} [date 'Y-m-d', time 'H:i']
     */
    private function resolveStart(object $w, string $date, string $time): array
    {
        $tz  = new \DateTimeZone('Europe/Berlin');
        $now = new \DateTime('now', $tz);

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) && preg_match('/^\d{1,2}:[0-5]\d$/', $time)) {
            [$h, $m] = array_pad(explode(':', $time), 2, '0');
            $sel = \DateTime::createFromFormat(
                'Y-m-d H:i:s',
                $date . ' ' . sprintf('%02d:%02d:00', (int)$h, (int)$m),
                $tz
            );
            if ($sel && ($sel->getTimestamp() - $now->getTimestamp()) >= self::MIN_LEAD_SEC) {
                return [$date, sprintf('%02d:%02d', (int)$h, (int)$m)];
            }
        }

        foreach ($this->buildSlots($w) as $s) {
            if (($s['type'] ?? '') === 'now') continue;
            return [(string)$s['date'], (string)$s['time']];
        }

        return [$now->format('Y-m-d'), $now->format('H:i')];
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

        // v1.7: Affiliate-Zuordnung aus dem Promolink (gl-ds24-aff.js).
        $aff = $this->cleanDs24((string)($body['aff'] ?? ''));
        $cam = $this->cleanDs24((string)($body['campaignkey'] ?? ''));

        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->json(['success' => false, 'message' => 'Bitte Name und gültige E-Mail angeben.'], 422);
        }
        if (!$datenschutz) {
            $this->json(['success' => false, 'message' => 'Bitte stimme dem Datenschutz zu.'], 422);
        }

        // v1.5: abgelaufenen/veralteten Termin auf naechsten gueltigen Start ziehen.
        [$date, $time] = $this->resolveStart($w, (string)$date, (string)$time);

        $token = bin2hex(random_bytes(16));
        $wid = (int)$w->webapp_id;

        try {
            $regId = (int)$this->db->insert(
                "INSERT INTO webinar_registrations
                 (webinar_id, webapp_id, name, email, optin_token, token_expires_at,
                  confirmed, selected_date, selected_time, variant, newsletter_optin, source,
                  ds24_aff, ds24_cam)
                 VALUES (?, ?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL 30 DAY), 1, ?, ?, ?, ?, 'email', ?, ?)",
                [(int)$w->id, $wid, $name, $email, $token,
                 ($date ?: null), ($time ?: null), ($variant ?: null), $newsletter ? 1 : 0,
                 ($aff !== '' ? $aff : null), ($cam !== '' ? $cam : null)]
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

        // v1.7: Partner am User festschreiben (First Touch, siehe Kopf).
        $this->lockReferral($userId, $aff);

        $host = $this->host($wid);
        $roomUrl = $userId
            ? "https://{$host}/zugang?t={$token}&to=room"
            : $this->roomUrl($wid, $slug, $token);

        // v1.8: Tripwire vorschalten, falls am Webinar hinterlegt.
        $roomUrl = $this->tripwireUrl($w, $roomUrl);

        // 1) Response SOFORT raus + Verbindung schliessen (Browser leitet weiter).
        $this->jsonFlush([
            'success' => true,
            'data' => ['room_url' => $roomUrl, 'newsletter' => $newsletter, 'start' => $date . ' ' . $time],
        ]);

        // 2) Erst JETZT die langsamen Tasks (Mailjet, Autoresponder).
        $this->afterRegister($w, $wid, $name, $email, $newsletter, $userId);
    }

    /**
     * v1.8: Zwischenseite (Tripwire) vor den Webinarraum schalten.
     * Quelle ist thank_you_config.tripwire_url am jeweiligen Webinar — also
     * pro Webinar entscheidbar. Ist nichts hinterlegt oder ist das Ziel kein
     * https, bleibt der urspruengliche Link unveraendert; fremde Tenants
     * merken von der Aenderung damit nichts.
     * Der echte Zugangslink haengt als ?r= dran und wird auf der Zielseite
     * als "Nein danke"-Weg angeboten — niemand wird ausgesperrt.
     */
    private function tripwireUrl(object $w, string $roomUrl): string
    {
        $cfg = [];
        if (!empty($w->thank_you_config)) {
            $d = json_decode((string)$w->thank_you_config, true);
            if (is_array($d)) $cfg = $d;
        }
        $tw = trim((string)($cfg['tripwire_url'] ?? ''));
        if ($tw === '' || !preg_match('#^https://#i', $tw)) return $roomUrl;

        return $tw . (str_contains($tw, '?') ? '&' : '?') . 'r=' . urlencode($roomUrl);
    }

    /**
     * v1.7: DS24-Partner dauerhaft am User hinterlegen.
     * Genutzt werden die bestehenden Felder referral_digistore_id und
     * referral_locked_at — dieselben, die der Superadmin-Partner-Chip und
     * PartnerReferralMapController bereits auswerten.
     * FIRST TOUCH: nur setzen, wenn noch nichts hinterlegt ist.
     * Fail-silent, die Anmeldung darf daran nie scheitern.
     * v1.7.1: execute() statt query() — query() ist der SELECT-Weg.
     */
    private function lockReferral(?int $userId, string $aff): void
    {
        if (!$userId || $aff === '') return;
        try {
            $this->db->execute(
                "UPDATE users
                    SET referral_digistore_id = ?, referral_locked_at = NOW()
                  WHERE id = ?
                    AND (referral_digistore_id IS NULL OR referral_digistore_id = '')",
                [$aff, $userId]
            );
        } catch (\Throwable $e) {
            error_log('[WebinarEmbed] referral lock failed: ' . $e->getMessage());
        }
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
        $aff = $this->cleanDs24((string)($body['aff'] ?? ''));

        try {
            $this->db->insert(
                "INSERT INTO webinar_registrations
                 (webinar_id, webapp_id, name, email, confirmed, variant, source, ds24_aff)
                 VALUES (?, ?, 'WhatsApp-Klick', '', 0, ?, 'whatsapp_click', ?)",
                [(int)$w->id, (int)$w->webapp_id, ($variant ?: null), ($aff !== '' ? $aff : null)]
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
