<?php
/**
 * glulando.de — Webinarraum View v3.6
 * Erwartet: $webinarVar (object), $regVar (object|null), $modeVar ('live'|'replay'),
 *           $scheduleVar (array), $fakeChatsVar (array)
 * v3.6 01.09.2026: + gl-oai-pixel.js (OpenAI Ads Pixel, oaiq). Laedt NUR im
 *      Workshop-Funnel "optin-pilot" (webinar_id 8) und nur, wenn eine
 *      Anmeldung vorliegt — sonst waere "registration_completed" schlicht
 *      falsch. Der Guard-Key <webinarId>:<regId> geht als data-Attribut mit;
 *      das Skript feuert damit einmal pro Anmeldung statt bei jedem
 *      Raum-Aufruf (Warteraum, Rueckweg aus der Community, Reload, Replay
 *      oeffnen denselben Raum mehrfach).
 * v3.5 28.08.2026: + wsf-room-yt-sound.js. YouTube-Videos liefen im Raum ohne
 *      Ton: webinar-room.js ruft playVideo() auf, aber nie unMute(). Reicht
 *      die Autoplay-Berechtigung nicht, startet der YT-Player stumm statt gar
 *      nicht. Das Patch schickt nach dem Join-Klick unMute + setVolume an den
 *      Iframe und blendet notfalls einen "Ton einschalten"-Button ein. Muss
 *      NACH webinar-room.js laufen (haengt am Join-Overlay).
 * v3.4 28.08.2026: + CTA-Produktbild (webinars.cta_image_url) ueber dem
 *      Angebotstext, + wsf-room-cta-patch.js. Das Patch legt den Ablauf-Timer
 *      aus webinar-room.js stumm und rechnet ihn slot-relativ: das Angebot
 *      endet fuer alle an derselben Videostelle, nicht erst X Minuten nach der
 *      persoenlichen Einblendung. Ausserdem wird der Button nach Ablauf
 *      gesperrt (vorher wechselte nur der Text, der Link blieb klickbar).
 *      Die Bild-Spalte wird defensiv nachgeladen, falls der aufrufende
 *      Controller nicht SELECT * nutzt — der Raum darf daran nicht scheitern.
 * v3.3 18.08.2026: + wsf-room-push-ask-patch.js. Fragt im Warteraum die
 *      Push-Erinnerung ab, mit dem gebuchten Termin im Text. Grund: die
 *      10-Minuten-Erinnerung laeuft ueber Push (wsf_steps rem_10m_push) und
 *      waere der einzige Kanal ohne Mailjet-Warteschlange — nur hatten am
 *      18.08. 1 von 36 Mitgliedern Push aktiv. Das generische Banner aus
 *      push-notifications.js kann das nicht loesen: dieses Skript laeuft im
 *      Raum gar nicht (der Raum ist SSR und laedt nur die Dateien hier
 *      unten), und im Dashboard fragt es 5 s nach Login ohne jeden Bezug zur
 *      Handlung. Reihenfolge unkritisch — das Patch bindet sich nur an
 *      #glCountdown und #glVideoWrap und blendet sich mit dem Video-Start ab.
 * v3.2 14.08.2026: Cache-Bust automatisch ueber filemtime() statt handgepflegter
 *      Versionsnummern. Grund: Bei v3.1 waren zwei geaenderte JS-Dateien im Raum
 *      wirkungslos, weil nur der Dateiinhalt neu war, die Skript-URL aber gleich
 *      blieb — Browser und Cloudflare lieferten den alten Stand. Diese Fehler-
 *      quelle entfaellt jetzt: Der Parameter ist der Aenderungszeitstempel der
 *      Datei, aendert sich also bei jedem Deploy von selbst. Faellt filemtime()
 *      aus (Datei fehlt), wird time() genutzt — dann eben ungecacht statt
 *      veraltet.
 *      + wsf-room-chat-hint.js reaktiviert (v2.1): Hinweis "Chat ist stumm,
 *      Fragen werden per E-Mail beantwortet", ~8 s nach Video-Start.
 * v3.1 14.08.2026: Cache-Bust webinar-room.js v=8→v=9, wsf-room-beacon.js
 *      v=2→v=3 (Fix Video-Neustart am Ende + Vorwarnung vor der Weiterleitung).
 * v3.0 12.08.2026: + wsf-room-chat-gate.js. Muss NACH webinar-room.js laufen,
 *      weil es dessen Warteraum-Chats waehrend der Wartephase unterdrueckt und
 *      selbst korrekt getaktet ausspielt. Behebt: Wer den Raum lange vor seinem
 *      Termin oeffnete (z. B. 17 Std), sah sofort "gleich geht's los!"-Chats.
 *      Bis 15 Min vor Start steht dort jetzt ein Hinweis-Panel, Eingabe gesperrt.
 * v2.9 10.08.2026: + wsf-room-resume.js. Muss VOR webinar-room.js laufen, weil
 *      es data-room.regStart zurueckdatiert — daraus rechnet webinar-room.js
 *      seinen Start-Offset. Behebt: Wer aus dem Raum in die Community klickt
 *      und ueber den Feed-Post zurueckkommt, landete wieder bei Minute 0, weil
 *      der Post-CTA keinen ?reg=-Token fuehrt und der Raum ohne Token die
 *      gebuchte Startzeit nicht kennt.
 * v2.8 10.08.2026: + Space-Hinweis im Chat (wsf-room-chat-hint.js). Der
 *      Live-Chat ist eine Sackgasse — Nachrichten werden nur geloggt, niemand
 *      antwortet, nach dem Workshop ist der Raum zu. Wer dort tippt, soll
 *      seine Frage stattdessen in den passenden Community-Space stellen.
 *      Ziel-Space steht in webinars.community_space_id; ohne Eintrag zeigt
 *      der Hinweis auf den Feed. Der Name wird hier einmal aufgeloest, damit
 *      der Hinweis den Space beim Namen nennen kann.
 * v2.7.2 07.08.2026: Cache-Bust wsf-room-beacon.js auf v=2 (Community-Link
 *      laeuft dort jetzt ueber den Magic-Link /zugang statt /dashboard).
 * v2.7.1 06.08.2026: Fix Querformat — `width:auto` zusammen mit `aspect-ratio`
 *      liess die Player-Box auf 0 kollabieren (Inhalt ist absolut positioniert).
 *      Jetzt: volle Breite, `aspect-ratio:auto` + feste Hoehe 70dvh.
 * v2.7 06.08.2026: Mobile-Layout ueberarbeitet (nur CSS, kein JS-Change).
 *      Video laeuft randlos (full-bleed) direkt unter dem Header, der Chat
 *      fuellt als statisches Panel den Rest der Hoehe — die grosse weisse
 *      Leerflaeche unter dem Player entfaellt. Chat-Toggle/Close auf Mobil
 *      ausgeblendet (Chat ist dauerhaft sichtbar). Countdown-Overlay
 *      kontrastreicher.
 * v2.6 06.08.2026: + wsf-room-beacon.js (Workshop-Funnel). Meldet die
 *      Sehquote an /api/v1/wsf/watch und ergaenzt Rueckweg-Link + Ende-
 *      Overlay. Rein additiv: eigene Datei, webinar-room.js unveraendert.
 *      Ohne den Beacon bliebe watch_pct auf 0 und die 40%-Verzweigung der
 *      Funnel-Sequenz haette keine Wirkung.
 * v2.5 15.07.2026: Chat ohne KI. "Coach antwortet …"-Typing-Element entfernt,
 *      JS-Cache-Bust auf v=8. Der Chat zeigt eingegebene Nachrichten nur noch
 *      an (kein KI-Reply, kein Badge).
 * v2.4 25.06.2026: Gewaehlte Anmeldezeit (selected_date+selected_time) wird als
 *      roomData.regStart (ISO) ans JS gegeben.
 * v2.3 25.06.2026: Wartemusik komplett entfernt.
 * v2.2 25.06.2026: Animierter Join-Button (Glow + Shine-Sweep + Play-Icon).
 * v2.1 25.06.2026: + Moderator-Bild, Warteraum-Slideshow, Pre-Start-Chat.
 * v2.0 25.06.2026: Glulando-Look (hell, Gruen-CTA #10b981) statt Dark.
 */
if (!isset($webinarVar)) { http_response_code(500); echo 'Render-Fehler'; return; }
$w = $webinarVar;
$reg = $regVar ?? null;
$mode = $modeVar ?? 'live';
$schedule = $scheduleVar ?? [];
$fakeChats = $fakeChatsVar ?? [];

$e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');

/**
 * v3.2: Asset-URL mit automatischem Cache-Bust.
 * $rel ist relativ zum public/-Verzeichnis, z. B. 'assets/js/webinar-room.js'.
 */
$asset = function (string $rel): string {
    $rel = ltrim($rel, '/');
    $abs = __DIR__ . '/../' . $rel;
    $ver = @filemtime($abs);
    if (!$ver) $ver = time(); // Datei nicht lesbar -> lieber ungecacht als veraltet
    return '/' . $rel . '?v=' . $ver;
};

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

// v3.6: OpenAI-Ads-Pixel nur fuer den Workshop-Funnel "optin-pilot" und nur
// mit vorliegender Anmeldung. Der Key dient dem Einmal-pro-Anmeldung-Guard.
$oaiKey = '';
$wSlug = trim((string)($w->slug ?? ''));
if (($wSlug === 'optin-pilot' || (int)($w->id ?? 0) === 8) && !empty($reg->id)) {
    $oaiKey = (int)($w->id ?? 0) . ':' . (int)$reg->id;
}

// v3.4: CTA-Produktbild. Falls der aufrufende Controller die Spalte nicht
// mitlaedt, einmal defensiv nachlesen — fail-silent.
$ctaImg = '';
if (property_exists($w, 'cta_image_url')) {
    $ctaImg = trim((string)($w->cta_image_url ?? ''));
} elseif (!empty($w->id) && class_exists('\\Glulando\\Core\\Database')) {
    try {
        $ci = \Glulando\Core\Database::getInstance()->queryOne(
            "SELECT cta_image_url FROM webinars WHERE id = ? LIMIT 1",
            [(int)$w->id]
        );
        $ctaImg = trim((string)($ci->cta_image_url ?? ''));
    } catch (\Throwable $ex) {
        $ctaImg = '';
    }
}

// v2.4: Gewaehlte Startzeit aus der Anmeldung (hat Vorrang vor Schedule-Slots).
$regStart = '';
if ($reg && !empty($reg->selected_date) && !empty($reg->selected_time)) {
    $sd = preg_replace('/[^0-9\-]/', '', (string)$reg->selected_date);
    $st = preg_replace('/[^0-9:]/', '', (string)$reg->selected_time);
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $sd) && preg_match('/^\d{1,2}:\d{2}$/', $st)) {
        $regStart = $sd . 'T' . str_pad($st, 5, '0', STR_PAD_LEFT) . ':00';
    }
}

// v2.8: Ziel-Space fuer den Chat-Hinweis. Nur lesen, fail-silent — der Raum
// darf daran unter keinen Umstaenden scheitern.
$spaceId = (int)($w->community_space_id ?? 0);
$spaceName = '';
if ($spaceId > 0 && class_exists('\\Glulando\\Core\\Database')) {
    try {
        $sp = \Glulando\Core\Database::getInstance()->queryOne(
            "SELECT name FROM community_spaces WHERE id = ? AND webapp_id = ? LIMIT 1",
            [$spaceId, (int)($w->webapp_id ?? 0)]
        );
        $spaceName = trim((string)($sp->name ?? ''));
    } catch (\Throwable $ex) {
        $spaceName = '';
    }
    if ($spaceName === '') $spaceId = 0; // kein Treffer -> Hinweis zeigt auf den Feed
}

// v2.1: Moderator-Bild, Warteraum-Slideshow
$modImg = trim((string)($w->moderator_image_url ?? ''));
$modName = $e($w->moderator_name ?? '');
$slides = [];
if (!empty($w->waiting_slides)) {
    $sd = json_decode($w->waiting_slides, true);
    if (is_array($sd)) {
        foreach ($sd as $url) {
            $u = trim((string)$url);
            if ($u !== '') $slides[] = $u;
        }
    }
}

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
    'regStart' => $regStart,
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
    'slides' => $slides,
    'spaceId' => $spaceId,
    'spaceName' => $spaceName,
];
$roomJson = htmlspecialchars(json_encode($roomData, JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT), ENT_QUOTES, 'UTF-8');
?><!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<meta name="robots" content="noindex,nofollow">
<title><?= $title ?></title>
<?php if ($oaiKey !== ''): ?>
<script src="<?= $asset('assets/js/gl-oai-pixel.js') ?>" data-oai-key="<?= $e($oaiKey) ?>" async></script>
<?php endif; ?>
<style>
  :root{--gl-bg:#f3f5f1;--gl-panel:#fff;--gl-panel2:#fafaf7;--gl-line:#e5e7eb;--gl-text:#111827;--gl-muted:#6b7280;--gl-green:#10b981;--gl-green2:#1a8c63;--gl-gold:#e8c97a;--gl-gold-ink:#8a6a1f;--gl-live:#dc2626;}
  *{box-sizing:border-box;-webkit-tap-highlight-color:transparent}
  html,body{margin:0;height:100%}
  body{font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif;background:var(--gl-bg);color:var(--gl-text);overflow:hidden}
  .gl-wr-room{display:flex;flex-direction:column;height:100dvh;min-height:100dvh}
  /* Header */
  .gl-wr-head{display:flex;align-items:center;gap:10px;padding:12px 16px;background:var(--gl-panel);border-bottom:1px solid var(--gl-line);flex-shrink:0;box-shadow:0 1px 3px rgba(0,0,0,.04)}
  .gl-wr-brand{font-weight:800;font-size:15px;letter-spacing:-.01em;color:var(--gl-text);margin-right:auto;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;display:flex;flex-direction:column;line-height:1.2}
  .gl-wr-modimg{width:38px;height:38px;border-radius:50%;object-fit:cover;border:2px solid var(--gl-green);flex-shrink:0}
  .gl-wr-modname{font-size:11.5px;font-weight:600;color:var(--gl-muted);margin-top:1px}
  /* Slideshow im Warteraum */
  .gl-wr-slides{position:absolute;inset:0;z-index:2;display:none}
  .gl-wr-slides.on{display:block}
  .gl-wr-slide{position:absolute;inset:0;background-size:cover;background-position:center;opacity:0;transition:opacity 1s ease}
  .gl-wr-slide.active{opacity:1}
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
  .gl-wr-cdoverlay{position:absolute;inset:0;z-index:6;display:none;flex-direction:column;align-items:center;justify-content:center;background:linear-gradient(160deg,rgba(0,0,0,.35),rgba(0,0,0,.55));text-align:center;padding:20px}
  .gl-wr-cdoverlay .lbl{font-size:12px;color:#fff;margin-bottom:10px;letter-spacing:.5px;text-transform:uppercase;font-weight:700;text-shadow:0 2px 8px rgba(0,0,0,.5)}
  .gl-wr-cdoverlay .clk{font-variant-numeric:tabular-nums;font-size:clamp(34px,9vw,54px);font-weight:900;letter-spacing:2px;color:#fff;text-shadow:0 2px 12px rgba(0,0,0,.6)}
  .gl-wr-cdoverlay .sub{font-size:12px;color:#e5e7eb;margin-top:12px;text-shadow:0 1px 6px rgba(0,0,0,.5)}
  /* Join-Overlay (iOS Autoplay-Fix) */
  .gl-wr-join{position:absolute;inset:0;z-index:9;display:flex;flex-direction:column;align-items:center;justify-content:center;background:rgba(255,255,255,.94);backdrop-filter:blur(4px);text-align:center;padding:24px;cursor:pointer}
  .gl-wr-join h2{font-size:21px;margin:0 0 6px;color:var(--gl-text);font-weight:800}
  .gl-wr-join p{font-size:13.5px;color:var(--gl-muted);margin:0 0 22px;max-width:300px}
  /* Animierter Join-Button (EverWebinar-Stil): Glow-Puls + Shine-Sweep + Play-Icon */
  .gl-wr-joinbtn{position:relative;display:inline-flex;align-items:center;gap:12px;background:linear-gradient(135deg,var(--gl-green2),var(--gl-green));color:#fff;border:0;padding:16px 36px 16px 22px;border-radius:50px;font-size:17px;font-weight:800;cursor:pointer;overflow:hidden;box-shadow:0 8px 24px -6px rgba(16,185,129,.5);animation:glJoinPulse 2s ease-in-out infinite}
  .gl-wr-joinbtn:hover{transform:translateY(-1px)}
  .gl-wr-joinbtn:active{transform:translateY(1px)}
  /* Shine-Sweep, der durchlaeuft ("roedelt") */
  .gl-wr-joinbtn::after{content:"";position:absolute;top:0;left:-60%;width:50%;height:100%;background:linear-gradient(110deg,transparent,rgba(255,255,255,.55),transparent);transform:skewX(-18deg);animation:glJoinShine 2.6s ease-in-out infinite}
  /* Kreisrundes Play-Icon mit Ping-Ring */
  .gl-wr-joinbtn .ic{position:relative;display:inline-flex;align-items:center;justify-content:center;width:30px;height:30px;border-radius:50%;background:rgba(255,255,255,.22);flex-shrink:0}
  .gl-wr-joinbtn .ic svg{width:14px;height:14px;margin-left:2px;fill:#fff}
  .gl-wr-joinbtn .ic::before{content:"";position:absolute;inset:0;border-radius:50%;border:2px solid rgba(255,255,255,.6);animation:glJoinPing 2s ease-out infinite}
  .gl-wr-joinbtn .lbl{position:relative;z-index:1}
  @keyframes glJoinPulse{0%,100%{box-shadow:0 8px 24px -6px rgba(16,185,129,.45),0 0 0 0 rgba(16,185,129,.45)}50%{box-shadow:0 10px 30px -6px rgba(16,185,129,.6),0 0 0 14px rgba(16,185,129,0)}}
  @keyframes glJoinShine{0%{left:-60%}55%,100%{left:130%}}
  @keyframes glJoinPing{0%{transform:scale(1);opacity:.8}80%,100%{transform:scale(1.7);opacity:0}}
  @media(prefers-reduced-motion:reduce){.gl-wr-joinbtn,.gl-wr-joinbtn::after,.gl-wr-joinbtn .ic::before{animation:none}}
  /* CTA */
  .gl-wr-cta{display:none;background:linear-gradient(135deg,var(--gl-green2),var(--gl-green));border-radius:16px;padding:20px;text-align:center;animation:glSlide .5s ease;box-shadow:0 10px 28px -10px rgba(16,185,129,.5)}
  .gl-wr-cta .t{color:#fff;font-weight:800;font-size:17px;margin-bottom:6px}
  .gl-wr-cta .u{color:#d1fae5;font-size:12.5px;margin-bottom:14px}
  .gl-wr-cta a{display:inline-block;background:#fff;color:var(--gl-green2);padding:14px 32px;border-radius:50px;font-weight:800;text-decoration:none;font-size:16px;box-shadow:0 4px 12px rgba(0,0,0,.12)}
  .gl-wr-cta .exp{color:#fef9c3;font-size:12.5px;margin-top:10px;font-weight:700}
  /* v3.4: Produktbild im CTA */
  .gl-wr-ctaimg{display:block;max-width:260px;width:100%;height:auto;margin:0 auto 14px;border-radius:12px;background:rgba(255,255,255,.12);box-shadow:0 8px 20px -8px rgba(0,0,0,.35)}
  /* Chat-Panel */
  .gl-wr-chat{width:340px;flex-shrink:0;background:var(--gl-panel);border-left:1px solid var(--gl-line);display:flex;flex-direction:column;min-height:0;transition:transform .3s ease}
  .gl-wr-chat.collapsed{display:none}
  .gl-wr-chathead{display:flex;align-items:center;gap:8px;padding:14px 16px;border-bottom:1px solid var(--gl-line);font-weight:800;font-size:14px;flex-shrink:0;color:var(--gl-text)}
  .gl-wr-chathead .close{margin-left:auto;background:none;border:0;color:var(--gl-muted);font-size:22px;cursor:pointer;line-height:1;display:none}
  .gl-wr-msgs{flex:1;overflow-y:auto;padding:14px 16px;display:flex;flex-direction:column;gap:12px;background:var(--gl-panel2)}
  .gl-wr-msg{font-size:13px;line-height:1.45;animation:glFade .3s ease}
  .gl-wr-msg .nm{font-weight:700;color:var(--gl-green2);margin-right:6px}
  .gl-wr-msg.me .nm{color:#7c3aed}
  .gl-wr-msg .tx{color:var(--gl-text)}
  .gl-wr-chatbar{display:flex;gap:8px;padding:12px 14px;border-top:1px solid var(--gl-line);flex-shrink:0;background:var(--gl-panel);padding-bottom:max(12px,env(safe-area-inset-bottom))}
  .gl-wr-chatbar input{flex:1;background:var(--gl-panel2);border:1px solid var(--gl-line);border-radius:10px;padding:11px 14px;color:var(--gl-text);font-size:14px;outline:none}
  .gl-wr-chatbar input:focus{border-color:var(--gl-green);box-shadow:0 0 0 3px rgba(16,185,129,.1)}
  .gl-wr-chatbar input:disabled{opacity:.6;background:#f3f4f6}
  .gl-wr-chatbar button{background:var(--gl-green);border:0;color:#fff;width:44px;border-radius:10px;font-size:18px;cursor:pointer;flex-shrink:0}
  .gl-wr-chatbar button:disabled{opacity:.5}
  /* Animations */
  @keyframes glPulse{0%,100%{opacity:1}50%{opacity:.35}}
  @keyframes glFade{from{opacity:0;transform:translateY(6px)}to{opacity:1;transform:translateY(0)}}
  @keyframes glSlide{from{opacity:0;transform:translateY(14px)}to{opacity:1;transform:translateY(0)}}
  /* Mobile (v2.7): Video randlos oben, Chat fuellt den Rest — keine Leerflaeche */
  @media(max-width:860px){
    .gl-wr-head{padding:9px 12px;gap:8px}
    .gl-wr-modimg{width:34px;height:34px}
    .gl-wr-brand{font-size:14px}
    .gl-wr-viewers{display:none}
    .gl-wr-chattoggle{display:none}
    .gl-wr-body{flex-direction:column;background:var(--gl-bg)}
    .gl-wr-stage{flex:0 0 auto;padding:0;gap:0;overflow:visible}
    .gl-wr-stage:only-child{flex:1 1 auto;justify-content:center}
    .gl-wr-videowrap{border-radius:0;border:0;border-bottom:1px solid var(--gl-line);box-shadow:none}
    .gl-wr-cta{margin:12px;border-radius:14px;padding:16px}
    .gl-wr-cta .t{font-size:16px}
    .gl-wr-cta a{padding:13px 26px;font-size:15px}
    .gl-wr-ctaimg{max-width:180px;margin-bottom:10px}
    .gl-wr-cdoverlay{background:linear-gradient(160deg,rgba(0,0,0,.55),rgba(0,0,0,.78))}
    .gl-wr-cdoverlay .lbl{font-size:11px;margin-bottom:6px}
    .gl-wr-cdoverlay .sub{font-size:11px;margin-top:8px}
    .gl-wr-chat{position:static;width:100%;height:auto;flex:1 1 auto;min-height:0;border-left:0;border-top:0;border-radius:0;transform:none;box-shadow:none;z-index:auto}
    .gl-wr-chat.collapsed,.gl-wr-chat.open{display:flex;transform:none}
    .gl-wr-chathead{padding:10px 14px;font-size:13px}
    .gl-wr-chathead .close{display:none}
    .gl-wr-msgs{padding:12px 14px;gap:10px}
  }
  /* Handy im Querformat: Player auf feste Hoehe statt 16:9-Breitenrechnung */
  @media(max-width:860px) and (orientation:landscape){
    .gl-wr-videowrap{width:100%;aspect-ratio:auto;height:70dvh;border-bottom:0}
  }
</style>
</head>
<body>
<div class="gl-wr-room" id="glRoom" data-room="<?= $roomJson ?>">
  <header class="gl-wr-head">
    <?php if ($modImg): ?><img class="gl-wr-modimg" src="<?= $e($modImg) ?>" alt="Moderator" loading="eager"><?php endif; ?>
    <div class="gl-wr-brand"><?= $title ?><?php if ($modName): ?><span class="gl-wr-modname">mit <?= $modName ?></span><?php endif; ?></div>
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

        <div class="gl-wr-slides" id="glSlides"></div>

        <div class="gl-wr-cdoverlay" id="glCountdown">
          <div class="lbl">Das Webinar startet in</div>
          <div class="clk" id="glCdClock">--:--:--</div>
          <div class="sub">Die nächste Session wird automatisch geladen</div>
        </div>

        <?php if ($videoType !== 'none'): ?>
        <div class="gl-wr-join" id="glJoin">
          <h2>👋 <?= $regName ? 'Willkommen, ' . $regName . '!' : 'Willkommen!' ?></h2>
          <p>Klicke, um dem Webinar beizutreten – mit Ton.</p>
          <button class="gl-wr-joinbtn">
            <span class="ic"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M8 5v14l11-7z"/></svg></span>
            <span class="lbl">Jetzt beitreten</span>
          </button>
        </div>
        <?php endif; ?>
      </div>

      <?php if ($ctaUrl): ?>
      <div class="gl-wr-cta" id="glCta" data-expires="<?= $ctaExpires ?>">
        <?php if ($ctaImg): ?><img class="gl-wr-ctaimg" src="<?= $e($ctaImg) ?>" alt="" loading="lazy"><?php endif; ?>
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
      <div class="gl-wr-chatbar">
        <input type="text" id="glChatInput" placeholder="Schreibe eine Nachricht …" maxlength="500" autocomplete="off">
        <button id="glChatSend">➤</button>
      </div>
    </aside>
    <?php endif; ?>
  </div>
</div>
<script src="<?= $asset('assets/js/wsf-room-resume.js') ?>"></script>
<script src="<?= $asset('assets/js/webinar-room.js') ?>"></script>
<script src="<?= $asset('assets/js/wsf-room-yt-sound.js') ?>"></script>
<script src="<?= $asset('assets/js/wsf-room-cta-patch.js') ?>"></script>
<script src="<?= $asset('assets/js/wsf-room-beacon.js') ?>"></script>
<script src="<?= $asset('assets/js/wsf-room-push-ask-patch.js') ?>"></script>
<?php if ($chatEnabled): ?>
<script src="<?= $asset('assets/js/wsf-room-chat-gate.js') ?>"></script>
<script src="<?= $asset('assets/js/wsf-room-chat-hint.js') ?>"></script>
<?php endif; ?>
</body>
</html>
