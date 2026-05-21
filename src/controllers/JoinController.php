<?php
/**
 * glulando.de — Join Page Controller v1.9 (LITE)
 * v1.9 21.05.2026: Danke-Seite erkennt eingeloggten Member jetzt auch via
 *       DS24-Anhang custom=cjoin_{uid} (wenn Produkt-Setting "Bestelldaten an
 *       Dankeseite-URL anhaengen" aktiv ist), nicht nur via ?u=. Damit zeigt
 *       die Danke-Seite "Konto freigeschaltet" statt Zugangsdaten-Hinweis,
 *       unabhaengig davon ob ?u= oder ?custom= ankommt.
 * v1.8 21.05.2026: Cross-Community Paid-Join — wenn ein bereits
 *       eingeloggter Member ueber das Discover-Overlay auf eine
 *       kostenpflichtige Community geleitet wird, traegt die buy_url
 *       jetzt ?u={userId}. Dieser Controller reicht die ID als
 *       DS24-Checkout-Parameter custom=cjoin_{userId} weiter, damit der
 *       IPN den Kauf dem BESTEHENDEN Account zuordnet (keine neuen
 *       Zugangsdaten, kein Doppel-Account). Siehe MemberDigistoreController.
 * v1.7 18.05.2026: Bug 2 — nutzt jetzt PaidCommunityCheckService statt
 *       direkter webapp_access_settings-Query. Damit werden auch
 *       Communities erkannt die nur in webapps.* als paid markiert sind
 *       (Sync-Fallback). Stripe-Price-ID wird beruecksichtigt
 *       (vorher nur DS24). Payment-Type ('one_time' vs 'recurring')
 *       wird im Preis-Label korrekt angezeigt.
 * v1.6: Sales-Seite vereinfacht (KI-Hinweis-Banner + Member-Count entfernt).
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
                $suffix = $check['payment_type'] === 'one_time' ? ' einmalig' : '/Monat';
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

        echo '<a href="' . $e($btnUrl) . '" class="btn"' . $btnTarget . '>' . $e($btnText) . '</a>';
        if ($isPaid) {
            echo '<div class="pay-hint">' . "\u{1F512}" . ' Abbuchung erfolgt durch digistore24.com (Reseller)</div>';
        }
        echo '<p class="foot">Powered by <a href="https://glulando.de">glulando</a></p>';
        echo '</div>';
        echo $this->renderLegalFooter($legal, $color);
        echo '</body></html>';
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
.btn{display:block;width:100%;padding:16px;background:{$e($color)};color:#fff;font-size:17px;font-weight:700;border:none;border-radius:14px;cursor:pointer;transition:transform .15s,opacity .15s;text-decoration:none}
.btn:hover{opacity:.9;transform:translateY(-1px)}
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
