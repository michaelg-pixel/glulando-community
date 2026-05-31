<?php
/**
 * Leadtabo — Owner-Login
 * Path: public/leadtabo/login.php
 *
 * GET  → Login-Formular
 * POST → Credentials prüfen → Session → Redirect /leadtabo/app.php
 *
 * Version: 1.0
 */

require_once __DIR__ . '/lib/config.php';
require_once __DIR__ . '/lib/db.php';
require_once __DIR__ . '/lib/auth.php';

use Leadtabo\Auth;
use Leadtabo\Db;

Auth::start();

// Schon eingeloggt? → direkt ins Dashboard
if (Auth::tenantId()) {
    header('Location: /leadtabo/app.php', true, 302);
    exit;
}

$error = '';
$email = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $email = strtolower(trim((string)($_POST['email'] ?? '')));
    $password = (string)($_POST['password'] ?? '');

    // Rate-Limit pro IP (Login-Versuche/Stunde via Audit-Log)
    $ipHash = Db::ipHash();
    $blocked = false;
    if ($ipHash) {
        try {
            $row = Db::queryOne(
                "SELECT COUNT(*) AS c FROM leadtabo_audit_log
                 WHERE event = 'auth.login_failed' AND ip_hash = ?
                   AND created_at > (NOW() - INTERVAL 1 HOUR)",
                [$ipHash]
            );
            $blocked = ((int)($row->c ?? 0) >= 10);
        } catch (\Throwable $e) {
            error_log('[Leadtabo login] ratelimit: ' . $e->getMessage());
        }
    }

    if ($blocked) {
        $error = 'Zu viele Fehlversuche. Bitte warte eine Stunde.';
    } elseif ($email === '' || $password === '') {
        $error = 'Bitte E-Mail und Passwort eingeben.';
    } else {
        $tenant = Auth::attempt($email, $password);
        if ($tenant) {
            Auth::login((int)$tenant->id);
            header('Location: /leadtabo/app.php', true, 302);
            exit;
        }
        $error = 'E-Mail oder Passwort ist falsch.';
    }
}

header('Content-Type: text/html; charset=UTF-8');
header('X-Robots-Tag: noindex, nofollow');
?>
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="robots" content="noindex, nofollow">
<title>Login — Leadtabo</title>
<style>
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Arial,sans-serif;
     background:#0a0a0f;color:#f4f4f8;line-height:1.6;display:flex;
     min-height:100vh;align-items:center;justify-content:center;padding:24px}
.card{max-width:420px;width:100%;background:linear-gradient(180deg,#1a1a24 0%,#15151e 100%);
      border:1px solid rgba(255,255,255,.08);border-radius:20px;padding:40px 32px;
      box-shadow:0 20px 60px rgba(0,0,0,.4)}
.logo{font-weight:700;font-size:24px;letter-spacing:-.5px;text-align:center;margin-bottom:4px}
.logo span{color:#00d4a8}
.sub{text-align:center;color:rgba(255,255,255,.5);font-size:13px;margin-bottom:28px}
.field{margin-bottom:16px}
.field label{display:block;font-size:13px;font-weight:600;color:rgba(255,255,255,.7);margin-bottom:8px}
.field input{width:100%;padding:14px 16px;background:#0a0a0f;border:1px solid rgba(255,255,255,.12);
             border-radius:10px;color:#fff;font-size:15px;font-family:inherit}
.field input:focus{outline:none;border-color:#00d4a8;background:#12121a}
.field input::placeholder{color:rgba(255,255,255,.3)}
.error{background:rgba(255,107,107,.08);border:1px solid rgba(255,107,107,.3);color:#ff8a8a;
       padding:12px 16px;border-radius:10px;font-size:14px;margin-bottom:20px;text-align:center}
.btn{width:100%;padding:16px;background:linear-gradient(135deg,#00d4a8 0%,#00b894 100%);border:none;
     border-radius:10px;color:#0a0a0f;font-size:16px;font-weight:700;cursor:pointer;
     transition:transform .1s,box-shadow .15s;margin-top:6px}
.btn:hover{transform:translateY(-1px);box-shadow:0 8px 24px rgba(0,212,168,.35)}
.foot{margin-top:24px;font-size:12px;color:rgba(255,255,255,.4);text-align:center}
.foot a{color:rgba(255,255,255,.55);text-decoration:none}
</style>
</head>
<body>
<div class="card">
    <div class="logo">Lead<span>tabo</span></div>
    <div class="sub">Melde dich bei deiner Sandbox an</div>

    <?php if ($error !== ''): ?>
    <div class="error"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <form method="POST" action="/leadtabo/login.php">
        <div class="field">
            <label for="email">E-Mail</label>
            <input type="email" id="email" name="email" required autocomplete="email"
                   value="<?= htmlspecialchars($email) ?>" placeholder="du@firma.de">
        </div>
        <div class="field">
            <label for="password">Passwort</label>
            <input type="password" id="password" name="password" required
                   autocomplete="current-password" placeholder="••••••••">
        </div>
        <button type="submit" class="btn">Anmelden</button>
    </form>

    <div class="foot">
        Noch kein Zugang? <a href="/leadtabo/">Jetzt Sandbox starten</a><br><br>
        <a href="/legal/impressum">Impressum</a> · <a href="/legal/datenschutz">Datenschutz</a>
    </div>
</div>
</body>
</html>
