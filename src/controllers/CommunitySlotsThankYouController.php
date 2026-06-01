<?php
/**
 * glulando.de — Community Slots Thank You Controller v2.1
 *
 * v2.1 01.06.2026: DS24-Produkt-IDs aktualisiert (3 -> 696630, 5 -> 696631).
 *      Synchron mit platform_settings.lite_addon_community_slots_map.
 * v2.0 01.06.2026: DYNAMISCH pro Admin/Community.
 *   - Neuer Query-Param ?tenant={subdomain} (von DS24 via #custom_tenant#).
 *     Validierung gegen webapps.subdomain (status='active'). Bei gueltigem
 *     Tenant: CTA + Footer-Links zeigen auf {subdomain}.glulando.de
 *     (Admin-Dashboard + tenant-eigene Rechtstexte via LegalPageController).
 *     Ohne/ungueltigen Tenant: Fallback auf app.glulando.de + glulando.de-Footer.
 *
 * Oeffentliche DS24-Dankesseite nach Kauf eines Community-Slot-Pakets.
 * URL: https://glulando.de/danke/slots/{pack}?tenant={subdomain}
 *
 * Pack-IDs (aus platform_settings.lite_addon_community_slots_map):
 *   3 -> DS24-Produkt 696630 (+3 Communities)
 *   5 -> DS24-Produkt 696631 (+5 Communities)
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;

class CommunitySlotsThankYouController
{
    private const PACKS = [
        '3' => ['slots' => 3, 'label' => 'Starter-Paket',   'productId' => '696630'],
        '5' => ['slots' => 5, 'label' => 'Wachstums-Paket', 'productId' => '696631'],
    ];

    public function show(array $params): void
    {
        $key = (string)($params['pack'] ?? '');
        $pack = self::PACKS[$key] ?? null;

        if (!$pack) {
            $this->renderError('Paket nicht gefunden', 'Dieses Slot-Paket existiert nicht. Wenn du gerade gekauft hast, schreibe an support@glulando.de.');
            return;
        }

        $this->renderPage($pack, $this->resolveTenant());
    }

    /**
     * Loest ?tenant={subdomain} gegen eine aktive webapp auf.
     * @return array{subdomain:string,name:string}|null
     */
    private function resolveTenant(): ?array
    {
        $raw = (string)($_GET['tenant'] ?? '');
        // DS24 liefert bei nicht-uebergebenem Custom-Param ggf. den Platzhalter
        // selbst (#custom_tenant#) zurueck — solche Werte sind nie gueltig.
        if ($raw === '' || !preg_match('/^[a-z0-9][a-z0-9\-]{1,99}$/i', $raw)) {
            return null;
        }
        $sub = strtolower($raw);

        try {
            $row = Database::getInstance()->queryOne(
                "SELECT subdomain, name FROM webapps WHERE subdomain = ? AND status = 'active' LIMIT 1",
                [$sub]
            );
        } catch (\Throwable $e) {
            error_log('[SlotsThankYou] tenant lookup: ' . $e->getMessage());
            return null;
        }

        if (!$row || empty($row->subdomain)) return null;
        return ['subdomain' => (string)$row->subdomain, 'name' => (string)($row->name ?? '')];
    }

    private function renderPage(array $pack, ?array $tenant): void
    {
        $slots = (int)$pack['slots'];
        $label = htmlspecialchars($pack['label']);

        // Dynamische Ziele je nach erkanntem Tenant.
        if ($tenant) {
            $base       = 'https://' . $tenant['subdomain'] . '.glulando.de';
            $dashUrl    = $base . '/admin/home';
            $legalBase  = $base . '/legal';
            $loginHint  = 'Logge dich wieder in deinem Admin-Dashboard ein.';
            $comName    = $tenant['name'] !== ''
                ? ' (<strong>' . htmlspecialchars($tenant['name']) . '</strong>)'
                : '';
        } else {
            $dashUrl    = 'https://app.glulando.de/admin/home';
            $legalBase  = 'https://glulando.de/legal';
            $loginHint  = 'Mit deinen bekannten Zugangsdaten unter app.glulando.de/login.';
            $comName    = '';
        }

        http_response_code(200);
        header('Content-Type: text/html; charset=utf-8');

        echo <<<HTML
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title>Kauf erfolgreich \u{2014} +{$slots} Community-Slots</title>
<style>
*{box-sizing:border-box}
body{margin:0;background:#f4f4f5;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif;color:#1e293b;-webkit-font-smoothing:antialiased;line-height:1.5}
.wrap{min-height:100vh;display:flex;flex-direction:column;align-items:center;padding:20px 16px}
.card{background:#fff;border-radius:14px;max-width:560px;width:100%;padding:32px 24px;box-shadow:0 10px 40px rgba(0,0,0,.08);text-align:center;margin-top:auto}
.icon{font-size:56px;margin-bottom:8px;line-height:1}
h1{margin:0 0 6px;font-size:22px;color:#0f172a}
.subtitle{margin:0 0 22px;font-size:15px;color:#475569}
.feature-box{background:#eef2ff;border:1px solid #c7d2fe;border-radius:10px;padding:16px 18px;margin:0 0 22px;text-align:left}
.feature-box .small{display:block;font-size:11px;color:#4f46e5;font-weight:700;text-transform:uppercase;letter-spacing:.5px;margin-bottom:4px}
.feature-box .name{font-size:18px;color:#0f172a;font-weight:600;display:block;margin-bottom:4px}
.feature-box .desc{font-size:13px;color:#475569}
.steps{text-align:left;margin:0 0 24px;padding:0;list-style:none;counter-reset:step}
.steps li{counter-increment:step;padding:14px 16px 14px 56px;background:#f8fafc;border-radius:10px;margin:0 0 8px;position:relative;font-size:14px;color:#334155}
.steps li::before{content:counter(step);position:absolute;left:14px;top:50%;transform:translateY(-50%);width:30px;height:30px;border-radius:50%;background:#4f46e5;color:#fff;font-weight:700;display:flex;align-items:center;justify-content:center;font-size:14px}
.steps li strong{display:block;color:#0f172a;margin-bottom:2px;font-size:14px}
.steps li small{display:block;color:#64748b;font-size:12px;margin-top:2px}
.ds24-hint{background:#fef9ec;border:1px solid #fcd34d;border-radius:8px;padding:11px 14px;margin:0 0 22px;font-size:13px;color:#78350f;text-align:center}
.ds24-hint strong{color:#92400e}
.cta{display:inline-block;background:#4f46e5;color:#fff;text-decoration:none;font-weight:600;font-size:16px;padding:14px 32px;border-radius:10px;width:100%;max-width:320px}
.cta:hover{background:#4338ca}
.support{margin-top:20px;font-size:12px;color:#94a3b8}
.support a{color:#64748b;text-decoration:underline}
.footer{margin-top:auto;padding:24px 16px 12px;text-align:center;font-size:12px;color:#94a3b8}
.footer a{color:#64748b;text-decoration:none;margin:0 8px}
.footer a:hover{text-decoration:underline}
.footer .sep{color:#cbd5e1}
@media (max-width:480px){.card{padding:24px 18px}h1{font-size:20px}.steps li{padding:12px 14px 12px 52px;font-size:13px}}
</style>
</head>
<body>
<div class="wrap">
  <div class="card">
    <div class="icon">\u{2795}</div>
    <h1>Kauf erfolgreich!</h1>
    <p class="subtitle">Deine zus\u{00e4}tzlichen Community-Slots sind freigeschaltet.</p>

    <div class="feature-box">
      <span class="small">Dein Paket</span>
      <span class="name">\u{1F3E2} +{$slots} Communities &middot; {$label}</span>
      <span class="desc">Du kannst jetzt {$slots} weitere eigenst\u{00e4}ndige Communities mit eigener Subdomain anlegen.</span>
    </div>

    <ol class="steps">
      <li>
        <strong>\u{1F4E7} Best\u{00e4}tigungsmail pr\u{00fc}fen</strong>
        <small>Du erh\u{00e4}ltst in den n\u{00e4}chsten Minuten eine Email von Digistore24 mit der Kaufbest\u{00e4}tigung.</small>
      </li>
      <li>
        <strong>\u{1F511} Zur\u{00fc}ck ins Admin-Dashboard{$comName}</strong>
        <small>{$loginHint}</small>
      </li>
      <li>
        <strong>\u{2795} Neue Community anlegen</strong>
        <small>Klicke auf das + neben deinen Communities. Name, Nische, Subdomain und Sichtbarkeit (kostenlos / kostenpflichtig / geheim) w\u{00e4}hlen \u{2014} fertig.</small>
      </li>
    </ol>

    <div class="ds24-hint">
      \u{1F4B3} Abbuchung erfolgt durch <strong>Digistore24 GmbH</strong> (digistore24.com)
    </div>

    <a class="cta" href="{$dashUrl}">Jetzt Community anlegen \u{2192}</a>

    <div class="support">
      Slots noch nicht sichtbar? Bitte 1\u{2013}2 Minuten warten und Seite neu laden. Bei Problemen: <a href="mailto:support@glulando.de">support@glulando.de</a>
    </div>
  </div>

  <div class="footer">
    <a href="{$legalBase}/impressum">Impressum</a>
    <span class="sep">\u{00b7}</span>
    <a href="{$legalBase}/datenschutz">Datenschutz</a>
    <span class="sep">\u{00b7}</span>
    <a href="{$legalBase}/agb">AGB</a>
    <span class="sep">\u{00b7}</span>
    <a href="{$legalBase}/widerrufsbelehrung">Widerruf</a>
    <div style="margin-top:8px">\u{00a9} glulando.de</div>
  </div>
</div>
</body>
</html>
HTML;
    }

    private function renderError(string $title, string $message): void
    {
        http_response_code(404);
        header('Content-Type: text/html; charset=utf-8');
        $t = htmlspecialchars($title);
        $m = htmlspecialchars($message);
        echo "<!DOCTYPE html><html lang='de'><head><meta charset='UTF-8'>
<meta name='viewport' content='width=device-width,initial-scale=1'><title>{$t}</title>
<style>body{margin:0;font-family:-apple-system,sans-serif;background:#f4f4f5;color:#1e293b;display:flex;align-items:center;justify-content:center;min-height:100vh;padding:16px}.box{background:#fff;border-radius:12px;padding:32px;max-width:420px;text-align:center;box-shadow:0 8px 24px rgba(0,0,0,.08)}h1{margin:0 0 8px;font-size:20px}p{color:#64748b;margin:0 0 16px}a{color:#4f46e5;text-decoration:none;font-weight:600}</style>
</head><body><div class='box'><div style='font-size:48px;margin-bottom:8px'>\u{274C}</div><h1>{$t}</h1><p>{$m}</p><a href='https://glulando.de'>\u{2190} Zur Startseite</a></div></body></html>";
    }
}
