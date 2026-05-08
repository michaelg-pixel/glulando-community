<?php
/**
 * glulando.de — Join Page Controller v1.5 (LITE)
 * v1.5 08.05.2026: + Danke-State (?danke=1) als DS24-Thank-You-URL.
 *       Käufer landen nach DS24-Kauf hier: Erfolgs-Bestätigung + Login-Button
 *       zur Community + Footer-Rechtslinks + Reseller-Hinweis.
 *       Plus: Buy-Button-Hinweis von "Sichere Zahlung über Digistore24" auf
 *       "Abbuchung erfolgt durch digistore24.com (Reseller)" geändert
 *       — UWG / FernAbsG transparenter Reseller-Hinweis.
 * v1.4: Legal-Footer (Impressum, Datenschutz, AGB, Widerruf).
 * v1.3: BUGFIX webapp_branding existiert nicht.
 * v1.2: KI-Hinweis-Banner (UWG / KI-VO Art. 50).
 * v1.1: Pay-First-Flow.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;

class JoinController
{
    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    public function show(): void
    {
        $host = $_SERVER['HTTP_HOST'] ?? '';
        $subdomain = explode('.', $host)[0] ?? '';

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

        // v1.5: Danke-State (DS24 Thank-You-URL: ?danke=1)
        if (!empty($_GET['danke']) || !empty($_GET['paid'])) {
            $this->renderThankYou($name, $color, $logo, $emoji, $subdomain, $legal);
            return;
        }

        $memberCount = $this->db->queryOne(
            "SELECT COUNT(*) as cnt FROM users WHERE tenant_id = (SELECT tenant_id FROM webapps WHERE id = ?) AND role IN ('member','free')",
            [$webapp->id]
        );

        $courseCount = null;
        try {
            $courseCount = $this->db->queryOne(
                "SELECT COUNT(*) as cnt FROM courses WHERE webapp_id = ? AND status = 'published'",
                [$webapp->id]
            );
        } catch (\Throwable $e) {}

        $access = null;
        try {
            $access = $this->db->queryOne(
                "SELECT member_paid_enabled, member_digistore_product_id, member_price_monthly
                 FROM webapp_access_settings WHERE webapp_id = ?",
                [$webapp->id]
            );
        } catch (\Throwable $e) {}

        $desc = $webapp->description ?: "Werde Teil von {$name}";
        $niche = $webapp->niche ?: '';
        $members = (int)($memberCount->cnt ?? 0);
        $courses = (int)($courseCount->cnt ?? 0);

        $isPaid = $access
            && (int)($access->member_paid_enabled ?? 0) === 1
            && !empty($access->member_digistore_product_id);
        $priceLabel = '';
        $btnUrl = '/register';
        if ($isPaid) {
            $btnUrl = 'https://www.digistore24.com/product/' . urlencode((string)$access->member_digistore_product_id);
            if (!empty($access->member_price_monthly)) {
                $priceLabel = "\u{20AC}" . number_format((float)$access->member_price_monthly, 2, ',', '') . '/Monat';
            }
        }

        $this->renderPage($name, $desc, $niche, $color, $logo, $emoji, $members, $courses, $btnUrl, $subdomain, $isPaid, $priceLabel, $legal);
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

    private function renderPage(string $name, string $desc, string $niche, string $color, string $logo, string $emoji, int $members, int $courses, string $btnUrl, string $subdomain, bool $isPaid, string $priceLabel, array $legal): void
    {
        $e = fn($s) => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
        $memberLabel = $members === 1 ? '1 Member' : "{$members} Members";
        $courseLabel = $courses > 0 ? "{$courses} Kurse" : '';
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
        echo '<div class="stats">';
        echo '<div><div class="stat-val">' . $memberLabel . '</div><div class="stat-lbl">Community</div></div>';
        if ($courseLabel) echo '<div><div class="stat-val">' . $courseLabel . '</div><div class="stat-lbl">Lerninhalte</div></div>';
        echo '</div>';
        echo '<div class="ai-hint" role="note">'
           . '<span class="ai-hint-icon">' . "\u{1F916}" . '</span>'
           . '<span><b>KI-unterst&uuml;tzte Community.</b> Posts, Kommentare und Empfehlungen werden &uuml;berwiegend durch KI-Experten &amp; einen KI-Coach erzeugt &mdash; alle KI-Inhalte sind sichtbar mit &bdquo;' . "\u{1F916}" . ' KI&ldquo; gekennzeichnet.</span>'
           . '</div>';
        echo '<a href="' . $e($btnUrl) . '" class="btn"' . $btnTarget . '>' . $e($btnText) . '</a>';
        if ($isPaid) {
            // v1.5: klarerer Reseller-Hinweis
            echo '<div class="pay-hint">' . "\u{1F512}" . ' Abbuchung erfolgt durch digistore24.com (Reseller)</div>';
        }
        echo '<p class="foot">Powered by <a href="https://glulando.de">glulando</a></p>';
        echo '</div>';
        echo $this->renderLegalFooter($legal, $color);
        echo '</body></html>';
    }

    /** v1.5: Danke-State nach DS24-Kauf (Thank-You-URL: /join?danke=1) */
    private function renderThankYou(string $name, string $color, string $logo, string $emoji, string $subdomain, array $legal): void
    {
        $e = fn($s) => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
        $logoHtml = $this->logoHtml($logo, $color, $emoji, $name);
        $loginUrl = "https://" . $e($subdomain) . ".glulando.de/login";

        header('Content-Type: text/html; charset=UTF-8');
        echo $this->htmlHead($name, $color, "Vielen Dank \u{2014} " . $e($name), 'Dein Kauf wurde erfolgreich abgeschlossen.', null, true);
        echo '<body><div class="card">';
        echo '<div class="logo">' . $logoHtml . '</div>';
        echo '<div class="success">' . "\u{2705}" . '</div>';
        echo '<h1>Vielen Dank f&uuml;r deinen Kauf!</h1>';
        echo '<p class="desc">Willkommen bei <strong>' . $e($name) . '</strong>. Deine Bestellung wurde erfolgreich verarbeitet.</p>';
        echo '<div class="info-box">' . "\u{1F4E7}" . ' Du erh&auml;ltst innerhalb weniger Minuten eine E-Mail mit deinen <strong>Zugangsdaten</strong>. Bitte pr&uuml;fe auch deinen Spam-Ordner.</div>';
        echo '<a href="' . $loginUrl . '" class="btn">Zur Community ' . "\u{2192}" . '</a>';
        echo '<div class="ds24-hint">' . "\u{1F512}" . ' Abbuchung erfolgt durch digistore24.com (Reseller). Bei Fragen zur Abrechnung: support@digistore24.com</div>';
        echo '<p class="foot">Powered by <a href="https://glulando.de">glulando</a></p>';
        echo '</div>';
        echo $this->renderLegalFooter($legal, $color);
        echo '</body></html>';
    }

    /** Gemeinsamer HTML-Head + CSS für beide States */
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
.ai-hint{display:flex;gap:10px;align-items:flex-start;text-align:left;background:rgba(139,92,246,.12);border:1px solid rgba(139,92,246,.28);border-radius:12px;padding:11px 13px;margin:0 0 18px;font-size:12px;color:#cbd5e1;line-height:1.5}
.ai-hint-icon{font-size:18px;line-height:1.2;flex-shrink:0}
.ai-hint b{color:#a78bfa;font-weight:700}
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
