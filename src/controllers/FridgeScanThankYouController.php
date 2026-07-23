<?php
/**
 * glulando.de — FridgeScanThankYouController v1.0 (23.07.2026)
 *
 * Oeffentliche DS24-Dankesseite nach Kauf des Kuehlschrank-Checks.
 * URL: https://glulando.de/danke/kuehlschrank-check
 *
 * Der Kaeufer ist bereits Community-Mitglied — daher kein Setup, kein
 * Formular: nur Bestaetigung + Button zurueck in den Space. Zusaetzlich
 * Auto-Redirect nach 6 Sekunden.
 *
 * Ziel-URL: community.glulando.de/dashboard?space=kuehlschrank-check
 * (ueberschreibbar via platform_settings.fridge_scan_return_url)
 */
namespace Glulando\Controllers;

use Glulando\Core\Database;

class FridgeScanThankYouController
{
    private const DEFAULT_RETURN = 'https://community.glulando.de/dashboard';

    public function show(array $params = []): void
    {
        $target = self::DEFAULT_RETURN;
        try {
            $row = Database::getInstance()->queryOne(
                "SELECT `value` FROM platform_settings WHERE `key` = 'fridge_scan_return_url' LIMIT 1"
            );
            if ($row && trim((string)$row->value) !== '') {
                $target = trim((string)$row->value);
            }
        } catch (\Throwable $e) {
            error_log('[FridgeThanks] ' . $e->getMessage());
        }

        $url = htmlspecialchars($target, ENT_QUOTES, 'UTF-8');

        http_response_code(200);
        header('Content-Type: text/html; charset=utf-8');

        echo <<<HTML
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title>Kauf erfolgreich — Kühlschrank-Check</title>
<style>
*{box-sizing:border-box}
body{margin:0;background:#f4f4f5;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif;color:#1e293b;-webkit-font-smoothing:antialiased;line-height:1.5}
.wrap{min-height:100vh;display:flex;flex-direction:column;align-items:center;padding:20px 16px}
.card{background:#fff;border-radius:16px;max-width:520px;width:100%;padding:32px 24px;box-shadow:0 10px 40px rgba(0,0,0,.08);text-align:center;margin-top:auto}
.icon{font-size:56px;line-height:1;margin-bottom:6px}
h1{margin:0 0 6px;font-size:22px;color:#0f172a}
.sub{margin:0 0 22px;font-size:15px;color:#475569}
.box{background:#ecfdf5;border:1px solid #a7f3d0;border-radius:12px;padding:16px 18px;margin:0 0 20px;text-align:left}
.box .kicker{display:block;font-size:11px;color:#059669;font-weight:700;text-transform:uppercase;letter-spacing:.5px;margin-bottom:6px}
.box ul{list-style:none;padding:0;margin:0}
.box li{font-size:13.5px;color:#065f46;padding:3px 0;display:flex;gap:8px}
.ds24{background:#fef9ec;border:1px solid #fcd34d;border-radius:8px;padding:11px 14px;margin:0 0 20px;font-size:13px;color:#78350f}
.cta{display:block;background:#10B981;color:#fff;text-decoration:none;font-weight:700;font-size:16px;padding:15px 24px;border-radius:12px;min-height:48px}
.cta:hover{background:#059669}
.hint{margin-top:14px;font-size:12px;color:#94a3b8}
.support{margin-top:16px;font-size:12px;color:#94a3b8}
.support a{color:#64748b}
.footer{margin-top:auto;padding:24px 16px 12px;text-align:center;font-size:12px;color:#94a3b8}
.footer a{color:#64748b;text-decoration:none;margin:0 8px}
.footer .sep{color:#cbd5e1}
@media(max-width:480px){.card{padding:24px 18px}h1{font-size:20px}}
</style>
</head>
<body>
<div class="wrap">
  <div class="card">
    <div class="icon">🥗</div>
    <h1>Kauf erfolgreich!</h1>
    <p class="sub">Dein Kühlschrank-Check ist freigeschaltet.</p>

    <div class="box">
      <span class="kicker">Ab sofort für dich freigeschaltet</span>
      <ul>
        <li>✅ Täglich 1 Kühlschrank-Scan — dauerhaft</li>
        <li>✅ Ampel-Bewertung für jedes Lebensmittel</li>
        <li>✅ Gesunde Alternativen speziell ab 40</li>
      </ul>
    </div>

    <div class="ds24">💳 Die Abbuchung erfolgt durch <strong>Digistore24 GmbH</strong>. Deine Rechnung kommt per E-Mail.</div>

    <a class="cta" href="{$url}">Zurück zum Kühlschrank-Check →</a>
    <div class="hint">Du wirst in wenigen Sekunden automatisch weitergeleitet.</div>

    <div class="support">
      Fragen? <a href="mailto:support@glulando.de">support@glulando.de</a>
    </div>
  </div>

  <div class="footer">
    <a href="/legal/impressum">Impressum</a><span class="sep">·</span>
    <a href="/legal/datenschutz">Datenschutz</a><span class="sep">·</span>
    <a href="/legal/agb">AGB</a><span class="sep">·</span>
    <a href="/legal/widerrufsbelehrung">Widerruf</a>
    <div style="margin-top:8px">© glulando.de</div>
  </div>
</div>
<script>setTimeout(function(){location.href="{$url}";},6000);</script>
</body>
</html>
HTML;
    }
}
