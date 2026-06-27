<?php
/**
 * glulando.de — Join Page Controller v2.0.2 (LITE)
 * v2.0.2 27.06.2026: BUGFIX Preis-Suffix. payment_type='yearly' wurde
 *       faelschlich als "/Monat" angezeigt (else-Zweig). Jetzt match():
 *       one_time -> " einmalig", yearly -> "/Jahr", sonst (recurring) -> "/Monat".
 * v2.0.1 04.06.2026: Fix Fatal-Syntax in AGB-Consent-Zeile ({'.'}-Tippfehler).
 * v2.0 04.06.2026: PAID-CONSENT-GATE. Bei kostenpflichtiger Community werden
 *       vor dem DS24-Buy-Button 4 Pflicht-Einwilligungen eingeholt (AGB,
 *       Datenschutz, Widerruf §356 BGB Verzicht bei sofortiger Bereitstellung
 *       digitaler Inhalte, EU AI Act Art.50 KI-Hinweis). Buy-Button bleibt
 *       gesperrt bis alle 4 gesetzt sind. Reines SSR + Inline-JS, mobil.
 *       Rechtlicher Hintergrund: Member schließt eigenen kostenpflichtigen
 *       Vertrag mit dem Community-Admin ab und durchläuft KEIN /register-Form
 *       (Direkt-Checkout via DS24) — daher muss die Einwilligung VOR dem
 *       Kauf-Klick erfolgen.
 * v1.9 21.05.2026: Danke-Seite erkennt eingeloggten Member via custom=cjoin_{uid}.
 * v1.8 21.05.2026: Cross-Community Paid-Join — buy_url trägt ?u={userId}.
 * v1.7 18.05.2026: PaidCommunityCheckService statt direkter Query.
 * v1.6: Sales-Seite vereinfacht.
 * v1.5: Danke-State (?danke=1) + DS24-Reseller-Hinweis.
 * v1.4: Legal-Footer.
 * v1.3: BUGFIX webapp_branding existiert nicht.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Services\PaidCommunityCheckService;

class JoinController
{
    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    public function show(): void
    {
        $host = $_SERVER['HTTP_HOST'] ?? '';
        $subdomain = explode('.', $host)[0] ?? '';

        // v1.8: optionale Member-ID (eingeloggter Member aus Discover-Overlay)
        // v1.9: Fallback — DS24 haengt custom=cjoin_{uid} an die Dankeseite-URL an
        $memberUid = (int)($_GET['u'] ?? 0);
        if ($memberUid <= 0) {
            $cust = (string)($_GET['custom'] ?? '');
            if (str_starts_with($cust, 'cjoin_')) $memberUid = (int)substr($cust, 6);
        }

        $webapp = $this->db->queryOne(
            "SELECT w.id, w.name, w.subdomain, w.description, w.niche,
                    w.logo_url, w.primary_color, w.emoji,
                    t.name as tenant_name
             FROM webapps w
             JOIN tenants t ON t.id = w.tenant_id
             WHERE w.subdomain = ? AND w.status = 'active'",
            [$subdomain]
        );

        if (!$webapp) {
            http_response_code(404);
            echo '<!DOCTYPE html><html><body><h1>Community nicht gefunden</h1></body></html>';
            return;
        }

        $legal = $this->loadLegalPages((int)$webapp->id);
        $color = $webapp->primary_color ?? '#1E40AF';
        $logo = $webapp->logo_url ?? '';
        $emoji = $webapp->emoji ?? '';
        $name = $webapp->name;

        // Danke-State (DS24 Thank-You-URL)
        if (!empty($_GET['danke']) || !empty($_GET['paid'])) {
            $this->renderThankYou($name, $color, $logo, $emoji, $subdomain, $legal, $memberUid);
            return;
        }

        $courseCount = null;
        try {
            $courseCount = $this->db->queryOne(
                "SELECT COUNT(*) as cnt FROM courses WHERE webapp_id = ? AND status = 'published'",
                [$webapp->id]
            );
        } catch (\Throwable $e) {}

        // v1.7: Single-Source-of-Truth via PaidCommunityCheckService
        $check = PaidCommunityCheckService::check((int)$webapp->id);
        $isPaid = $check['paid'];

        $desc = $webapp->description ?: "Werde Teil von {$name}";
        $niche = $webapp->niche ?: '';
        $courses = (int)($courseCount->cnt ?? 0);

        $priceLabel = '';
        $btnUrl = '/register';
        if ($isPaid) {
            if (!empty($check['digistore_product_id'])) {
                $btnUrl = 'https://www.digistore24.com/product/' . urlencode((string)$check['digistore_product_id']);
                // v1.8: Identitaet des eingeloggten Members an DS24 durchreichen
                if ($memberUid > 0) {
                    $btnUrl .= '?custom=' . urlencode('cjoin_' . $memberUid);
                }
            } elseif (!empty($check['stripe_price_id'])) {
                // Stripe-Checkout — wenn Stripe-Route nicht existiert, bleibt
                // der Buy-Button auf /register und der Register-Gate blockt.
                $btnUrl = '/api/v1/checkout/stripe/' . urlencode((string)$check['stripe_price_id']);
                if ($memberUid > 0) {
                    $btnUrl .= '?u=' . $memberUid;
                }
            }
            if ($check['price_eur'] !== null) {
                // v2.0.2: yearly korrekt als "/Jahr" (vorher faelschlich "/Monat")
                $suffix = match ($check['payment_type']) {
                    'one_time' => ' einmalig',
                    'yearly'   => '/Jahr',
                    default    => '/Monat',
                };
                $priceLabel = "\u{20AC}" . number_format((float)$check['price_eur'], 2, ',', '') . $suffix;
            }
        }

        $this->renderPage($name, $desc, $niche, $color, $logo, $emoji, $courses, $btnUrl, $subdomain, $isPaid, $priceLabel, $legal);
    }

    private function loadLegalPages(int $webappId): array
    {
        $pages = [];
        try {
            $own = $this->db->query("SELECT page_type, title FROM legal_pages WHERE webapp_id = ? AND published = 1", [$webappId]);
            foreach ($own as $r) $pages[$r->page_type] = $r->title;
            $globals = $this->db->query("SELECT page_type, title FROM legal_pages WHERE webapp_id IS NULL AND published = 1");
            foreach ($globals as $g) {
                if (!isset($pages[$g->page_type])) $pages[$g->page_type] = $g->title;
            }
        } catch (\Throwable $e) {}
        $out = [];
        foreach (['impressum','datenschutz','agb','widerrufsbelehrung'] as $t) {
            if (isset($pages[$t])) $out[] = ['type' => $t, 'title' => $pages[$t]];
        }
        return $out;
    }

    private function logoHtml(string $logo, string $color, string $emoji, string $name): string
    {
        $e = fn($s) => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
        return $logo
            ? '<img src="' . $e($logo) . '" alt="' . $e($name) . '" style="width:80px;height:80px;border-radius:20px;object-fit:cover">'
            : '<div style="width:80px;height:80px;border-radius:20px;background:' . $e($color) . ';display:flex;align-items:center;justify-content:center;font-size:36px;color:#fff;font-weight:800">' . ($emoji ?: mb_substr($name, 0, 1)) . '</div>';
    }

    private function renderLegalFooter(array $legal, string $color): string
    {
        if (empty($legal)) return '';
        $e = fn($s) => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
        $links = [];
        foreach ($legal as $p) {
            $links[] = '<a href="/legal/' . $e($p['type']) . '">' . $e($p['title']) . '</a>';
        }
        return '<div class="legal-foot">' . implode('<span class="legal-sep">&middot;</span>', $links) . '</div>';
    }

    /**
     * v2.0: Pflicht-Einwilligungen vor dem Buy-Button (nur Paid-Community).
     * 4 Checkboxen: AGB, Datenschutz, Widerruf §356 BGB, EU AI Act Art.50.
     * Buy-Button (#buyBtn) wird per Inline-JS erst freigeschaltet wenn alle
     * Pflichtfelder gesetzt sind.
     */
    private function renderConsent(string $color, array $legal): string
    {
        $e = fn($s) => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
        // Verfuegbare Legal-Seiten -> Link-URLs (Fallback auf Klartext)
        $has = [];
        foreach ($legal as $p) $has[$p['type']] = true;
        $link = function(string $type, string $label) use ($e, $color, $has): string {
            if (empty($has[$type])) return $e($label);
            return '<a href="/legal/' . $e($type) . '" target="_blank" rel="noopener" style="color:' . $e($color) . ';font-weight:600">' . $e($label) . '</a>';
        };

        $row = function(string $id, string $inner) use ($e, $color): string {
            return '<label class="cs-row"><input type="checkbox" class="cs-req" id="' . $e($id) . '" style="accent-color:' . $e($color) . '"><span>' . $inner . '</span></label>';
        };

        $h = '<div class="consent" id="consentBox">';
        $h .= '<div class="cs-title">Vor dem Beitritt bitte best&auml;tigen</div>';
        $h .= $row('cs-agb', 'Ich akzeptiere die ' . $link('agb', 'AGB') . '. *');
        $h .= $row('cs-dsg', 'Ich habe die ' . $link('datenschutz', 'Datenschutzerkl&auml;rung') . ' gelesen und stimme zu. *');
        $h .= $row('cs-wid', 'Ich habe die ' . $link('widerrufsbelehrung', 'Widerrufsbelehrung') . ' gelesen. Mir ist bekannt, dass mein Widerrufsrecht bei sofortiger Bereitstellung digitaler Inhalte mit meiner ausdr&uuml;cklichen Zustimmung <b>erlischt</b> (&sect;356 Abs.5 BGB). *');
        $h .= '<div class="cs-ai">';
        $h .= '<div class="cs-ai-h">' . "\u{1F916}" . ' KI-betriebene Community</div>';
        $h .= '<div class="cs-ai-t">Posts, Kommentare und Antworten werden &uuml;berwiegend von KI-Experten und einem KI-Coach erzeugt &mdash; das sind <b>keine echten Personen</b>. KI-Inhalte sind mit &bdquo;' . "\u{1F916}" . ' KI&ldquo; gekennzeichnet (EU AI Act Art.50).</div>';
        $h .= '<label class="cs-row cs-row-ai"><input type="checkbox" class="cs-req" id="cs-ai" style="accent-color:' . $e($color) . '"><span>Ich verstehe, dass diese Community KI-betrieben ist, und willige in die KI-gest&uuml;tzte Interaktion ein. *</span></label>';
        $h .= '</div>';
        $h .= '</div>';
        return $h;
    }

    private function renderPage(string $name, string $desc, string $niche, string $color, string $logo, string $emoji, int $courses, string $btnUrl, string $subdomain, bool $isPaid, string $priceLabel, array $legal): void
    {
        $e = fn($s) => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
        $logoHtml = $this->logoHtml($logo, $color, $emoji, $name);

        $btnText = $isPaid
            ? ('Jetzt beitreten' . ($priceLabel ? " \u{2014} {$priceLabel}" : ''))
            : 'Kostenlos beitreten';
        $btnTarget = $isPaid ? ' target="_blank" rel="noopener"' : '';

        header('Content-Type: text/html; charset=UTF-8');
        echo $this->htmlHead($name, $color, "Tritt bei \u{2014} {$e($name)}", $desc, "https://{$e($subdomain)}.glulando.de/join");
        echo '<body><div class="card">';
        echo '<div class="logo">' . $logoHtml . '</div>';
        echo '<h1>' . $e($name) . '</h1>';
        echo '<p class="desc">' . $e($desc) . '</p>';
        if ($niche) echo '<span class="niche">' . $e($niche) . '</span>';

        if ($courses > 0) {
            $courseLabel = $courses === 1 ? '1 Kurs' : "{$courses} Kurse";
            echo '<div class="stats"><div><div class="stat-val">' . $courseLabel . '</div><div class="stat-lbl">Lerninhalte</div></div></div>';
        }

        if ($isPaid) {
            echo $this->renderConsent($color, $legal);
            echo '<a href="' . $e($btnUrl) . '" class="btn btn-locked" id="buyBtn" aria-disabled="true"' . $btnTarget . '>' . $e($btnText) . '</a>';
            echo '<div class="pay-hint">' . "\u{1F512}" . ' Abbuchung erfolgt durch digistore24.com (Reseller)</div>';
            echo $this->consentScript();
        } else {
            echo '<a href="' . $e($btnUrl) . '" class="btn">' . $e($btnText) . '</a>';
        }

        echo '<p class="foot">Powered by <a href="https://glulando.de">glulando</a></p>';
        echo '</div>';
        echo $this->renderLegalFooter($legal, $color);
        echo '</body></html>';
    }

    /** v2.0: Inline-JS — Buy-Button erst aktiv wenn alle Pflicht-Checkboxen gesetzt. */
    private function consentScript(): string
    {
        return <<<JS
<script>
(function(){
  var btn=document.getElementById('buyBtn');
  if(!btn)return;
  var reqs=Array.prototype.slice.call(document.querySelectorAll('.cs-req'));
  var href=btn.getAttribute('href');
  function sync(){
    var ok=reqs.every(function(c){return c.checked;});
    if(ok){btn.classList.remove('btn-locked');btn.setAttribute('href',href);btn.removeAttribute('aria-disabled');}
    else{btn.classList.add('btn-locked');btn.setAttribute('href','javascript:void(0)');btn.setAttribute('aria-disabled','true');}
  }
  reqs.forEach(function(c){c.addEventListener('change',sync);});
  btn.addEventListener('click',function(ev){
    if(btn.getAttribute('aria-disabled')==='true'){
      ev.preventDefault();
      var box=document.getElementById('consentBox');
      if(box){box.classList.add('cs-shake');setTimeout(function(){box.classList.remove('cs-shake');},500);}
    }
  });
  sync();
})();
</script>
JS;
    }

    private function renderThankYou(string $name, string $color, string $logo, string $emoji, string $subdomain, array $legal, int $memberUid = 0): void
    {
        $e = fn($s) => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
        $logoHtml = $this->logoHtml($logo, $color, $emoji, $name);
        $loginUrl = "https://" . $e($subdomain) . ".glulando.de/login";

        // v1.8: Bestehender, eingeloggter Member -> kein Zugangsdaten-Hinweis,
        // sondern direkter Weg zurueck ins Dashboard.
        $isExistingMember = $memberUid > 0;

        header('Content-Type: text/html; charset=UTF-8');
        echo $this->htmlHead($name, $color, "Vielen Dank \u{2014} " . $e($name), 'Dein Kauf wurde erfolgreich abgeschlossen.', null, true);
        echo '<body><div class="card">';
        echo '<div class="logo">' . $logoHtml . '</div>';
        echo '<div class="success">' . "\u{2705}" . '</div>';
        echo '<h1>Vielen Dank f&uuml;r deinen Kauf!</h1>';
        echo '<p class="desc">Willkommen bei <strong>' . $e($name) . '</strong>. Deine Bestellung wurde erfolgreich verarbeitet.</p>';
        if ($isExistingMember) {
            echo '<div class="info-box">' . "\u{2705}" . ' Die Community wurde deinem bestehenden Konto freigeschaltet. Du findest sie ab sofort in deinem Dashboard \u{2014} kein neuer Login n&ouml;tig.</div>';
        } else {
            echo '<div class="info-box">' . "\u{1F4E7}" . ' Du erh&auml;ltst innerhalb weniger Minuten eine E-Mail mit deinen <strong>Zugangsdaten</strong>. Bitte pr&uuml;fe auch deinen Spam-Ordner.</div>';
        }
        echo '<a href="' . $loginUrl . '" class="btn">Zur Community ' . "\u{2192}" . '</a>';
        echo '<div class="ds24-hint">' . "\u{1F512}" . ' Abbuchung erfolgt durch digistore24.com (Reseller). Bei Fragen zur Abrechnung: support@digistore24.com</div>';
        echo '<p class="foot">Powered by <a href="https://glulando.de">glulando</a></p>';
        echo '</div>';
        echo $this->renderLegalFooter($legal, $color);
        echo '</body></html>';
    }

    private function htmlHead(string $name, string $color, string $title, string $desc, ?string $ogUrl, bool $noIndex = false): string
    {
        $e = fn($s) => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
        $robots = $noIndex ? '<meta name="robots" content="noindex,nofollow">' : '';
        $og = $ogUrl ? '<meta property="og:title" content="' . $e($title) . '"><meta property="og:description" content="' . $e($desc) . '"><meta property="og:type" content="website"><meta property="og:url" content="' . $e($ogUrl) . '">' : '';
        return <<<HTML
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>{$title}</title>
<meta name="description" content="{$e($desc)}">
{$robots}
{$og}
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700;800&display=swap" rel="stylesheet">
<style>
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:'Inter',sans-serif;background:#0F172A;color:#E2E8F0;min-height:100vh;min-height:100dvh;display:flex;flex-direction:column;align-items:center;justify-content:center;padding:24px;gap:16px}
.card{background:#1E293B;border-radius:24px;padding:40px 32px;max-width:420px;width:100%;text-align:center;box-shadow:0 25px 60px rgba(0,0,0,.4)}
.logo{margin:0 auto 20px}
.success{font-size:46px;line-height:1;margin-bottom:10px}
h1{font-size:22px;font-weight:800;margin-bottom:8px}
.desc{font-size:14px;color:#94A3B8;line-height:1.6;margin-bottom:18px}
.niche{display:inline-block;background:{$e($color)}22;color:{$e($color)};font-size:12px;font-weight:600;padding:4px 12px;border-radius:20px;margin-bottom:16px}
.stats{display:flex;justify-content:center;gap:24px;margin-bottom:20px}
.stat-val{font-size:22px;font-weight:800}
.stat-lbl{font-size:11px;color:#64748B;text-transform:uppercase;letter-spacing:.5px}
.info-box{background:rgba(16,185,129,.12);border:1px solid rgba(16,185,129,.28);border-radius:12px;padding:11px 13px;margin:0 0 18px;font-size:12.5px;color:#cbd5e1;line-height:1.55;text-align:left}
.consent{text-align:left;background:#0F172A;border:1px solid #334155;border-radius:14px;padding:16px;margin:0 0 16px}
.cs-title{font-size:13px;font-weight:700;color:#E2E8F0;margin-bottom:12px}
.cs-row{display:flex;align-items:flex-start;gap:10px;font-size:12.5px;line-height:1.5;color:#cbd5e1;cursor:pointer;margin-bottom:11px}
.cs-row input{width:18px;height:18px;margin-top:1px;flex-shrink:0;cursor:pointer}
.cs-ai{background:rgba(124,58,237,.1);border:1px solid rgba(124,58,237,.3);border-radius:10px;padding:11px;margin-top:2px}
.cs-ai-h{font-size:12px;font-weight:700;color:#c4b5fd;margin-bottom:6px}
.cs-ai-t{font-size:11.5px;color:#94A3B8;line-height:1.55;margin-bottom:9px}
.cs-row-ai{margin-bottom:0}
.cs-shake{animation:csShake .45s}
@keyframes csShake{0%,100%{transform:translateX(0)}20%,60%{transform:translateX(-6px)}40%,80%{transform:translateX(6px)}}
.btn{display:block;width:100%;padding:16px;background:{$e($color)};color:#fff;font-size:17px;font-weight:700;border:none;border-radius:14px;cursor:pointer;transition:transform .15s,opacity .15s;text-decoration:none}
.btn:hover{opacity:.9;transform:translateY(-1px)}
.btn-locked{opacity:.45;cursor:not-allowed;filter:grayscale(.3)}
.btn-locked:hover{opacity:.45;transform:none}
.pay-hint,.ds24-hint{margin-top:10px;font-size:11.5px;color:#94A3B8;line-height:1.5}
.foot{margin-top:14px;font-size:12px;color:#475569}
.foot a{color:{$e($color)};text-decoration:none}
.legal-foot{max-width:420px;width:100%;text-align:center;font-size:12px;color:#64748B;line-height:1.6}
.legal-foot a{color:#94A3B8;text-decoration:none;margin:0 8px;display:inline-block}
.legal-foot a:hover{color:{$e($color)};text-decoration:underline}
.legal-sep{color:#475569;margin:0 2px}
@media(max-width:480px){.card{padding:28px 20px;border-radius:20px}h1{font-size:19px}.stat-val{font-size:18px}.legal-foot a{margin:0 4px;font-size:11.5px}}
</style>
</head>
HTML;
    }
}
