<?php
/**
 * ArOptinController v1.5 (25.09.2026)
 *
 * v1.5: FAKE-ADRESSEN UND QUIZ.
 *       - EmailGuardService prueft jede Adresse vor dem Anlegen: Tippfehler
 *         (mit Vorschlag), Wegwerfanbieter, Beispieldomains, erfundene
 *         Namen, Systemadressen, fehlender MX. Die Meldung sagt nie, ob die
 *         Adresse schon im Bestand ist.
 *       - Gespeichert wird die kanonische Form (Gmail ohne Punkte/+Zusatz
 *         usw.) — sonst bringt ein Postfach beliebig viele Gewinnspiel-Lose.
 *       - Zeitfalle: `t` = Millisekunden zwischen Anzeige und Absenden.
 *         Unter 2,5 s fuellt kein Mensch ein Formular aus — Antwort wie
 *         immer, aber es passiert nichts.
 *       - Quiz: `quiz` = {frage_id: antwort_id}. Tags schlaegt
 *         ArQuizService serverseitig nach; der Browser kann keine setzen.
 * v1.4: META-ANBINDUNG. Die Anmeldung nimmt zusaetzlich `attr` entgegen
 *       (fbclid, fbc, fbp, UTM, Seiten-URL, Marketing-Einwilligung,
 *       event_id) und legt sie ueber ArMetaService::capture ab — auch ohne
 *       Pixel, denn die Herkunft laesst sich spaeter nicht rekonstruieren.
 *       Nach dem DOI-Klick meldet ArMetaService::onConfirmed einen "Lead"
 *       per Conversions API an den Pixel DES FORMULARS. Hat der Besucher
 *       auf der Formularseite Marketing-Cookies erlaubt, feuert die
 *       Bestaetigungsseite denselben Lead zusaetzlich im Browser, mit
 *       derselben event_id — Meta zaehlt ihn einmal.
 * v1.3: HERKUNFT WIRD FESTGEHALTEN. Das Formular schickt seine Nummer als
 *       `form_id` mit (ArFormRenderController v1.2); sie landet in
 *       `contacts.source_detail` als `form:{id}`. Damit kann eine Kampagne
 *       mit dem Startelement "Anmeldung bestaetigt" an genau EIN Formular
 *       gebunden werden — vorher startete sie fuer jede Anmeldung des
 *       Mandanten, und wer zwei Freebies betreibt, schickte beide Abfolgen
 *       an jeden Kontakt.
 *       GEPRUEFT WIRD SIE: das Formular muss demselben Mandanten gehoeren.
 *       Ein manipulierter Aufruf koennte sonst eine fremde Nummer
 *       behaupten und sich in die falsche Kampagne einbuchen.
 *       Ausserdem: nach der Bestaetigung laeuft jetzt auch der Hook der
 *       grafischen Kampagnen (ArFlowRunnerService::onConfirmed). Bisher
 *       fand der Cron diese Kontakte zwar — aber erst beim naechsten Lauf.
 * v1.2: Betreff und Text der Bestaetigungsmail kommen jetzt aus dem Konto
 *       (ArDoiMailService), nicht mehr fest aus dieser Datei. Sie ist die
 *       erste — und bei ausbleibendem Klick die einzige — Nachricht, die
 *       ein neuer Kontakt vom Kunden bekommt; ein fremder Ton kostet genau
 *       hier die meisten Anmeldungen. Knopf, Ersatzlink und der Hinweis
 *       "nicht angemeldet?" bleiben unveraenderbar: sie sind der Nachweis
 *       der Einwilligung.
 * v1.1: + Zusatzfelder aus dem Formular-Baukasten (`meta`). Der Editor
 *       erlaubt Firma, PLZ, Telefon und weitere Felder — hier kamen bisher
 *       nur E-Mail und Name an, alles andere fiel still weg. Uebernommen
 *       wird ausschliesslich, was in ArFormCatalog als `store = meta`
 *       steht: eine weisse Liste, kein freies Ablegen beliebiger Daten
 *       durch einen manipulierten Aufruf.
 *       ContactService::upsert schreibt `meta` nur beim ANLEGEN — ein
 *       zweiter Eintrag derselben Adresse ueberschreibt vorhandene Angaben
 *       also nicht. Das ist gewollt: der aeltere Nachweis bleibt gueltig.
 * v1.0: Oeffentliche Anmeldung fuer Autoresponder-Kontakte, mit DOI.
 *
 * WARUM DOI OHNE AUSNAHME: § 7 UWG verlangt einen nachweisbaren Beleg der
 * Einwilligung. Gespeichert werden Zeitpunkt und IP der Bestaetigung; ohne
 * Bestaetigung bleibt der Kontakt `pending` und wird nie angeschrieben.
 *
 * WARUM DIE BESTAETIGUNGSMAIL UEBER ArMailSender GEHT: sie muss von der
 * Domain des Kunden kommen, nicht von glulando.de.
 *
 * KEINE AUSKUNFT UEBER BESTAND: die Antwort ist immer dieselbe, egal ob die
 * Adresse neu, bekannt oder gesperrt ist.
 */
namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\ArDoiMailService;
use Glulando\Services\ArFlowRunnerService;
use Glulando\Services\ArFormCatalog;
use Glulando\Services\ArMailSender;
use Glulando\Services\ArMetaService;
use Glulando\Services\AutoresponderAccountService;
use Glulando\Services\AutoresponderSequenceService;
use Glulando\Services\ContactService;
use Glulando\Services\EmailGuardService;
use Glulando\Services\ArQuizService;
use Glulando\Services\MailSuppressionService;
use Glulando\Services\TagService;

class ArOptinController
{
    /** Anmeldungen je IP und Stunde. Bremst Missbrauch, ohne echte Nutzer zu treffen. */
    private const IP_PER_HOUR = 20;

    /** Gueltigkeit des Bestaetigungslinks. */
    private const TTL_DAYS = 14;

    /** Hoechstens so viele Zusatzfelder je Anmeldung. */
    private const META_MAX = 20;

    /**
     * POST /api/v1/ar/optin/{webappId}
     * Body: { email, name?, tag?, source?, form_id?, meta?, attr?, quiz?, t?, website? }
     *
     * `website` ist eine Honigfalle: ein im Formular verstecktes Feld, das
     * nur automatische Ausfueller befuellen. Ist es gesetzt, antworten wir
     * freundlich und tun nichts.
     */
    public function submit(array $params): void
    {
        $wid = (int)($params['webappId'] ?? 0);
        $d   = $this->json();

        if (trim((string)($d['website'] ?? '')) !== '') { $this->ok(); return; }
        // Zeitfalle (v1.5): nur wenn das Formular sie mitschickt — aeltere
        // Einbettungen ohne `t` bleiben funktionsfaehig.
        if (array_key_exists('t', $d) && (int)$d['t'] < 2500) { $this->ok(); return; }

        $acc = $this->account($wid);
        if (!$acc) { Response::error('Dieses Formular ist nicht aktiv.', 404); return; }

        if ($this->tooMany()) {
            Response::error('Zu viele Anmeldungen. Bitte später erneut versuchen.', 429);
            return;
        }

        // Nach der Mengenbremse: die Pruefung kann eine DNS-Abfrage ausloesen.
        $guard = EmailGuardService::check((string)($d['email'] ?? ''));
        if (!$guard['ok']) {
            Response::error($guard['msg'], 422);
            return;
        }
        $email = ContactService::normalizeEmail($guard['email']);
        if (!ContactService::isValidEmail($email)) {
            Response::error('Bitte eine gültige E-Mail-Adresse angeben.', 422);
            return;
        }

        $usage = AutoresponderAccountService::contactUsage($acc);
        if ($usage['exceeded']) {
            error_log('[ArOptin] Kontingent voll, webapp ' . $wid);
            $this->ok();
            return;
        }

        if (MailSuppressionService::isSuppressed($email, 'marketing')) { $this->ok(); return; }

        $existing = $this->contact($wid, $email);
        if ($existing && in_array((string)$existing->status, ['bounced', 'complained'], true)) {
            $this->ok();
            return;
        }
        if ($existing && (string)$existing->status === 'confirmed') {
            $this->ok();
            return;
        }

        $fid = $this->formId($d, $wid);

        $id = ContactService::upsert($wid, $email, [
            'name'          => $d['name'] ?? null,
            'status'        => 'pending',
            'source'        => 'form',
            'source_detail' => $this->origin($d, $fid),
            'consent_ip'    => $this->ip(),
            'meta'          => $this->meta($d['meta'] ?? null),
        ]);
        if ($id <= 0) { Response::error('Anmeldung fehlgeschlagen.', 422); return; }

        if ($existing && (string)$existing->status === 'unsubscribed') {
            ContactService::setStatus($wid, $email, 'pending');
        }

        $tag = TagService::normalizeKey((string)($d['tag'] ?? ''));
        if ($tag !== '') ContactService::tag($id, $wid, $tag, 'form');

        // v1.5: Quiz-Antworten -> Tags (nur aus der gespeicherten Konfiguration).
        if ($fid > 0 && is_array($d['quiz'] ?? null)) {
            ArQuizService::apply($wid, $id, $fid, $d['quiz']);
        }

        // v1.4: Herkunft festhalten. Fehler hier duerfen die Anmeldung nie aufhalten.
        ArMetaService::capture(
            $wid, $id, $fid,
            is_array($d['attr'] ?? null) ? $d['attr'] : [],
            $this->ip(),
            (string)($_SERVER['HTTP_USER_AGENT'] ?? '')
        );

        $sent = $this->sendConfirm($acc, $id, $email, (string)($d['name'] ?? ''));
        $this->ok($sent);
    }

    /**
     * GET /api/v1/ar/ok/{token} — Bestaetigung aus der Mail.
     */
    public function confirm(array $params): void
    {
        $id = $this->verify((string)($params['token'] ?? ''));
        $c  = $id > 0 ? ContactService::get($id) : null;

        if (!$c) {
            $this->page('Link ungültig',
                'Dieser Bestätigungslink ist abgelaufen oder wurde bereits verwendet. '
                . 'Trage dich bei Bedarf einfach erneut ein.');
            return;
        }

        $wid = (int)$c->webapp_id;
        $px  = null;
        if ((string)$c->status === 'pending') {
            ContactService::confirm($wid, (string)$c->email, $this->ip());
            AutoresponderSequenceService::onConfirmed($id, $wid);
            try {
                ArFlowRunnerService::onConfirmed($id, $wid);
            } catch (\Throwable $e) {
                error_log('[ArOptin] flowHook: ' . $e->getMessage());
            }
            // v1.4: Lead an den Pixel des Formulars (Conversions API).
            $px = ArMetaService::onConfirmed($id, $wid);
        }

        $this->page('Anmeldung bestätigt',
            'Deine E-Mail-Adresse ist bestätigt. Du kannst dieses Fenster schließen.',
            $px ? $this->pixelLead((string)$px['pixel'], (string)$px['event_id']) : '');
    }

    // ────────────────────────────────────────────── intern

    /**
     * Browser-Lead auf der Bestaetigungsseite — NUR wenn auf der
     * Formularseite Marketing-Cookies erlaubt wurden (glf_mc = 1). Gleiche
     * event_id wie die Conversions API, damit Meta nicht doppelt zaehlt.
     */
    private function pixelLead(string $pixel, string $eventId): string
    {
        if (!preg_match('~^\d{10,20}$~', $pixel) || !preg_match('~^[a-f0-9-]{16,36}$~', $eventId)) return '';
        $f = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
        return '<script>(function(){try{if(localStorage.getItem("glf_mc")!=="1")return;}catch(e){return;}'
            . '!function(f,b,e,v,n,t,s){if(f.fbq)return;n=f.fbq=function(){n.callMethod?'
            . 'n.callMethod.apply(n,arguments):n.queue.push(arguments)};if(!f._fbq)f._fbq=n;'
            . 'n.push=n;n.loaded=!0;n.version="2.0";n.queue=[];t=b.createElement(e);t.async=!0;'
            . 't.src=v;s=b.getElementsByTagName(e)[0];s.parentNode.insertBefore(t,s)}'
            . '(window,document,"script","https://connect.facebook.net/en_US/fbevents.js");'
            . 'fbq("init",' . json_encode($pixel, $f) . ');'
            . 'fbq("track","Lead",{},{eventID:' . json_encode($eventId, $f) . '});})();</script>';
    }

    /** Gueltige Formular-Nummer dieses Mandanten, sonst 0. */
    private function formId(array $d, int $wid): int
    {
        $fid = max(0, (int)($d['form_id'] ?? 0));
        return ($fid > 0 && $this->formBelongs($fid, $wid)) ? $fid : 0;
    }

    /**
     * Herkunft des Kontakts. `form:{id}`, wenn eine gueltige Formular-Nummer
     * mitkam — daran haengt die Bindung der Kampagnen. Sonst der Hostname
     * der Seite, auf der das Formular stand.
     */
    private function origin(array $d, int $fid): ?string
    {
        if ($fid > 0) return 'form:' . $fid;
        $src = mb_substr(trim((string)($d['source'] ?? '')), 0, 190);
        return $src !== '' ? $src : null;
    }

    private function formBelongs(int $formId, int $wid): bool
    {
        if ($formId <= 0 || $wid <= 0) return false;
        try {
            $r = Database::getInstance()->queryOne(
                "SELECT id FROM ar_forms WHERE id = ? AND webapp_id = ? LIMIT 1",
                [$formId, $wid]
            );
            return (bool)$r;
        } catch (\Throwable $e) {
            error_log('[ArOptin] formBelongs: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Zusatzfelder saeubern. WEISSE LISTE: nur Schluessel, die in
     * ArFormCatalog mit `store = meta` stehen, werden uebernommen.
     */
    private function meta($raw): ?array
    {
        if (!is_array($raw) || !$raw) return null;

        $allow = [];
        foreach (ArFormCatalog::catalog() as $c) {
            if (($c['store'] ?? '') === 'meta' && isset($c['key'])) $allow[(string)$c['key']] = true;
        }

        $out = [];
        foreach ($raw as $k => $v) {
            if (count($out) >= self::META_MAX) break;
            $k = (string)$k;
            if (!isset($allow[$k]) || is_array($v) || is_object($v)) continue;
            $v = trim(strip_tags((string)$v));
            if ($v === '') continue;
            $out[$k] = mb_substr($v, 0, 200);
        }
        return $out ?: null;
    }

    /**
     * Bestaetigungsmail. Schlaegt sie fehl, bleibt der Kontakt als `pending`
     * stehen — die Anmeldung ist damit nicht verloren, nur unbestaetigt.
     */
    private function sendConfirm(object $acc, int $contactId, string $email, string $name): bool
    {
        $base = rtrim(getenv('APP_URL') ?: 'https://glulando.de', '/');
        $url  = $base . '/api/v1/ar/ok/' . rawurlencode($this->token($contactId));
        $who  = trim((string)($acc->from_name ?? '')) ?: (string)$acc->sending_domain;

        $cfg  = ArDoiMailService::forAccount($acc);
        $html = ArDoiMailService::html($acc, $url, $name);

        $res = ArMailSender::send(
            (int)$acc->webapp_id,
            ['email' => $email, 'contact_id' => $contactId],
            $cfg['subject'],
            $html
        );

        if (empty($res['ok'])) {
            error_log('[ArOptin] Bestaetigungsmail (' . $who . '): ' . ($res['reason'] ?? ''));
            return false;
        }
        return true;
    }

    /** Signierter Schluessel mit Ablauf. */
    private function token(int $contactId): string
    {
        $exp = time() + (self::TTL_DAYS * 86400);
        $raw = $contactId . '.' . $exp;
        return $raw . '.' . substr(hash_hmac('sha256', 'ar-doi-' . $raw, $this->secret()), 0, 24);
    }

    /** @return int Kontakt-Id bei gueltigem, nicht abgelaufenem Schluessel. */
    private function verify(string $token): int
    {
        $p = explode('.', $token);
        if (count($p) !== 3) return 0;
        [$id, $exp, $sig] = $p;
        $id = (int)$id;
        if ($id <= 0 || (int)$exp < time()) return 0;
        $raw = $id . '.' . $exp;
        return hash_equals(substr(hash_hmac('sha256', 'ar-doi-' . $raw, $this->secret()), 0, 24), $sig)
            ? $id : 0;
    }

    private function account(int $wid): ?object
    {
        if ($wid <= 0) return null;
        try {
            $row = Database::getInstance()->queryOne(
                "SELECT * FROM autoresponder_accounts WHERE webapp_id = ? AND status = 'active' LIMIT 1",
                [$wid]
            );
            return $row ?: null;
        } catch (\Throwable $e) {
            error_log('[ArOptin] account: ' . $e->getMessage());
            return null;
        }
    }

    private function contact(int $wid, string $email): ?object
    {
        $id = ContactService::idOf($wid, $email);
        return $id > 0 ? ContactService::get($id) : null;
    }

    /** Grobe Bremse gegen automatisiertes Eintragen. */
    private function tooMany(): bool
    {
        $ip = $this->ip();
        if ($ip === '') return false;
        try {
            $r = Database::getInstance()->queryOne(
                "SELECT COUNT(*) AS c FROM contacts
                  WHERE consent_ip = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 1 HOUR)",
                [$ip]
            );
            return $r && (int)$r->c >= self::IP_PER_HOUR;
        } catch (\Throwable $e) {
            return false;
        }
    }

    private function ip(): string
    {
        return mb_substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
    }

    private function secret(): string
    {
        return (string)(getenv('ENCRYPTION_KEY') ?: getenv('JWT_SECRET') ?: 'glulando-ar');
    }

    /** Immer dieselbe Antwort — siehe Kopfkommentar. */
    private function ok(bool $sent = true): void
    {
        Response::success(
            ['sent' => $sent],
            'Fast geschafft: bitte bestätige den Link in deiner E-Mail.'
        );
    }

    private function page(string $title, string $text, string $extra = ''): void
    {
        header('Content-Type: text/html; charset=utf-8');
        $t = htmlspecialchars($title, ENT_QUOTES, 'UTF-8');
        $b = htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
        echo '<!doctype html><html lang="de"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width,initial-scale=1">'
            . '<meta name="robots" content="noindex"><title>' . $t . '</title></head>'
            . '<body style="margin:0;font-family:-apple-system,BlinkMacSystemFont,Segoe UI,sans-serif;'
            . 'background:#f8fafc;color:#0f172a;display:flex;min-height:100vh;align-items:center;'
            . 'justify-content:center;padding:20px">'
            . '<div style="max-width:420px;background:#fff;border:1px solid #e2e8f0;border-radius:14px;'
            . 'padding:26px 22px;text-align:center">'
            . '<h1 style="font-size:19px;margin:0 0 10px">' . $t . '</h1>'
            . '<p style="font-size:14px;line-height:1.65;color:#475569;margin:0">' . $b . '</p>'
            . '</div>' . $extra . '</body></html>';
        exit;
    }

    private function json(): array
    {
        $raw = json_decode(file_get_contents('php://input'), true);
        if (is_array($raw)) return $raw;
        return $_POST ?: [];
    }
}
