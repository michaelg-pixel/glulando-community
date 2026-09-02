<?php
/**
 * glulando.de — WsfTestMailController v1.2 (02.09.2026)
 *
 * Test-Versand aller Workshop-Mails an EINE hinterlegte Adresse.
 *
 * v1.2 FIX: Die Anmeldeseite wird nicht mehr aus der JUENGSTEN Kampagne
 *   gelesen, sondern aus der aeltesten, deren landing_url KEIN Checkout-Ziel
 *   ist. Grund: an einem Webinar haengen ausser dem Anmelde-Funnel auch
 *   Promo-Kampagnen (z.B. Affiliate-Aktionen), deren landing_url auf einen
 *   Digistore24-Checkout zeigt. Mit "ORDER BY id DESC" gewann ab dem Moment
 *   der ersten Promo-Kampagne deren Checkout-Link — und damit zeigten
 *   {{signup_url}}, {{cta_url}} und (ohne Anmeldung) auch {{room_url}} in
 *   JEDER Testmail auf ein fremdes Verkaufsangebot statt in den Workshop.
 *   Ein Checkout ist nie eine Anmeldeseite, deshalb der harte Ausschluss.
 *   Gleiche Regel in WsfStepExecutor::signupUrl() — beide muessen dasselbe
 *   Ziel liefern, sonst testet man wieder etwas anderes als versendet wird.
 *   Auch wlcMails() waehlt jetzt dieselbe Kampagne: vorher listete der Test
 *   die Mails der Promo-Kampagne als "Lead-Mails" des Workshops.
 * v1.1 FIX: Die Anmelde-URL kommt aus den Einstellungen
 *   (wlc_campaigns.landing_url), nicht mehr automatisch aus dem Webinar-Slug.
 *   Zusaetzlich gibt es {{signup_url}} als eigenen Platzhalter, damit
 *   Funnel-Schritte die Anmeldeseite nicht mehr fest verdrahten muessen.
 *
 * Bisher liess sich eine Sequenz nur pruefen, indem man sich selbst als Lead
 * anmeldete (Funnel) bzw. eine CSV mit der eigenen Adresse hochlud
 * (Lead-Mails). Beides erzeugt echte Datensaetze, echte Zeitachsen und
 * verfaelscht die Statistik. Hier wird nichts eingeschrieben — es wird nur
 * gerendert und versendet.
 *
 * Endpunkte (unter /api/v1/superadmin/webinars, Auth + Superadmin):
 *   GET  /{id}/testmail   Adresse + Liste aller Mail-Schritte
 *   POST /{id}/testmail   Body: { email, source: wsf|wlc|all, index?: int }
 *
 * QUELLEN: Workshop-Funnel (wsf_steps, channel='email') UND Lead-Mail-
 * Kampagne (wlc_campaigns.steps). Beide schicken Mails zum selben Webinar —
 * eine getrennte Testfunktion je Quelle waere fuer den Admin nur Verwirrung.
 *
 * PLATZHALTER: {{name}} {{titel}} {{stop_url}} {{room_url}} {{cta_url}}
 * {{signup_url}} werden wie im Echtbetrieb ersetzt. Existiert fuer die
 * Testadresse eine echte Anmeldung, werden ihre ECHTEN Token-Links gebaut —
 * dann ist der Test auch klickbar. Sonst steht ein erkennbarer Beispiel-Link
 * drin statt eines toten Links, der wie ein Bug aussieht.
 *
 * marketing = false: Die eigene Adresse steht oft auf der Abmeldeliste
 * (Testabmeldungen). Als Werbung deklariert wuerde der Test still verschluckt
 * und der Admin haelte die Sequenz faelschlich fuer kaputt. Harte Sperren
 * (Bounce/Blocked) greifen weiterhin — das ist gewollt.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\MailService;

class WsfTestMailController
{
    private const SETTING_KEY = 'wsf_test_email';
    /** Obergrenze je Klick — jeder Mailjet-Call laeuft synchron. */
    private const MAX_MAILS = 12;

    /**
     * v1.2: Kampagnen, deren landing_url auf einen dieser Hosts zeigt, sind
     * Verkaufs- oder Affiliate-Aktionen und niemals die Anmeldeseite des
     * Workshops. Als SQL-Bedingung, damit signupUrl() und wlcMails() garantiert
     * dieselbe Kampagne treffen.
     */
    private const NOT_CHECKOUT = "
               AND COALESCE(landing_url,'') NOT LIKE '%digistore24.com%'
               AND COALESCE(landing_url,'') NOT LIKE '%checkout-ds24.com%'";

    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    /** GET /{id}/testmail */
    public function show(array $params): void
    {
        $w = $this->webinar((int)($params['id'] ?? 0));
        if (!$w) { Response::error('Webinar nicht gefunden.', 404); return; }

        $mails = $this->collect($w, 'all');
        Response::success([
            'email'      => $this->savedEmail(),
            'signup_url' => $this->signupUrl($w),
            'mails'      => array_map(fn($m) => [
                'label'   => $m['label'],
                'source'  => $m['source'],
                'subject' => $m['subject'],
            ], $mails),
        ]);
    }

    /** POST /{id}/testmail */
    public function send(array $params): void
    {
        $w = $this->webinar((int)($params['id'] ?? 0));
        if (!$w) { Response::error('Webinar nicht gefunden.', 404); return; }

        $in    = $this->input();
        $email = mb_strtolower(trim((string)($in['email'] ?? '')));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 190) {
            Response::error('Bitte eine gueltige Test-E-Mail eintragen.', 422); return;
        }
        $this->saveEmail($email);

        $src = in_array(($in['source'] ?? 'all'), ['wsf', 'wlc', 'all'], true) ? (string)$in['source'] : 'all';
        $mails = $this->collect($w, $src);
        if (empty($mails)) {
            Response::error('Keine E-Mail-Schritte gefunden. Erst Texte im Funnel bzw. in den Lead-Mails speichern.', 422);
            return;
        }

        if (isset($in['index']) && $in['index'] !== '' && $in['index'] !== null) {
            $i = (int)$in['index'];
            if (!isset($mails[$i])) { Response::error('Schritt nicht gefunden.', 422); return; }
            $mails = [$mails[$i]];
        }
        $mails = array_slice(array_values($mails), 0, self::MAX_MAILS);

        $svc = new MailService();
        if (!$svc->isConfigured()) { Response::error('Mailjet ist nicht konfiguriert.', 422); return; }

        $vars  = $this->vars($w, $email);
        $total = count($mails);
        $rows  = [];
        $ok    = 0;

        foreach ($mails as $i => $m) {
            $subject = '[TEST ' . ($i + 1) . '/' . $total . '] ' . strtr($m['subject'], $vars);
            $html    = $this->withBanner(strtr($m['html'], $vars), $m, $vars);
            $sent    = false;
            try {
                $sent = $svc->send($email, $vars['{{name}}'], mb_substr($subject, 0, 300), $html, '', false);
            } catch (\Throwable $e) {
                error_log('[WsfTestMail] ' . $e->getMessage());
            }
            if ($sent) $ok++;
            $rows[] = ['label' => $m['label'], 'ok' => $sent];
        }

        Response::success(
            ['sent' => $ok, 'total' => $total, 'results' => $rows, 'email' => $email],
            $ok . ' von ' . $total . ' Test-Mail(s) an ' . $email . ' verschickt.'
        );
    }

    // ───────────────────────────────────────────── Sammeln

    /** @return array<int,array{source:string,label:string,subject:string,html:string}> */
    private function collect(object $w, string $src): array
    {
        $out = [];
        if ($src === 'wsf' || $src === 'all') $out = array_merge($out, $this->wsfMails($w));
        if ($src === 'wlc' || $src === 'all') $out = array_merge($out, $this->wlcMails($w));
        return array_values($out);
    }

    private function wsfMails(object $w): array
    {
        $seq = $this->db->queryOne(
            "SELECT id FROM wsf_sequences WHERE webinar_id = ? ORDER BY id DESC LIMIT 1", [(int)$w->id]
        );
        if (!$seq) return [];

        $rows = $this->db->query(
            "SELECT step_key, offset_minutes, min_watch_pct, max_watch_pct, payload, is_active
             FROM wsf_steps
             WHERE sequence_id = ? AND channel = 'email'
             ORDER BY offset_minutes ASC, sort_order ASC, id ASC",
            [(int)$seq->id]
        );

        $out = [];
        foreach (($rows ?: []) as $r) {
            $p = $r->payload ? (json_decode((string)$r->payload, true) ?: []) : [];
            $subject = trim((string)($p['subject'] ?? ''));
            $html    = trim((string)($p['html'] ?? ''));
            if ($subject === '' && $html === '') continue;

            $out[] = [
                'source'  => 'wsf',
                'label'   => 'Funnel | ' . (string)$r->step_key . ' ('
                             . $this->fmtOffset((int)$r->offset_minutes) . ', '
                             . (int)$r->min_watch_pct . '-' . (int)$r->max_watch_pct . '%)'
                             . ((int)$r->is_active === 1 ? '' : ' | inaktiv'),
                'subject' => $subject !== '' ? $subject : '(ohne Betreff)',
                'html'    => $html !== '' ? $html : '<p>(ohne Inhalt)</p>',
            ];
        }
        return $out;
    }

    /**
     * Lead-Mails der ANMELDE-Kampagne. v1.2: dieselbe Auswahl wie
     * signupUrl() — aelteste Kampagne ohne Checkout-Ziel. Vorher gewann
     * "ORDER BY id DESC" und der Test zeigte die Mails der zuletzt
     * angelegten Promo-Kampagne, die inhaltlich nichts mit dem Workshop zu
     * tun haben.
     */
    private function wlcMails(object $w): array
    {
        $c = $this->db->queryOne(
            "SELECT steps FROM wlc_campaigns
             WHERE webinar_id = ?" . self::NOT_CHECKOUT . "
             ORDER BY id ASC LIMIT 1", [(int)$w->id]
        );
        if (!$c) return [];

        $steps = is_string($c->steps) ? (json_decode((string)$c->steps, true) ?: []) : (is_array($c->steps) ? $c->steps : []);
        $out = [];
        foreach (array_values($steps) as $i => $s) {
            if (!is_array($s)) continue;
            $subject = trim((string)($s['subject'] ?? ''));
            $html    = trim((string)($s['html'] ?? ''));
            if ($subject === '' || $html === '') continue;

            $out[] = [
                'source'  => 'wlc',
                'label'   => 'Lead-Mail #' . ($i + 1) . ' (+' . (int)($s['offset_hours'] ?? 0) . ' h, '
                             . (string)($s['only_if'] ?? 'always') . ')',
                'subject' => $subject,
                'html'    => $html,
            ];
        }
        return $out;
    }

    // ────────────────────────────────────── Platzhalter

    /** @return array<string,string> */
    private function vars(object $w, string $email): array
    {
        $host   = $this->host($w);
        $signup = $this->signupUrl($w);
        $tok    = $this->regToken((int)$w->id, $email);

        return [
            '{{name}}'       => $this->firstName($email),
            '{{titel}}'      => (string)$w->title,
            // Im Echtbetrieb steht hier /wlc/go?t=… (Klickzaehlung), das
            // leitet auf genau diese Adresse weiter.
            '{{cta_url}}'    => $signup,
            '{{signup_url}}' => $signup,
            '{{room_url}}'   => $tok !== ''
                ? 'https://' . $host . '/zugang?t=' . urlencode($tok) . '&to=room'
                : $signup,
            '{{stop_url}}'   => $tok !== ''
                ? 'https://' . $host . '/zugang?t=' . urlencode($tok) . '&to=stop'
                : 'https://' . $host . '/zugang?t=BEISPIEL-TOKEN&to=stop',
        ];
    }

    /**
     * Anmeldeseite des Workshops. Vorrang hat die in den Einstellungen
     * gepflegte Ziel-Seite (wlc_campaigns.landing_url) — dieselbe Quelle, die
     * auch WlcGoController im Echtbetrieb liest. Nur https, wie dort.
     *
     * v1.2: Checkout-Ziele werden ausgeschlossen und die AELTESTE passende
     * Kampagne gewinnt. Die Anmeldeseite eines Workshops wird einmal
     * festgelegt; spaeter angelegte Kampagnen sind Aktionen, keine neuen
     * Anmeldeseiten. Ohne eigenes Ziel gilt der Webinarraum-Link.
     */
    private function signupUrl(object $w): string
    {
        $c = $this->db->queryOne(
            "SELECT landing_url FROM wlc_campaigns
             WHERE webinar_id = ?
               AND landing_url IS NOT NULL AND landing_url <> ''" . self::NOT_CHECKOUT . "
             ORDER BY id ASC LIMIT 1", [(int)$w->id]
        );
        $u = trim((string)($c->landing_url ?? ''));
        if ($u !== '' && preg_match('#^https://#i', $u)) return $u;
        return 'https://' . $this->host($w) . '/webinarraum/' . rawurlencode((string)$w->slug);
    }

    /** Echter Token nur, wenn die Testadresse selbst angemeldet ist. */
    private function regToken(int $webinarId, string $email): string
    {
        $r = $this->db->queryOne(
            "SELECT optin_token FROM webinar_registrations
             WHERE webinar_id = ? AND LOWER(TRIM(email)) = ?
             ORDER BY id DESC LIMIT 1",
            [$webinarId, $email]
        );
        return trim((string)($r->optin_token ?? ''));
    }

    private function firstName(string $email): string
    {
        $u = $this->db->queryOne(
            "SELECT COALESCE(NULLIF(first_name,''), name) AS nm FROM users WHERE LOWER(TRIM(email)) = ? LIMIT 1",
            [$email]
        );
        $nm = trim((string)($u->nm ?? ''));
        if ($nm === '') return 'Test';
        $parts = preg_split('/\s+/u', $nm) ?: [];
        return mb_substr(trim((string)($parts[0] ?? 'Test')) ?: 'Test', 0, 60);
    }

    /**
     * Hinweisblock im Body. Bewusst IN die Mail und nicht nur in den Betreff:
     * beim Durchsehen von zehn Testmails im Postfach ist sonst nicht mehr
     * erkennbar, welcher Schritt welche Mail war. Die Anmelde-URL steht mit
     * drin — genau dort lag der Fehler in v1.0.
     */
    private function withBanner(string $html, array $m, array $vars): string
    {
        $live = str_contains($vars['{{room_url}}'], '/zugang?t=')
            ? 'echte Token-Links'
            : 'Beispiel-Links (keine Anmeldung vorhanden)';

        $b = '<div style="margin:0 0 16px;padding:12px 14px;background:#fffbeb;border:1px solid #fde68a;'
           . 'border-radius:8px;font:13px/1.5 -apple-system,BlinkMacSystemFont,sans-serif;color:#78350f;">'
           . '<strong>TESTVERSAND</strong> &mdash; ' . htmlspecialchars($m['label'], ENT_QUOTES, 'UTF-8')
           . '<br>Platzhalter: ' . htmlspecialchars($live, ENT_QUOTES, 'UTF-8')
           . '<br>Anmeldeseite: ' . htmlspecialchars($vars['{{signup_url}}'], ENT_QUOTES, 'UTF-8')
           . '</div>';

        if (preg_match('/<body[^>]*>/i', $html, $mm)) {
            return str_replace($mm[0], $mm[0] . $b, $html);
        }
        return $b . $html;
    }

    // ────────────────────────────────────────── Helpers

    private function webinar(int $id): ?object
    {
        if ($id <= 0) return null;
        return $this->db->queryOne(
            "SELECT w.id, w.webapp_id, w.title, w.slug, wa.subdomain
             FROM webinars w LEFT JOIN webapps wa ON wa.id = w.webapp_id
             WHERE w.id = ? LIMIT 1",
            [$id]
        );
    }

    /** Gleiche Aufloesung wie WlcRunnerService::host() / WsfStepExecutor::host(). */
    private function host(object $w): string
    {
        $sub = strtolower(trim((string)($w->subdomain ?? '')));
        return ($sub === '' || $sub === 'glulando' || $sub === 'www') ? 'glulando.de' : "{$sub}.glulando.de";
    }

    private function fmtOffset(int $min): string
    {
        if ($min === 0) return 'T0';
        $s = $min < 0 ? '-' : '+';
        $a = abs($min);
        if ($a % 1440 === 0) return $s . ($a / 1440) . ' Tage';
        if ($a % 60 === 0)   return $s . ($a / 60) . ' Std';
        return $s . $a . ' Min';
    }

    private function savedEmail(): string
    {
        try {
            $r = $this->db->queryOne("SELECT `value` FROM platform_settings WHERE `key` = ? LIMIT 1", [self::SETTING_KEY]);
            return trim((string)($r->value ?? ''));
        } catch (\Throwable $e) {
            return '';
        }
    }

    private function saveEmail(string $email): void
    {
        try {
            $this->db->execute(
                "INSERT INTO platform_settings (`key`, `value`) VALUES (?, ?)
                 ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)",
                [self::SETTING_KEY, $email]
            );
        } catch (\Throwable $e) {
            error_log('[WsfTestMail] saveEmail: ' . $e->getMessage());
        }
    }

    private function input(): array
    {
        return json_decode((string)file_get_contents('php://input'), true) ?: [];
    }
}
