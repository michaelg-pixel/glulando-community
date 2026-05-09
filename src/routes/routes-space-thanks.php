<?php
/**
 * glulando — Space Thank-You Route v1.3
 * v1.3: CTA fuehrt jetzt auf /dashboard?openSpace={id} (WhatsApp-Shell mit
 *       Auto-Open) statt auf die alte Standalone-Page /spaces/{id}.
 *       Damit landet der Kunde nach DS24-Kauf direkt im richtigen Layout
 *       inkl. Sidebar (Channels/Spaces) und Widgets — nicht in einer
 *       isolierten Space-View ohne Navigation.
 *       Hook in der Shell: community-wa-open-space-from-url.js
 * v1.2: + Legal-Footer (Impressum, Datenschutz, AGB) — Plattform-Defaults via /legal/{type}.
 *       + Logo onerror-Fallback (kein gebrochenes Bild bei fehlender Datei).
 *       + Logo nur rendern wenn Datei tatsächlich existiert.
 * v1.1: FIX Router v2.3 uebergibt IMMER ein $params-Array.
 * v1.0: Public HTML-Seite für DS24 Thank-You-URL nach Space-Kauf.
 *
 * URL: https://{subdomain}.glulando.de/danke/space/{slug}
 */
return function ($router) {

    $router->get('/danke/space/{slug}', function (array $params) {
        $slug = (string)($params['slug'] ?? '');
        $webappId = $GLOBALS['webapp_id'] ?? null;

        if (!$webappId) {
            http_response_code(404);
            header('Content-Type: text/html; charset=utf-8');
            echo '<!doctype html><meta charset="utf-8"><title>404</title><body style="font-family:system-ui;text-align:center;padding:60px">Community nicht gefunden.</body>';
            return;
        }

        if ($slug === '') {
            http_response_code(404);
            header('Content-Type: text/html; charset=utf-8');
            echo '<!doctype html><meta charset="utf-8"><title>404</title><body style="font-family:system-ui;text-align:center;padding:60px">Space nicht angegeben.</body>';
            return;
        }

        $db = \Glulando\Core\Database::getInstance();
        $space = $db->queryOne(
            "SELECT s.id, s.name, s.slug, s.description, s.icon, s.image_url,
                    s.access_type, s.price_eur, s.price_interval, s.digistore_product_id,
                    w.name AS community_name, w.primary_color, w.logo_url
             FROM community_spaces s
             JOIN webapps w ON w.id = s.webapp_id
             WHERE s.slug = ? AND s.webapp_id = ? AND IFNULL(s.is_archived,0) = 0",
            [$slug, $webappId]
        );

        if (!$space) {
            http_response_code(404);
            header('Content-Type: text/html; charset=utf-8');
            echo '<!doctype html><meta charset="utf-8"><title>404</title><body style="font-family:system-ui;text-align:center;padding:60px">Space nicht gefunden.</body>';
            return;
        }

        $color    = $space->primary_color ?: '#10B981';
        $name     = htmlspecialchars($space->name, ENT_QUOTES, 'UTF-8');
        $cName    = htmlspecialchars($space->community_name ?: 'Community', ENT_QUOTES, 'UTF-8');
        // v1.3: WhatsApp-Shell + Auto-Open statt alte Standalone-Page
        $spaceUrl = '/dashboard?openSpace=' . (int)$space->id;
        $price    = number_format((float)$space->price_eur, 2, ',', '.') . ' €';
        $intvLbl  = $space->price_interval === 'monthly' ? '/Monat'
                  : ($space->price_interval === 'yearly' ? '/Jahr' : ' einmalig');

        // v1.2: Logo nur wenn Datei tatsächlich existiert (vermeidet gebrochene img-Tags)
        $logoUrl = '';
        if (!empty($space->logo_url)) {
            $candidate = $space->logo_url;
            if (str_starts_with($candidate, '/uploads/')) {
                $absPath = __DIR__ . '/../../public' . $candidate;
                if (is_file($absPath)) {
                    $logoUrl = htmlspecialchars($candidate, ENT_QUOTES, 'UTF-8');
                }
            } elseif (preg_match('#^https?://#i', $candidate)) {
                $logoUrl = htmlspecialchars($candidate, ENT_QUOTES, 'UTF-8');
            }
        }

        header('Content-Type: text/html; charset=utf-8');
        ?>
<!doctype html>
<html lang="de">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title>Vielen Dank — <?= $name ?></title>
<style>
*{box-sizing:border-box;margin:0;padding:0}
html,body{min-height:100%;background:linear-gradient(180deg,#f8fafc 0%,#fff 60%);font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',sans-serif;color:#1e293b;-webkit-font-smoothing:antialiased}
.wrap{min-height:100vh;display:flex;flex-direction:column;align-items:center;justify-content:center;padding:32px 20px;text-align:center}
.brand{display:flex;flex-direction:column;align-items:center;gap:8px;margin-bottom:28px}
.brand img{max-width:120px;max-height:60px;object-fit:contain}
.brand-name{font-size:14px;font-weight:600;color:#475569;letter-spacing:.2px}
.check{width:80px;height:80px;border-radius:50%;background:<?= $color ?>;display:flex;align-items:center;justify-content:center;margin-bottom:24px;box-shadow:0 8px 24px <?= $color ?>33}
.check svg{width:40px;height:40px;color:#fff}
h1{font-size:clamp(24px,5vw,34px);font-weight:800;margin-bottom:12px;line-height:1.2}
.lead{font-size:17px;color:#64748b;margin-bottom:8px;max-width:520px}
.space-card{background:#fff;border:1px solid #e2e8f0;border-radius:16px;padding:20px;margin:28px 0;max-width:440px;width:100%;display:flex;align-items:center;gap:14px;text-align:left;box-shadow:0 2px 12px rgba(0,0,0,.04)}
.space-icon{width:56px;height:56px;border-radius:14px;background:#f1f5f9;display:flex;align-items:center;justify-content:center;font-size:24px;flex-shrink:0;overflow:hidden;filter:grayscale(1);opacity:.85;color:#64748b}
.space-icon img{width:100%;height:100%;object-fit:cover;filter:none;opacity:1}
.space-meta{flex:1;min-width:0}
.space-name{font-weight:700;font-size:16px;margin-bottom:4px}
.space-price{font-size:13px;color:#64748b}
.cta{display:inline-flex;align-items:center;gap:8px;background:<?= $color ?>;color:#fff;padding:14px 28px;border-radius:12px;text-decoration:none;font-weight:700;font-size:15px;transition:transform .15s,box-shadow .15s;box-shadow:0 4px 14px <?= $color ?>40;border:none;cursor:pointer}
.cta:hover{transform:translateY(-1px);box-shadow:0 6px 20px <?= $color ?>55}
.cta svg{width:16px;height:16px}
.ds24{margin-top:32px;padding:14px 18px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;font-size:12px;color:#64748b;max-width:440px;display:flex;align-items:center;gap:10px;line-height:1.5;text-align:left}
.ds24-icon{flex-shrink:0;width:20px;height:20px;color:#94a3b8}
.foot{margin-top:32px;padding-top:18px;border-top:1px solid #e2e8f0;width:100%;max-width:440px;display:flex;flex-direction:column;align-items:center;gap:10px}
.foot-name{font-size:12px;color:#94a3b8}
.foot-legal{display:flex;align-items:center;gap:14px;flex-wrap:wrap;justify-content:center}
.foot-legal a{font-size:12px;color:#64748b;text-decoration:none;transition:color .15s}
.foot-legal a:hover{color:<?= $color ?>}
.foot-legal .sep{color:#cbd5e1;font-size:12px}
@media(max-width:480px){.wrap{padding:24px 16px}.space-card{padding:16px}.space-icon{width:48px;height:48px;font-size:20px}.foot-legal{gap:10px}}
</style>
</head>
<body>
<div class="wrap">
    <div class="brand">
        <?php if ($logoUrl): ?>
            <img src="<?= $logoUrl ?>" alt="<?= $cName ?>" onerror="this.style.display='none';">
        <?php endif; ?>
        <div class="brand-name"><?= $cName ?></div>
    </div>
    <div class="check">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
    </div>
    <h1>Vielen Dank für deinen Kauf!</h1>
    <p class="lead">Dein Zugang zu <strong><?= $name ?></strong> ist jetzt freigeschaltet.</p>
    <div class="space-card">
        <div class="space-icon"><?php
            if ($space->image_url) {
                echo '<img src="' . htmlspecialchars($space->image_url, ENT_QUOTES, 'UTF-8') . '" alt="" onerror="this.style.display=\'none\';this.parentNode.innerHTML=\'&#128172;\';">';
            } else {
                echo $space->icon ?: '&#128172;';
            }
        ?></div>
        <div class="space-meta">
            <div class="space-name"><?= $name ?></div>
            <div class="space-price"><?= $price ?><?= $intvLbl ?></div>
        </div>
    </div>
    <a href="<?= $spaceUrl ?>" class="cta">
        Jetzt zum Space
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="5" y1="12" x2="19" y2="12"/><polyline points="12 5 19 12 12 19"/></svg>
    </a>
    <div class="ds24">
        <svg class="ds24-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>
        <span>Die Abbuchung erfolgt durch <strong>Digistore24 GmbH</strong>. Du erhältst die Rechnung per E-Mail.</span>
    </div>
    <div class="foot">
        <div class="foot-legal">
            <a href="/legal/impressum">Impressum</a>
            <span class="sep">·</span>
            <a href="/legal/datenschutz">Datenschutz</a>
            <span class="sep">·</span>
            <a href="/legal/agb">AGB</a>
        </div>
        <div class="foot-name"><?= $cName ?></div>
    </div>
</div>
</body>
</html>
        <?php
    });

};
