<?php
/**
 * glulando.de — Webinarraum View v2.0
 * Erwartet: $webinarVar (object), $regVar (object|null), $modeVar ('live'|'replay'),
 *           $scheduleVar (array), $fakeChatsVar (array)
 * v2.0 25.06.2026: Glulando-Look (hell, Gruen-CTA #10b981, Gold-Live-Badge)
 *      statt Dark. Mobil-first (dvh), Chat ein-/ausklappbar.
 * AI-Chat-Antworten tragen 🤖 KI-Badge (EU AI Act Art. 50).
 */
if (!isset($webinarVar)) { http_response_code(500); echo 'Render-Fehler'; return; }
$w = $webinarVar;
$reg = $regVar ?? null;
$mode = $modeVar ?? 'live';
$schedule = $scheduleVar ?? [];
$fakeChats = $fakeChatsVar ?? [];

$e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
$title = $e($w->title ?? 'Webinar');
$videoUrl = (string)($w->video_url ?? '');
$dur = (int)($w->duration_minutes ?? 60);
$chatEnabled = (int)($w->chat_enabled ?? 1) === 1;
$ctaSec = (int)($w->cta_timestamp ?? 0);
$ctaText = $e($w->cta_text ?? '');
$ctaBtn = $e($w->cta_button_text ?? 'Jetzt sichern');
$ctaUrl = $e($w->cta_url ?? '');
$ctaUrgency = $e($w->cta_urgency_text ?? '');
$ctaExpires = (int)($w->cta_expires_after ?? 0);
$fakeViewers = (int)($w->fake_viewer_count ?? 0);
$viewerGrowth = (float)($w->fake_viewer_growth ?? 0.1);
$regName = $e($reg->name ?? '');

// Video-Typ + Quelle aufbereiten (Bunny/YouTube-nocookie/Vimeo/MP4)
$videoType = 'none'; $embedSrc = ''; $mp4Src = '';
if ($videoUrl !== '') {
    if (str_contains($videoUrl, 'iframe.mediadelivery.net') || str_contains($videoUrl, 'video.bunnycdn.com')) {
        $videoType = 'bunny';
        $embedSrc = $videoUrl . (str_contains($videoUrl, '?') ? '&' : '?') . 'autoplay=true&muted=false&preload=true';
    } elseif (str_contains($videoUrl, 'youtube.com') || str_contains($videoUrl, 'youtu.be')) {
        $vid = '';
        if (preg_match('/[?&]v=([a-zA-Z0-9_-]{11})/', $videoUrl, $m)) $vid = $m[1];
        elseif (preg_match('#youtu\.be/([a-zA-Z0-9_-]{11})#', $videoUrl, $m)) $vid = $m[1];
        if ($vid) { $videoType = 'youtube'; $embedSrc = $e($vid); }
    } elseif (str_contains($videoUrl, 'vimeo.com')) {
        if (preg_match('#vimeo\.com/(\d+)#', $videoUrl, $m)) { $videoType = 'vimeo'; $embedSrc = $e($m[1]); }
    } else {
        $videoType = 'mp4'; $mp4Src = $e($videoUrl);
    }
}

$roomData = [
    'mode' => $mode,
    'videoType' => $videoType,
    'duration' => $dur,
    'schedule' => $schedule,
    'fakeChats' => array_map(fn($c) => [
        'name' => (string)($c->name ?? 'Teilnehmer'),
        'message' => (string)($c->message ?? ''),
        'at' => (int)($c->show_at_second ?? 0),
    ], $fakeChats),
    'cta' => ['sec' => $ctaSec, 'expires' => $ctaExpires],
    'viewers' => ['base' => $fakeViewers, 'growth' => $viewerGrowth],
    'chatEnabled' => $chatEnabled,
    'webinarId' => (int)$w->id,
    'regName' => $reg->name ?? '',
];
$roomJson = htmlspecialchars(json_encode($roomData, JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT), ENT_QUOTES, 'UTF-8');
?><!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<meta name="robots" content="noindex,nofollow">
<title><?= $title ?></title>
<style>
  :root{--gl-bg:#f3f5f1;--gl-panel:#fff;--gl-panel2:#fafaf7;--gl-line:#e5e7eb;--gl-text:#111827;--gl-muted:#6b7280;--gl-green:#10b981;--gl-green2:#1a8c63;--gl-gold:#e8c97a;--gl-gold-ink:#8a6a1f;--gl-live:#dc2626;}
  *{box-sizing:border-box;-webkit-tap-highlight-color:transparent}
  html,body{margin:0;height:100%}
  body{font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif;background:var(--gl-bg);color:var(--gl-text);overflow:hidden}
  .gl-wr-room{display:flex;flex-direction:column;height:100dvh;min-height:100dvh}
  /* Header */
  .gl-wr-head{display:flex;align-items:center;gap:10px;padding:12px 16px;background:var(--gl-panel);border-bottom:1px solid var(--gl-line);flex-shrink:0;box-shadow:0 1px 3px rgba(0,0,0,.04)}
  .gl-wr-brand{font-weight:800;font-size:15px;letter-spacing:-.01em;color:var(--gl-text);margin-right:auto;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
  .gl-wr-live{display:inline-flex;align-items:center;gap:6px;background:#fef2f2;color:#dc2626;font-size:12px;font-weight:800;padding:5px 11px;border-radius:999px;border:1px solid #fecaca}
  .gl-wr-live .dot{width:8px;height:8px;border-radius:50%;background:var(--gl-live);animation:glPulse 1.6s infinite}
  .gl-wr-viewers{display:inline-flex;align-items:center;gap:5px;font-size:12.5px;color:var(--gl-muted);font-weight:600;white-space:nowrap}
  .gl-wr-chattoggle{display:none;border:1px solid var(--gl-line);background:var(--gl-panel2);color:var(--gl-text);font-size:13px;font-weight:700;padding:8px 13px;border-radius:10px;cursor:pointer;align-items:center;gap:6px}
  /* Body */
  .gl-wr-body{display:flex;flex:1;min-height:0;position:relative}
  .gl-wr-stage{flex:1;display:flex;flex-direction:column;min-width:0;padding:16px;gap:14px;overflow-y:auto}
  .gl-wr-videowrap{position:relative;width:100%;background:#000;border-radius:16px;overflow:hidden;aspect-ratio:16/9;box-shadow:0 10px 40px -12px rgba(0,0,0,.25);border:1px solid var(--gl-line)}
  .gl-wr-videowrap iframe,.gl-wr-videowrap video{position:absolute;inset:0;width:100%;height:100%;border:0;display:block}
  /* YT-Logo/Klick-Schutz */
  .gl-wr-clickguard{position:absolute;inset:0;z-index:3;background:transparent}
  .gl-wr-ytmask{position:absolute;right:0;bottom:0;width:120px;height:46px;z-index:4;background:transparent}
  .gl-wr-cdoverlay{position:absolute;inset:0;z-index:5;display:none;flex-direction:column;align-items:center;justify-content:center;background:linear-gradient(160deg,#ffffff,#f0fdf4);text-align:center;padding:20px}
  .gl-wr-cdoverlay .lbl{font-size:12px;color:var(--gl-muted);margin-bottom:10px;letter-spacing:.5px;text-transform:uppercase;font-weight:700}
  .gl-wr-cdoverlay .clk{font-variant-numeric:tabular-nums;font-size:clamp(34px,9vw,54px);font-weight:900;letter-spacing:2px;color:var(--gl-green2)}
  .gl-wr-cdoverlay .sub{font-size:12px;color:var(--gl-muted);margin-top:12px}
  /* Join-Overlay (iOS Autoplay-Fix) */
  .gl-wr-join{position:absolute;inset:0;z-index:9;display:flex;flex-direction:column;align-items:center;justify-content:center;background:rgba(255,255,255,.94);backdrop-filter:blur(4px);text-align:center;padding:24px;cursor:pointer}
  .gl-wr-join h2{font-size:21px;margin:0 0 6px;color:var(--gl-text);font-weight:800}
  .gl-wr-join p{font-size:13.5px;color:var(--gl-muted);margin:0 0 20px;max-width:300px}
  .gl-wr-joinbtn{background:linear-gradient(135deg,var(--gl-green2),var(--gl-green));color:#fff;border:0;padding:15px 34px;border-radius:50px;font-size:16px;font-weight:800;cursor:pointer;box-shadow:0 8px 24px -6px rgba(16,185,129,.5)}
  /* CTA */
  .gl-wr-cta{display:none;background:linear-gradient(135deg,var(--gl-green2),var(--gl-green));border-radius:16px;padding:20px;text-align:center;animation:glSlide .5s ease;box-shadow:0 10px 28px -10px rgba(16,185,129,.5)}
  .gl-wr-cta .t{color:#fff;font-weight:800;font-size:17px;margin-bottom:6px}
  .gl-wr-cta .u{color:#d1fae5;font-size:12.5px;margin-bottom:14px}
  .gl-wr-cta a{display:inline-block;background:#fff;color:var(--gl-green2);padding:14px 32px;border-radius:50px;font-weight:800;text-decoration:none;font-size:16px;box-shadow:0 4px 12px rgba(0,0,0,.12)}
  .gl-wr-cta .exp{color:#fef9c3;font-size:12.5px;margin-top:10px;font-weight:700}
  /* Chat-Panel */
  .gl-wr-chat{width:340px;flex-shrink:0;background:var(--gl-panel);border-left:1px solid var(--gl-line);display:flex;flex-direction:column;min-height:0;transition:transform .3s ease}
  .gl-wr-chat.collapsed{display:none}
  .gl-wr-chathead{display:flex;align-items:center;gap:8px;padding:14px 16px;border-bottom:1px solid var(--gl-line);font-weight:800;font-size:14px;flex-shrink:0;color:var(--gl-text)}
  .gl-wr-chathead .close{margin-left:auto;background:none;border:0;color:var(--gl-muted);font-size:22px;cursor:pointer;line-height:1;display:none}
  .gl-wr-msgs{flex:1;overflow-y:auto;padding:14px 16px;display:flex;flex-direction:column;gap:12px;background:var(--gl-panel2)}
  .gl-wr-msg{font-size:13px;line-height:1.45;animation:glFade .3s ease}
  .gl-wr-msg .nm{font-weight:700;color:var(--gl-green2);margin-right:6px}
  .gl-wr-msg .badge{display:inline-block;font-size:10px;background:var(--gl-green);color:#fff;padding:1px 6px;border-radius:6px;font-weight:700;margin-left:4px;vertical-align:middle}
  .gl-wr-msg.me .nm{color:#7c3aed}
  .gl-wr-msg .tx{color:var(--gl-text)}
  .gl-wr-typing{font-size:12px;color:var(--gl-muted);font-style:italic;display:none;padding:0 16px 4px;background:var(--gl-panel2)}
  .gl-wr-chatbar{display:flex;gap:8px;padding:12px 14px;border-top:1px solid var(--gl-line);flex-shrink:0;background:var(--gl-panel);padding-bottom:max(12px,env(safe-area-inset-bottom))}
  .gl-wr-chatbar input{flex:1;background:var(--gl-panel2);border:1px solid var(--gl-line);border-radius:10px;padding:11px 14px;color:var(--gl-text);font-size:14px;outline:none}
  .gl-wr-chatbar input:focus{border-color:var(--gl-green);box-shadow:0 0 0 3px rgba(16,185,129,.1)}
  .gl-wr-chatbar button{background:var(--gl-green);border:0;color:#fff;width:44px;border-radius:10px;font-size:18px;cursor:pointer;flex-shrink:0}
  .gl-wr-chatbar button:disabled{opacity:.5}
  /* Animations */
  @keyframes glPulse{0%,100%{opacity:1}50%{opacity:.35}}
  @keyframes glFade{from{opacity:0;transform:translateY(6px)}to{opacity:1;transform:translateY(0)}}
  @keyframes glSlide{from{opacity:0;transform:translateY(14px)}to{opacity:1;transform:translateY(0)}}
  /* Mobile */
  @media(max-width:860px){
    .gl-wr-chattoggle{display:inline-flex}
    .gl-wr-chat{position:fixed;left:0;right:0;bottom:0;top:auto;width:100%;height:72dvh;border-left:0;border-top:1px solid var(--gl-line);border-radius:18px 18px 0 0;z-index:20;transform:translateY(100%);box-shadow:0 -8px 30px rgba(0,0,0,.15)}
    .gl-wr-chat.open{transform:translateY(0)}
    .gl-wr-chat.collapsed{display:flex}
    .gl-wr-chathead .close{display:block}
    .gl-wr-viewers{display:none}
  }
</style>
</head>
<body>
<div class="gl-wr-room" id="glRoom" data-room="<?= $roomJson ?>">
  <header class="gl-wr-head">
    <div class="gl-wr-brand"><?= $title ?></div>
    <?php if ($mode === 'live'): ?><span class="gl-wr-live"><span class="dot"></span>LIVE</span><?php endif; ?>
    <span class="gl-wr-viewers">👁 <span id="glViewerCount">–</span></span>
    <?php if ($chatEnabled): ?><button class="gl-wr-chattoggle" id="glChatToggle">💬 Chat</button><?php endif; ?>
  </header>

  <div class="gl-wr-body">
    <div class="gl-wr-stage">
      <div class="gl-wr-videowrap" id="glVideoWrap">
        <?php if ($videoType === 'bunny'): ?>
          <iframe id="glVideo" src="<?= $e($embedSrc) ?>" allow="autoplay;encrypted-media;picture-in-picture" allowfullscreen loading="eager"></iframe>
          <div class="gl-wr-clickguard"></div>
        <?php elseif ($videoType === 'youtube'): ?>
          <div id="glVideo" data-yt="<?= $embedSrc ?>"></div>
          <div class="gl-wr-clickguard"></div>
          <div class="gl-wr-ytmask"></div>
        <?php elseif ($videoType === 'vimeo'): ?>
          <iframe id="glVideo" src="https://player.vimeo.com/video/<?= $embedSrc ?>?autoplay=1&title=0&byline=0&portrait=0" allow="autoplay;fullscreen" allowfullscreen loading="eager"></iframe>
          <div class="gl-wr-clickguard"></div>
        <?php elseif ($videoType === 'mp4'): ?>
          <video id="glVideo" src="<?= $mp4Src ?>" playsinline preload="auto" controlslist="nodownload noremoteplayback" disablepictureinpicture oncontextmenu="return false"></video>
          <div class="gl-wr-clickguard" id="glMp4Guard"></div>
        <?php else: ?>
          <div style="position:absolute;inset:0;display:flex;align-items:center;justify-content:center;color:#9ca3af">Kein Video hinterlegt</div>
        <?php endif; ?>

        <div class="gl-wr-cdoverlay" id="glCountdown">
          <div class="lbl">Das Webinar startet in</div>
          <div class="clk" id="glCdClock">--:--:--</div>
          <div class="sub">Die nächste Session wird automatisch geladen</div>
        </div>

        <?php if ($videoType !== 'none'): ?>
        <div class="gl-wr-join" id="glJoin">
          <h2>👋 <?= $regName ? 'Willkommen, ' . $regName . '!' : 'Willkommen!' ?></h2>
          <p>Klicke, um dem Webinar beizutreten – mit Ton.</p>
          <button class="gl-wr-joinbtn">▶ Jetzt beitreten</button>
        </div>
        <?php endif; ?>
      </div>

      <?php if ($ctaUrl): ?>
      <div class="gl-wr-cta" id="glCta" data-expires="<?= $ctaExpires ?>">
        <?php if ($ctaText): ?><div class="t"><?= $ctaText ?></div><?php endif; ?>
        <?php if ($ctaUrgency): ?><div class="u"><?= $ctaUrgency ?></div><?php endif; ?>
        <a href="<?= $ctaUrl ?>" target="_blank" rel="noopener"><?= $ctaBtn ?></a>
        <?php if ($ctaExpires > 0): ?><div class="exp" id="glCtaExp"></div><?php endif; ?>
      </div>
      <?php endif; ?>
    </div>

    <?php if ($chatEnabled): ?>
    <aside class="gl-wr-chat collapsed" id="glChat">
      <div class="gl-wr-chathead">💬 Live-Chat <button class="close" id="glChatClose">×</button></div>
      <div class="gl-wr-msgs" id="glMsgs"></div>
      <div class="gl-wr-typing" id="glTyping">Coach antwortet …</div>
      <div class="gl-wr-chatbar">
        <input type="text" id="glChatInput" placeholder="Stelle eine Frage …" maxlength="500" autocomplete="off">
        <button id="glChatSend">➤</button>
      </div>
    </aside>
    <?php endif; ?>
  </div>
</div>
<script src="/assets/js/webinar-room.js?v=2"></script>
</body>
</html>
