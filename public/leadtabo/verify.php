<?php
/**
 * Leadtabo — Double-Opt-In Bestätigung
 * Path: public/leadtabo/verify.php
 *
 * Ziel des DOI-Links aus register.php. Wird vom Webserver DIREKT
 * ausgeliefert (.htaccess umgeht index.php), daher lädt lib/db.php
 * fallback-weise Autoload + .env selbst.
 *
 * Flow:
 *   1) Token aus ?t= lesen + Format prüfen (64 Hex)
 *   2) Lead per verify_token finden
 *   3) TTL prüfen (created_at + 48h) — abgelaufen → Hinweis
 *   4) Bereits verifiziert → freundlicher Hinweis (idempotent)
 *   5) Sonst: verified_at + status='verified' setzen, Token entwerten
 *   6) Tenant + Sandbox anlegen, Zugangs-Mail senden
 *   7) HTML-Seite rendern (mobile-first)
 *   8) Hintergrund-Crawl der Kundenwebsite (nach Output)
 *
 * Version: 1.2
 */

require_once __DIR__ . '/lib/config.php';
require_once __DIR__ . '/lib/db.php';
require_once __DIR__ . '/lib/tenant.php';
require_once __DIR__ . '/lib/crawler.php';

use Leadtabo\Config;
use Leadtabo\Db;
use Leadtabo\TenantService;
use Leadtabo\Crawler;

/**
 * Sendet die Sandbox-Zugangsdaten per Mail (best effort, wirft nie).
 * Nutzt Glulando MailService::sendRaw mit eigenem Leadtabo-Text.
 */
function lt_send_access_mail(string $email, string $company, string $slug, string $password): void
{
    try {
        $mail = new \Glulando\Services\MailService();
        if (!$mail->isConfigured()) {
            error_log('[Leadtabo verify] Mailjet nicht konfiguriert — Zugangs-Mail übersprungen');
            return;
        }
        $loginUrl = Config::APP_URL . '/login.php';
        $safeName = htmlspecialchars($company ?: 'dein Unternehmen');
        $body = "<p>Hallo {$safeName},</p>"
              . "<p>deine Leadtabo-Sandbox ist fertig! Du kannst dich ab sofort einloggen "
              . "und dein KI-Vertriebssystem testen.</p>"
              . "<table style='background:#f1f5f9;border-radius:8px;padding:14px 18px;margin:16px 0;'>"
              . "<tr><td style='font-size:14px;color:#475569;'>"
              . "<strong>Zugang:</strong> <a href='{$loginUrl}'>{$loginUrl}</a><br>"
              . "<strong>E-Mail:</strong> " . htmlspecialchars($email) . "<br>"
              . "<strong>Passwort:</strong> <code>" . htmlspecialchars($password) . "</code>"
              . "</td></tr></table>"
              . "<p style='color:#64748b;font-size:13px;'>Bitte ändere dein Passwort nach dem "
              . "ersten Login. Deine Sandbox-Adresse: <strong>{$slug}</strong>.</p>";
        $html = "<!DOCTYPE html><html><head><meta charset='utf-8'></head><body style='font-family:sans-serif;'>"
              . "<h2 style='color:#0f0f0f;'>Deine Sandbox ist bereit \u{1F389}</h2>{$body}"
              . "<p style='font-size:12px;color:#94a3b8;margin-top:24px;'>"
              . "<a href='https://glulando.de/leadtabo/legal.php?p=impressum'>Impressum</a> &middot; "
              . "<a href='https://glulando.de/leadtabo/legal.php?p=datenschutz'>Datenschutz</a><br>"
              . "Leadtabo \u{2014} ein Produkt von Glulando</p></body></html>";
        $mail->sendRaw($email, $company, 'Deine Leadtabo-Sandbox ist bereit', $html);
    } catch (\Throwable $e) {
        error_log('[Leadtabo verify] access mail: ' . $e->getMessage());
    }
}

// ── State-Maschine: ein Status, eine Anzeige ────────────────────────
// 'ok' | 'already' | 'expired' | 'invalid' | 'error'
$state = 'invalid';
$company = '';

$token = (string)($_GET['t'] ?? '');

// ── 1) Token-Format ─────────────────────────────────────────────────
if (preg_match('/^[a-f0-9]{64}$/i', $token)) {
    try {
        if (!Db::isInstalled()) {
            $state = 'error';
        } else {
            // ── 2) Lead finden ──────────────────────────────────────
            // TTL als Integer-Literal (Konstante, kein User-Input) —
            // INTERVAL akzeptiert keinen zuverlässigen Bind-Parameter.
            $ttl = (int) Config::DOI_TOKEN_TTL_HOURS;
            $lead = Db::queryOne(
                "SELECT id, email, company_name, niche, website_url, founder_slot,
                        status, verified_at, created_at,
                        (created_at < (NOW() - INTERVAL {$ttl} HOUR)) AS expired
                 FROM leadtabo_leads WHERE verify_token = ? LIMIT 1",
                [$token]
            );

            if (!$lead) {
                $state = 'invalid';
            } else {
                $company = (string)($lead->company_name ?? '');

                // ── 4) Bereits verifiziert (idempotent) ─────────────
                if (!empty($lead->verified_at)) {
                    $state = 'already';
                }
                // ── 3) TTL abgelaufen ───────────────────────────────
                elseif (!empty($lead->expired)) {
                    $state = 'expired';
                    Db::audit('lead.verify_expired', [], null, (int)$lead->id, 'warn');
                }
                // ── 5) Verifizieren ─────────────────────────────────
                else {
                    Db::execute(
                        "UPDATE leadtabo_leads
                         SET verified_at = NOW(), status = 'verified', verify_token = NULL
                         WHERE id = ? AND verified_at IS NULL",
                        [(int)$lead->id]
                    );
                    $state = 'ok';
                    Db::audit('lead.verified', [], null, (int)$lead->id);

                    // ── 6) Tenant + Sandbox anlegen, Zugangs-Mail ───
                    $tenant = TenantService::createFromLead($lead);
                    if ($tenant && $tenant['created'] && !empty($tenant['plain_password'])) {
                        lt_send_access_mail(
                            (string)$lead->email,
                            (string)($lead->company_name ?? ''),
                            $tenant['slug'],
                            $tenant['plain_password']
                        );
                    }
                    // Crawl nach dem Seiten-Output ausführen (siehe Dateiende)
                    if ($tenant && !empty($tenant['tenant_id'])) {
                        $GLOBALS['lt_crawl'] = [
                            'tenant_id' => (int)$tenant['tenant_id'],
                            'url'       => (string)($lead->website_url ?? ''),
                        ];
                    }
                }
            }
        }
    } catch (\Throwable $e) {
        error_log('[Leadtabo verify] ' . $e->getMessage());
        $state = 'error';
    }
}

// ── Inhalte je State ────────────────────────────────────────────────
$titles = [
    'ok'      => 'E-Mail bestätigt ✓',
    'already' => 'Bereits bestätigt ✓',
    'expired' => 'Link abgelaufen',
    'invalid' => 'Link ungültig',
    'error'   => 'Etwas ist schiefgelaufen',
];
$messages = [
    'ok'      => 'Perfekt' . ($company !== '' ? ', ' . htmlspecialchars($company) : '') . '! Deine E-Mail ist bestätigt. Wir bauen dein System gerade auf — du bekommst gleich eine Mail mit deinem Sandbox-Zugang.',
    'already' => 'Deine E-Mail war bereits bestätigt. Falls du keine Zugangs-Mail erhalten hast, schau im Spam-Ordner oder melde dich kurz bei uns.',
    'expired' => 'Dein Bestätigungslink war nur 48 Stunden gültig. Trag dich einfach erneut ein — dann senden wir dir einen frischen Link.',
    'invalid' => 'Diesen Bestätigungslink kennen wir nicht. Vielleicht wurde er bereits verwendet oder ist unvollständig. Trag dich bei Bedarf erneut ein.',
    'error'   => 'Auf unserer Seite ist ein technischer Fehler aufgetreten. Bitte versuche es in ein paar Minuten erneut.',
];
$isSuccess = in_array($state, ['ok', 'already'], true);

$title = $titles[$state] ?? $titles['error'];
$msg   = $messages[$state] ?? $messages['error'];

http_response_code($state === 'error' ? 500 : 200);
header('Content-Type: text/html; charset=UTF-8');
header('X-Robots-Tag: noindex, nofollow');
?>
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="robots" content="noindex, nofollow">
<title><?= htmlspecialchars($title) ?> — Leadtabo</title>
<style>
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Arial,sans-serif;
     background:#0a0a0f;color:#f4f4f8;line-height:1.6;display:flex;
     min-height:100vh;align-items:center;justify-content:center;padding:24px}
.card{max-width:480px;width:100%;background:linear-gradient(180deg,#1a1a24 0%,#15151e 100%);
      border:1px solid rgba(255,255,255,.08);border-radius:20px;padding:40px 32px;text-align:center;
      box-shadow:0 20px 60px rgba(0,0,0,.4)}
.logo{font-weight:700;font-size:24px;letter-spacing:-.5px;margin-bottom:24px}
.logo span{color:#00d4a8}
.icon{width:64px;height:64px;border-radius:50%;margin:0 auto 20px;display:flex;
      align-items:center;justify-content:center;font-size:32px}
.icon.ok{background:rgba(0,212,168,.15);color:#00d4a8}
.icon.warn{background:rgba(255,193,7,.12);color:#ffc107}
h1{font-size:24px;font-weight:800;letter-spacing:-.5px;margin-bottom:14px}
p{color:rgba(255,255,255,.72);font-size:16px;margin-bottom:28px}
.btn{display:inline-block;padding:15px 32px;border-radius:10px;font-weight:700;
     font-size:15px;text-decoration:none;transition:transform .1s,box-shadow .15s}
.btn-primary{background:linear-gradient(135deg,#00d4a8 0%,#00b894 100%);color:#0a0a0f}
.btn-primary:hover{transform:translateY(-1px);box-shadow:0 8px 24px rgba(0,212,168,.35)}
.btn-ghost{color:rgba(255,255,255,.6);border:1px solid rgba(255,255,255,.15)}
.btn-ghost:hover{color:#fff;border-color:rgba(255,255,255,.3)}
.foot{margin-top:24px;font-size:12px;color:rgba(255,255,255,.4)}
.foot a{color:rgba(255,255,255,.55);text-decoration:none}
</style>
</head>
<body>
<div class="card">
    <div class="logo">Lead<span>tabo</span></div>
    <div class="icon <?= $isSuccess ? 'ok' : 'warn' ?>"><?= $isSuccess ? '✓' : '!' ?></div>
    <h1><?= htmlspecialchars($title) ?></h1>
    <p><?= $msg ?></p>
    <?php if ($isSuccess): ?>
        <a href="/leadtabo/" class="btn btn-ghost">Zurück zur Startseite</a>
    <?php else: ?>
        <a href="/leadtabo/" class="btn btn-primary">Erneut eintragen</a>
    <?php endif; ?>
    <div class="foot">
        <a href="/leadtabo/legal.php?p=impressum">Impressum</a> · <a href="/leadtabo/legal.php?p=datenschutz">Datenschutz</a><br>
        Leadtabo — ein Produkt von Glulando
    </div>
</div>
</body>
</html>
<?php
// ── Hintergrund-Crawl: Response zuerst raus, dann Website analysieren ──
if (!empty($GLOBALS['lt_crawl']['tenant_id']) && !empty($GLOBALS['lt_crawl']['url'])) {
    if (function_exists('fastcgi_finish_request')) {
        fastcgi_finish_request(); // Browser bekommt die Seite sofort
    }
    @ignore_user_abort(true);
    @set_time_limit(60);
    try {
        Crawler::run($GLOBALS['lt_crawl']['tenant_id'], $GLOBALS['lt_crawl']['url']);
    } catch (\Throwable $e) {
        error_log('[Leadtabo verify] crawl: ' . $e->getMessage());
    }
}
