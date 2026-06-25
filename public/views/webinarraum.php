<?php
/**
 * glulando.de — Webinarraum View v1.0
 * Erwartet: $webinarVar (object), $regVar (object|null), $modeVar ('live'|'replay'),
 *           $scheduleVar (array), $fakeChatsVar (array)
 * Dark-Theme, mobil-first (dvh), Chat ein-/ausklappbar.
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
  :root{--gl-bg:#0b1020;--gl-panel:#141b2e;--gl-panel2:#1c2541;--gl-line:#28324d;--gl-text:#e6ebf5;--gl-muted:#8b98b8;--gl-acc:#8b5cf6;--gl-acc2:#6d28d9;--gl-live:#ef4444;}
  *{box-sizing:border-box;-webkit-tap-highlight-color:transparent}
  html,body{margin:0;height:100%}
  body{font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif;background:var(--gl-bg);color:var(--gl-text);overflow:hidden}
  .gl-wr-room{display:flex;flex-direction:column;height:100dvh;min-height:100dvh}
  /* Header */
  .gl-wr-head{display:flex;align-items:center;gap:10px;padding:10px 14px;background:var(--gl-panel);border-bottom:1px solid var(--gl-line);flex-shrink:0}
  .gl-wr-brand{font-weight:800;font-size:15px;letter-spacing:.3px;color:#fff;margin-right:auto;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
  .gl-wr-live{display:inline-flex;align-items:center;gap:6px;background:rgba(239,68,68,.15);color:#fca5a5;font-size:12px;font-weight:700;padding:5px 10px;border-radius:999px}
  .gl-wr-live .dot{width:8px;height:8px;border-radius:50%;background:var(--gl-live);animation:glPulse 1.6s infinite}
  .gl-wr-viewers{display:inline-flex;align-items:center;gap:5px;font-size:12px;color:var(--gl-muted);white-space:nowrap}
  .gl-wr-chattoggle{display:none;border:1px solid var(--gl-line);background:var(--gl-panel2);color:var(--gl-text);font-size:13px;font-weight:600;padding:7px 12px;border-radius:9px;cursor:pointer;align-items:center;gap:6px}
  /* Body */
  .gl-wr-body{display:flex;flex:1;min-height:0;position:relative}
  .gl-wr-stage{flex:1;display:flex;flex-direction:column;min-width:0;padding:14px;gap:12px;overflow-y:auto}
  .gl-wr-videowrap{position:relative;width:100%;background:#000;border-radius:14px;overflow:hidden;aspect-ratio:16/9;box-shadow:0 8px 40px rgba(0,0,0,.45)}
  .gl-wr-videowrap iframe,.gl-wr-videowrap video{position:absolute;inset:0;width:100%;height:100%;border:0;display:block}
  /* YT-Logo/Klick-Schutz: transparentes Overlay ueber unterer rechter Ecke + ueber gesamtem Video im Live-Modus */
  .gl-wr-clickguard{position:absolute;inset:0;z-index:3;background:transparent}
  .gl-wr-ytmask{position:absolute;right:0;bottom:0;width:120px;height:46px;z-index:4;background:transparent}
  .gl-wr-cdoverlay{position:absolute;inset:0;z-index:5;display:none;flex-direction:column;align-items:center;justify-content:center;background:linear-gradient(160deg,#0b1020,#1a1140);text-align:center;padding:20px}
  .gl-wr-cdoverlay .lbl{font-size:13px;color:var(--gl-muted);margin-bottom:10px;letter-spacing:.5px;text-transform:uppercase}
  .gl-wr-cdoverlay .clk{font-family:'SF Mono',ui-monospace,monospace;font-size:clamp(34px,9vw,54px);font-weight:800;letter-spacing:3px;color:#fff}
  .gl-wr-cdoverlay .sub{font-size:12px;color:var(--gl-muted);margin-top:12px}
  .gl-wr-titlebar{font-size:16px;font-weight:700;color:#fff;line-height:1.3}
  /* Join-Overlay (iOS Autoplay-Fix) */
  .gl-wr-join{position:absolute;inset:0;z-index:9;display:flex;flex-direction:column;align-items:center;justify-content:center;background:rgba(11,16,32,.92);backdrop-filter:blur(4px);text-align:center;padding:24px;cursor:pointer}
  .gl-wr-join h2{font-size:20px;margin:0 0 6px;color:#fff}
  .gl-wr-join p{font-size:13px;color:var(--gl-muted);margin:0 0 20px;max-width:300px}
  .gl-wr-joinbtn{background:linear-gradient(135deg,var(--gl-acc),var(--gl-acc2));color:#fff;border:0;padding:15px 34px;border-radius:12px;font-size:16px;font-weight:700;cursor:pointer;box-shadow:0 6px 24px rgba(139,92,246,.4)}
  /* CTA */
  .gl-wr-cta{display:none;background:linear-gradient(135deg,var(--gl-acc),var(--gl-acc2));border-radius:14px;padding:18px;text-align:center;animation:glSlide .5s ease}
  .gl-wr-cta .t{color:#fff;font-weight:700;font-size:16px;margin-bottom:6px}
  .gl-wr-cta .u{color:#ede9fe;font-size:12px;margin-bottom:12px}
  .gl-wr-cta a{display:inline-block;background:#fff;color:var(--gl-acc2);padding:13px 30px;border-radius:10px;font-weight:800;text-decoration:none;font-size:16px}
  .gl-wr-cta .exp{color:#fde68a;font-size:12px;margin-top:8px;font-weight:600}
  /* Chat-Panel */
  .gl-wr-chat{width:340px;flex-shrink:0;background:var(--gl-panel);border-left:1px solid var(--gl-line);display:flex;flex-direction:column;min-height:0;transition:transform .3s ease}
  .gl-wr-chat.collapsed{display:none}
  .gl-wr-chathead{display:flex;align-items:center;gap:8px;padding:13px 16px;border-bottom:1px solid var(--gl-line);font-weight:700;font-size:14px;flex-shrink:0}
  .gl-wr-chathead .close{margin-left:auto;background:none;border:0;color:var(--gl-muted);font-size:20px;cursor:pointer;line-height:1;display:none}
  .gl-wr-msgs{flex:1;overflow-y:auto;padding:14px 16px;display:flex;flex-direction:column;gap:12px}
  .gl-wr-msg{font-size:13px;line-height:1.45;animation:glFade .3s ease}
  .gl-wr-msg .nm{font-weight:700;color:#a5b4fc;margin-right:6px}
  .gl-wr-msg .badge{display:inline-block;font-size:10px;background:var(--gl-acc);color:#fff;padding:1px 6px;border-radius:6px;font-weight:700;margin-left:4px;vertical-align:middle}
  .gl-wr-msg.me .nm{color:#6ee7b7}
  .gl-wr-msg .tx{color:var(--gl-text)}
  .gl-wr-typing{font-size:12px;color:var(--gl-muted);font-style:italic;display:none;padding:0 16px 4px}
  .gl-wr-chatbar{display:flex;gap:8px;padding:12px 14px;border-top:1px solid var(--gl-line);flex-shrink:0;padding-bottom:max(12px,env(safe-area-inset-bottom))}
  .gl-wr-chatbar input{flex:1;background:var(--gl-panel2);border:1px solid var(--gl-line);border-radius:10px;padding:11px 14px;color:var(--gl-text);font-size:14px;outline:none}
  .gl-wr-chatbar input:focus{border-color:var(--gl-acc)}
  .gl-wr-chatbar button{background:var(--gl-acc);border:0;color:#fff;width:44px;border-radius:10px;font-size:18px;cursor:pointer;flex-shrink:0}
  .gl-wr-chatbar button:disabled{opacity:.5}
  /* Animations */
  @keyframes glPulse{0%,100%{opacity:1}50%{opacity:.35}}
  @keyframes glFade{from{opacity:0;transform:translateY(6px)}to{opacity:1;transform:translateY(0)}}
  @keyframes glSlide{from{opacity:0;transform:translateY(14px)}to{opacity:1;transform:translateY(0)}}
  /* Mobile */
  @media(max-width:860px){
    .gl-wr-chattoggle{display:inline-flex}
    .gl-wr-chat{position:fixed;left:0;right:0;bottom:0;top:auto;width:100%;height:72dvh;border-left:0;border-top:1px solid var(--gl-line);border-radius:18px 18px 0 0;z-index:20;transform:translateY(100%)}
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
          <div style="position:absolute;inset:0;display:flex;align-items:center;justify-content:center;color:#64748b">Kein Video hinterlegt</div>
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
<script src="/assets/js/webinar-room.js?v=1"></script>
</body>
</html>
