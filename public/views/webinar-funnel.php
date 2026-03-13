<?php
/**
 * webinar-funnel.php — Immersive Webinar Funnel View v1.0
 * Seiten: live, replay, danke
 * Variablen: $webinar, $cfg, $page, $fakeChats (live), $tyConfig (danke)
 */
$w = $webinar;
$accent = $cfg['accent_color'] ?? '#6366f1';
$title = htmlspecialchars($w->title ?? 'Webinar');
$slug = htmlspecialchars($w->slug ?? '');
$videoUrl = $w->video_url ?? '';
$isReplay = ($page === 'replay');
$isDanke = ($page === 'danke');
$chatsJson = json_encode($fakeChats ?? []);
$viewerBase = (int)($w->fake_viewer_count ?? 47);
$viewerGrowth = (float)($w->fake_viewer_growth ?? 0.1);
$ctaTimestamp = (int)($w->cta_timestamp ?? 0);
$ctaText = htmlspecialchars($w->cta_text ?? '');
$ctaBtnText = htmlspecialchars($w->cta_button_text ?? 'Jetzt sichern');
$ctaUrl = htmlspecialchars($w->cta_url ?? '');
$scarcityText = htmlspecialchars($w->scarcity_text ?? '');
$scarcityAt = (int)($w->scarcity_at_second ?? 0);
// YouTube ID
$ytId = '';
if (preg_match('/(?:v=|\/)([\w-]{11})/', $videoUrl, $m)) $ytId = $m[1];
?><!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?=$title?></title>
<style>
*{margin:0;padding:0;box-sizing:border-box}
:root{--accent:<?=$accent?>;--bg:#0b0f1a;--surface:#141929;--surface2:#1c2238;--text:#e2e8f0;--muted:#64748b;--radius:10px}
body{font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',sans-serif;background:var(--bg);color:var(--text);min-height:100vh;overflow-x:hidden}
/* TOP BAR */
.top-bar{display:flex;align-items:center;justify-content:space-between;padding:10px 20px;background:var(--surface);border-bottom:1px solid rgba(255,255,255,.06)}
.live-badge{display:inline-flex;align-items:center;gap:6px;background:#ef4444;color:#fff;font-size:12px;font-weight:700;padding:4px 10px;border-radius:20px;text-transform:uppercase;letter-spacing:.5px}
.live-badge .dot{width:8px;height:8px;background:#fff;border-radius:50%;animation:pulse 1.5s infinite}
@keyframes pulse{0%,100%{opacity:1}50%{opacity:.4}}
.viewer-count{font-size:13px;color:var(--muted);display:flex;align-items:center;gap:6px}
.viewer-count span{color:var(--text);font-weight:600}
.elapsed{font-size:13px;color:var(--muted);font-variant-numeric:tabular-nums}
/* MAIN LAYOUT */
.room{display:flex;height:calc(100vh - 45px);overflow:hidden}
.video-area{flex:1;display:flex;flex-direction:column;min-width:0}
.video-wrap{position:relative;width:100%;flex:1;background:#000;display:flex;align-items:center;justify-content:center}
.video-wrap iframe,.video-wrap video{width:100%;height:100%;border:0}
.video-placeholder{text-align:center;color:var(--muted)}
.video-placeholder .icon{font-size:48px;margin-bottom:12px}
/* CHAT SIDEBAR */
.chat-side{width:340px;display:flex;flex-direction:column;background:var(--surface);border-left:1px solid rgba(255,255,255,.06)}
.chat-header{padding:14px 16px;border-bottom:1px solid rgba(255,255,255,.06);font-weight:600;font-size:14px;display:flex;align-items:center;gap:8px}
.chat-messages{flex:1;overflow-y:auto;padding:12px 16px;display:flex;flex-direction:column;gap:8px;scroll-behavior:smooth}
.chat-msg{padding:8px 12px;background:var(--surface2);border-radius:var(--radius);animation:fadeInUp .3s ease}
@keyframes fadeInUp{from{opacity:0;transform:translateY(8px)}to{opacity:1;transform:translateY(0)}}
.chat-msg .name{font-size:12px;font-weight:600;color:var(--accent);margin-bottom:2px}
.chat-msg .text{font-size:13px;line-height:1.5;color:var(--text)}
.chat-msg .time{font-size:11px;color:var(--muted);margin-top:2px}
.chat-input-wrap{padding:12px;border-top:1px solid rgba(255,255,255,.06);display:flex;gap:8px}
.chat-input{flex:1;background:var(--surface2);border:1px solid rgba(255,255,255,.08);border-radius:8px;padding:10px 14px;color:var(--text);font-size:13px;outline:none}
.chat-input:focus{border-color:var(--accent)}
.chat-send{background:var(--accent);border:0;color:#fff;padding:10px 16px;border-radius:8px;cursor:pointer;font-weight:600;font-size:13px;white-space:nowrap}
/* CTA OVERLAY */
.cta-bar{position:fixed;bottom:0;left:0;right:0;background:linear-gradient(135deg,var(--accent),#7c3aed);padding:16px 24px;display:flex;align-items:center;justify-content:center;gap:16px;transform:translateY(100%);transition:transform .5s cubic-bezier(.22,1,.36,1);z-index:50;box-shadow:0 -4px 24px rgba(0,0,0,.4)}
.cta-bar.visible{transform:translateY(0)}
.cta-bar .label{font-size:15px;font-weight:500;color:rgba(255,255,255,.9)}
.cta-btn{display:inline-block;background:#fff;color:#1e293b;padding:12px 28px;border-radius:8px;font-weight:700;text-decoration:none;font-size:15px;transition:transform .15s}
.cta-btn:hover{transform:scale(1.03)}
/* SCARCITY */
.scarcity-strip{background:#dc2626;color:#fff;text-align:center;padding:8px;font-size:13px;font-weight:600;display:none}
.scarcity-strip.visible{display:block}
/* DANKE PAGE */
.danke-wrap{display:flex;align-items:center;justify-content:center;min-height:calc(100vh - 45px);padding:40px 20px;text-align:center}
.danke-card{max-width:520px}
.danke-card .emoji{font-size:56px;margin-bottom:16px}
.danke-card h2{font-size:28px;margin-bottom:8px}
.danke-card p{color:var(--muted);font-size:16px;line-height:1.6;margin-bottom:24px}
/* REPLAY BADGE */
.replay-badge{background:#f59e0b;color:#1e293b;font-size:12px;font-weight:700;padding:4px 10px;border-radius:20px}
/* MOBILE */
@media(max-width:768px){
  .room{flex-direction:column;height:auto;min-height:calc(100vh - 45px)}
  .video-wrap{aspect-ratio:16/9;flex:none}
  .chat-side{width:100%;max-height:50vh;border-left:0;border-top:1px solid rgba(255,255,255,.06)}
  .cta-bar{padding:12px 16px;flex-direction:column;gap:8px}
  .cta-bar .label{font-size:13px}
  .cta-btn{width:100%;text-align:center;padding:14px}
  .top-bar{padding:8px 12px;flex-wrap:wrap;gap:8px}
}
/* Scrollbar */
.chat-messages::-webkit-scrollbar{width:4px}
.chat-messages::-webkit-scrollbar-track{background:transparent}
.chat-messages::-webkit-scrollbar-thumb{background:rgba(255,255,255,.1);border-radius:4px}
</style>
</head>
<body>

<?php if($isDanke): ?>
<!-- ═══ DANKE-SEITE ═══ -->
<div class="top-bar">
  <span style="font-weight:600;font-size:14px;"><?=$title?></span>
</div>
<div class="danke-wrap">
  <div class="danke-card">
    <div class="emoji">✅</div>
    <h2><?=htmlspecialchars($tyConfig['headline'] ?? 'Vielen Dank!')?></h2>
    <p><?=htmlspecialchars($tyConfig['text'] ?? 'Du hast den richtigen Schritt gemacht. Wir sehen uns auf der anderen Seite!')?></p>
    <?php if(!empty($tyConfig['cta_url'])): ?>
      <a href="<?=htmlspecialchars($tyConfig['cta_url'])?>" class="cta-btn"><?=htmlspecialchars($tyConfig['cta_text'] ?? 'Weiter')?></a>
    <?php endif; ?>
  </div>
</div>

<?php else: ?>
<!-- ═══ LIVE / REPLAY ═══ -->
<div class="top-bar">
  <?php if($isReplay): ?>
    <span class="replay-badge">📼 AUFZEICHNUNG</span>
  <?php else: ?>
    <span class="live-badge"><span class="dot"></span>LIVE</span>
  <?php endif; ?>
  <span class="viewer-count">👥 <span id="vc"><?=$viewerBase + rand(3,15)?></span> Zuschauer</span>
  <span class="elapsed" id="timer">00:00</span>
</div>

<div id="scarcity" class="scarcity-strip"><?=$scarcityText?></div>

<div class="room">
  <div class="video-area">
    <div class="video-wrap">
      <?php if($ytId): ?>
        <iframe id="ytPlayer" src="https://www.youtube.com/embed/<?=$ytId?>?autoplay=1&rel=0&modestbranding=1&enablejsapi=1" allow="autoplay;fullscreen;encrypted-media" allowfullscreen></iframe>
      <?php elseif(!empty($videoUrl)): ?>
        <video id="videoEl" src="<?=htmlspecialchars($videoUrl)?>" controls autoplay playsinline></video>
      <?php else: ?>
        <div class="video-placeholder"><div class="icon">🎬</div><p>Das Webinar wird gleich gestartet...</p></div>
      <?php endif; ?>
    </div>
  </div>

  <div class="chat-side">
    <div class="chat-header">💬 Live-Chat</div>
    <div class="chat-messages" id="chatBox"></div>
    <div class="chat-input-wrap">
      <input class="chat-input" id="chatIn" placeholder="Nachricht schreiben..." maxlength="200">
      <button class="chat-send" id="chatSend">Senden</button>
    </div>
  </div>
</div>

<?php if($ctaUrl): ?>
<div class="cta-bar" id="ctaBar">
  <?php if($ctaText): ?><span class="label"><?=$ctaText?></span><?php endif; ?>
  <a href="<?=$ctaUrl?>" class="cta-btn" target="_blank"><?=$ctaBtnText?></a>
</div>
<?php endif; ?>

<script>
(function(){
  const fakeChats = <?=$chatsJson?>;
  const chatBox = document.getElementById('chatBox');
  const timerEl = document.getElementById('timer');
  const vcEl = document.getElementById('vc');
  const ctaBar = document.getElementById('ctaBar');
  const scarcity = document.getElementById('scarcity');
  const ctaAt = <?=$ctaTimestamp?>;
  const scarcityAt = <?=$scarcityAt?>;
  const viewerBase = <?=$viewerBase?>;
  const growth = <?=$viewerGrowth?>;
  let sec = 0, chatIdx = 0;

  function pad(n){ return String(n).padStart(2,'0'); }

  function tick(){
    sec++;
    const m = Math.floor(sec/60), s = sec%60;
    if(timerEl) timerEl.textContent = pad(m)+':'+pad(s);

    // Viewer count
    if(vcEl && sec%5===0){
      const v = Math.round(viewerBase + (sec/60)*growth*viewerBase + (Math.random()*6-3));
      vcEl.textContent = Math.max(viewerBase, v);
    }

    // Fake chats
    while(chatIdx < fakeChats.length && fakeChats[chatIdx].show_at_second <= sec){
      addChat(fakeChats[chatIdx].name, fakeChats[chatIdx].message);
      chatIdx++;
    }

    // CTA
    if(ctaBar && ctaAt > 0 && sec >= ctaAt) ctaBar.classList.add('visible');

    // Scarcity
    if(scarcity && scarcityAt > 0 && sec >= scarcityAt) scarcity.classList.add('visible');
  }

  function addChat(name, text){
    const div = document.createElement('div');
    div.className = 'chat-msg';
    const now = new Date();
    div.innerHTML = '<div class="name">'+esc(name)+'</div><div class="text">'+esc(text)+'</div><div class="time">'+pad(now.getHours())+':'+pad(now.getMinutes())+'</div>';
    chatBox.appendChild(div);
    chatBox.scrollTop = chatBox.scrollHeight;
  }

  function esc(s){ const d=document.createElement('div'); d.textContent=s; return d.innerHTML; }

  // User chat
  const chatIn = document.getElementById('chatIn');
  const chatSend = document.getElementById('chatSend');
  if(chatSend) chatSend.addEventListener('click', function(){
    const v = (chatIn.value||'').trim();
    if(!v) return;
    addChat('Du', v);
    chatIn.value = '';
  });
  if(chatIn) chatIn.addEventListener('keydown', function(e){
    if(e.key==='Enter'){ e.preventDefault(); chatSend.click(); }
  });

  // Replay: show CTA immediately
  <?php if($isReplay && $ctaUrl): ?>
    if(ctaBar) ctaBar.classList.add('visible');
  <?php endif; ?>

  setInterval(tick, 1000);
})();
</script>
<?php endif; ?>
</body>
</html>
