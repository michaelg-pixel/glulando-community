<?php
/**
 * Webinar Landing Page v2 — CTA → Popup mit Terminauswahl → Danke-Seite
 * Templates: classic | bold | authority
 * v2.0 — 2026-03-06
 */
$wid      = (int)$webinar->id;
$title    = htmlspecialchars($cfg['headline'] ?? $webinar->title, ENT_QUOTES);
$sub      = htmlspecialchars($cfg['subheadline'] ?? '', ENT_QUOTES);
$hostName = htmlspecialchars($cfg['host_name'] ?? '', ENT_QUOTES);
$hostBio  = htmlspecialchars($cfg['host_bio'] ?? '', ENT_QUOTES);
$hostImg  = htmlspecialchars($cfg['host_image'] ?? '', ENT_QUOTES);
$videoUrl = htmlspecialchars($webinar->video_url ?? '', ENT_QUOTES);
$thumbUrl = htmlspecialchars($webinar->thumbnail_url ?? '', ENT_QUOTES);
$duration = (int)($webinar->duration_minutes ?? 60);
$trust1   = htmlspecialchars($cfg['trust_1'] ?? '', ENT_QUOTES);
$trust2   = htmlspecialchars($cfg['trust_2'] ?? '', ENT_QUOTES);
$trust3   = htmlspecialchars($cfg['trust_3'] ?? '', ENT_QUOTES);
$btnText  = htmlspecialchars($cfg['cta_button'] ?? 'Jetzt kostenlos anmelden', ENT_QUOTES);
$accent   = htmlspecialchars($cfg['accent_color'] ?? '#818cf8', ENT_QUOTES);
$privacyUrl  = htmlspecialchars($legalLinks['privacy'] ?? '/datenschutz', ENT_QUOTES);
$imprintUrl  = htmlspecialchars($legalLinks['imprint'] ?? '/impressum', ENT_QUOTES);
$link1Label  = htmlspecialchars($cfg['link1_label'] ?? '', ENT_QUOTES);
$link1Url    = htmlspecialchars($cfg['link1_url'] ?? '', ENT_QUOTES);
$showVideo   = !empty($videoUrl) && !empty($cfg['show_video_on_landing']);
$showThumb   = !$showVideo && !empty($thumbUrl);
$confirmed   = isset($_GET['confirmed']);

// Evergreen Schedule
$schedule = [];
if (!empty($webinar->evergreen_schedule)) {
    $schedule = is_string($webinar->evergreen_schedule)
        ? json_decode($webinar->evergreen_schedule, true) : (array)$webinar->evergreen_schedule;
}
$days  = $schedule['days'] ?? ['mon','tue','wed','thu','fri','sat','sun'];
$times = $schedule['times'] ?? ['10:00','14:00','18:00'];

// Thank-you config
$tyConfig = !empty($webinar->thank_you_config)
    ? (is_string($webinar->thank_you_config) ? json_decode($webinar->thank_you_config, true) : (array)$webinar->thank_you_config)
    : [];
$tyHeadline = htmlspecialchars($tyConfig['headline'] ?? 'Du bist dabei!', ENT_QUOTES);
$tyText     = htmlspecialchars($tyConfig['text'] ?? 'Wir haben dir eine Bestaetigungs-E-Mail gesendet. Bitte klicke auf den Link darin, um deinen Platz zu sichern.', ENT_QUOTES);
$tyRedirect = htmlspecialchars($tyConfig['redirect_url'] ?? '', ENT_QUOTES);

// Benefits aus landing_config
$benefits = $cfg['benefits'] ?? [];
?><!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= $title ?></title>
<meta name="description" content="<?= $sub ?>">
<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Instrument+Serif&display=swap" rel="stylesheet">
<style>
:root{--accent:<?= $accent ?>;--bg:#06080f;--surface:rgba(255,255,255,.03);--border:rgba(255,255,255,.06);--text:#e2e8f0;--muted:#64748b;--success:#34d399}
*{margin:0;padding:0;box-sizing:border-box}
body{font-family:'DM Sans',sans-serif;background:var(--bg);color:var(--text);-webkit-font-smoothing:antialiased}
.reveal{opacity:0;transform:translateY(28px);transition:opacity .7s cubic-bezier(.16,1,.3,1),transform .7s cubic-bezier(.16,1,.3,1)}
.reveal.v{opacity:1;transform:none}
.rd1{transition-delay:.1s}.rd2{transition-delay:.2s}.rd3{transition-delay:.3s}.rd4{transition-delay:.4s}
a{color:var(--muted);text-decoration:none}a:hover{color:var(--text)}

/* Nav */
.nav{position:fixed;top:0;left:0;right:0;z-index:100;padding:14px 24px;display:flex;justify-content:space-between;align-items:center;background:rgba(6,8,15,.85);backdrop-filter:blur(20px);border-bottom:1px solid var(--border)}
.nav-brand{font-weight:700;font-size:15px;color:var(--text)}
.nav-cta{padding:9px 22px;font-size:13px;font-weight:600;color:#fff;background:var(--accent);border:none;border-radius:8px;cursor:pointer;transition:opacity .2s}
.nav-cta:hover{opacity:.85}

/* Hero */
.hero{min-height:100vh;display:flex;flex-direction:column;align-items:center;justify-content:center;padding:120px 24px 80px;text-align:center;position:relative}
.hero::before{content:'';position:absolute;top:0;left:50%;transform:translateX(-50%);width:600px;height:600px;background:radial-gradient(circle,color-mix(in srgb,var(--accent) 12%,transparent) 0%,transparent 70%);pointer-events:none}
.eyebrow{font-size:12px;font-weight:600;letter-spacing:2.5px;text-transform:uppercase;color:var(--accent);margin-bottom:24px;display:flex;align-items:center;gap:10px}
.eyebrow::before,.eyebrow::after{content:'';width:24px;height:1px;background:var(--accent);opacity:.4}
h1{font-family:'Instrument Serif',serif;font-size:clamp(34px,5.5vw,68px);font-weight:400;line-height:1.1;max-width:780px;margin-bottom:22px;color:#f8fafc}
h1 em{font-style:italic;color:var(--accent)}
.subtitle{font-size:clamp(16px,2vw,19px);color:var(--muted);max-width:520px;line-height:1.7;margin-bottom:44px}

/* Video */
.video-frame{position:relative;width:100%;max-width:720px;aspect-ratio:16/9;border-radius:16px;overflow:hidden;background:#0c0f1a;border:1px solid var(--border);box-shadow:0 40px 100px rgba(0,0,0,.5);margin-bottom:48px}
.video-frame iframe,.video-frame img{width:100%;height:100%;object-fit:cover}
.video-frame .play-ph{width:100%;height:100%;background:linear-gradient(145deg,#0f1424,#161b2e,#0f1424);display:flex;align-items:center;justify-content:center}
.play-c{width:68px;height:68px;border-radius:50%;background:rgba(255,255,255,.08);border:1.5px solid rgba(255,255,255,.12);display:flex;align-items:center;justify-content:center;cursor:pointer;backdrop-filter:blur(12px);transition:all .3s}
.play-c:hover{background:color-mix(in srgb,var(--accent) 35%,transparent);border-color:var(--accent)}
.play-c svg{width:24px;height:24px;fill:#fff;margin-left:3px}

/* Countdown */
.cd{display:flex;gap:10px;justify-content:center;margin-bottom:36px}
.cd-u{text-align:center;min-width:64px}
.cd-v{font-size:26px;font-weight:700;color:#f1f5f9;background:var(--surface);border:1px solid var(--border);border-radius:10px;padding:10px 14px;font-variant-numeric:tabular-nums;display:block}
.cd-l{font-size:10px;color:var(--muted);text-transform:uppercase;letter-spacing:1.5px;margin-top:6px}

/* CTA */
.cta-btn{display:inline-flex;align-items:center;gap:8px;padding:17px 44px;font-size:16px;font-weight:600;color:#fff;background:var(--accent);border:none;border-radius:12px;cursor:pointer;box-shadow:0 8px 30px color-mix(in srgb,var(--accent) 30%,transparent);transition:all .25s;position:relative;overflow:hidden}
.cta-btn::after{content:'';position:absolute;inset:0;background:linear-gradient(180deg,rgba(255,255,255,.12) 0%,transparent 50%);pointer-events:none}
.cta-btn:hover{transform:translateY(-2px);box-shadow:0 12px 40px color-mix(in srgb,var(--accent) 40%,transparent)}
.cta-meta{font-size:13px;color:var(--muted);margin-top:14px;display:flex;gap:16px;justify-content:center;flex-wrap:wrap}
.cta-meta .dot{width:4px;height:4px;background:var(--success);border-radius:50%;display:inline-block;margin-right:4px}

/* Benefits */
.section{padding:100px 24px;max-width:960px;margin:0 auto}
.s-label{font-size:12px;font-weight:600;letter-spacing:2px;text-transform:uppercase;color:var(--accent);text-align:center;margin-bottom:14px}
.s-title{font-family:'Instrument Serif',serif;font-size:clamp(26px,3.8vw,42px);text-align:center;color:#f1f5f9;margin-bottom:14px;font-weight:400}
.s-sub{text-align:center;color:var(--muted);font-size:16px;max-width:460px;margin:0 auto 52px;line-height:1.65}
.b-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:1px;background:var(--border);border-radius:16px;overflow:hidden}
.b-cell{background:var(--bg);padding:34px 26px;transition:background .3s}
.b-cell:hover{background:color-mix(in srgb,var(--accent) 4%,var(--bg))}
.b-num{font-size:11px;font-weight:700;color:var(--accent);letter-spacing:1.5px;margin-bottom:12px}
.b-cell h3{font-size:16px;font-weight:600;margin-bottom:8px;color:#e2e8f0}
.b-cell p{font-size:14px;line-height:1.6;color:var(--muted)}

/* Proof */
.proof{padding:80px 24px;max-width:960px;margin:0 auto}
.p-stats{display:grid;grid-template-columns:repeat(3,1fr);gap:40px;margin-bottom:56px}
.stat{text-align:center}
.stat-n{font-family:'Instrument Serif',serif;font-size:clamp(34px,5vw,52px);color:#f1f5f9;font-weight:400;line-height:1}
.stat-l{font-size:13px;color:var(--muted);margin-top:8px}
.t-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(270px,1fr));gap:16px}
.t-card{background:var(--surface);border:1px solid var(--border);border-radius:14px;padding:26px;transition:border-color .3s}
.t-card:hover{border-color:color-mix(in srgb,var(--accent) 20%,transparent)}
.t-stars{color:#fbbf24;font-size:12px;letter-spacing:2px;margin-bottom:10px}
.t-text{font-size:14px;line-height:1.65;color:#cbd5e1;margin-bottom:14px;font-style:italic}
.t-author{display:flex;align-items:center;gap:10px}
.t-avatar{width:34px;height:34px;border-radius:50%;background:linear-gradient(135deg,#1e293b,#334155);display:flex;align-items:center;justify-content:center;font-size:12px;font-weight:600;color:var(--muted)}
.t-name{font-size:13px;font-weight:600;color:#e2e8f0}
.t-role{font-size:12px;color:var(--muted)}

/* Host */
.host-s{padding:80px 24px;max-width:600px;margin:0 auto;text-align:center}
.host-photo{width:84px;height:84px;border-radius:50%;background:linear-gradient(135deg,#1e293b,#334155);display:flex;align-items:center;justify-content:center;margin:0 auto 18px;border:2px solid var(--border);overflow:hidden;font-size:28px;color:var(--muted)}
.host-photo img{width:100%;height:100%;object-fit:cover}
.host-s h3{font-family:'Instrument Serif',serif;font-size:22px;color:#f1f5f9;margin-bottom:4px;font-weight:400}
.host-s .role{font-size:14px;color:var(--accent);margin-bottom:14px;font-weight:500}
.host-s .bio{font-size:15px;color:var(--muted);line-height:1.7;max-width:440px;margin:0 auto 20px}
.creds{display:flex;gap:20px;justify-content:center;flex-wrap:wrap}
.cred{font-size:13px;color:#94a3b8;display:flex;align-items:center;gap:5px}
.ck{width:14px;height:14px;fill:var(--success);flex-shrink:0}

/* Trust bar */
.trust-bar{padding:44px 24px;border-top:1px solid var(--border);border-bottom:1px solid var(--border)}
.trust-in{max-width:800px;margin:0 auto;display:flex;justify-content:center;gap:28px;flex-wrap:wrap}
.trust-i{display:flex;align-items:center;gap:7px;font-size:13px;color:var(--muted)}

/* Final CTA */
.final{padding:100px 24px;text-align:center;position:relative}
.final::before{content:'';position:absolute;bottom:0;left:50%;transform:translateX(-50%);width:500px;height:500px;background:radial-gradient(circle,color-mix(in srgb,var(--accent) 10%,transparent) 0%,transparent 70%);pointer-events:none}
.final h2{font-family:'Instrument Serif',serif;font-size:clamp(26px,3.5vw,42px);color:#f1f5f9;margin-bottom:12px;font-weight:400}
.final>p{color:var(--muted);margin-bottom:36px;font-size:16px}

/* Footer */
.foot{padding:28px 24px;text-align:center;font-size:12px;color:#334155}
.foot a{color:#475569;margin:0 10px}
.foot-brand{font-size:11px;color:#334155;margin-bottom:6px}

/* ═══ POPUP ═══ */
.popup-overlay{position:fixed;inset:0;background:rgba(0,0,0,.7);backdrop-filter:blur(6px);z-index:2000;display:none;align-items:center;justify-content:center;padding:16px}
.popup-overlay.open{display:flex}
.popup{background:#0f1424;border:1px solid var(--border);border-radius:20px;width:100%;max-width:480px;max-height:90vh;overflow-y:auto;box-shadow:0 40px 100px rgba(0,0,0,.6);animation:popIn .35s cubic-bezier(.16,1,.3,1)}
@keyframes popIn{from{opacity:0;transform:scale(.92) translateY(16px)}to{opacity:1;transform:none}}
.popup-head{padding:24px 28px 0;display:flex;justify-content:space-between;align-items:flex-start}
.popup-head h2{font-family:'Instrument Serif',serif;font-size:24px;color:#f1f5f9;font-weight:400}
.popup-close{background:none;border:none;color:var(--muted);font-size:22px;cursor:pointer;padding:4px;line-height:1}
.popup-close:hover{color:var(--text)}
.popup-body{padding:20px 28px 28px}
.popup-step{display:none}.popup-step.active{display:block}

/* Step 1: Schedule */
.slot-label{font-size:12px;font-weight:600;color:var(--muted);text-transform:uppercase;letter-spacing:1px;margin-bottom:12px}
.date-scroll{display:flex;gap:8px;overflow-x:auto;padding-bottom:8px;margin-bottom:20px;-webkit-overflow-scrolling:touch}
.date-chip{flex-shrink:0;padding:10px 16px;border-radius:10px;background:var(--surface);border:1.5px solid var(--border);cursor:pointer;text-align:center;transition:all .2s;min-width:72px}
.date-chip:hover{border-color:color-mix(in srgb,var(--accent) 40%,transparent)}
.date-chip.sel{border-color:var(--accent);background:color-mix(in srgb,var(--accent) 10%,transparent)}
.date-chip .d-day{font-size:11px;color:var(--muted);margin-bottom:2px}
.date-chip .d-num{font-size:18px;font-weight:700;color:var(--text)}
.date-chip .d-mon{font-size:11px;color:var(--muted)}

.time-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(100px,1fr));gap:8px;margin-bottom:24px}
.time-chip{padding:10px;border-radius:8px;background:var(--surface);border:1.5px solid var(--border);cursor:pointer;text-align:center;font-size:14px;font-weight:600;color:var(--text);transition:all .2s}
.time-chip:hover{border-color:color-mix(in srgb,var(--accent) 40%,transparent)}
.time-chip.sel{border-color:var(--accent);background:color-mix(in srgb,var(--accent) 10%,transparent);color:var(--accent)}
.time-chip .tz{font-size:10px;font-weight:400;color:var(--muted);display:block;margin-top:2px}

/* Step 2: Form */
.p-field{margin-bottom:14px}
.p-field label{display:block;font-size:13px;font-weight:500;color:var(--muted);margin-bottom:5px}
.p-field input{width:100%;padding:12px 14px;background:rgba(255,255,255,.04);border:1px solid var(--border);border-radius:10px;color:var(--text);font-size:15px;font-family:inherit;transition:border-color .2s}
.p-field input:focus{outline:none;border-color:var(--accent)}
.p-submit{width:100%;padding:15px;font-size:15px;font-weight:600;color:#fff;background:var(--accent);border:none;border-radius:10px;cursor:pointer;transition:all .2s;margin-top:6px}
.p-submit:hover{opacity:.9}
.p-submit:disabled{opacity:.5;cursor:default}
.p-note{font-size:12px;color:var(--muted);margin-top:12px;text-align:center;line-height:1.5}
.p-selected{background:color-mix(in srgb,var(--accent) 8%,transparent);border:1px solid color-mix(in srgb,var(--accent) 20%,transparent);border-radius:10px;padding:12px 16px;margin-bottom:18px;font-size:14px;color:var(--text);display:flex;justify-content:space-between;align-items:center}
.p-selected .ps-change{font-size:12px;color:var(--accent);cursor:pointer;background:none;border:none;font-family:inherit}

/* Step 3: Success */
.p-success{text-align:center;padding:20px 0}
.p-success-icon{font-size:48px;margin-bottom:16px}
.p-success h3{font-family:'Instrument Serif',serif;font-size:24px;color:#f1f5f9;margin-bottom:8px;font-weight:400}
.p-success p{font-size:14px;color:var(--muted);line-height:1.6;max-width:340px;margin:0 auto}

.p-msg{padding:10px 14px;border-radius:8px;font-size:13px;margin-bottom:14px;display:none}
.p-msg.err{display:block;background:rgba(239,68,68,.1);color:#f87171;border:1px solid rgba(239,68,68,.2)}

/* Responsive */
@media(max-width:768px){
    .b-grid{grid-template-columns:1fr}
    .p-stats{grid-template-columns:1fr;gap:28px}
    .t-grid{grid-template-columns:1fr}
    .creds{flex-direction:column;align-items:center;gap:10px}
    .trust-in{flex-direction:column;align-items:center;gap:14px}
    .cta-btn{width:100%;justify-content:center}
    .cta-meta{flex-direction:column;gap:6px}
}
</style>
</head>
<body>

<!-- NAV -->
<nav class="nav">
    <div class="nav-brand"><?= htmlspecialchars($cfg['brand_name'] ?? $hostName ?: 'Webinar', ENT_QUOTES) ?></div>
    <button class="nav-cta" onclick="wlOpen()">Platz sichern</button>
</nav>

<!-- HERO -->
<section class="hero">
    <div class="eyebrow reveal">Kostenloser Workshop</div>
    <h1 class="reveal rd1"><?= $title ?></h1>
    <?php if ($sub): ?><p class="subtitle reveal rd2"><?= $sub ?></p><?php endif; ?>

    <?php if ($showVideo): ?>
    <div class="video-frame reveal rd3">
        <iframe src="<?= $videoUrl ?>" frameborder="0" allowfullscreen loading="lazy"></iframe>
    </div>
    <?php elseif ($showThumb): ?>
    <div class="video-frame reveal rd3">
        <img src="<?= $thumbUrl ?>" alt="<?= $title ?>" loading="lazy">
    </div>
    <?php else: ?>
    <div class="video-frame reveal rd3">
        <div class="play-ph"><div class="play-c"><svg viewBox="0 0 24 24"><path d="M8 5v14l11-7z"/></svg></div></div>
    </div>
    <?php endif; ?>

    <div class="cd reveal rd3">
        <div class="cd-u"><span class="cd-v" id="cd-h">00</span><span class="cd-l">Stunden</span></div>
        <div class="cd-u"><span class="cd-v" id="cd-m">00</span><span class="cd-l">Minuten</span></div>
        <div class="cd-u"><span class="cd-v" id="cd-s">00</span><span class="cd-l">Sekunden</span></div>
    </div>

    <div class="reveal rd4">
        <button class="cta-btn" onclick="wlOpen()"><?= $btnText ?></button>
        <div class="cta-meta">
            <span><span class="dot"></span>Naechster Start in Kuerze</span>
            <span>Begrenzte Plaetze</span>
            <span>Replay 48h verfuegbar</span>
        </div>
    </div>
</section>

<!-- BENEFITS -->
<?php if (!empty($benefits)): ?>
<section class="section">
    <div class="s-label reveal">Was dich erwartet</div>
    <div class="s-title reveal rd1"><?= htmlspecialchars($cfg['benefits_headline'] ?? 'Praxiserprobte Strategien, sofort umsetzbar', ENT_QUOTES) ?></div>
    <div class="s-sub reveal rd2"><?= htmlspecialchars($cfg['benefits_sub'] ?? '', ENT_QUOTES) ?></div>
    <div class="b-grid reveal rd3">
        <?php foreach ($benefits as $i => $b): ?>
        <div class="b-cell">
            <div class="b-num"><?= str_pad($i+1, 2, '0', STR_PAD_LEFT) ?></div>
            <h3><?= htmlspecialchars($b['title'] ?? '', ENT_QUOTES) ?></h3>
            <p><?= htmlspecialchars($b['text'] ?? '', ENT_QUOTES) ?></p>
        </div>
        <?php endforeach; ?>
    </div>
</section>
<?php endif; ?>

<!-- SOCIAL PROOF -->
<?php
$proofStats = $cfg['proof_stats'] ?? [];
$testimonials = $cfg['testimonials'] ?? [];
if ($proofStats || $testimonials): ?>
<section class="proof">
    <?php if ($proofStats): ?>
    <div class="p-stats reveal">
        <?php foreach ($proofStats as $st): ?>
        <div class="stat">
            <div class="stat-n"><?= htmlspecialchars($st['value'] ?? '', ENT_QUOTES) ?></div>
            <div class="stat-l"><?= htmlspecialchars($st['label'] ?? '', ENT_QUOTES) ?></div>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
    <?php if ($testimonials): ?>
    <div class="t-grid">
        <?php foreach ($testimonials as $ti => $t): ?>
        <div class="t-card reveal<?= $ti ? ' rd'.$ti : '' ?>">
            <div class="t-stars">&#9733;&#9733;&#9733;&#9733;&#9733;</div>
            <p class="t-text">&bdquo;<?= htmlspecialchars($t['text'] ?? '', ENT_QUOTES) ?>&ldquo;</p>
            <div class="t-author">
                <div class="t-avatar"><?= mb_substr($t['name'] ?? 'A', 0, 2) ?></div>
                <div><div class="t-name"><?= htmlspecialchars($t['name'] ?? '', ENT_QUOTES) ?></div><div class="t-role"><?= htmlspecialchars($t['role'] ?? '', ENT_QUOTES) ?></div></div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</section>
<?php endif; ?>

<!-- HOST -->
<?php if ($hostName): ?>
<section class="host-s reveal">
    <div class="host-photo"><?php if ($hostImg): ?><img src="<?= $hostImg ?>" alt="<?= $hostName ?>"><?php else: echo mb_substr($hostName,0,1); endif; ?></div>
    <h3><?= $hostName ?></h3>
    <?php if (!empty($cfg['host_title'])): ?><div class="role"><?= htmlspecialchars($cfg['host_title'], ENT_QUOTES) ?></div><?php endif; ?>
    <?php if ($hostBio): ?><p class="bio"><?= $hostBio ?></p><?php endif; ?>
    <?php if (!empty($cfg['host_credentials'])): ?>
    <div class="creds">
        <?php foreach ($cfg['host_credentials'] as $cr): ?>
        <div class="cred"><svg class="ck" viewBox="0 0 24 24"><path d="M9 16.17L4.83 12l-1.42 1.41L9 19 21 7l-1.41-1.41z"/></svg><?= htmlspecialchars($cr, ENT_QUOTES) ?></div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</section>
<?php endif; ?>

<!-- TRUST -->
<?php if ($trust1 || $trust2 || $trust3): ?>
<div class="trust-bar">
    <div class="trust-in">
        <?php foreach ([$trust1,$trust2,$trust3] as $t): ?>
        <?php if ($t): ?><div class="trust-i"><svg class="ck" viewBox="0 0 24 24" style="width:15px;height:15px;fill:var(--success)"><path d="M9 16.17L4.83 12l-1.42 1.41L9 19 21 7l-1.41-1.41z"/></svg><?= $t ?></div><?php endif; ?>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>

<!-- FINAL CTA -->
<section class="final">
    <h2 class="reveal">Bereit fuer den naechsten Schritt?</h2>
    <p class="reveal rd1">Sichere dir jetzt deinen Platz — die naechste Session startet in Kuerze.</p>
    <div class="reveal rd2">
        <button class="cta-btn" onclick="wlOpen()"><?= $btnText ?></button>
    </div>
</section>

<!-- FOOTER -->
<footer class="foot">
    <div class="foot-brand">Powered by glulando.de</div>
    <div><a href="<?= $imprintUrl ?>">Impressum</a><a href="<?= $privacyUrl ?>">Datenschutz</a><?php if ($link1Label && $link1Url): ?><a href="<?= $link1Url ?>"><?= $link1Label ?></a><?php endif; ?></div>
</footer>

<!-- ═══ REGISTRATION POPUP ═══ -->
<div class="popup-overlay" id="wl-popup">
<div class="popup">
    <div class="popup-head">
        <h2>Termin waehlen</h2>
        <button class="popup-close" onclick="wlClose()">&times;</button>
    </div>
    <div class="popup-body">
        <!-- Step 1: Date + Time -->
        <div class="popup-step active" id="ps-1">
            <div class="slot-label">Datum waehlen</div>
            <div class="date-scroll" id="wl-dates"></div>
            <div class="slot-label">Uhrzeit waehlen</div>
            <div class="time-grid" id="wl-times"></div>
            <button class="p-submit" id="wl-next" disabled onclick="wlStep2()">Weiter</button>
        </div>
        <!-- Step 2: Name + Email -->
        <div class="popup-step" id="ps-2">
            <div class="p-selected" id="wl-sel-display">
                <span id="wl-sel-text"></span>
                <button class="ps-change" onclick="wlBack()">Aendern</button>
            </div>
            <div class="p-msg" id="wl-msg"></div>
            <div class="p-field"><label>Vorname</label><input type="text" id="wl-name" placeholder="Dein Vorname" autocomplete="given-name"></div>
            <div class="p-field"><label>E-Mail-Adresse *</label><input type="email" id="wl-email" placeholder="deine@email.de" autocomplete="email"></div>
            <button class="p-submit" id="wl-submit" onclick="wlSubmit()"><?= $btnText ?></button>
            <p class="p-note">Deine Daten sind sicher. Kein Spam. <a href="<?= $privacyUrl ?>">Datenschutz</a></p>
        </div>
        <!-- Step 3: Success -->
        <div class="popup-step" id="ps-3">
            <div class="p-success">
                <div class="p-success-icon">&#10003;</div>
                <h3><?= $tyHeadline ?></h3>
                <p><?= $tyText ?></p>
            </div>
        </div>
    </div>
</div>
</div>

<script>
const WL={id:<?= $wid ?>,days:<?= json_encode($days) ?>,times:<?= json_encode($times) ?>,selDate:null,selTime:null,tyRedirect:'<?= $tyRedirect ?>'};
const DAY_MAP={mon:1,tue:2,wed:3,thu:4,fri:5,sat:6,sun:0};
const DAY_NAMES=['So','Mo','Di','Mi','Do','Fr','Sa'];
const MON_NAMES=['Jan','Feb','Mrz','Apr','Mai','Jun','Jul','Aug','Sep','Okt','Nov','Dez'];

// Generate next 14 available dates
function wlDates(){
    const c=document.getElementById('wl-dates');
    const allowed=WL.days.map(d=>DAY_MAP[d]);
    const dates=[];const now=new Date();
    for(let i=0;i<30&&dates.length<14;i++){
        const d=new Date(now);d.setDate(now.getDate()+i);
        if(allowed.includes(d.getDay()))dates.push(d);
    }
    c.innerHTML=dates.map((d,i)=>{
        const key=d.toISOString().slice(0,10);
        const isToday=i===0&&d.toDateString()===now.toDateString();
        return `<div class="date-chip${i===0?' sel':''}" data-date="${key}" onclick="wlPickDate(this)">
            <div class="d-day">${isToday?'Heute':DAY_NAMES[d.getDay()]}</div>
            <div class="d-num">${d.getDate()}</div>
            <div class="d-mon">${MON_NAMES[d.getMonth()]}</div>
        </div>`;
    }).join('');
    if(dates.length)WL.selDate=dates[0].toISOString().slice(0,10);
}
function wlTimes(){
    const c=document.getElementById('wl-times');
    c.innerHTML=WL.times.map(t=>
        `<div class="time-chip" data-time="${t}" onclick="wlPickTime(this)">
            ${t}<span class="tz">Uhr</span>
        </div>`
    ).join('');
}
function wlPickDate(el){
    document.querySelectorAll('.date-chip').forEach(e=>e.classList.remove('sel'));
    el.classList.add('sel');WL.selDate=el.dataset.date;wlCheckNext();
}
function wlPickTime(el){
    document.querySelectorAll('.time-chip').forEach(e=>e.classList.remove('sel'));
    el.classList.add('sel');WL.selTime=el.dataset.time;wlCheckNext();
}
function wlCheckNext(){document.getElementById('wl-next').disabled=!(WL.selDate&&WL.selTime);}
function wlStep2(){
    document.getElementById('ps-1').classList.remove('active');
    document.getElementById('ps-2').classList.add('active');
    const d=new Date(WL.selDate);
    document.getElementById('wl-sel-text').textContent=
        `${DAY_NAMES[d.getDay()]}, ${d.getDate()}. ${MON_NAMES[d.getMonth()]} um ${WL.selTime} Uhr`;
}
function wlBack(){
    document.getElementById('ps-2').classList.remove('active');
    document.getElementById('ps-1').classList.add('active');
}
function wlOpen(){
    document.getElementById('wl-popup').classList.add('open');
    document.body.style.overflow='hidden';
}
function wlClose(){
    document.getElementById('wl-popup').classList.remove('open');
    document.body.style.overflow='';
}
function wlSubmit(){
    const email=document.getElementById('wl-email').value.trim();
    const name=document.getElementById('wl-name').value.trim();
    const msg=document.getElementById('wl-msg');
    const btn=document.getElementById('wl-submit');
    if(!email||!/\S+@\S+\.\S+/.test(email)){msg.textContent='Bitte gueltige E-Mail eingeben.';msg.className='p-msg err';return;}
    btn.disabled=true;btn.textContent='Wird angemeldet...';
    fetch('/api/v1/webinar-reg/'+WL.id+'/submit',{
        method:'POST',headers:{'Content-Type':'application/json'},
        body:JSON.stringify({email,name,selected_time:WL.selTime,selected_date:WL.selDate})
    }).then(r=>r.json()).then(d=>{
        if(d.success){
            document.getElementById('ps-2').classList.remove('active');
            document.getElementById('ps-3').classList.add('active');
            if(WL.tyRedirect)setTimeout(()=>{window.location.href=WL.tyRedirect;},3000);
        }else{btn.disabled=false;btn.textContent='<?= $btnText ?>';msg.textContent=d.error||'Fehler';msg.className='p-msg err';}
    }).catch(()=>{btn.disabled=false;btn.textContent='<?= $btnText ?>';msg.textContent='Verbindungsfehler';msg.className='p-msg err';});
}

// Init
wlDates();wlTimes();

// Scroll reveal
const obs=new IntersectionObserver(es=>{es.forEach(e=>{if(e.isIntersecting){e.target.classList.add('v');obs.unobserve(e.target);}});},{threshold:.12,rootMargin:'0px 0px -40px 0px'});
document.querySelectorAll('.reveal').forEach(el=>obs.observe(el));

// Evergreen countdown
let cdTotal=47*60+Math.floor(Math.random()*600);
function cdTick(){
    if(cdTotal<=0)cdTotal=3600+Math.floor(Math.random()*1800);
    cdTotal--;
    document.getElementById('cd-h').textContent=String(Math.floor(cdTotal/3600)).padStart(2,'0');
    document.getElementById('cd-m').textContent=String(Math.floor((cdTotal%3600)/60)).padStart(2,'0');
    document.getElementById('cd-s').textContent=String(cdTotal%60).padStart(2,'0');
}
cdTick();setInterval(cdTick,1000);

// Close popup on overlay click
document.getElementById('wl-popup').addEventListener('click',e=>{if(e.target===e.currentTarget)wlClose();});
</script>
</body>
</html>
