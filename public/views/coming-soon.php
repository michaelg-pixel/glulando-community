<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>glulando — Hier passiert was in Kürze</title>
    <meta name="description" content="glulando — Die KI-Community-Plattform für Coaches, Influencer und Online-Marketer. Coming Soon.">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            background: linear-gradient(135deg, #0f0f1a 0%, #1a1a2e 50%, #16213e 100%);
            color: #fff;
            padding: 24px;
            overflow: hidden;
        }
        .container {
            text-align: center;
            max-width: 520px;
            width: 100%;
            position: relative;
            z-index: 1;
        }
        .logo {
            font-size: 2.5rem;
            font-weight: 800;
            letter-spacing: -1px;
            margin-bottom: 12px;
            background: linear-gradient(135deg, #667eea, #764ba2);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
        }
        .tagline {
            font-size: 1.5rem;
            font-weight: 600;
            margin-bottom: 8px;
            line-height: 1.3;
        }
        .sub {
            color: rgba(255,255,255,0.6);
            font-size: 1rem;
            line-height: 1.6;
            margin-bottom: 32px;
        }
        .badge {
            display: inline-block;
            padding: 8px 20px;
            border-radius: 50px;
            border: 1px solid rgba(102, 126, 234, 0.4);
            background: rgba(102, 126, 234, 0.1);
            color: #a5b4fc;
            font-size: 0.85rem;
            font-weight: 500;
            letter-spacing: 0.5px;
        }
        .glow {
            position: fixed;
            width: 300px;
            height: 300px;
            border-radius: 50%;
            filter: blur(120px);
            opacity: 0.15;
            pointer-events: none;
        }
        .glow-1 { background: #667eea; top: -100px; right: -100px; }
        .glow-2 { background: #764ba2; bottom: -100px; left: -100px; }
        footer { position: fixed; bottom: 0; left: 0; right: 0; text-align: center; padding: 16px; font-size: 12px; color: rgba(255,255,255,0.3); z-index: 2; }
        footer a { color: rgba(255,255,255,0.4); text-decoration: none; margin: 0 6px; }
        footer a:hover { color: rgba(255,255,255,0.7); }
        @media (max-width: 480px) {
            .logo { font-size: 2rem; }
            .tagline { font-size: 1.2rem; }
            .sub { font-size: 0.9rem; }
        }
    </style>
</head>
<body>
    <div class="glow glow-1"></div>
    <div class="glow glow-2"></div>
    <div class="container">
        <div class="logo">glulando</div>
        <div class="tagline">Hier passiert was in Kürze.</div>
        <p class="sub">Die KI-Community-Plattform für Coaches, Influencer und Online-Marketer.</p>
        <div class="badge">🚀 Coming Soon</div>
    </div>
    <footer>
        <a href="/legal/impressum">Impressum</a>
        <a href="/legal/datenschutz">Datenschutz</a>
        <a href="/legal/agb">AGB</a>
        <a href="/partner">Partner werden</a>
    </footer>
</body>
</html>
