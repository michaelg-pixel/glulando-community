<?php
/**
 * ArMetaService v1.0 (25.09.2026)
 *
 * Meta-Anbindung der Anmeldeformulare: Herkunft erfassen, Lead melden.
 *
 * EIN PIXEL JE FORMULAR (= je Nische). Pixel-ID und CAPI-Token haengen am
 * Formular (ar_forms.meta_pixel_id / meta_capi_token_enc). Es gibt bewusst
 * KEINEN Konto-Pixel als Rueckfall: ein stiller Rueckfall wuerde die
 * Nischen genau so vermischen, wie es die Trennung verhindern soll.
 *
 * ABLAUF
 *   1. Anmeldung (ArOptinController::submit) -> capture(): fbclid, fbc,
 *      fbp, UTM, Seiten-URL, IP, User-Agent, Marketing-Einwilligung und
 *      eine event_id landen in ar_lead_attribution. Das passiert IMMER,
 *      auch ohne Pixel — die Herkunft laesst sich spaeter nicht mehr
 *      rekonstruieren.
 *   2. DOI-Klick (ArOptinController::confirm) -> onConfirmed(): "Lead" per
 *      Conversions API, mit derselben event_id, die die Bestaetigungsseite
 *      im Browser-Pixel benutzt. Meta zaehlt beides einmal.
 *   3. Nach dem Senden werden IP und User-Agent geloescht — sie werden nur
 *      fuer den Abgleich bei Meta gebraucht (Datensparsamkeit).
 *
 * EINWILLIGUNG: gesendet wird nur, wenn der Kontakt auf der Formularseite
 * Marketing-Cookies zugestimmt hat (marketing_consent = 1). Eingebettete
 * Formulare auf fremden Seiten kennen diese Einwilligung nicht und senden
 * deshalb nichts an Meta. Das kostet Messbarkeit, ist aber die Grenze,
 * die § 25 TDDDG und Art. 6 DSGVO ziehen.
 *
 * WARUM "LEAD" ERST NACH DEM DOI: Meta optimiert auf das Ereignis. Ein
 * Lead beim Absenden zaehlte Tippfehler, Bots und Nie-Bestaetiger mit —
 * die Anzeigen lernten, genau solche Leute zu finden.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class ArMetaService
{
    private const GRAPH = 'https://graph.facebook.com/v21.0/';
    private const TIMEOUT = 4;
    private const MAX_ATTEMPTS = 3;

    // ────────────────────────────────────────────── Erfassen

    /**
     * Herkunft einer Anmeldung speichern.
     *
     * @param array $a Rohdaten aus dem Formular (attr): fbclid, fbc, fbp,
     *                 utm_*, url, mc (Marketing-Einwilligung), eid (event_id)
     */
    public static function capture(int $wid, int $contactId, int $formId, array $a, string $ip, string $ua): void
    {
        if ($wid <= 0 || $contactId <= 0) return;
        try {
            $fbclid = self::match((string)($a['fbclid'] ?? ''), '~^[A-Za-z0-9_\-]{10,500}$~');
            $fbc    = self::match((string)($a['fbc'] ?? ''), '~^fb\.[0-9]\.[0-9]{10,13}\.[A-Za-z0-9_\-]{10,500}$~');
            $fbp    = self::match((string)($a['fbp'] ?? ''), '~^fb\.[0-9]\.[0-9]{10,13}\.[0-9]{5,20}$~');
            // Ohne fbc im Browser, aber mit fbclid: serverseitig bilden.
            if ($fbc === null && $fbclid !== null) $fbc = 'fb.1.' . (int)(microtime(true) * 1000) . '.' . $fbclid;

            $eid = (string)($a['eid'] ?? '');
            if (!preg_match('~^[a-f0-9-]{16,36}$~i', $eid)) $eid = self::uuid();

            $url = trim((string)($a['url'] ?? ''));
            $url = preg_match('~^https?://~i', $url) ? mb_substr($url, 0, 500) : null;

            Database::getInstance()->execute(
                "INSERT IGNORE INTO ar_lead_attribution
                   (webapp_id, contact_id, form_id, event_id, fbclid, fbc, fbp,
                    utm_source, utm_medium, utm_campaign, utm_content, utm_term,
                    page_url, client_ip, user_agent, marketing_consent, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())",
                [
                    $wid, $contactId, $formId > 0 ? $formId : null, strtolower($eid),
                    $fbclid, $fbc, $fbp,
                    self::utm($a['utm_source'] ?? null, 100), self::utm($a['utm_medium'] ?? null, 100),
                    self::utm($a['utm_campaign'] ?? null, 150), self::utm($a['utm_content'] ?? null, 150),
                    self::utm($a['utm_term'] ?? null, 150),
                    $url, mb_substr($ip, 0, 45) ?: null, mb_substr($ua, 0, 400) ?: null,
                    !empty($a['mc']) ? 1 : 0,
                ]
            );
        } catch (\Throwable $e) {
            error_log('[ArMeta] capture: ' . $e->getMessage());
        }
    }

    // ────────────────────────────────────────────── Melden

    /**
     * Nach dem DOI-Klick. Gibt zurueck, was die Bestaetigungsseite fuer den
     * Browser-Pixel braucht (Pixel-ID + event_id) — oder null.
     */
    public static function onConfirmed(int $contactId, int $wid): ?array
    {
        try {
            $row = self::pendingRow($contactId, $wid);
            if (!$row) return null;
            $form = self::form((int)$row->form_id, $wid);
            if (!$form || (string)$form->meta_pixel_id === '') {
                self::mark((int)$row->id, 'skipped', null);
                return null;
            }
            if ((int)$row->marketing_consent !== 1) {
                self::mark((int)$row->id, 'skipped', 'keine Marketing-Einwilligung');
                return null;
            }
            self::sendRow($row, $form);
            return ['pixel' => (string)$form->meta_pixel_id, 'event_id' => (string)$row->event_id];
        } catch (\Throwable $e) {
            error_log('[ArMeta] onConfirmed: ' . $e->getMessage());
            return null;
        }
    }

    /** Fehlgeschlagene Meldungen erneut versuchen (Cron). @return int erfolgreich gesendet */
    public static function retryFailed(): int
    {
        $n = 0;
        try {
            $rows = Database::getInstance()->query(
                "SELECT a.* FROM ar_lead_attribution a
                   JOIN contacts c ON c.id = a.contact_id AND c.webapp_id = a.webapp_id
                  WHERE a.capi_status = 'error' AND a.capi_attempts < ? AND c.status = 'confirmed'
                    AND a.created_at >= DATE_SUB(NOW(), INTERVAL 6 DAY)
                  ORDER BY a.id ASC LIMIT 50",
                [self::MAX_ATTEMPTS]
            );
            foreach ($rows as $row) {
                $form = self::form((int)$row->form_id, (int)$row->webapp_id);
                if (!$form || (string)$form->meta_pixel_id === '') {
                    self::mark((int)$row->id, 'skipped', null);
                    continue;
                }
                if (self::sendRow($row, $form)) $n++;
            }
        } catch (\Throwable $e) {
            error_log('[ArMeta] retry: ' . $e->getMessage());
        }
        return $n;
    }

    /**
     * Testereignis an Meta (Events Manager -> Testereignisse).
     *
     * @return array ['ok'=>bool, 'msg'=>string]
     */
    public static function test(int $formId, int $wid): array
    {
        $form = self::form($formId, $wid);
        if (!$form || (string)$form->meta_pixel_id === '') return ['ok' => false, 'msg' => 'Keine Pixel-ID hinterlegt.'];
        $token = self::token($form);
        if ($token === '') return ['ok' => false, 'msg' => 'Kein Conversions-API-Token hinterlegt.'];
        $code = trim((string)($form->meta_test_code ?? ''));
        if ($code === '') return ['ok' => false, 'msg' => 'Bitte zuerst einen Test-Code aus dem Events Manager eintragen.'];

        $res = self::post((string)$form->meta_pixel_id, $token, [[
            'event_name'    => 'Lead',
            'event_time'    => time(),
            'event_id'      => 'test-' . bin2hex(random_bytes(8)),
            'action_source' => 'website',
            'user_data'     => ['em' => [hash('sha256', 'test@example.com')],
                                'client_user_agent' => 'glulando-test'],
        ]], $code);
        return $res['ok']
            ? ['ok' => true, 'msg' => 'Testereignis gesendet — im Events Manager unter "Testereignisse" pruefen.']
            : ['ok' => false, 'msg' => 'Meta meldet: ' . $res['error']];
    }

    // ────────────────────────────────────────────── intern

    private static function sendRow(object $row, object $form): bool
    {
        $token = self::token($form);
        if ($token === '') { self::mark((int)$row->id, 'skipped', 'kein Token'); return false; }

        $c = Database::getInstance()->queryOne(
            "SELECT email FROM contacts WHERE id = ? AND webapp_id = ? LIMIT 1",
            [(int)$row->contact_id, (int)$row->webapp_id]
        );
        if (!$c || (string)$c->email === '') { self::mark((int)$row->id, 'skipped', 'kein Kontakt'); return false; }

        $ud = [
            'em'          => [hash('sha256', strtolower(trim((string)$c->email)))],
            'external_id' => [hash('sha256', $row->webapp_id . ':' . $row->contact_id)],
        ];
        if ($row->fbc)        $ud['fbc'] = (string)$row->fbc;
        if ($row->fbp)        $ud['fbp'] = (string)$row->fbp;
        if ($row->client_ip)  $ud['client_ip_address'] = (string)$row->client_ip;
        if ($row->user_agent) $ud['client_user_agent'] = (string)$row->user_agent;

        $ev = [
            'event_name'    => 'Lead',
            'event_time'    => time(),
            'event_id'      => (string)$row->event_id,
            'action_source' => 'website',
            'user_data'     => $ud,
        ];
        if ($row->page_url) $ev['event_source_url'] = (string)$row->page_url;

        $code = trim((string)($form->meta_test_code ?? ''));
        $res  = self::post((string)$form->meta_pixel_id, $token, [$ev], $code !== '' ? $code : null);

        if ($res['ok']) {
            // Datensparsamkeit: IP und Browserkennung werden nach der Meldung nicht mehr gebraucht.
            Database::getInstance()->execute(
                "UPDATE ar_lead_attribution SET capi_status = 'sent', capi_sent_at = NOW(),
                        capi_attempts = capi_attempts + 1, capi_error = NULL,
                        client_ip = NULL, user_agent = NULL
                  WHERE id = ?",
                [(int)$row->id]
            );
            return true;
        }
        Database::getInstance()->execute(
            "UPDATE ar_lead_attribution SET capi_status = 'error', capi_attempts = capi_attempts + 1,
                    capi_error = ? WHERE id = ?",
            [mb_substr($res['error'], 0, 255), (int)$row->id]
        );
        return false;
    }

    /** @return array ['ok'=>bool, 'error'=>string] */
    private static function post(string $pixelId, string $token, array $events, ?string $testCode): array
    {
        if (!preg_match('~^\d{10,20}$~', $pixelId)) return ['ok' => false, 'error' => 'Pixel-ID ungueltig'];
        $body = ['data' => $events, 'access_token' => $token];
        if ($testCode !== null && $testCode !== '') $body['test_event_code'] = $testCode;

        $ch = curl_init(self::GRAPH . $pixelId . '/events');
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode($body),
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => self::TIMEOUT,
            CURLOPT_CONNECTTIMEOUT => 3,
        ]);
        $out  = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);
        curl_close($ch);

        if ($out === false) return ['ok' => false, 'error' => $err ?: 'keine Antwort'];
        $j = json_decode((string)$out, true);
        if ($code >= 200 && $code < 300 && isset($j['events_received'])) return ['ok' => true, 'error' => ''];
        // Den Token nie ins Log: Meta wiederholt ihn nicht, aber sicher ist sicher.
        return ['ok' => false, 'error' => (string)($j['error']['message'] ?? ('HTTP ' . $code))];
    }

    private static function pendingRow(int $contactId, int $wid): ?object
    {
        return Database::getInstance()->queryOne(
            "SELECT * FROM ar_lead_attribution
              WHERE contact_id = ? AND webapp_id = ? AND capi_status = 'none'
              ORDER BY id DESC LIMIT 1",
            [$contactId, $wid]
        ) ?: null;
    }

    /** Formular nur des eigenen Mandanten. */
    private static function form(int $formId, int $wid): ?object
    {
        if ($formId <= 0 || $wid <= 0) return null;
        return Database::getInstance()->queryOne(
            "SELECT id, meta_pixel_id, meta_capi_token_enc, meta_test_code
               FROM ar_forms WHERE id = ? AND webapp_id = ? LIMIT 1",
            [$formId, $wid]
        ) ?: null;
    }

    private static function token(object $form): string
    {
        $enc = (string)($form->meta_capi_token_enc ?? '');
        if ($enc === '') return '';
        try {
            return (string)(EncryptionService::getInstance()->decrypt($enc) ?? '');
        } catch (\Throwable $e) {
            error_log('[ArMeta] token: ' . $e->getMessage());
            return '';
        }
    }

    private static function mark(int $id, string $status, ?string $why): void
    {
        Database::getInstance()->execute(
            "UPDATE ar_lead_attribution SET capi_status = ?, capi_error = ?,
                    client_ip = NULL, user_agent = NULL WHERE id = ?",
            [$status, $why, $id]
        );
    }

    private static function match(string $v, string $re): ?string
    {
        $v = trim($v);
        return ($v !== '' && preg_match($re, $v)) ? $v : null;
    }

    private static function utm($v, int $max): ?string
    {
        if (!is_scalar($v)) return null;
        $v = trim(strip_tags((string)$v));
        return $v === '' ? null : mb_substr($v, 0, $max);
    }

    private static function uuid(): string
    {
        $b = random_bytes(16);
        $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
        $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
    }
}
