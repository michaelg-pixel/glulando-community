<?php
/**
 * Leadtabo — Öffentliches Qualifizierungs-Widget
 * Path: public/leadtabo/qualify.php
 *
 * GET  ?s={slug}        → Chat-UI (Endkunde des Kunden)
 * POST (JSON)           → { slug, session, message } → KI-Antwort als JSON
 *
 * Öffentlich (kein Login). Rate-Limit pro IP über Audit-Log.
 *
 * Version: 1.0
 */

require_once __DIR__ . '/lib/config.php';
require_once __DIR__ . '/lib/db.php';
require_once __DIR__ . '/lib/qualifier.php';

use Leadtabo\Db;
use Leadtabo\Qualifier;

// ── POST: JSON-API ──────────────────────────────────────────────────
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    header('Content-Type: application/json; charset=UTF-8');

    $in = json_decode(file_get_contents('php://input'), true);
    if (!is_array($in)) {
        $in = $_POST;
    }
    $slug    = (string)($in['slug'] ?? '');
    $session = (string)($in['session'] ?? '');
    $message = (string)($in['message'] ?? '');

    $tenant = Qualifier::tenantBySlug($slug);
    if (!$tenant) {
        echo json_encode(['error' => 'unknown']);
        exit;
    }

    // Rate-Limit: max 40 Nachrichten/IP/Stunde
    $ipHash = Db::ipHash();
    if ($ipHash) {
        try {
            $row = Db::queryOne(
                "SELECT COUNT(*) AS c FROM leadtabo_audit_log
                 WHERE event = 'qualify.msg' AND ip_hash = ?
                   AND created_at > (NOW() - INTERVAL 1 HOUR)",
                [$ipHash]
            );
            if ((int)($row->c ?? 0) >= 40) {
                echo json_encode(['reply' => 'Zu viele Nachrichten. Bitte versuch es später erneut.', 'done' => true]);
                exit;
            }
        } catch (\Throwable $e) {
            error_log('[Leadtabo qualify] ratelimit: ' . $e->getMessage());
        }
    }
    Db::audit('qualify.msg', [], (int)$tenant->id);

    $res = Qualifier::handle($tenant, $session, $message);
    echo json_encode([
        'reply' => $res['reply'],
        'done'  => (bool)$res['done'],
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// ── GET: Chat-UI ────────────────────────────────────────────────────
$slug = (string)($_GET['s'] ?? '');
$tenant = Qualifier::tenantBySlug($slug);

if (!$tenant) {
    http_response_code(404);
    header('Content-Type: text/html; charset=UTF-8');
    echo '<!DOCTYPE html><meta charset="utf-8"><body style="font-family:sans-serif;padding:40px;text-align:center;color:#333">Dieses Assistenten-Widget wurde nicht gefunden.</body>';
    exit;
}

$company = htmlspecialchars($tenant->company_name ?: 'Assistent');
$primary = (!empty($tenant->brand_primary) && preg_match('/^#[0-9a-f]{6}$/i', $tenant->brand_primary))
    ? $tenant->brand_primary : '#00d4a8';
$slugSafe = htmlspecialchars($tenant->slug);

header('Content-Type: text/html; charset=UTF-8');
?>
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Assistent — <?= $company ?></title>
<style>
:root{--accent:<?= htmlspecialchars($primary) ?>}
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Arial,sans-serif;background:#f4f5f7;color:#1a1a1a;height:100vh;display:flex;flex-direction:column}
.head{background:var(--accent);color:#fff;padding:16px 20px;font-weight:700;font-size:16px;display:flex;align-items:center;gap:8px}
.head .dot{width:9px;height:9px;border-radius:50%;background:#fff;opacity:.9}
.chat{flex:1;overflow-y:auto;padding:18px 16px;display:flex;flex-direction:column;gap:12px}
.msg{max-width:80%;padding:11px 15px;border-radius:16px;font-size:15px;line-height:1.45;white-space:pre-wrap;word-wrap:break-word}
.msg.bot{background:#fff;border:1px solid #e3e5e9;align-self:flex-start;border-bottom-left-radius:4px}
.msg.user{background:var(--accent);color:#fff;align-self:flex-end;border-bottom-right-radius:4px}
.typing{align-self:flex-start;color:#888;font-size:14px;padding:4px 8px}
.bar{display:flex;gap:8px;padding:12px;background:#fff;border-top:1px solid #e3e5e9}
.bar input{flex:1;padding:13px 15px;border:1px solid #d5d8dd;border-radius:24px;font-size:15px;font-family:inherit;outline:none}
.bar input:focus{border-color:var(--accent)}
.bar button{padding:0 20px;background:var(--accent);color:#fff;border:none;border-radius:24px;font-weight:700;font-size:15px;cursor:pointer}
.bar button:disabled{opacity:.5}
.foot{text-align:center;font-size:11px;color:#aab;padding:6px}
.foot a{color:#99a;text-decoration:none}
</style>
</head>
<body>
<div class="head"><span class="dot"></span> <?= $company ?></div>
<div class="chat" id="chat"></div>
<div class="bar">
    <input type="text" id="inp" placeholder="Schreib deine Nachricht…" autocomplete="off" maxlength="1500">
    <button id="snd" onclick="send()">Senden</button>
</div>
<div class="foot">KI-Assistent · powered by <a href="https://glulando.de/leadtabo" target="_blank" rel="noopener">Leadtabo</a></div>

<script>
var SLUG = "<?= $slugSafe ?>";
var SESSION = (function(){
  try { var s = sessionStorage.getItem('lt_qs'); if(s) return s; } catch(e){}
  var s = 's' + Date.now() + Math.random().toString(36).slice(2,10);
  try { sessionStorage.setItem('lt_qs', s); } catch(e){}
  return s;
})();
var chat = document.getElementById('chat'), inp = document.getElementById('inp'), snd = document.getElementById('snd');
var busy = false;

function add(role, text){
  var d = document.createElement('div');
  d.className = 'msg ' + role;
  d.textContent = text;
  chat.appendChild(d);
  chat.scrollTop = chat.scrollHeight;
}
function typing(on){
  var t = document.getElementById('tp');
  if(on && !t){ t=document.createElement('div'); t.id='tp'; t.className='typing'; t.textContent='schreibt…'; chat.appendChild(t); chat.scrollTop=chat.scrollHeight; }
  if(!on && t){ t.remove(); }
}
function send(){
  if(busy) return;
  var msg = inp.value.trim();
  if(!msg) return;
  add('user', msg);
  inp.value = '';
  busy = true; snd.disabled = true; typing(true);
  fetch('/leadtabo/qualify.php', {
    method:'POST', headers:{'Content-Type':'application/json'},
    body: JSON.stringify({slug:SLUG, session:SESSION, message:msg})
  }).then(function(r){return r.json()}).then(function(d){
    typing(false);
    add('bot', d.reply || 'Entschuldige, da ging etwas schief.');
    busy=false; snd.disabled=false;
    if(d.done){ inp.disabled=true; snd.disabled=true; inp.placeholder='Gespräch beendet — danke!'; }
    else { inp.focus(); }
  }).catch(function(){
    typing(false); add('bot','Verbindungsfehler. Bitte versuch es nochmal.');
    busy=false; snd.disabled=false;
  });
}
inp.addEventListener('keydown', function(e){ if(e.key==='Enter'){ e.preventDefault(); send(); }});
// Begrüßung
add('bot', 'Hi! Ich bin der KI-Assistent von ' + <?= json_encode($tenant->company_name ?: 'uns', JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT) ?> + '. Wie kann ich dir helfen?');
inp.focus();
</script>
</body>
</html>
