<?php
// v1.7: Launch-Zeiten auf 20:00 Uhr (war 00:00 - Timer falsch).
// v1.6: YouTube-Embed (youtube-nocookie.com) fuer Feature-Walkthrough.
// v1.5: + Dailymotion-Embed fuer Feature-Walkthrough Video (2. Video-Dummy).
// v1.4: + dummy video, legal links inside gate-card; cookie banner stays accessible on gate
// v1.3: + dummy video above hero CTA, AGB in footer, cookie settings button
// v1.2: Removed gate-skip button and first hero-video (above stats).
// v1.1: Gate-Mode Support fuer /magnodesign Sub-Affiliate Recruitment.
$magnodesignMode        = $magnodesignMode        ?? false;
$magnodesignDs24Link    = $magnodesignDs24Link    ?? '#';
$magnodesignPartnerName = $magnodesignPartnerName ?? 'Dein Partner';
?>
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title><?= $magnodesignMode ? 'Eingeladen von ' . htmlspecialchars($magnodesignPartnerName) . ' &mdash; Glulando' : 'Partner werden &mdash; Glulando' ?></title>
<link rel="icon" href="/favicon.ico">
<style>
*{box-sizing:border-box;-webkit-tap-highlight-color:transparent;margin:0;padding:0}
body{background:#0f0f0f;color:#f0ede8;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif;min-height:100vh;-webkit-font-smoothing:antialiased;line-height:1.5}
a{color:#e8c97a;text-underline-offset:3px}
img{max-width:100%;display:block}
.hdr{padding:22px 20px 0;max-width:640px;margin:0 auto;display:flex;align-items:center;gap:10px}
.logo-mark{width:36px;height:36px;background:#e8c97a;border-radius:6px;display:flex;align-items:center;justify-content:center;font-weight:900;font-size:18px;color:#0f0f0f;flex-shrink:0}
.logo-txt{font-weight:700;font-size:15px;color:#b4b4b4;letter-spacing:1px;text-transform:uppercase}
.wrap{max-width:640px;margin:0 auto;padding:0 20px}
.hero{padding:36px 0 0;text-align:center}
.hero .badge{margin-left:auto;margin-right:auto}
.hero .sub{margin-left:auto;margin-right:auto}
.badge{display:inline-flex;align-items:center;gap:6px;background:#1a1a1a;border:1px solid #2e2e2e;border-radius:20px;padding:5px 12px 5px 8px;font-size:12px;color:#e8c97a;font-weight:600;letter-spacing:.3px;margin-bottom:22px}
.badge .dot{width:7px;height:7px;background:#e8c97a;border-radius:50%;animation:pulse 1.8s ease infinite}
@keyframes pulse{0%,100%{opacity:1}50%{opacity:.4}}
h1{font-size:clamp(28px,6vw,44px);font-weight:900;line-height:1.1;letter-spacing:-.5px;color:#f0ede8;margin-bottom:14px}
h1 span{color:#e8c97a}
.sub{font-size:16px;color:#c0c0c0;line-height:1.6;max-width:520px;margin-bottom:24px}
.cd{position:relative;background:linear-gradient(135deg,#e8c97a28,#e8c97a0a);border:1px solid #e8c97a80;border-radius:14px;padding:18px 16px;margin:0 0 22px;text-align:center;box-shadow:0 0 0 1px #e8c97a25,0 8px 32px -8px #e8c97a50,0 0 48px -12px #e8c97a40;animation:cdGlow 3s ease-in-out infinite}
@keyframes cdGlow{0%,100%{box-shadow:0 0 0 1px #e8c97a25,0 8px 32px -8px #e8c97a50,0 0 48px -12px #e8c97a40}50%{box-shadow:0 0 0 1px #e8c97a60,0 8px 44px -4px #e8c97a90,0 0 68px -6px #e8c97a70}}
.cd-lbl{font-size:10.5px;font-weight:800;color:#e8c97a;letter-spacing:1.3px;text-transform:uppercase;margin-bottom:10px}
.cd-grid{display:grid;grid-template-columns:repeat(4,1fr);gap:6px;margin-bottom:10px}
.cd-c{background:#0f0f0f;border:1px solid #2e2e2e;border-radius:10px;padding:10px 4px}
.cd-c strong{display:block;font-size:22px;font-weight:900;color:#e8c97a;letter-spacing:-.5px;font-variant-numeric:tabular-nums;text-shadow:0 0 12px #e8c97a70}
.cd-c span{font-size:10px;color:#a0a0a0;text-transform:uppercase;letter-spacing:.5px;margin-top:2px;display:block;font-weight:600}
.cd-next{font-size:12.5px;color:#d0d0d0;font-weight:600;margin-top:2px}
.cd-next b{color:#e8c97a;font-weight:800}
.hero-video{position:relative;aspect-ratio:16/9;background:linear-gradient(135deg,#1a1a1a,#0f0f0f);border:1px dashed #3a3a3a;border-radius:14px;overflow:hidden;margin-bottom:16px;display:flex;align-items:center;justify-content:center;flex-direction:column;gap:10px;cursor:pointer;transition:border-color .2s}
.hero-video:hover{border-color:#e8c97a}
.hero-video.has-video{border-style:solid;border-color:#2e2e2e;cursor:default}
.hero-video.has-video iframe{position:absolute;inset:0;width:100%;height:100%;border:0;display:block}
.hero-video .play{width:58px;height:58px;border-radius:50%;background:#e8c97a;display:flex;align-items:center;justify-content:center;color:#0f0f0f;box-shadow:0 8px 24px rgba(232,201,122,.25)}
.hero-video .play::before{content:"";border-left:14px solid #0f0f0f;border-top:9px solid transparent;border-bottom:9px solid transparent;margin-left:4px}
.hero-video .cap{font-size:13px;color:#b4b4b4;font-weight:600;text-align:center;padding:0 20px}
.stats{display:grid;grid-template-columns:repeat(3,1fr);gap:1px;background:#2e2e2e;border:1px solid #2e2e2e;border-radius:14px;overflow:hidden;margin-bottom:16px}
.stat{background:#161616;padding:18px 10px;text-align:center}
.stat strong{display:block;font-size:22px;font-weight:900;color:#e8c97a;letter-spacing:-.5px}
.stat span{font-size:11px;color:#b4b4b4;margin-top:3px;display:block;line-height:1.35;font-weight:500}
.sec{padding:40px 0 0}
.sec-lbl{display:inline-block;font-size:11px;font-weight:800;color:#e8c97a;letter-spacing:1.2px;text-transform:uppercase;margin-bottom:10px}
.sec h2{font-size:clamp(22px,4.8vw,28px);font-weight:900;color:#f0ede8;margin-bottom:8px;letter-spacing:-.3px;line-height:1.2}
.sec .lead{font-size:14px;color:#b4b4b4;margin-bottom:22px;line-height:1.6}
.quote{background:linear-gradient(135deg,#e8c97a18,#e8c97a05);border:1px solid #e8c97a40;border-radius:14px;padding:28px 22px 22px;margin:36px 0 0;position:relative}
.quote::before{content:"\201C";position:absolute;top:-2px;left:14px;font-size:64px;color:#e8c97a;font-family:Georgia,serif;line-height:1;opacity:.5}
.quote p{font-size:15.5px;color:#f0ede8;line-height:1.6;font-weight:500;position:relative}
.quote p b{color:#e8c97a;font-weight:800}
.feats{display:grid;grid-template-columns:repeat(2,1fr);gap:8px;margin-bottom:22px}
.feat{background:#161616;border:1px solid #2e2e2e;border-radius:10px;padding:13px 14px}
.feat-ico{font-size:20px;margin-bottom:6px;display:block;line-height:1}
.feat b{display:block;font-size:13px;font-weight:800;color:#f0ede8;margin-bottom:2px;line-height:1.25}
.feat span{font-size:11.5px;color:#a0a0a0;line-height:1.4;display:block}
.feat.hl{grid-column:span 2;background:linear-gradient(135deg,#e8c97a20,#e8c97a08);border-color:#e8c97a60;padding:16px 18px}
.feat.hl .feat-ico{font-size:26px}
.feat.hl b{color:#e8c97a;font-size:15px;margin-bottom:5px}
.feat.hl span{color:#d0d0d0;font-size:12.5px;line-height:1.55}
.timeline{position:relative;padding-left:28px;margin-top:8px}
.timeline::before{content:"";position:absolute;left:9px;top:6px;bottom:6px;width:2px;background:linear-gradient(to bottom,#e8c97a,#e8c97a22)}
.phase{position:relative;margin-bottom:26px}
.phase:last-child{margin-bottom:0}
.phase::before{content:"";position:absolute;left:-24px;top:4px;width:14px;height:14px;border-radius:50%;background:#e8c97a;border:3px solid #0f0f0f;box-shadow:0 0 0 2px #e8c97a}
.phase-lbl{display:inline-block;font-size:10.5px;font-weight:800;color:#0f0f0f;background:#e8c97a;padding:3px 9px;border-radius:4px;letter-spacing:.5px;text-transform:uppercase;margin-bottom:6px}
.phase h3{font-size:16px;font-weight:800;color:#f0ede8;margin-bottom:4px;line-height:1.3}
.phase-items{display:flex;flex-direction:column;gap:7px}
.phase-item{display:flex;gap:9px;font-size:13px;color:#c0c0c0;line-height:1.5}
.phase-item b{color:#f0ede8;font-weight:700}
.phase-item .arr{color:#e8c97a;flex-shrink:0;font-weight:900}
.nobrainer{display:flex;flex-direction:column;gap:10px}
.nb{background:#161616;border:1px solid #2e2e2e;border-radius:12px;padding:15px 17px}
.nb h3{font-size:14.5px;font-weight:800;color:#e8c97a;margin-bottom:5px;display:flex;align-items:center;gap:8px}
.nb h3 .nb-ico{font-size:16px}
.nb p{font-size:13px;color:#c0c0c0;line-height:1.55}
.upsells{display:flex;flex-direction:column;gap:8px;margin-bottom:14px}
.upsell{background:#161616;border:1px solid #2e2e2e;border-radius:12px;padding:14px 16px;display:flex;justify-content:space-between;align-items:center;gap:12px}
.upsell-l{flex:1;min-width:0}
.upsell-l b{display:block;font-size:14px;font-weight:700;color:#f0ede8;margin-bottom:2px;line-height:1.35}
.upsell-l span{font-size:12px;color:#a0a0a0;line-height:1.4}
.upsell-r{text-align:right;flex-shrink:0;min-width:88px}
.upsell-r strong{display:block;color:#e8c97a;font-size:17px;font-weight:900;letter-spacing:-.3px}
.upsell-r em{font-size:10.5px;color:#888;font-style:normal;text-transform:uppercase;letter-spacing:.4px;display:block;margin-top:1px}
.upsell-r .vk{display:block;color:#666;font-size:11px;font-weight:500;text-decoration:line-through;margin-bottom:2px}
.upsell-sum{background:#e8c97a12;border:1px solid #e8c97a40;border-radius:12px;padding:16px 18px;text-align:center;font-size:13.5px;color:#f0ede8;font-weight:600}
.upsell-sum b{color:#e8c97a;font-size:22px;display:block;margin-top:4px;letter-spacing:-.5px}
.upsell-sum small{display:block;color:#888;font-size:11px;font-weight:500;margin-top:4px;text-transform:uppercase;letter-spacing:.5px}
.steps{display:flex;flex-direction:column;margin-bottom:24px}
.step{display:flex;gap:16px;padding:18px 0;border-bottom:1px solid #1e1e1e}
.step:last-child{border:none}
.step-num{width:32px;height:32px;border-radius:50%;border:1.5px solid #e8c97a;display:flex;align-items:center;justify-content:center;font-size:13px;font-weight:700;color:#e8c97a;flex-shrink:0;margin-top:2px}
.step h3{font-size:15px;font-weight:700;color:#f0ede8;margin-bottom:3px}
.step p{font-size:13.5px;color:#b4b4b4;line-height:1.55}
.form-wrap{background:#161616;border:1px solid #2e2e2e;border-radius:18px;padding:28px 22px;margin-bottom:32px;scroll-margin-top:20px}
.form-wrap h2{font-size:22px;font-weight:900;margin-bottom:4px}
.form-wrap .hint{font-size:13px;color:#b4b4b4;margin-bottom:22px}
.fld{margin-bottom:12px}
.fld label{display:block;font-size:12px;font-weight:600;color:#b4b4b4;margin-bottom:6px;letter-spacing:.3px;text-transform:uppercase}
.fld input{width:100%;padding:13px 14px;background:#0f0f0f;border:1px solid #2e2e2e;border-radius:10px;color:#f0ede8;font-size:15px;outline:none;transition:border-color .15s}
.fld input:focus{border-color:#e8c97a}
.fld input::placeholder{color:#555}
.btn-main{width:100%;padding:16px;background:#e8c97a;color:#0f0f0f;font-size:16px;font-weight:800;border:none;border-radius:12px;cursor:pointer;transition:opacity .15s,transform .1s;letter-spacing:.2px;margin-top:6px}
.btn-main:hover{opacity:.9}
.btn-main:active{transform:scale(.99)}
.btn-main:disabled{opacity:.4;cursor:not-allowed}
.cta-inline{display:block;width:100%;padding:14px;background:#e8c97a;color:#0f0f0f;font-size:15px;font-weight:800;border:none;border-radius:12px;cursor:pointer;text-align:center;text-decoration:none;margin-top:8px}
.err{background:#2a1212;border:1px solid #5a1a1a;color:#f8a8a8;border-radius:10px;padding:11px 14px;font-size:13px;margin-bottom:12px;display:none}
.err.show{display:block}
.result{display:none;background:#161616;border:1px solid #2e2e2e;border-radius:18px;padding:28px 22px;margin-bottom:32px}
.result.show{display:block}
.result-check{font-size:32px;margin-bottom:12px}
.result h2{font-size:22px;font-weight:900;margin-bottom:6px}
.result p{font-size:13.5px;color:#b4b4b4;margin-bottom:20px}
.link-box{background:#0f0f0f;border:1px solid #2e2e2e;border-radius:10px;padding:12px 14px;display:flex;gap:10px;align-items:center;margin-bottom:20px}
.link-box span{font-size:13px;color:#e8c97a;word-break:break-all;flex:1;font-family:monospace}
.copy-btn{background:#2e2e2e;color:#f0ede8;border:none;border-radius:7px;padding:8px 12px;font-size:12px;font-weight:600;cursor:pointer;white-space:nowrap;transition:background .15s}
.copy-btn:hover{background:#3e3e3e}
.templates h3{font-size:14px;font-weight:700;color:#c0c0c0;margin-bottom:12px;letter-spacing:.3px;text-transform:uppercase}
.tmpl{background:#0f0f0f;border:1px solid #2e2e2e;border-radius:10px;padding:14px;margin-bottom:10px}
.tmpl-hdr{display:flex;justify-content:space-between;align-items:center;margin-bottom:8px}
.tmpl-label{font-size:11px;font-weight:700;color:#e8c97a;letter-spacing:.5px;text-transform:uppercase}
.tmpl-text{font-size:13px;color:#c8c8c8;line-height:1.6;white-space:pre-wrap}
.faqs{display:flex;flex-direction:column;gap:8px;margin-bottom:32px}
.faq{background:#161616;border:1px solid #2e2e2e;border-radius:12px;overflow:hidden;transition:border-color .15s}
.faq[open]{border-color:#e8c97a40}
.faq summary{padding:15px 44px 15px 17px;font-size:14px;font-weight:700;color:#f0ede8;cursor:pointer;list-style:none;position:relative;line-height:1.4}
.faq summary::-webkit-details-marker{display:none}
.faq summary::after{content:"+";position:absolute;right:16px;top:50%;transform:translateY(-50%);font-size:24px;color:#e8c97a;font-weight:400;transition:transform .2s;line-height:1}
.faq[open] summary::after{transform:translateY(-50%) rotate(45deg)}
.faq-body{padding:0 17px 16px;font-size:13px;color:#b4b4b4;line-height:1.6}
.faq-body b{color:#e8c97a;font-weight:700}
footer{text-align:center;padding:30px 20px 50px;font-size:12.5px;color:#888;line-height:2}
footer a{margin:0 5px;color:#888}
footer a:hover{color:#e8c97a}
/* Cookie Banner */
.cookie{position:fixed;bottom:0;left:0;right:0;background:#161616;border-top:1px solid #2e2e2e;padding:18px 20px;z-index:1100;box-shadow:0 -8px 32px rgba(0,0,0,.5);display:none}
.cookie.show{display:block}
.cookie-inner{max-width:640px;margin:0 auto}
.cookie-txt{font-size:13px;color:#c0c0c0;line-height:1.55;margin-bottom:14px}
.cookie-txt a{color:#e8c97a}
.cookie-btns{display:flex;gap:8px;flex-wrap:wrap}
.cookie-btns button{padding:10px 16px;font-size:13px;font-weight:700;border:none;border-radius:8px;cursor:pointer;flex:1;min-width:80px}
.c-acc{background:#e8c97a;color:#0f0f0f}
.c-rej{background:#2e2e2e;color:#f0ede8}
.c-set{background:transparent;border:1px solid #3e3e3e!important;color:#b4b4b4;font-weight:600}
/* Cookie Settings Modal */
.cmodal{position:fixed;inset:0;background:rgba(0,0,0,.75);z-index:1200;display:none;align-items:flex-end;justify-content:center;padding:0}
.cmodal.show{display:flex}
.cmodal-card{background:#161616;border:1px solid #2e2e2e;border-radius:18px 18px 0 0;padding:28px 22px 36px;width:100%;max-width:640px;max-height:85vh;overflow-y:auto}
.cmodal-card h3{font-size:18px;font-weight:900;margin-bottom:6px;color:#f0ede8}
.cmodal-card .cm-sub{font-size:13px;color:#888;margin-bottom:22px;line-height:1.5}
.cm-row{display:flex;justify-content:space-between;align-items:center;padding:14px 0;border-bottom:1px solid #1e1e1e}
.cm-row:last-of-type{border:none}
.cm-info b{display:block;font-size:14px;font-weight:700;color:#f0ede8;margin-bottom:2px}
.cm-info span{font-size:12px;color:#888;line-height:1.4}
.cm-toggle{position:relative;width:42px;height:24px;flex-shrink:0}
.cm-toggle input{opacity:0;width:0;height:0;position:absolute}
.cm-slider{position:absolute;inset:0;background:#2e2e2e;border-radius:24px;cursor:pointer;transition:background .2s}
.cm-toggle input:checked+.cm-slider{background:#e8c97a}
.cm-slider::after{content:"";position:absolute;left:3px;top:3px;width:18px;height:18px;border-radius:50%;background:#fff;transition:transform .2s}
.cm-toggle input:checked+.cm-slider::after{transform:translateX(18px)}
.cm-toggle input:disabled+.cm-slider{opacity:.5;cursor:not-allowed}
.cmodal-btns{display:flex;gap:8px;margin-top:20px}
.cmodal-btns button{flex:1;padding:13px;font-size:14px;font-weight:700;border:none;border-radius:10px;cursor:pointer}
.cm-save{background:#e8c97a;color:#0f0f0f}
.cm-saverej{background:#2e2e2e;color:#f0ede8}
/* Toast */
.toast{position:fixed;bottom:20px;left:20px;background:#161616;border:1px solid #2e2e2e;border-radius:12px;padding:11px 14px 11px 12px;display:flex;align-items:center;gap:10px;max-width:290px;box-shadow:0 12px 32px rgba(0,0,0,.6),0 0 0 1px #e8c97a20;transform:translateX(-130%);transition:transform .45s cubic-bezier(.2,.8,.2,1),bottom .25s;z-index:90}
.toast.show{transform:translateX(0)}
.t-ico{width:30px;height:30px;background:#e8c97a;color:#0f0f0f;border-radius:50%;display:flex;align-items:center;justify-content:center;font-weight:900;flex-shrink:0;font-size:15px}
.t-txt{font-size:12.5px;color:#f0ede8;line-height:1.35;min-width:0}
.t-txt b{color:#e8c97a;font-weight:800}
.t-txt small{display:block;color:#999;font-size:10.5px;margin-top:1px;font-weight:500}
@media(min-width:600px){.cookie-btns button{flex:initial}.cmodal{align-items:center;padding:20px}.cmodal-card{border-radius:18px}}
@media(max-width:400px){.stats{grid-template-columns:1fr 1fr}.stats .stat:last-child{grid-column:span 2}h1{font-size:26px}.upsell-r strong{font-size:15px}.upsell-r{min-width:78px}.toast{left:12px;right:12px;max-width:none;bottom:12px}.cd-c strong{font-size:19px}.cookie-btns button{font-size:12px;padding:9px 10px}}
/* Gate-Overlay — cookie banner stays accessible (DSGVO) */
body.gate-on{overflow:hidden;height:100vh}
body.gate-on .hdr,body.gate-on .wrap,body.gate-on footer,body.gate-on .toast{filter:blur(8px);pointer-events:none;opacity:.35;user-select:none}
.gate{position:fixed;inset:0;background:rgba(15,15,15,.92);backdrop-filter:blur(14px);-webkit-backdrop-filter:blur(14px);z-index:1000;display:flex;align-items:center;justify-content:center;padding:20px;overflow-y:auto;animation:gateFadeIn .35s ease}
@keyframes gateFadeIn{from{opacity:0}to{opacity:1}}
.gate-card{max-width:460px;width:100%;background:#161616;border:1px solid #2e2e2e;border-radius:18px;padding:26px 22px;text-align:center;box-shadow:0 24px 60px rgba(0,0,0,.6),0 0 0 1px #e8c97a18;margin:auto}
.g-logo{width:54px;height:54px;background:#e8c97a;border-radius:12px;display:inline-flex;align-items:center;justify-content:center;font-weight:900;font-size:26px;color:#0f0f0f;margin-bottom:14px}
.gate-card h2{font-size:24px;font-weight:900;line-height:1.2;margin-bottom:10px;color:#f0ede8;letter-spacing:-.3px}
.gate-card h2 span{color:#e8c97a}
.g-sub{font-size:13.5px;color:#c0c0c0;line-height:1.55;margin-bottom:16px}
/* Gate Video Placeholder */
.gate-video{position:relative;aspect-ratio:16/9;background:linear-gradient(135deg,#1a1a1a,#0f0f0f);border:1px dashed #3a3a3a;border-radius:12px;overflow:hidden;margin-bottom:16px;display:flex;align-items:center;justify-content:center;flex-direction:column;gap:8px;cursor:pointer;transition:border-color .2s}
.gate-video:hover{border-color:#e8c97a}
.gate-video .gv-play{width:48px;height:48px;border-radius:50%;background:#e8c97a;display:flex;align-items:center;justify-content:center;box-shadow:0 6px 20px rgba(232,201,122,.25)}
.gate-video .gv-play::before{content:"";border-left:12px solid #0f0f0f;border-top:8px solid transparent;border-bottom:8px solid transparent;margin-left:3px}
.gate-video .gv-cap{font-size:12px;color:#b4b4b4;font-weight:600;text-align:center;padding:0 12px;line-height:1.35}
.gate-video .gv-cap span{opacity:.6;font-weight:400}
.gate-steps{text-align:left;background:#0f0f0f;border:1px solid #2e2e2e;border-radius:12px;padding:12px 14px;margin-bottom:16px}
.gate-step{display:flex;gap:11px;align-items:flex-start;padding:7px 0;font-size:12.5px;color:#b4b4b4;line-height:1.5}
.gate-step b{color:#f0ede8;display:block;margin-bottom:1px;font-size:13px;font-weight:700}
.gate-step-num{width:20px;height:20px;border-radius:50%;background:#e8c97a;color:#0f0f0f;font-size:11px;font-weight:900;display:flex;align-items:center;justify-content:center;flex-shrink:0;margin-top:2px}
.gate-btn{display:block;width:100%;padding:15px;background:#e8c97a;color:#0f0f0f;font-size:15px;font-weight:800;border:none;border-radius:12px;cursor:pointer;text-decoration:none;text-align:center;letter-spacing:.2px;transition:opacity .15s}
.gate-btn:hover{opacity:.9}
/* Gate Footer — Legal links always accessible */
.gate-footer{margin-top:18px;padding-top:16px;border-top:1px solid #2a2a2a;font-size:11.5px;color:#888;line-height:1.8}
.gate-footer a{color:#888;margin:0 5px;text-decoration:underline;text-decoration-color:#3a3a3a;text-underline-offset:2px}
.gate-footer a:hover{color:#e8c97a;text-decoration-color:#e8c97a}
</style>
</head>
<body<?= $magnodesignMode ? ' class="gate-prep"' : '' ?>>

<?php if ($magnodesignMode): ?>
<div class="gate" id="gate" style="display:none">
  <div class="gate-card">
    <div class="g-logo">G</div>
    <h2>Werde Affiliate-Partner.<br><span>30% Provision &mdash; lebenslang.</span></h2>
    <p class="g-sub">Verkn&uuml;pfe dich in 30&nbsp;Sekunden mit Digistore24 &mdash; dann schalten wir dir die komplette Partnerseite frei.</p>

    <div class="gate-video">
      <div class="gv-play"></div>
      <div class="gv-cap">Glulando in 90 Sekunden<br><span>(Demo-Video folgt vor Launch)</span></div>
    </div>

    <div class="gate-steps">
      <div class="gate-step"><div class="gate-step-num">1</div><div><b>Klick auf den Button unten</b>&Ouml;ffnet Digistore24 im neuen Tab. Einloggen (oder kostenlos registrieren) &mdash; fertig.</div></div>
      <div class="gate-step"><div class="gate-step-num">2</div><div><b>Zur&uuml;ck zu dieser Seite</b>Die komplette Partnerseite wird automatisch freigeschaltet.</div></div>
    </div>

    <a href="<?= htmlspecialchars($magnodesignDs24Link) ?>" target="_blank" rel="noopener" class="gate-btn" onclick="unlockGate()">Jetzt bei Digistore24 verkn&uuml;pfen &rarr;</a>

    <div class="gate-footer">
      &copy; <?= date('Y') ?> glulando.de &middot;
      <a href="/legal/impressum" target="_blank" rel="noopener">Impressum</a> &middot;
      <a href="/legal/datenschutz" target="_blank" rel="noopener">Datenschutz</a> &middot;
      <a href="/legal/agb" target="_blank" rel="noopener">AGB</a>
    </div>
  </div>
</div>
<script>
(function(){
  try{
    if(localStorage.getItem('magnodesign_unlocked')==='1')return;
    document.body.classList.add('gate-on');
    var g=document.getElementById('gate');if(g)g.style.display='flex';
  }catch(e){}
})();
function unlockGate(){
  try{localStorage.setItem('magnodesign_unlocked','1');}catch(e){}
  var g=document.getElementById('gate');
  if(g){g.style.transition='opacity .3s';g.style.opacity='0';setTimeout(function(){g.style.display='none';document.body.classList.remove('gate-on');},320);}
}
</script>
<?php endif; ?>

<div class="hdr">
  <div class="logo-mark">G</div>
  <span class="logo-txt">Glulando &mdash; Partner</span>
</div>

<div class="wrap">

<div class="hero">
  <div class="badge"><span class="dot"></span> 8 Launches &middot; Deine First-ID z&auml;hlt f&uuml;r alle</div>
  <h1>Verdiene <span>30%</span> &mdash; &uuml;ber 8 Launches. Auf Lebenszeit.</h1>
  <p class="sub">Schick deine Kontakte in die kostenlose Community. Die KI-Agents &uuml;bernehmen Kommentieren, Coaching &amp; Closing. Deine ID bleibt f&uuml;r immer im System.</p>

  <div class="cd" id="cd">
    <div class="cd-lbl">N&auml;chster Launch in</div>
    <div class="cd-grid">
      <div class="cd-c"><strong id="cdD">00</strong><span>Tage</span></div>
      <div class="cd-c"><strong id="cdH">00</strong><span>Std</span></div>
      <div class="cd-c"><strong id="cdM">00</strong><span>Min</span></div>
      <div class="cd-c"><strong id="cdS">00</strong><span>Sek</span></div>
    </div>
    <div class="cd-next" id="cdNext">&nbsp;</div>
  </div>

  <div class="stats">
    <div class="stat"><strong>30%</strong><span>Provision<br>je Verkauf</span></div>
    <div class="stat"><strong>8</strong><span>Launch-Zyklen<br>&uuml;ber 2 Jahre</span></div>
    <div class="stat"><strong>First-ID</strong><span>Lifetime &mdash;<br>kein Last-Cookie</span></div>
  </div>

  <div class="hero-video" style="margin-bottom:20px">
    <div class="play"></div>
    <div class="cap">Glulando in 90 Sekunden<br><span style="opacity:.6;font-weight:400">(Demo-Video folgt vor Launch)</span></div>
  </div>

  <a href="#form" class="cta-inline">Jetzt Partner-Link sichern &rarr;</a>
</div>

<div class="quote">
  <p>Wir verkaufen kein Tool &mdash; <b>wir bauen ein Imperium.</b> Du schickst die Leads in unsere kostenlose Community &mdash; unsere KI-Agents &uuml;bernehmen das Nurturing, das Coaching und das Closing. <b>Deine ID bleibt f&uuml;r immer im System gespeichert.</b></p>
</div>

<div class="sec">
  <span class="sec-lbl">Was im Paket steckt</span>
  <h2>11 Features. Ein Imperium.</h2>
  <p class="lead">Das bekommt der K&auml;ufer nach dem Kauf wirklich &mdash; kein Vaporware, alles live:</p>
  <div class="hero-video has-video">
    <iframe src="https://www.youtube-nocookie.com/embed/gzL2IvlEads?rel=0&amp;playsinline=1&amp;modestbranding=1" loading="lazy" referrerpolicy="strict-origin-when-cross-origin" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share" allowfullscreen title="Glulando Feature-Walkthrough"></iframe>
  </div>
  <div class="feats">
    <div class="feat hl">
      <span class="feat-ico">&#127873;</span>
      <b>Member-empfiehlt-Member &mdash; viraler Multiplikator</b>
      <span>Jeder Kunde hat ein eingebautes Empfehlungsprogramm: Members sammeln Punkte und schalten damit Premium-Kurse frei. F&uuml;r dich: mehr aktive Community = mehr Upsells = mehr Provision &mdash; automatisch.</span>
    </div>
    <div class="feat"><span class="feat-ico">&#127912;</span><b>Page Builder</b><span>Drag &amp; Drop, 18+ Elemente</span></div>
    <div class="feat"><span class="feat-ico">&#128260;</span><b>Funnel Builder</b><span>Komplette Sales-Funnels</span></div>
    <div class="feat"><span class="feat-ico">&#128203;</span><b>SmartCRM</b><span>KI-Lead-Scoring &amp; Pipeline</span></div>
    <div class="feat"><span class="feat-ico">&#129504;</span><b>KI-Experten pro Nische</b><span>15+ Branchen</span></div>
    <div class="feat"><span class="feat-ico">&#128101;</span><b>Gruppencoaching-Agent</b><span>KI moderiert 24/7</span></div>
    <div class="feat"><span class="feat-ico">&#10024;</span><b>ContentFlow</b><span>KI-Content-Kalender</span></div>
    <div class="feat"><span class="feat-ico">&#9889;</span><b>KI-Kurs-Autopilot</b><span>Videokurse in Minuten</span></div>
    <div class="feat"><span class="feat-ico">&#127984;</span><b>Lounge-Funnel</b><span>Exklusive Community-Phase</span></div>
    <div class="feat"><span class="feat-ico">&#127909;</span><b>Webinar &amp; VSL Wizard</b><span>Automatisch mit KI</span></div>
    <div class="feat"><span class="feat-ico">&#127942;</span><b>Gamification</b><span>Punkte, Badges, Levels</span></div>
  </div>
</div>

<div class="sec">
  <span class="sec-lbl">Launch-Kalender &mdash; 8 Drops, alle 3 Monate &middot; jeweils 20:00 Uhr</span>
  <h2>Die Evolution des Online-Business.</h2>
  <p class="lead">Einmal werben &mdash; und bei <strong style="color:#e8c97a">jedem neuen Launch</strong> erneut mitverdienen. Das kommt wirklich:</p>
  <div class="timeline">
    <div class="phase"><span class="phase-lbl">11. Juni 2026 &middot; 20:00</span><h3>Launch #1 &mdash; Genesis</h3><div class="phase-items"><div class="phase-item"><span class="arr">&#128266;</span><span><b>Community mit KI Coach Unterstützung</b></span></div><div class="phase-item"><span class="arr">&#129302;</span><span><b>KI-Coach</b> der 24/ deine Produkte verkauft</span></div><div class="phase-item"><span class="arr">&#127891;</span><span><b>Video-Kurse erstellen mit KI</b></span></div><div class="phase-item"><span class="arr">&#128640;</span><span><b>Onboarding-Flow</b></span></div><div class="phase-item"><span class="arr">&#128287;</span><span><b>Support-System mit KI Unterstützung- arbeitet 24/ für dich</b></span></div><div class="phase-item"><span class="arr">&#128203;</span><span><b>Tägliche Analyse für dich, was ist passiert in deiner Community über den Tag</b></span></div><div class="phase-item"><span class="arr">&#128197;</span><span><b>Tägliche Pushnachrichten für dich als Admin und auch für deine Community Member</b></span></div><div class="phase-item"><span class="arr">&#128188;</span><span><b>KI-Experten mit deinem Wissen</b></span></div><div class="phase-item"><span class="arr">&#128218;</span><span><b>Unlimitierte Ki Community erstellen</b></span></div><div class="phase-item"><span class="arr">&#128200;</span><span><b>Analytics</b></span></div><div class="phase-item"><span class="arr">&#127942;</span><span><b>Gamification und internes Empfehlungsprogramm für maximalen Community Wachstum</b></span></div><div class="phase-item"><span class="arr">&#128081;</span><span><b>Lifetime-Zugang statt Abo</b></span></div></div></div>
    <div class="phase"><span class="phase-lbl">11. September 2026 &middot; 20:00</span><h3>Launch #2 &mdash; Sales &amp; Video</h3><div class="phase-items"><div class="phase-item"><span class="arr">&#127916;</span><span><b>VSL-Builder mit KI Unterstützung - in 5 Minuten fertigen VSL haben</b></span></div><div class="phase-item"><span class="arr">&#128225;</span><span><b>Webinare erstellen mit KI plus KI Chatbot</b></span></div></div></div>
    <div class="phase"><span class="phase-lbl">11. Dezember 2026 &middot; 20:00</span><h3>Launch #3 &mdash; Builder Suite</h3><div class="phase-items"><div class="phase-item"><span class="arr">&#127912;</span><span><b>Landing Page Builder mit KI Funktionen</b></span></div><div class="phase-item"><span class="arr">&#128260;</span><span><b>Funnel Builder 3.0 mit vielen KI Funktionen</b></span></div></div></div>
    <div class="phase"><span class="phase-lbl">11. M&auml;rz 2027 &middot; 20:00</span><h3>Launch #4 &mdash; Voice &amp; Content</h3><div class="phase-items"><div class="phase-item"><span class="arr">&#9742;&#65039;</span><span><b>KI-Telefonie</b></span></div><div class="phase-item"><span class="arr">&#128241;</span><span><b>ContentFlow</b></span></div></div></div>
    <div class="phase"><span class="phase-lbl">11. Juni 2027 &middot; 20:00</span><h3>Launch #5 &mdash; Coaching Power</h3><div class="phase-items"><div class="phase-item"><span class="arr">&#128101;</span><span><b>1:1-Coaching</b></span></div><div class="phase-item"><span class="arr">&#128107;</span><span><b>Gruppen-Coaching mit KI Unterstützung und Voice Cloning</b></span></div><div class="phase-item"><span class="arr">&#129303;</span><span><b>Buddy-System</b></span></div></div></div>
    <div class="phase"><span class="phase-lbl">11. September 2027 &middot; 20:00</span><h3>Launch #6 &mdash; Autopilot</h3><div class="phase-items"><div class="phase-item"><span class="arr">&#127909;</span><span><b>KI-Avatar Studio</b></span></div><div class="phase-item"><span class="arr">&#128760;</span><span><b>Auto-Pilot Mode</b></span></div><div class="phase-item"><span class="arr">&#127908;</span><span><b>Coach-Voice-Clone-System</b></span></div><div class="phase-item"><span class="arr">&#11088;</span><span><b>Premium-Coach-Profil</b></span></div></div></div>
    <div class="phase"><span class="phase-lbl">11. Dezember 2027 &middot; 20:00</span><h3>Launch #7 &mdash; Growth Engine</h3><div class="phase-items"><div class="phase-item"><span class="arr">&#129504;</span><span><b>Done-For-You Funnel AI</b></span></div><div class="phase-item"><span class="arr">&#129309;</span><span><b>Affiliate-System</b></span></div><div class="phase-item"><span class="arr">&#128276;</span><span><b>Push-Nachrichten Ki System</b></span></div><div class="phase-item"><span class="arr">&#128200;</span><span><b>Launch-Content-System</b></span></div></div></div>
    <div class="phase"><span class="phase-lbl">11. M&auml;rz 2028 &middot; 20:00</span><h3>Launch #8 &mdash; Finale</h3><div class="phase-items"><div class="phase-item"><span class="arr">&#127909;</span><span><b>Webinar Reels-Autopilot</b></span></div><div class="phase-item"><span class="arr">&#128187;</span><span><b>Member-Landing-Pages</b></span></div></div></div>
  </div>
</div>

<div class="sec">
  <span class="sec-lbl">Warum ein No-Brainer</span>
  <h2>5 Gr&uuml;nde, die den Unterschied machen.</h2>
  <div class="nobrainer">
    <div class="nb"><h3><span class="nb-ico">&#128274;</span>Kein Last-Cookie</h3><p>Wer den Lead zuerst bringt, beh&auml;lt ihn. Deine Provision ist sicher.</p></div>
    <div class="nb"><h3><span class="nb-ico">&#128293;</span>Lounge statt Webinar</h3><p>H&ouml;here Abschlussquoten durch sanftes Hei&szlig;machen.</p></div>
    <div class="nb"><h3><span class="nb-ico">&#128640;</span>8 Launch-Zyklen</h3><p>Einmal werben &mdash; &uuml;ber 2 Jahre bei jedem Feature-Upgrade erneut mitverdienen.</p></div>
    <div class="nb"><h3><span class="nb-ico">&#129302;</span>KI-Closing</h3><p>Die Agents &uuml;bernehmen das Follow-up f&uuml;r dich.</p></div>
    <div class="nb"><h3><span class="nb-ico">&#127919;</span>First-Mover Markt</h3><p>Der deutsche Markt hat so etwas noch nicht gesehen.</p></div>
  </div>
</div>

<div class="sec">
  <span class="sec-lbl">Deine Provisionen im Funnel</span>
  <h2>Hauptkauf + 4 Upsells.</h2>
  <p class="lead">Jeder K&auml;ufer durchl&auml;uft den Funnel. Du bekommst <strong style="color:#e8c97a">30% auf jeden Abschluss</strong>:</p>
  <div class="upsells">
    <div class="upsell"><div class="upsell-l"><b>Hauptkauf &mdash; Glulando Starter</b><span>Lifetime-Zugang zur Plattform</span></div><div class="upsell-r"><span class="vk">599&euro;</span><strong>179,70&euro;</strong><em>f&uuml;r dich</em></div></div>
    <div class="upsell"><div class="upsell-l"><b>Upsell 1 &mdash; Wissens-Datenbank</b><span>RAG-System</span></div><div class="upsell-r"><span class="vk">189&euro;</span><strong>56,70&euro;</strong><em>f&uuml;r dich</em></div></div>
    <div class="upsell"><div class="upsell-l"><b>Upsell 2 &mdash; KI-Verkaufsagent</b><span>Verkauft 24/7</span></div><div class="upsell-r"><span class="vk">297&euro;</span><strong>89,10&euro;</strong><em>f&uuml;r dich</em></div></div>
    <div class="upsell"><div class="upsell-l"><b>Upsell 3 &mdash; Unlimitierte Communities</b><span>Beliebig viele Communities</span></div><div class="upsell-r"><span class="vk">397&euro;</span><strong>119,10&euro;</strong><em>f&uuml;r dich</em></div></div>
    <div class="upsell"><div class="upsell-l"><b>Upsell 4 &mdash; Auto-Upgrades Lifetime</b><span>Alle zuk&uuml;nftigen Funktionen</span></div><div class="upsell-r"><span class="vk">497&euro;</span><strong>149,10&euro;</strong><em>f&uuml;r dich</em></div></div>
  </div>
  <div class="upsell-sum">M&ouml;gliche Provision pro K&auml;ufer<b>593,70&euro;</b><small>bei vollem Funnel-Abschluss &middot; aus 1.979&euro; Verkaufspreis</small></div>
</div>

<div class="sec">
  <span class="sec-lbl">So einfach</span>
  <h2>In 3 Schritten zu deiner Provision.</h2>
  <div class="steps" style="margin-top:16px">
    <div class="step"><div class="step-num">1</div><div><h3>Digistore24-ID eintragen</h3><p>Einmal Partner-ID hinterlegen &mdash; wer sich &uuml;ber deinen Link anmeldet, geh&ouml;rt dir dauerhaft.</p></div></div>
    <div class="step"><div class="step-num">2</div><div><h3>Link teilen &mdash; fertige Texte</h3><p>Du bekommst WhatsApp-, Story- und E-Mail-Texte.</p></div></div>
    <div class="step"><div class="step-num">3</div><div><h3>Wir pitchen &mdash; du kassierst</h3><p>Deine Kontakte treten bei. Wir verkaufen. Digistore24 zahlt automatisch aus.</p></div></div>
  </div>
</div>

<div class="form-wrap" id="form">
  <h2>Jetzt Affiliate-Link sichern</h2>
  <p class="hint">Nur einmal eintragen &mdash; deine ID ist ab sofort aktiv.</p>
  <div class="err" id="errBox"></div>
  <div class="fld"><label>Vorname</label><input type="text" id="fname" placeholder="Max" autocomplete="given-name"></div>
  <div class="fld"><label>E-Mail</label><input type="email" id="femail" placeholder="max@beispiel.de" autocomplete="email"></div>
  <div class="fld"><label>Deine Digistore24-ID</label><input type="text" id="fdsid" placeholder="z.B. maxmuster123" autocomplete="off" spellcheck="false" autocapitalize="none"></div>
  <button class="btn-main" id="submitBtn" onclick="doSubmit()">Meinen Partner-Link generieren &rarr;</button>
</div>

<div class="result" id="resultWrap">
  <div class="result-check">&#10003;</div>
  <h2>Dein Link ist aktiv!</h2>
  <p>Deine ID wurde gespeichert. Teile jetzt deinen pers&ouml;nlichen Link:</p>
  <div class="link-box"><span id="generatedLink"></span><button class="copy-btn" onclick="copyLink()">Kopieren</button></div>
  <div class="templates">
    <h3>Fertige Texte zum Teilen</h3>
    <div class="tmpl"><div class="tmpl-hdr"><span class="tmpl-label">&#128241; WhatsApp</span><button class="copy-btn" onclick="copyTmpl(0)">Kopieren</button></div><div class="tmpl-text" id="t0"></div></div>
    <div class="tmpl"><div class="tmpl-hdr"><span class="tmpl-label">&#128247; Story / Post</span><button class="copy-btn" onclick="copyTmpl(1)">Kopieren</button></div><div class="tmpl-text" id="t1"></div></div>
    <div class="tmpl"><div class="tmpl-hdr"><span class="tmpl-label">&#9993; E-Mail</span><button class="copy-btn" onclick="copyTmpl(2)">Kopieren</button></div><div class="tmpl-text" id="t2"></div></div>
  </div>
</div>

<div class="sec" style="padding-top:0">
  <span class="sec-lbl">Antworten</span>
  <h2>H&auml;ufige Fragen.</h2>
  <div class="faqs">
    <details class="faq"><summary>Was kostet mich die Partnerschaft?</summary><div class="faq-body"><b>Nichts.</b> Keine Geb&uuml;hr, kein Abo, kein Mindestumsatz.</div></details>
    <details class="faq"><summary>Wie funktioniert das First-ID-Tracking?</summary><div class="faq-body">Deine <b>Digistore24-ID wird dauerhaft mit dem Nutzer verkn&uuml;pft</b> &mdash; nicht in einem Cookie.</div></details>
    <details class="faq"><summary>Wann werde ich ausgezahlt?</summary><div class="faq-body">Auszahlungen laufen direkt &uuml;ber <b>Digistore24</b>.</div></details>
    <details class="faq"><summary>Was verdiene ich pro Kunde?</summary><div class="faq-body"><b>30% auf jeden Abschluss</b>. Maximum: <b>593,70&euro;</b> pro Kunde.</div></details>
    <details class="faq"><summary>Muss ich selbst verkaufen?</summary><div class="faq-body">Nein. Die KI-Agents &uuml;bernehmen Nurturing, Coaching und Closing.</div></details>
    <details class="faq"><summary>Was passiert mit meinen Daten?</summary><div class="faq-body">DSGVO-konform, Server in Deutschland. Details: <a href="/legal/datenschutz">Datenschutz</a>.</div></details>
    <details class="faq"><summary>Ab wann kann ich starten?</summary><div class="faq-body"><b>Sofort.</b> Deine ID ist ab der Anmeldung aktiv.</div></details>
  </div>
</div>

</div>

<footer>
  &copy; <?= date('Y') ?> glulando.de &mdash;
  <a href="/legal/impressum">Impressum</a> &middot;
  <a href="/legal/datenschutz">Datenschutz</a> &middot;
  <a href="/legal/agb">AGB</a> &middot;
  <a href="#" onclick="showCookie();return false">Cookies</a>
</footer>

<!-- Cookie Banner -->
<div class="cookie" id="cookieBar">
  <div class="cookie-inner">
    <p class="cookie-txt">Wir nutzen technisch notwendige Cookies f&uuml;r den Betrieb der Seite. Mit deiner Zustimmung k&ouml;nnen wir auch optionale Analyse-Cookies setzen. <a href="/legal/datenschutz" target="_blank">Mehr erfahren</a></p>
    <div class="cookie-btns">
      <button class="c-acc" onclick="cookieChoice('all')">Alle akzeptieren</button>
      <button class="c-rej" onclick="cookieChoice('essential')">Nur notwendige</button>
      <button class="c-set" onclick="showCookieSettings()">Einstellungen</button>
    </div>
  </div>
</div>

<!-- Cookie Settings Modal -->
<div class="cmodal" id="cookieModal">
  <div class="cmodal-card">
    <h3>Cookie-Einstellungen</h3>
    <p class="cm-sub">W&auml;hle, welche Cookies du zulassen m&ouml;chtest. Technisch notwendige Cookies sind immer aktiv.</p>
    <div class="cm-row">
      <div class="cm-info"><b>Notwendige Cookies</b><span>Session, Sicherheit &mdash; immer aktiv</span></div>
      <label class="cm-toggle"><input type="checkbox" checked disabled><span class="cm-slider"></span></label>
    </div>
    <div class="cm-row">
      <div class="cm-info"><b>Analyse-Cookies</b><span>Anonyme Nutzungsstatistiken</span></div>
      <label class="cm-toggle"><input type="checkbox" id="ckAnalytics"><span class="cm-slider"></span></label>
    </div>
    <div class="cm-row">
      <div class="cm-info"><b>Marketing-Cookies</b><span>Personalisierte Inhalte und Retargeting</span></div>
      <label class="cm-toggle"><input type="checkbox" id="ckMarketing"><span class="cm-slider"></span></label>
    </div>
    <div class="cmodal-btns">
      <button class="cm-saverej" onclick="cookieChoice('essential')">Nur notwendige</button>
      <button class="cm-save" onclick="saveCustomCookies()">Auswahl speichern</button>
    </div>
  </div>
</div>

<div class="toast" id="toast">
  <div class="t-ico">&#10003;</div>
  <div class="t-txt"><b id="tName">Max</b> aus <span id="tCity">Berlin</span><small>gerade als Partner aktiviert</small></div>
</div>

<script>
var LAUNCHES=[
  {d:'2026-06-11T20:00:00+02:00',n:'Launch #1 &mdash; Genesis'},
  {d:'2026-09-11T20:00:00+02:00',n:'Launch #2 &mdash; Sales &amp; Video'},
  {d:'2026-12-11T20:00:00+01:00',n:'Launch #3 &mdash; Builder Suite'},
  {d:'2027-03-11T20:00:00+01:00',n:'Launch #4 &mdash; Voice &amp; Content'},
  {d:'2027-06-11T20:00:00+02:00',n:'Launch #5 &mdash; Coaching Power'},
  {d:'2027-09-11T20:00:00+02:00',n:'Launch #6 &mdash; Autopilot'},
  {d:'2027-12-11T20:00:00+01:00',n:'Launch #7 &mdash; Growth Engine'},
  {d:'2028-03-11T20:00:00+01:00',n:'Launch #8 &mdash; Finale'}
];
function pad(x){return x<10?'0'+x:''+x;}
function tick(){
  var now=new Date(),nxt=null;
  for(var i=0;i<LAUNCHES.length;i++){if(new Date(LAUNCHES[i].d)>now){nxt=LAUNCHES[i];break;}}
  if(!nxt){var cd=document.getElementById('cd');if(cd)cd.style.display='none';return;}
  var diff=new Date(nxt.d)-now;
  var d=Math.floor(diff/86400000),h=Math.floor((diff%86400000)/3600000),m=Math.floor((diff%3600000)/60000),s=Math.floor((diff%60000)/1000);
  var el;
  if(el=document.getElementById('cdD'))el.textContent=pad(d);
  if(el=document.getElementById('cdH'))el.textContent=pad(h);
  if(el=document.getElementById('cdM'))el.textContent=pad(m);
  if(el=document.getElementById('cdS'))el.textContent=pad(s);
  var dt=new Date(nxt.d);
  if(el=document.getElementById('cdNext'))el.innerHTML=nxt.n+' &middot; <b>'+pad(dt.getDate())+'.'+pad(dt.getMonth()+1)+'.'+dt.getFullYear()+' &middot; 20:00 Uhr</b>';
}
tick();setInterval(tick,1000);

var NAMES=['Sandra','Markus','Julia','Thomas','Lisa','Michael','Anna','Stefan','Nicole','Daniel','Jessica','Andreas','Sabine','Philipp','Carolin','Tobias','Christian'];
var CITIES=['Berlin','M\u00fcnchen','Hamburg','K\u00f6ln','Frankfurt','Stuttgart','Wien','Z\u00fcrich','D\u00fcsseldorf','Leipzig','Dresden','Bremen','N\u00fcrnberg'];
function showToast(){
  var t=document.getElementById('toast');if(!t)return;
  if(document.body.classList.contains('gate-on'))return;
  document.getElementById('tName').textContent=NAMES[Math.floor(Math.random()*NAMES.length)];
  document.getElementById('tCity').textContent=CITIES[Math.floor(Math.random()*CITIES.length)];
  t.className='toast show';setTimeout(function(){t.className='toast';},5200);
}
function loopToast(){showToast();setTimeout(loopToast,22000+Math.random()*18000);}
setTimeout(loopToast,9500);

// Cookie logic
function showCookie(){document.getElementById('cookieBar').className='cookie show';}
function hideCookie(){document.getElementById('cookieBar').className='cookie';}
function showCookieSettings(){hideCookie();document.getElementById('cookieModal').className='cmodal show';}
function hideCookieModal(){document.getElementById('cookieModal').className='cmodal';}
function cookieChoice(val){
  try{localStorage.setItem('gl_cookie',val);}catch(e){}
  hideCookie();hideCookieModal();
}
function saveCustomCookies(){
  var analytics=document.getElementById('ckAnalytics').checked;
  var marketing=document.getElementById('ckMarketing').checked;
  var val=analytics&&marketing?'all':analytics?'analytics':'essential';
  cookieChoice(val);
}
(function(){
  try{if(!localStorage.getItem('gl_cookie'))setTimeout(showCookie,800);}catch(e){}
})();

// Form logic
var partnerLink='';
function doSubmit(){
  var name=document.getElementById('fname').value.trim();
  var email=document.getElementById('femail').value.trim();
  var dsid=document.getElementById('fdsid').value.trim().toLowerCase().replace(/\s+/g,'');
  document.getElementById('errBox').className='err';
  if(!name)return showErr('Bitte Vornamen eingeben.');
  if(!email||!email.includes('@'))return showErr('Bitte g\u00fcltige E-Mail eingeben.');
  if(!dsid||dsid.length<3)return showErr('Bitte Digistore24-ID eingeben (mind. 3 Zeichen).');
  var btn=document.getElementById('submitBtn');
  btn.disabled=true;btn.textContent='Wird gespeichert\u2026';
  fetch('/api/v1/affiliate/preregister',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({name:name,email:email,digistore_id:dsid})})
    .then(function(r){return r.json();}).then(function(d){
      if(!d.success){showErr((d.data&&d.data.message)||d.message||'Fehler.');btn.disabled=false;btn.textContent='Meinen Partner-Link generieren \u2192';return;}
      showResult(name,dsid,d.data.promo_link);
    }).catch(function(){showErr('Verbindungsfehler.');btn.disabled=false;btn.textContent='Meinen Partner-Link generieren \u2192';});
}
function showErr(msg){var e=document.getElementById('errBox');e.textContent=msg;e.className='err show';}
function showResult(name,dsid,link){
  partnerLink=link;
  document.getElementById('generatedLink').textContent=link;
  document.getElementById('form').style.display='none';
  var t0='Hey,\n\nich wollte dir kurz was zeigen \u2014 ich bin gerade einer Community beigetreten, die wirklich anders ist.\n\nKostenlos reinschauen:\n'+link+'\n\nLohnt sich. \uD83D\uDE09';
  var t1='\uD83D\uDC49 Einfach mal reinschauen. Kostenlos.\n\n'+link;
  var t2='Betreff: Kurze Empfehlung von mir\n\nHallo,\n\nich m\u00f6chte dir kurz eine Community empfehlen.\n\nEinfach kostenfrei reinschnuppern:\n'+link+'\n\nViele Gr\u00fc\u00dfe,\n'+name;
  document.getElementById('t0').textContent=t0;document.getElementById('t1').textContent=t1;document.getElementById('t2').textContent=t2;
  window._tmpls=[t0,t1,t2];
  document.getElementById('resultWrap').className='result show';
  document.getElementById('resultWrap').scrollIntoView({behavior:'smooth'});
}
function copyLink(){navigator.clipboard.writeText(partnerLink).then(function(){alert('Link kopiert!');});}
function copyTmpl(i){navigator.clipboard.writeText(window._tmpls[i]).then(function(){alert('Text kopiert!');});}
</script>
</body>
</html>
