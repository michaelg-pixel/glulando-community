<?php
http_response_code(503);
header('Content-Type: text/html; charset=UTF-8');
header('Retry-After: 3600');
header('Cache-Control: no-store, no-cache, must-revalidate');
?><!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="robots" content="noindex, nofollow">
<title>Wartungsmodus · glulando</title>
<link rel="icon" href="/assets/img/favicon.png">
<style>
*{margin:0;padding:0;box-sizing:border-box}
html,body{height:100%}
body{
  font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif;
  background:#0a0a0f;color:#fff;overflow:hidden;
  display:flex;align-items:center;justify-content:center;
  min-height:100vh;padding:24px;
  background-image:radial-gradient(circle at 20% 30%,rgba(124,58,237,0.25),transparent 50%),
                   radial-gradient(circle at 80% 70%,rgba(59,130,246,0.2),transparent 50%);
}
.container{max-width:480px;width:100%;text-align:center;position:relative;z-index:2}
.logo{
  display:inline-flex;align-items:center;justify-content:center;
  width:72px;height:72px;border-radius:18px;
  background:linear-gradient(135deg,#7c3aed,#3b82f6);
  margin-bottom:32px;font-size:32px;
  box-shadow:0 10px 40px rgba(124,58,237,0.4);
}
.icon-wrap{
  position:relative;display:inline-block;margin-bottom:24px;
}
.gear{
  width:80px;height:80px;
  animation:spin 4s linear infinite;
}
@keyframes spin{from{transform:rotate(0)}to{transform:rotate(360deg)}}
h1{
  font-size:28px;font-weight:700;margin-bottom:16px;
  background:linear-gradient(135deg,#fff,#a78bfa);
  -webkit-background-clip:text;-webkit-text-fill-color:transparent;
  background-clip:text;line-height:1.2;
}
p{
  font-size:16px;line-height:1.6;color:#94a3b8;margin-bottom:8px;
}
p.lead{color:#cbd5e1;margin-bottom:24px}
.status{
  display:inline-flex;align-items:center;gap:8px;
  padding:10px 18px;border-radius:999px;
  background:rgba(124,58,237,0.15);
  border:1px solid rgba(124,58,237,0.3);
  font-size:13px;font-weight:500;margin-top:24px;
}
.dot{
  width:8px;height:8px;border-radius:50%;
  background:#a78bfa;animation:pulse 1.5s ease-in-out infinite;
}
@keyframes pulse{
  0%,100%{opacity:1;transform:scale(1)}
  50%{opacity:0.5;transform:scale(1.3)}
}
.footer{
  margin-top:40px;padding-top:24px;
  border-top:1px solid rgba(255,255,255,0.08);
  font-size:13px;color:#64748b;
}
.footer a{color:#a78bfa;text-decoration:none}
.footer a:hover{text-decoration:underline}
@media (max-width:480px){
  h1{font-size:24px}
  p{font-size:15px}
  .logo{width:64px;height:64px}
  .gear{width:64px;height:64px}
}
</style>
</head>
<body>
<div class="container">
  <div class="logo">G</div>
  <div class="icon-wrap">
    <svg class="gear" viewBox="0 0 24 24" fill="none" stroke="url(#g)" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
      <defs>
        <linearGradient id="g" x1="0" y1="0" x2="1" y2="1">
          <stop offset="0%" stop-color="#a78bfa"/>
          <stop offset="100%" stop-color="#60a5fa"/>
        </linearGradient>
      </defs>
      <path d="M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6Z"/>
      <path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 1 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 1 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 1 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 1 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1Z"/>
    </svg>
  </div>
  <h1>Wir sind gleich für dich da</h1>
  <p class="lead">glulando wird gerade aktualisiert.</p>
  <p>In wenigen Minuten geht's weiter — vielen Dank für deine Geduld.</p>
  <div class="status">
    <span class="dot"></span>
    <span>Wartungsarbeiten laufen</span>
  </div>
  <div class="footer">
    Bei dringenden Fragen: <a href="mailto:support@glulando.de">support@glulando.de</a>
  </div>
</div>
</body>
</html>
