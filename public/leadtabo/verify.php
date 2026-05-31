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
 *   6) HTML-Seite rendern (mobile-first, Leadtabo-Design)
 *
 * Version: 1.0
 */

require_once __DIR__ . '/lib/config.php';
require_once __DIR__ . '/lib/db.php';

use Leadtabo\Config;
use Leadtabo\Db;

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
                "SELECT id, company_name, status, verified_at, created_at,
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
        <a href="/legal/impressum">Impressum</a> · <a href="/legal/datenschutz">Datenschutz</a><br>
        Leadtabo — ein Produkt von Glulando
    </div>
</div>
</body>
</html>
