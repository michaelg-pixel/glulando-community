<?php
/**
 * MailLinkCheckController v1.0 (27.08.2026)
 *
 * Prueft die Links einer Mail vor dem Versand auf Erreichbarkeit.
 *
 *   POST /member/mail/linkcheck   Body: { body_html }
 *
 * WARUM DAS FEHLTE: die Spam-Ampel bewertet den Text, sagt aber nichts
 * darueber, ob die Links noch leben. Ein Affiliate-Link auf eine
 * abgeschaltete Verkaufsseite, eine vertippte Adresse, ein abgelaufenes
 * Digistore-Angebot — die Mail geht raus, wirkt sauber, und bringt null
 * Umsatz. Das faellt sonst niemandem auf, weil in der Vorschau selten
 * jeder Link geklickt wird.
 *
 * BEWUSST AUF KLICK, NICHT AUTOMATISCH: jede Pruefung ist ein echter
 * Netzaufruf nach draussen. Bei jedem Tastendruck mitzupruefen waere
 * langsam und wuerde fremde Server unnoetig belasten.
 *
 * DIE ANTWORT IST EIN HINWEIS, KEIN VERBOT. 'unknown' (Zeitueberschreitung,
 * Bot-Schutz) wird ausdruecklich NICHT als Fehler gezeigt — viele
 * Verkaufsseiten wehren automatische Zugriffe ab und waeren sonst
 * dauerhaft rot.
 *
 * GRENZEN: hoechstens MAX_LINKS verschiedene Adressen, kurzer Zeitrahmen
 * je Adresse. Sonst haengt die Oberflaeche an einem langsamen fremden
 * Server. Platzhalter ({{...}}), mailto: und tel: werden uebersprungen.
 */
namespace Glulando\Controllers;

use Glulando\Core\Response;
use Glulando\Services\LinkValidatorService;

class MailLinkCheckController
{
    /** Mehr Rumpf braucht keine Pruefung. */
    private const MAX_HTML = 200000;

    /** Hoechstzahl gepruefter Adressen je Aufruf. */
    private const MAX_LINKS = 6;

    /** Zeitrahmen je Adresse in Sekunden. */
    private const TIMEOUT = 3;

    /** POST /member/mail/linkcheck */
    public function check(array $params): void
    {
        if (!($GLOBALS['auth_user'] ?? null)) {
            Response::error('Nicht autorisiert', 401);
            return;
        }

        $d = json_decode(file_get_contents('php://input'), true) ?: [];
        $html = (string)($d['body_html'] ?? '');
        if (strlen($html) > self::MAX_HTML) $html = substr($html, 0, self::MAX_HTML);

        $urls = self::extract($html);

        if (!$urls) {
            Response::success([
                'checked' => 0, 'broken' => 0, 'total' => 0,
                'truncated' => false, 'items' => [],
            ]);
            return;
        }

        $total = count($urls);
        $urls  = array_slice($urls, 0, self::MAX_LINKS);

        $items = [];
        $broken = 0;

        foreach ($urls as $u) {
            try {
                $r = LinkValidatorService::check($u, self::TIMEOUT);
            } catch (\Throwable $e) {
                error_log('[LinkCheck] ' . $e->getMessage());
                $r = ['status' => 'unknown', 'http_code' => 0, 'error' => null];
            }

            $status = (string)$r['status'];
            if ($status === LinkValidatorService::STATUS_BROKEN) $broken++;

            $items[] = [
                'url'    => $u,
                'label'  => self::shorten($u),
                'status' => $status,
                'code'   => (int)$r['http_code'],
                'hint'   => self::hint($status, (int)$r['http_code']),
            ];
        }

        Response::success([
            'checked'   => count($items),
            'broken'    => $broken,
            'total'     => $total,
            'truncated' => $total > self::MAX_LINKS,
            'items'     => $items,
        ]);
    }

    // ────────────────────────────────────────────── Hilfen

    /**
     * Adressen aus href-Werten ziehen. Doppelte fallen weg — dieselbe
     * Adresse zweimal zu pruefen kostet Zeit und sagt nichts Neues.
     *
     * @return list<string>
     */
    private static function extract(string $html): array
    {
        if (trim($html) === '') return [];

        preg_match_all('/href\s*=\s*["\']([^"\']+)["\']/i', $html, $m);
        $found = $m[1] ?? [];

        // Auch nackte Adressen im Text — in einfachen Editoren steht der
        // Link oft ohne Auszeichnung da.
        preg_match_all('#https?://[^\s"\'<>()]+#i', strip_tags($html), $m2);
        foreach (($m2[0] ?? []) as $raw) $found[] = $raw;

        $out = [];
        foreach ($found as $raw) {
            $u = trim(html_entity_decode((string)$raw, ENT_QUOTES, 'UTF-8'));
            $u = rtrim($u, '.,;)');

            if ($u === '') continue;
            if (str_contains($u, '{{') || str_contains($u, '}}')) continue; // Platzhalter
            if (preg_match('/^(mailto|tel|sms|#)/i', $u)) continue;
            if (!preg_match('#^https?://#i', $u)) continue;
            if (!filter_var($u, FILTER_VALIDATE_URL)) continue;

            $out[$u] = true; // Schluessel entdoppelt
        }
        return array_keys($out);
    }

    /** Lesbare Kurzform fuer die Anzeige auf dem Telefon. */
    private static function shorten(string $url): string
    {
        $host = (string)(parse_url($url, PHP_URL_HOST) ?: $url);
        $path = (string)(parse_url($url, PHP_URL_PATH) ?: '');
        $s = (string)preg_replace('/^www\./i', '', $host) . $path;
        return mb_strlen($s) > 42 ? mb_substr($s, 0, 40) . '…' : $s;
    }

    private static function hint(string $status, int $code): string
    {
        if ($status === LinkValidatorService::STATUS_OK) return 'Erreichbar';
        if ($status === LinkValidatorService::STATUS_BROKEN) {
            if ($code === 404) return 'Seite nicht gefunden (404)';
            if ($code === 410) return 'Angebot entfernt (410)';
            if ($code >= 500)  return 'Server antwortet mit Fehler (' . $code . ')';
            if ($code > 0)     return 'Fehler ' . $code;
            return 'Adresse nicht erreichbar';
        }
        return 'Konnte nicht geprüft werden (Bot-Schutz oder langsam)';
    }
}
