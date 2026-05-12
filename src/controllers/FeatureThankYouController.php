<?php
/**
 * glulando.de — Feature Thank You Controller v1.1
 *
 * v1.1 12.05.2026: FIX Footer-Links — vorher /impressum, /datenschutz, /agb,
 *                  /widerrufsbelehrung -> fiel in SPA-Fallback (app.php).
 *                  Jetzt: /legal/impressum, /legal/datenschutz, /legal/agb,
 *                  /legal/widerrufsbelehrung (statische Plattform-Views).
 *
 * Oeffentliche DS24-Dankesseite nach Feature-Kauf.
 * URL: https://glulando.de/danke/feature/{feature_key}
 *
 * Pro Feature individualisierte Seite (Label, Icon, Beschreibung aus platform_features).
 * Pflicht-Hinweis: "Abbuchung durch Digistore24 GmbH".
 * Steps: Bestaetigungsmail -> Login -> Funktion freigeschaltet.
 * Footer-Links: Impressum, Datenschutz, AGB, Widerruf.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;

class FeatureThankYouController
{
    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    public function show(array $params): void
    {
        $key = (string)($params['feature_key'] ?? '');
        $feature = $key !== '' ? $this->db->queryOne(
            "SELECT feature_key, label, icon, description, price_eur
             FROM platform_features WHERE feature_key = ? LIMIT 1",
            [$key]
        ) : null;

        if (!$feature) {
            $this->renderError('Funktion nicht gefunden', 'Diese Funktion existiert nicht oder wurde umbenannt.');
            return;
        }

        $this->renderPage($feature);
    }

    private function renderPage(object $f): void
    {
        $label = htmlspecialchars((string)$f->label);
        $icon  = (string)($f->icon ?? '🎉');
        $desc  = htmlspecialchars((string)($f->description ?? ''));

        http_response_code(200);
        header('Content-Type: text/html; charset=utf-8');

        echo <<<HTML
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title>Kauf erfolgreich — {$label}</title>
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
    <div class="icon">✅</div>
    <h1>Kauf erfolgreich!</h1>
    <p class="subtitle">Deine neue Funktion ist bereit.</p>

    <div class="feature-box">
      <span class="small">Deine Freischaltung</span>
      <span class="name">{$icon} {$label}</span>
HTML;

        if ($desc !== '') {
            echo "<span class=\"desc\">{$desc}</span>";
        }

        echo <<<HTML
    </div>

    <ol class="steps">
      <li>
        <strong>📧 Bestätigungsmail prüfen</strong>
        <small>Du erhältst in den nächsten Minuten eine Email von Digistore24 mit der Kaufbestätigung.</small>
      </li>
      <li>
        <strong>🔑 In dein Admin-Dashboard einloggen</strong>
        <small>Mit deinen bekannten Zugangsdaten unter app.glulando.de/login.</small>
      </li>
      <li>
        <strong>🎉 Funktion ist freigeschaltet</strong>
        <small>Die neue Funktion erscheint automatisch in deinem Dashboard. Kein zusätzlicher Klick nötig.</small>
      </li>
    </ol>

    <div class="ds24-hint">
      💳 Abbuchung erfolgt durch <strong>Digistore24 GmbH</strong>
    </div>

    <a class="cta" href="https://app.glulando.de/login">Jetzt einloggen →</a>

    <div class="support">
      Probleme? Schreibe an <a href="mailto:support@glulando.de">support@glulando.de</a>
    </div>
  </div>

  <div class="footer">
    <a href="/legal/impressum">Impressum</a>
    <span class="sep">·</span>
    <a href="/legal/datenschutz">Datenschutz</a>
    <span class="sep">·</span>
    <a href="/legal/agb">AGB</a>
    <span class="sep">·</span>
    <a href="/legal/widerrufsbelehrung">Widerruf</a>
    <div style="margin-top:8px">© glulando.de</div>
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
</head><body><div class='box'><div style='font-size:48px;margin-bottom:8px'>❌</div><h1>{$t}</h1><p>{$m}</p><a href='https://glulando.de'>← Zur Startseite</a></div></body></html>";
    }
}
