<?php
/**
 * Leadtabo — Passwort ändern
 * Path: public/leadtabo/password.php
 *
 * Geschützt (Auth::requireLogin).
 * GET  → Formular
 * POST → aktuelles Passwort prüfen → neues setzen (min. 8 Zeichen)
 *
 * Version: 1.0
 */

require_once __DIR__ . '/lib/config.php';
require_once __DIR__ . '/lib/db.php';
require_once __DIR__ . '/lib/auth.php';

use Leadtabo\Auth;
use Leadtabo\Db;

$tenant = Auth::requireLogin();

$error = '';
$success = false;

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $current = (string)($_POST['current'] ?? '');
    $new1    = (string)($_POST['new1'] ?? '');
    $new2    = (string)($_POST['new2'] ?? '');

    // Aktuellen Hash frisch laden (Session-Tenant hat keinen Hash)
    $row = Db::queryOne(
        'SELECT owner_password_hash FROM leadtabo_tenants WHERE id = ? LIMIT 1',
        [(int)$tenant->id]
    );

    if (!$row || empty($row->owner_password_hash) || !password_verify($current, $row->owner_password_hash)) {
        $error = 'Dein aktuelles Passwort ist nicht korrekt.';
        Db::audit('auth.pw_change_failed', [], (int)$tenant->id, null, 'warn');
    } elseif (mb_strlen($new1) < 8) {
        $error = 'Das neue Passwort muss mindestens 8 Zeichen lang sein.';
    } elseif ($new1 !== $new2) {
        $error = 'Die beiden neuen Passwörter stimmen nicht überein.';
    } elseif (password_verify($new1, $row->owner_password_hash)) {
        $error = 'Bitte wähle ein anderes als dein aktuelles Passwort.';
    } else {
        try {
            $hash = password_hash($new1, PASSWORD_DEFAULT);
            Db::execute(
                'UPDATE leadtabo_tenants SET owner_password_hash = ? WHERE id = ?',
                [$hash, (int)$tenant->id]
            );
            $success = true;
            Db::audit('auth.pw_changed', [], (int)$tenant->id);
        } catch (\Throwable $e) {
            error_log('[Leadtabo password] ' . $e->getMessage());
            $error = 'Ein technischer Fehler ist aufgetreten. Bitte versuche es erneut.';
        }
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
<title>Passwort ändern — Leadtabo</title>
<style>
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Arial,sans-serif;
     background:#0a0a0f;color:#f4f4f8;line-height:1.6;display:flex;
     min-height:100vh;align-items:center;justify-content:center;padding:24px}
.card{max-width:440px;width:100%;background:linear-gradient(180deg,#1a1a24 0%,#15151e 100%);
      border:1px solid rgba(255,255,255,.08);border-radius:20px;padding:36px 32px;
      box-shadow:0 20px 60px rgba(0,0,0,.4)}
.logo{font-weight:700;font-size:22px;letter-spacing:-.5px;text-align:center;margin-bottom:4px}
.logo span{color:#00d4a8}
.sub{text-align:center;color:rgba(255,255,255,.5);font-size:13px;margin-bottom:26px}
.field{margin-bottom:16px}
.field label{display:block;font-size:13px;font-weight:600;color:rgba(255,255,255,.7);margin-bottom:8px}
.field input{width:100%;padding:14px 16px;background:#0a0a0f;border:1px solid rgba(255,255,255,.12);
             border-radius:10px;color:#fff;font-size:15px;font-family:inherit}
.field input:focus{outline:none;border-color:#00d4a8;background:#12121a}
.hint{font-size:12px;color:rgba(255,255,255,.45);margin-top:6px}
.msg{padding:12px 16px;border-radius:10px;font-size:14px;margin-bottom:20px;text-align:center}
.msg.err{background:rgba(255,107,107,.08);border:1px solid rgba(255,107,107,.3);color:#ff8a8a}
.msg.ok{background:rgba(0,212,168,.1);border:1px solid rgba(0,212,168,.3);color:#00d4a8}
.btn{width:100%;padding:16px;background:linear-gradient(135deg,#00d4a8 0%,#00b894 100%);border:none;
     border-radius:10px;color:#0a0a0f;font-size:16px;font-weight:700;cursor:pointer;margin-top:6px}
.btn:hover{transform:translateY(-1px);box-shadow:0 8px 24px rgba(0,212,168,.35)}
.foot{margin-top:22px;font-size:13px;color:rgba(255,255,255,.4);text-align:center}
.foot a{color:rgba(255,255,255,.6);text-decoration:none}
</style>
</head>
<body>
<div class="card">
    <div class="logo">Lead<span>tabo</span></div>
    <div class="sub">Passwort ändern</div>

    <?php if ($success): ?>
    <div class="msg ok">✅ Dein Passwort wurde geändert.</div>
    <div class="foot"><a href="/leadtabo/app.php">← Zurück zum Dashboard</a></div>
    <?php else: ?>

        <?php if ($error !== ''): ?>
        <div class="msg err"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <form method="POST" action="/leadtabo/password.php">
            <div class="field">
                <label for="current">Aktuelles Passwort</label>
                <input type="password" id="current" name="current" required autocomplete="current-password">
            </div>
            <div class="field">
                <label for="new1">Neues Passwort</label>
                <input type="password" id="new1" name="new1" required autocomplete="new-password">
                <div class="hint">Mindestens 8 Zeichen.</div>
            </div>
            <div class="field">
                <label for="new2">Neues Passwort wiederholen</label>
                <input type="password" id="new2" name="new2" required autocomplete="new-password">
            </div>
            <button type="submit" class="btn">Passwort speichern</button>
        </form>
        <div class="foot"><a href="/leadtabo/app.php">← Zurück zum Dashboard</a></div>

    <?php endif; ?>
</div>
</body>
</html>
