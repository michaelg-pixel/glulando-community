<?php
/**
 * glulando.de — Community Slots Thank You Controller v1.1
 *
 * v1.1 18.05.2026: FIX Unicode-Escapes — PHP Heredoc interpretiert nur
 *      \u{XXXX} mit geschweiften Klammern (PHP 7+). \uXXXX ohne
 *      Klammern + UTF-16 Surrogate Pairs (\uD83C\uDFE2) wurden literal
 *      ausgegeben. Jetzt alle Unicode-Punkte korrekt als \u{XXXX} oder
 *      HTML-Entities.
 *
 * Oeffentliche DS24-Dankesseite nach Kauf eines Community-Slot-Pakets.
 * URL: https://glulando.de/danke/slots/{pack}
 *
 * Pack-IDs (aus admin-home-coms-plus-btn.js):
 *   3   -> DS24-Produkt 690165 (+3 Communities)
 *   5   -> DS24-Produkt 690166 (+5 Communities)
 *   10  -> DS24-Produkt 690168 (+10 Communities)
 */

namespace Glulando\Controllers;

class CommunitySlotsThankYouController
{
    private const PACKS = [
        '3'  => ['slots' => 3,  'label' => 'Starter-Paket',   'productId' => '690165'],
        '5'  => ['slots' => 5,  'label' => 'Wachstums-Paket', 'productId' => '690166'],
        '10' => ['slots' => 10, 'label' => 'Profi-Paket',     'productId' => '690168'],
    ];

    public function show(array $params): void
    {
        $key = (string)($params['pack'] ?? '');
        $pack = self::PACKS[$key] ?? null;

        if (!$pack) {
            $this->renderError('Paket nicht gefunden', 'Dieses Slot-Paket existiert nicht. Wenn du gerade gekauft hast, schreibe an support@glulando.de.');
            return;
        }

        $this->renderPage($pack);
    }

    private function renderPage(array $pack): void
    {
        $slots = (int)$pack['slots'];
        $label = htmlspecialchars($pack['label']);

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
        <strong>\u{1F511} Ins Admin-Dashboard einloggen</strong>
        <small>Mit deinen bekannten Zugangsdaten unter app.glulando.de/login.</small>
      </li>
      <li>
        <strong>\u{2795} Neue Community anlegen</strong>
        <small>Klicke auf das + neben deinen Communities. Name, Nische, Subdomain und Sichtbarkeit (kostenlos / kostenpflichtig / geheim) w\u{00e4}hlen \u{2014} fertig.</small>
      </li>
    </ol>

    <div class="ds24-hint">
      \u{1F4B3} Abbuchung erfolgt durch <strong>Digistore24 GmbH</strong>
    </div>

    <a class="cta" href="https://app.glulando.de/admin/home">Jetzt Community anlegen \u{2192}</a>

    <div class="support">
      Slots noch nicht sichtbar? Bitte 1\u{2013}2 Minuten warten und Seite neu laden. Bei Problemen: <a href="mailto:support@glulando.de">support@glulando.de</a>
    </div>
  </div>

  <div class="footer">
    <a href="/legal/impressum">Impressum</a>
    <span class="sep">\u{00b7}</span>
    <a href="/legal/datenschutz">Datenschutz</a>
    <span class="sep">\u{00b7}</span>
    <a href="/legal/agb">AGB</a>
    <span class="sep">\u{00b7}</span>
    <a href="/legal/widerrufsbelehrung">Widerruf</a>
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
