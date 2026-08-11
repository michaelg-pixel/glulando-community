<?php
/**
 * glulando.de — WebinarLandingController v1.2
 *
 * SSR-Anmeldeseite fuer das Evergreen-Webinar.
 * Route (Dispatch in public/index.php):
 *   /webinarraum/{slug}          → page()   Anmeldeseite
 *   Alias /w/{slug}
 *
 * v1.2 11.08.2026: + Vorbelegung aus ?n= und ?e=. Der Klick-Redirect der
 *      Lead-Mail-Kampagnen (/wlc/go) haengt Name und E-Mail des Empfaengers
 *      an — beides hat er ohnehin schon einmal hinterlassen. Auf dem Handy
 *      kostet jedes Feld, das erneut abgetippt werden muss, Anmeldungen.
 *
 *      BEWUSST HIER und NICHT in webinar-embed.js: dieses Script wird auch
 *      auf fremden Landeseiten eingebettet. Eine Aenderung dort haette
 *      Auswirkungen, die sich von hier aus nicht ueberblicken lassen. Der
 *      Fueller haengt sich stattdessen von aussen an das gerenderte Formular
 *      und laeuft nur auf dieser Seite und nur, wenn Parameter da sind.
 *
 *      Er fuellt ausschliesslich LEERE Felder und gibt nach 8 Sekunden auf.
 *      Werte werden per json_encode eingesetzt, nie per String-Verkettung —
 *      der Name kommt aus einer hochgeladenen CSV und ist damit Fremdeingabe.
 *
 * v1.1 10.08.2026: FIX Legal-Links. Impressum/Datenschutz standen relativ
 *      (/legal/...) im Footer. Auf Tenant-Subdomains und bei Einbettung
 *      loesen die gegen den falschen Host auf -> 404. Jetzt absolut auf
 *      https://glulando.de. Zusaetzlich Cache-Bust am webinar-embed.js
 *      (?v=1.2), damit der korrigierte Datenschutz-Link in der
 *      Pflicht-Checkbox sofort ausgeliefert wird (Cloudflare/Browser).
 *
 * v1.0 07.08.2026: Neu. Die Klasse wurde in index.php v3.35 referenziert,
 *      existierte nach dem Lite-Cleanup aber nicht mehr. Folge: jeder Aufruf
 *      von /webinarraum/{slug} warf einen Error, wurde vom try/catch
 *      geschluckt und fiel in den SPA-Fallback (app.php) -> rote
 *      "Seite nicht gefunden". Betroffen waren
 *        a) der Button "Naechsten Termin sichern" der Einlass-Sperrseite
 *           (WebinarFunnelController::renderClosed),
 *        b) der Redirect bei registration_required=1 ohne gueltigen Token.
 *      Rendert das bestehende Anmeldeformular (webinar-embed.js), holt die
 *      Termine also ueber /api/v1/webinar-embed/{slug} — keine Doppellogik.
 *      Mobil-first, dunkle Farbwelt analog Sperr-/404-Seite, noindex.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;

class WebinarLandingController
{
    /** Legal-Seiten liegen immer auf der Hauptdomain, nie auf Subdomains. */
    private const LEGAL_BASE = 'https://glulando.de';

    /** Cache-Bust fuer das Embed-Script (bei JS-Aenderung hochzaehlen). */
    private const EMBED_VER = '1.2';

    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /** Anmeldeseite: /webinarraum/{slug} */
    public function page(string $slug): void
    {
        $wid = (int)($GLOBALS['webapp_id'] ?? 0);
        $w = $wid ? $this->db->queryOne(
            "SELECT id, title, description, moderator_name, moderator_image_url
             FROM webinars
             WHERE slug = ? AND webapp_id = ? AND status != 'ended'
             LIMIT 1",
            [$slug, $wid]
        ) : null;

        if (!$w) { $this->notFound(); return; }

        $host = strtolower((string)($_SERVER['HTTP_HOST'] ?? 'community.glulando.de'));
        if (str_contains($host, ':')) { $host = explode(':', $host)[0]; }

        $variant = isset($_GET['v'])
            ? substr(preg_replace('/[^a-zA-Z0-9]/', '', (string)$_GET['v']), 0, 8)
            : '';

        $title  = $this->e((string)$w->title);
        $desc   = trim((string)($w->description ?? ''));
        $desc   = $desc !== '' ? $this->e($this->shorten($desc, 220)) : '';
        $mod    = trim((string)($w->moderator_name ?? ''));
        $modImg = trim((string)($w->moderator_image_url ?? ''));

        $modHtml = '';
        if ($mod !== '') {
            $modHtml = "<div class='mod'>";
            if ($modImg !== '' && preg_match('#^https?://#i', $modImg)) {
                $modHtml .= "<img src='" . $this->e($modImg) . "' alt='' loading='lazy'>";
            }
            $modHtml .= "<span>mit <strong>" . $this->e($mod) . "</strong></span></div>";
        }

        $legal = self::LEGAL_BASE;

        header('Content-Type: text/html; charset=UTF-8');
        header('X-Robots-Tag: noindex');
        header('Cache-Control: private, no-cache');

        echo "<!DOCTYPE html><html lang='de'><head><meta charset='UTF-8'>"
           . "<meta name='viewport' content='width=device-width,initial-scale=1'>"
           . "<meta name='robots' content='noindex,nofollow'>"
           . "<title>{$title} — Anmeldung</title>"
           . "<style>"
           . "*{box-sizing:border-box}"
           . "body{margin:0;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif;"
           . "background:#0f172a;color:#e2e8f0;min-height:100dvh;padding:28px 16px 40px;"
           . "display:flex;align-items:flex-start;justify-content:center}"
           . ".wrap{width:100%;max-width:460px}"
           . ".hd{text-align:center;margin-bottom:20px}"
           . ".badge{display:inline-block;background:rgba(139,92,246,.15);color:#c4b5fd;"
           . "border:1px solid rgba(139,92,246,.35);border-radius:999px;padding:5px 13px;"
           . "font-size:12px;font-weight:700;letter-spacing:.3px;margin-bottom:12px}"
           . "h1{font-size:23px;line-height:1.3;margin:0 0 10px;font-weight:800}"
           . ".sub{color:#94a3b8;font-size:14.5px;line-height:1.55;margin:0}"
           . ".mod{display:flex;align-items:center;justify-content:center;gap:9px;"
           . "margin-top:14px;font-size:13.5px;color:#94a3b8}"
           . ".mod img{width:34px;height:34px;border-radius:50%;object-fit:cover;"
           . "border:2px solid rgba(139,92,246,.45)}"
           . ".mod strong{color:#e2e8f0}"
           . "#gl-webinar{margin-top:4px}"
           . ".lg{text-align:center;margin-top:18px;font-size:11.5px;color:#64748b}"
           . ".lg a{color:#94a3b8;text-decoration:none}"
           . "@media(max-width:380px){h1{font-size:20px}}"
           . "</style></head><body><div class='wrap'>"
           . "<div class='hd'><div class='badge'>KOSTENLOSES WEBINAR</div>"
           . "<h1>{$title}</h1>"
           . ($desc !== '' ? "<p class='sub'>{$desc}</p>" : "")
           . $modHtml
           . "</div>"
           . "<div id='gl-webinar' data-webinar='" . $this->e($slug) . "'"
           . " data-api='" . $this->e($host) . "'"
           . ($variant !== '' ? " data-variant='" . $this->e($variant) . "'" : "")
           . "></div>"
           . "<div class='lg'><a href='{$legal}/legal/impressum' target='_blank' rel='noopener'>Impressum</a> · "
           . "<a href='{$legal}/legal/datenschutz' target='_blank' rel='noopener'>Datenschutz</a></div>"
           . "</div>"
           . "<script src='/assets/js/webinar-embed.js?v=" . self::EMBED_VER . "' defer></script>"
           . $this->prefillScript()
           . "</body></html>";
    }

    // ── Vorbelegung ──────────────────────────────────────────────────

    /**
     * Fuellt Name und E-Mail im gerenderten Anmeldeformular vor, wenn ?n=/?e=
     * gesetzt sind. Gibt einen leeren String zurueck, wenn nichts anliegt —
     * dann steht auch kein zusaetzliches Script auf der Seite.
     *
     * Das Formular wird von webinar-embed.js asynchron aufgebaut, deshalb ein
     * Intervall statt eines einmaligen Zugriffs. Abbruch nach 8 Sekunden, um
     * keinen Dauerlaeufer auf der Seite zu hinterlassen.
     *
     * Es werden nur LEERE Felder gefuellt: tippt jemand schneller als das
     * Script laeuft, wird seine Eingabe nicht ueberschrieben. Das input-Event
     * wird nachgefeuert, damit eine etwaige Validierung im Embed den Wert
     * mitbekommt.
     */
    private function prefillScript(): string
    {
        $mail = trim((string)($_GET['e'] ?? ''));
        $name = trim((string)($_GET['n'] ?? ''));

        if ($mail !== '' && !filter_var($mail, FILTER_VALIDATE_EMAIL)) $mail = '';
        if ($name !== '') {
            // Steuerzeichen raus, Laenge begrenzt — der Wert stammt aus einer
            // hochgeladenen CSV und ist damit Fremdeingabe.
            $name = mb_substr(preg_replace('/[\x00-\x1F\x7F]/u', '', $name) ?? '', 0, 80);
        }
        if ($mail === '' && $name === '') return '';

        $jsMail = json_encode($mail, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        $jsName = json_encode($name, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);

        return "<script>(function(){"
             . "var E={$jsMail},N={$jsName},n=0;"
             . "var iv=setInterval(function(){"
               . "n++;"
               . "var b=document.getElementById('gl-webinar');"
               . "if(!b){if(n>40)clearInterval(iv);return;}"
               . "var em=b.querySelector('input[type=\"email\"]')||b.querySelector('input[name*=\"mail\" i]');"
               . "var tx=b.querySelector('input[type=\"text\"]')||b.querySelector('input[name*=\"name\" i]');"
               . "var hit=false;"
               . "if(E&&em&&!em.value){em.value=E;em.dispatchEvent(new Event('input',{bubbles:true}));hit=true;}"
               . "if(N&&tx&&!tx.value){tx.value=N;tx.dispatchEvent(new Event('input',{bubbles:true}));hit=true;}"
               . "if(hit||n>40)clearInterval(iv);"
             . "},200);"
             . "})();</script>";
    }

    // ── Helpers ──────────────────────────────────────────────────────

    /** Beschreibung auf Lesehaeppchen kuerzen (wortweise, ohne HTML). */
    private function shorten(string $s, int $max): string
    {
        $s = trim(preg_replace('/\s+/u', ' ', strip_tags($s)) ?? '');
        if (mb_strlen($s) <= $max) return $s;
        $cut = mb_substr($s, 0, $max);
        $sp = mb_strrpos($cut, ' ');
        if ($sp !== false && $sp > 40) $cut = mb_substr($cut, 0, $sp);
        return $cut . ' …';
    }

    private function e(string $s): string
    {
        return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
    }

    private function notFound(): void
    {
        http_response_code(404);
        header('Content-Type: text/html; charset=UTF-8');
        header('X-Robots-Tag: noindex');
        echo "<!DOCTYPE html><html lang='de'><head><meta charset='UTF-8'>"
           . "<meta name='viewport' content='width=device-width,initial-scale=1'>"
           . "<title>Webinar nicht gefunden</title>"
           . "<style>body{margin:0;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',sans-serif;"
           . "background:#0f172a;color:#e2e8f0;display:flex;align-items:center;justify-content:center;"
           . "min-height:100dvh;padding:16px}.b{text-align:center;max-width:420px}"
           . "h1{font-size:22px;margin:0 0 8px}p{color:#94a3b8;margin:0 0 18px}"
           . "a{color:#8b5cf6;font-weight:700;text-decoration:none}</style></head>"
           . "<body><div class='b'><h1>Webinar nicht gefunden</h1>"
           . "<p>Dieses Webinar existiert nicht oder ist beendet.</p>"
           . "<a href='/'>← Zur Startseite</a></div></body></html>";
    }
}
