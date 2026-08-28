<?php
/**
 * glulando — Standalone Zugangs-Seite v2.8
 * Keine SPA, kein 500-Script-Overhead. Laedt in Millisekunden.
 *
 * v2.8 28.08.2026: EINLADUNG ZEIGT DEN WERBER, NICHT DEN BETREIBER.
 *   Der Chip im Header war fest auf webapps.logo_url gesetzt — bewarb ein
 *   Mitglied das Angebot ueber seinen Empfehlungslink, stand ueber
 *   "{Vorname} hat dich eingeladen" trotzdem das Foto des Community-
 *   Betreibers. Jetzt wird users.avatar_url des Werbers mitgeladen und
 *   bevorzugt angezeigt (rund, wie ein Profilbild). Fallback-Kette:
 *   Avatar -> Community-Logo -> kein Chip. Betrifft ausschliesslich die
 *   Einladungsansicht; die normale Zugangsansicht bleibt beim Logo.
 *
 * v2.7 22.08.2026: + ZIEL-SPACE. Steht ?openSpace={id} in der URL (z.B. der
 *   Link unter einem YouTube-Video, der in einen bestimmten Space fuehren
 *   soll), wird die Zahl beim Anfordern als open_space mitgeschickt.
 *   MagicLinkController v1.5 merkt sie serverseitig am Konto vor
 *   (users.signup_open_space) und liefert sie beim Einloesen als
 *   redirect_to zurueck — auch dann, wenn der Mail-Link in einem anderen
 *   Browser geoeffnet wird (Gmail-/Instagram-Webview), wo localStorage und
 *   damit der bisherige Weg /dashboard?openSpace= verloren gehen.
 *   Nur eine reine Ziffernfolge wird uebergeben, nie ein Pfad. safeTarget()
 *   bleibt unveraendert und laesst weiterhin ausschliesslich relative
 *   In-App-Pfade durch.
 *
 * v2.6.1 15.08.2026: Header sichtbar aufgewertet — die Tenant-Primaerfarbe
 *   ist bei vielen Communities ein neutrales Dunkelgrau (#1f2937), darin ging
 *   der weisse Glow aus v2.6 unter. Jetzt zwei farbige Akzent-Verlaeufe
 *   (Emerald oben links, Indigo unten rechts), groessere Headline, Logo-Chip
 *   in der Einladungsansicht, Verlauf ueber dem Produktbild, Label ueber den
 *   Bullets. Reine Darstellung, keine Logikaenderung.
 *
 * v2.6 15.08.2026 LANDESEITE-POLISH (nur Einladungsansicht, Logik unveraendert):
 *   - Die Einladungsansicht wird jetzt SERVERSEITIG gerendert (kein Spinner-
 *     Flackern / Layout-Shift mehr). Das JS bindet nur noch die Klicks.
 *   - Sticky-CTA am unteren Rand, sobald der Haupt-Button aus dem Blick
 *     scrollt (IntersectionObserver, Fallback: Bar bleibt aus).
 *   - Kompakterer Header (mobil), engere Bullets.
 *   - Preis als gruenes Badge statt Fliesstext.
 *   - Social Proof: echte Mitgliederzahl, nur ab $socialMin Mitgliedern.
 *     Keine geschoenten/erfundenen Zahlen (UWG).
 *   Turnstile-, Magic-Link- und Referral-Logik sind unangetastet.
 *
 * v2.5.1 15.08.2026 BUGFIX: v2.5 hat das Cookie gl_ref als Quelle fuer die
 *   Einladungs-Erkennung akzeptiert. Dieses Cookie setzt
 *   AffiliateController::trackClick beim Klick auf /ref/{code} und es bleibt
 *   30 TAGE auf .glulando.de liegen. Folge: JEDER spaetere Aufruf von
 *   /verify-email — also auch der ganz normale Login und der Abmelden-Weg —
 *   zeigte die Geschenk-Landeseite statt des Formulars.
 *   Das Cookie dient der spaeteren ZUORDNUNG des Werbers (trackReferral),
 *   nicht der Anzeige. Als Anzeige-Quelle zaehlt jetzt ausschliesslich der
 *   Parameter der aktuellen URL: ?ref_code= (nach der Magic-Link-Umleitung)
 *   oder ?ref= (Direktaufruf). Ohne Parameter -> unveraendertes Formular.
 *
 * v2.5 15.08.2026: EINLADUNGS-LANDESEITE (Badge, Produktbox, Bullets, CTA).
 * v2.4 08.08.2026: + Rechts-Footer ueber LegalLinksHelper (§ 5 DDG).
 * v2.3 07.08.2026: + Link "Mit Passwort anmelden" (-> /login?pw=1).
 * v2.2 07.08.2026: FIX "Sicherheitspruefung fehlgeschlagen" (Turnstile).
 * v2.1 07.08.2026: + Einladungs-Hinweis (?ref_code=…).
 * v2.0 07.08.2026: MAGIC LINK (Token einloesen / Zugang anfordern / Code).
 * v1.1 12.06.2026: + redirect_to-Auswertung (Plugin-Kurs -> Player).
 * v1.0: Initial.
 */

// Ab wie vielen ECHTEN Mitgliedern die Zahl als Social Proof taugt.
$socialMin = 50;

// Branding aus aktuellem Tenant
$brandColor = '#6366f1';
$brandName = 'Community';
$logoUrl = '';
$wid = (int)($GLOBALS['webapp_id'] ?? 0);
$db = null;
try {
    $db = \Glulando\Core\Database::getInstance();
    if ($wid) {
        $b = $db->queryOne("SELECT name, logo_url, primary_color FROM webapps WHERE id = ?", [$wid]);
        if ($b) {
            $brandName = $b->name ?: $brandName;
            $logoUrl = $b->logo_url ?: '';
            $brandColor = $b->primary_color ?: $brandColor;
        }
    }
} catch (\Throwable $e) {}

// v2.4: Pflichtlinks des jeweiligen Community-Betreibers (aus legal_pages).
$legalHtml = '';
$urlAgb = '';
$urlDs  = '';
try {
    $legalHtml = \Glulando\Helpers\LegalLinksHelper::html($wid);
    $urlAgb    = \Glulando\Helpers\LegalLinksHelper::url($wid, 'agb');
    $urlDs     = \Glulando\Helpers\LegalLinksHelper::url($wid, 'datenschutz');
} catch (\Throwable $e) {}

// v2.2: Turnstile nur einbinden, wenn wirklich konfiguriert.
$turnstileKey = '';
try {
    if (\Glulando\Services\TurnstileVerifier::isEnabled()) {
        $turnstileKey = \Glulando\Services\TurnstileVerifier::siteKey();
    }
} catch (\Throwable $e) {}

/**
 * v2.5 / v2.5.1: Einladung + Willkommensgeschenk serverseitig aufloesen.
 * Quelle ist AUSSCHLIESSLICH ?ref_code= / ?ref= der aktuellen URL —
 * bewusst NICHT das 30-Tage-Cookie gl_ref (siehe Bug v2.5).
 * Datensparsam: nur Vorname + Profilbild des Werbers und die Geschenk-
 * Anzeige, sonst nichts (keine E-Mail, keine IDs).
 * Fail-safe: bei jedem Problem bleibt $invite null -> bisheriges Verhalten.
 */
$invite = null;
$inviteWid = $wid;
try {
    $rawCode = $_GET['ref_code'] ?? ($_GET['ref'] ?? '');
    $rawCode = is_string($rawCode) ? trim($rawCode) : '';
    if ($rawCode !== '' && preg_match('/^[a-zA-Z0-9_\-]{3,100}$/', $rawCode)) {
        $db = $db ?: \Glulando\Core\Database::getInstance();
        $row = $db->queryOne(
            "SELECT a.webapp_id, a.welcome_gift_ref, u.first_name, u.name, u.avatar_url
               FROM affiliates a
               JOIN users u ON u.id = a.user_id
              WHERE a.promo_code = ? AND a.status = 'active'
              LIMIT 1",
            [$rawCode]
        );
        if ($row) {
            $first = trim((string)($row->first_name ?? ''));
            if ($first === '') $first = trim(explode(' ', (string)($row->name ?? ''))[0]);

            // v2.8: Profilbild des Werbers. Nur relative Uploads oder https —
            // ein manipulierter Wert soll kein fremdes Ziel einbinden koennen.
            $av = trim((string)($row->avatar_url ?? ''));
            if ($av !== '' && !preg_match('#^(/uploads/|https://)#i', $av)) $av = '';

            $giftWid = (int)($row->webapp_id ?: $wid);
            $inviteWid = $giftWid;
            $gift = \Glulando\Services\ReferralGiftService::sanitizeChoice(
                $giftWid,
                is_string($row->welcome_gift_ref ?? null) ? $row->welcome_gift_ref : null
            );

            $invite = [
                'name'   => $first !== '' ? $first : null,
                'avatar' => $av !== '' ? $av : null,
                'gift' => $gift ? [
                    'type'  => $gift['type'],
                    'title' => $gift['title'],
                    'label' => \Glulando\Services\ReferralGiftService::label($gift),
                    'image' => $gift['image'] ?: null,
                    'icon'  => $gift['icon'],
                    'value' => $gift['value_eur'] ?? null,
                ] : null,
            ];
        }
    }
} catch (\Throwable $e) {
    $invite = null;
}

// v2.6: Echte Mitgliederzahl (nur als Social Proof ab $socialMin).
$memberCount = 0;
if ($invite && $db) {
    try {
        $mc = $db->queryOne(
            "SELECT COUNT(*) AS n FROM user_community_memberships WHERE webapp_id = ?",
            [$inviteWid]
        );
        $memberCount = (int)($mc->n ?? 0);
    } catch (\Throwable $e) { $memberCount = 0; }
}

/**
 * v2.6: Einladungsansicht serverseitig bauen (kein Spinner-Flackern).
 * Nur wenn KEIN Magic-Token in der URL steht — mit Token wird sofort
 * eingeloest und die Ansicht waere ohnehin nur ein Aufblitzen.
 */
$invHdr = '';
$invBody = '';
$showInvite = $invite && empty($_GET['token']);
if ($showInvite) {
    $g = $invite['gift'];
    $who = $invite['name'];

    if ($g && ($g['type'] ?? '') === 'preview') {
        $h1 = 'Schau kostenlos rein';
        $sub = 'Ein echter Einblick in den Kurs — ohne Kosten, ohne Abo.';
        $bullets = [
            'Sofortiger Zugang zu den Gratis-Lektionen',
            'Kompletter Kursaufbau sichtbar',
            'Zugang zu ' . $brandName,
            'Kein Passwort nötig — Anmeldung per Link',
        ];
    } elseif ($g) {
        $h1 = 'Dein Geschenk wartet';
        $sub = 'Trag deine E-Mail ein und schalte es sofort frei.';
        $bullets = [
            'Geschenk direkt nach der Bestätigung freigeschaltet',
            'Voller Zugang zu ' . $brandName,
            'Kein Abo, keine versteckten Kosten',
            'Kein Passwort nötig — Anmeldung per Link',
        ];
    } else {
        $h1 = 'Du bist eingeladen';
        $sub = 'Trag deine E-Mail ein — mehr brauchst du nicht.';
        $bullets = [
            'Austausch mit anderen Mitgliedern',
            'Inhalte und Kurse im Mitgliederbereich',
            'Kein Abo, keine versteckten Kosten',
            'Kein Passwort nötig — Anmeldung per Link',
        ];
    }

    $badge = $who ? (htmlspecialchars($who) . ' hat dich eingeladen') : 'Du wurdest eingeladen';

    // v2.8: Bild des WERBERS zuerst — er wirbt, nicht der Betreiber.
    // Fallback-Kette: Avatar (rund) -> Community-Logo (eckig) -> kein Chip.
    $chipSrc = $invite['avatar'] ?: $logoUrl;
    $chipCls = $invite['avatar'] ? 'hdr-chip hdr-chip-av' : 'hdr-chip';
    $chip = $chipSrc
        ? '<img class="' . $chipCls . '" src="' . htmlspecialchars($chipSrc) . '" alt="" loading="eager">'
        : '';

    $invHdr = $chip .
        '<div class="hdr-badge"><span>&#127881;</span><span>' . $badge . '</span></div>'
      . '<h1>' . htmlspecialchars($h1) . '</h1>'
      . '<div class="hdr-sub">' . htmlspecialchars($sub) . '</div>';

    $pbox = '';
    if ($g) {
        $media = !empty($g['image'])
            ? '<img src="' . htmlspecialchars($g['image']) . '" alt="" loading="eager">'
            : '<span class="pbox-ico">' . htmlspecialchars($g['icon'] ?: '🎁') . '</span>';
        $valEur = isset($g['value']) ? (float)$g['value'] : 0;
        $price = $valEur > 0
            ? '<s>' . number_format($valEur, 2, ',', '.') . ' €</s><b>Für dich 0 €</b>'
            : '<b>Für dich kostenlos</b>';
        $pbox =
            '<div class="pbox">'
          .   '<div class="pbox-media">' . $media
          .     '<span class="pbox-tag">Dein Geschenk</span>'
          .   '</div>'
          .   '<div class="pbox-in">'
          .     '<div class="pbox-t">' . htmlspecialchars($g['title']) . '</div>'
          .     (!empty($g['label']) ? '<div class="pbox-s">' . htmlspecialchars($g['label']) . '</div>' : '')
          .     '<div class="pbox-p">' . $price . '</div>'
          .   '</div>'
          . '</div>';
    }

    $lis = '';
    foreach ($bullets as $b) {
        $lis .= '<li><span class="chk">&#10003;</span><span>' . htmlspecialchars($b) . '</span></li>';
    }

    $social = ($memberCount >= $socialMin)
        ? '<p class="social">&#128101; Bereits <strong>' . number_format($memberCount, 0, ',', '.')
          . '</strong> Mitglieder dabei</p>'
        : '';

    $invBody =
        $pbox
      . '<p class="blabel">Das bekommst du</p>'
      . '<ul class="blist">' . $lis . '</ul>'
      . '<div class="trust">&#128274; Anmeldung per E-Mail-Link. Kein Passwort, kein Abo. '
      . 'Du kannst dich jederzeit wieder abmelden.</div>'
      . '<button class="btn btn-cta" id="inv-go">Jetzt kostenlos sichern</button>'
      . '<p class="hint hint-cta">Dauert unter einer Minute</p>'
      . $social
      . '<button class="link link-skip" id="inv-skip">Ich habe schon ein Konto</button>';
}

header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate');
?><!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex, nofollow">
<title>Zugang — <?= htmlspecialchars($brandName) ?></title>
<link rel="icon" type="image/svg+xml" href="/assets/favicon.svg">
<?php if ($turnstileKey): ?>
<script>
/* Stub MUSS vor dem async geladenen Cloudflare-Script stehen. */
window.glTsInit = function(){ window.__glTsReady = 1; if (window.__glTsMount) window.__glTsMount(); };
</script>
<script src="https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit&amp;onload=glTsInit" async defer></script>
<?php endif; ?>
<style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
body{font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif;background:linear-gradient(135deg,#0f172a 0%,#1e293b 100%);min-height:100vh;display:flex;align-items:center;justify-content:center;padding:16px;color:#1e293b}
body.gl-sticky{padding-bottom:84px}
.card{max-width:440px;width:100%;background:#fff;border-radius:22px;box-shadow:0 25px 60px rgba(0,0,0,.35),0 0 0 1px rgba(255,255,255,.07);overflow:hidden;animation:slide .4s cubic-bezier(.16,1,.3,1)}
@keyframes slide{from{transform:translateY(20px);opacity:0}to{transform:none;opacity:1}}
.hdr{position:relative;background:linear-gradient(135deg,<?= $brandColor ?>,<?= $brandColor ?>cc);padding:24px 22px;text-align:center;color:#fff}
.hdr::after{content:'';position:absolute;inset:0;pointer-events:none;background:radial-gradient(85% 70% at 15% -15%,rgba(16,185,129,.42),rgba(16,185,129,0) 62%),radial-gradient(70% 60% at 95% 110%,rgba(99,102,241,.30),rgba(99,102,241,0) 60%)}
.hdr>*{position:relative;z-index:1}
.hdr-chip{width:44px;height:44px;border-radius:12px;object-fit:cover;margin:0 auto 10px;display:block;border:1.5px solid rgba(255,255,255,.35);box-shadow:0 4px 14px rgba(0,0,0,.3)}
.hdr-chip-av{width:52px;height:52px;border-radius:50%;border:2px solid rgba(255,255,255,.55)}
.hdr-logo{width:56px;height:56px;border-radius:14px;object-fit:cover;margin:0 auto 12px;display:block;border:2px solid rgba(255,255,255,.3)}
.hdr-ico{font-size:42px;margin-bottom:8px;line-height:1}
.hdr h1{font-size:25px;font-weight:800;margin:0;line-height:1.2;letter-spacing:-.6px;text-shadow:0 1px 12px rgba(0,0,0,.25)}
.hdr .hdr-sub{font-size:13px;opacity:.88;margin:7px auto 0;line-height:1.45;max-width:290px}
.hdr .hdr-badge{display:inline-flex;align-items:center;gap:6px;background:rgba(255,255,255,.18);border:1px solid rgba(255,255,255,.28);border-radius:999px;padding:5px 11px;font-size:11.5px;font-weight:700;margin-bottom:10px}
.body{padding:22px 20px 24px;text-align:center}
.spinner{width:42px;height:42px;border:3px solid #e2e8f0;border-top-color:<?= $brandColor ?>;border-radius:50%;animation:spin .8s linear infinite;margin:0 auto 16px}
@keyframes spin{to{transform:rotate(360deg)}}
.body p{color:#64748b;font-size:14px;line-height:1.6;margin-bottom:12px}
.body h2{font-size:19px;margin-bottom:8px;color:#1e293b}
.field{width:100%;padding:15px 16px;font-size:16px;border:1.5px solid #e2e8f0;border-radius:12px;outline:none;transition:border-color .2s;-webkit-appearance:none}
.field:focus{border-color:<?= $brandColor ?>}
.field.code{text-align:center;font-family:monospace;font-size:26px;letter-spacing:8px;font-weight:700}
.hint{font-size:12px;line-height:1.5;color:#94a3b8;margin:14px 0 0}
.hint a{color:#64748b}
.hint-cta{margin-top:9px}
.invite{background:#f5f3ff;border:1.5px solid #ddd6fe;border-radius:12px;padding:12px 14px;font-size:13px;color:#5b21b6;margin-bottom:16px;line-height:1.5}
.ok{background:#f0fdf4;border:1.5px solid #bbf7d0;border-radius:12px;padding:14px;font-size:13px;color:#166534;margin-top:16px;text-align:left}
.coursebox{background:#eef2ff;border:1.5px solid #c7d2fe;border-radius:12px;padding:14px;font-size:13px;color:#3730a3;margin-top:16px}
.err{background:#fef2f2;border:1.5px solid #fecaca;border-radius:12px;padding:14px;font-size:13px;color:#991b1b;margin:16px 0;text-align:left}
.btn{display:block;width:100%;background:<?= $brandColor ?>;color:#fff;border:none;border-radius:12px;padding:15px 24px;font-size:16px;font-weight:600;cursor:pointer;margin-top:14px;text-decoration:none;transition:transform .15s,opacity .15s}
.btn:active{transform:scale(.98)}
.btn:disabled{opacity:.55;cursor:not-allowed}
.btn-cta{background:linear-gradient(135deg,#10b981,#059669);font-weight:800;padding:17px 24px;box-shadow:0 8px 20px rgba(16,185,129,.28)}
.link{display:inline-block;margin-top:16px;color:<?= $brandColor ?>;font-size:13px;text-decoration:none;cursor:pointer;background:none;border:none;font-family:inherit}
.link-skip{font-size:12px;opacity:.75;margin-top:12px}
.social{font-size:12.5px;color:#64748b;margin:10px 0 0}
.social strong{color:#334155}
.ftr{text-align:center;padding:16px 24px 18px;font-size:12px;color:#94a3b8;border-top:1px solid #f1f5f9;line-height:1.5}
.ftr-legal{display:block;margin-top:8px}
.ftr-legal a{display:inline-block;color:#94a3b8;text-decoration:none;padding:4px 2px}
.ftr-legal a:hover{color:#64748b;text-decoration:underline}
.ts{margin-top:14px;display:flex;justify-content:center;min-height:0}
.hp{position:absolute;left:-9999px;width:1px;height:1px;opacity:0}
/* Einladungs-Landeseite */
.pbox{border:1.5px solid #e2e8f0;border-radius:14px;overflow:hidden;text-align:left;margin:0 0 14px;background:#fff}
.pbox-media{position:relative;width:100%;aspect-ratio:16/9;background:linear-gradient(135deg,#1e293b,#334155);display:flex;align-items:center;justify-content:center}
.pbox-media img{width:100%;height:100%;object-fit:cover;display:block}
.pbox-media::after{content:'';position:absolute;inset:auto 0 0 0;height:38%;background:linear-gradient(180deg,rgba(15,23,42,0),rgba(15,23,42,.35));pointer-events:none}
.pbox-ico{font-size:42px;line-height:1}
.pbox-tag{position:absolute;top:9px;left:9px;background:#10b981;color:#fff;font-size:9.5px;font-weight:800;letter-spacing:.5px;text-transform:uppercase;padding:5px 9px;border-radius:6px;box-shadow:0 2px 8px rgba(0,0,0,.25);z-index:2}
.pbox-in{padding:12px 14px 13px}
.pbox-t{font-weight:700;font-size:15px;line-height:1.35;color:#0f172a}
.pbox-s{font-size:12.5px;color:#64748b;margin-top:3px;line-height:1.4}
.pbox-p{display:flex;align-items:center;gap:8px;margin-top:9px}
.pbox-p s{color:#94a3b8;font-size:12.5px}
.pbox-p b{background:#ecfdf5;border:1px solid #a7f3d0;color:#047857;font-size:12.5px;font-weight:800;padding:4px 10px;border-radius:999px;white-space:nowrap}
.blabel{text-align:left;font-size:10.5px;font-weight:800;letter-spacing:.9px;text-transform:uppercase;color:#94a3b8;margin:0 0 9px}
.blist{list-style:none;text-align:left;margin:0;padding:0}
.blist li{display:flex;align-items:flex-start;gap:9px;margin-bottom:8px;font-size:13px;line-height:1.4;color:#334155}
.blist li:last-child{margin-bottom:0}
.blist .chk{flex-shrink:0;width:17px;height:17px;border-radius:50%;background:#dcfce7;color:#16a34a;display:flex;align-items:center;justify-content:center;font-size:10px;font-weight:800;margin-top:1px}
.trust{margin-top:12px;padding:10px 12px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;font-size:11.5px;color:#64748b;line-height:1.45;text-align:left}
/* Sticky-CTA */
.sticky{position:fixed;left:0;right:0;bottom:0;z-index:50;background:rgba(255,255,255,.97);border-top:1px solid #e2e8f0;box-shadow:0 -6px 20px rgba(0,0,0,.18);padding:10px 16px calc(10px + env(safe-area-inset-bottom,0px));transform:translateY(130%);transition:transform .25s cubic-bezier(.16,1,.3,1)}
.sticky.on{transform:none}
.sticky-in{max-width:440px;margin:0 auto}
.sticky .btn{margin-top:0;padding:15px 20px}
@media (min-width:480px){.hdr{padding:28px 24px}.hdr h1{font-size:27px}.body{padding:26px 24px}}
</style>
</head>
<body>
<div class="card">
  <div class="hdr" id="hdr">
    <?php if ($invHdr): ?>
      <?= $invHdr ?>
    <?php else: ?>
      <?php if ($logoUrl): ?>
        <img class="hdr-logo" src="<?= htmlspecialchars($logoUrl) ?>" alt="">
      <?php else: ?>
        <div class="hdr-ico">&#9993;&#65039;</div>
      <?php endif; ?>
      <h1 id="hdr-title">Dein Zugang</h1>
    <?php endif; ?>
  </div>
  <div class="body" id="body">
    <?php if ($invBody): ?>
      <?= $invBody ?>
    <?php else: ?>
      <div class="spinner"></div>
      <p>Einen Moment&hellip;</p>
    <?php endif; ?>
  </div>
  <div class="ftr">
    &#128274; <?= htmlspecialchars($brandName) ?>
    <?php if ($legalHtml): ?><span class="ftr-legal"><?= $legalHtml ?></span><?php endif; ?>
  </div>
</div>
<?php if ($invBody): ?>
<div class="sticky" id="sticky">
  <div class="sticky-in">
    <button class="btn btn-cta" id="sticky-go">Jetzt kostenlos sichern</button>
  </div>
</div>
<?php endif; ?>

<script>
(function(){
  var BRAND = <?= json_encode($brandName, JSON_UNESCAPED_UNICODE) ?>;
  var TS_KEY = <?= json_encode($turnstileKey) ?>;
  var L_AGB = <?= json_encode($urlAgb) ?>;
  var L_DS = <?= json_encode($urlDs) ?>;
  var INVITE = <?= json_encode($invite, JSON_UNESCAPED_UNICODE) ?>;
  var tsToken = '';
  var tsWidget = null;
  var p = new URLSearchParams(location.search);
  var token = p.get('token') || '';
  var email = p.get('email') || '';
  var body = document.getElementById('body');
  var hdr = document.getElementById('hdr');

  /* v2.7: Ziel-Space aus der Kampagnen-URL. Nur eine reine Ziffernfolge —
     alles andere wird verworfen. Der Server prueft zusaetzlich, ob der
     Space in dieser Community existiert und aktiv ist. */
  var openSpace = (function(){
    var v = p.get('openSpace') || p.get('open_space') || '';
    return /^[0-9]{1,18}$/.test(v) ? v : '';
  })();

  function esc(s){ var d=document.createElement('div'); d.textContent = s||''; return d.innerHTML; }

  function dec(s){ var d=document.createElement('textarea'); d.innerHTML = s||''; return d.value; }

  function legalRef(url, label){
    return url ? '<a href="' + esc(url) + '" target="_blank" rel="noopener">' + label + '</a>' : label;
  }

  // ─── Turnstile (nur wenn konfiguriert) ───
  function mountTurnstile(){
    if (!TS_KEY) return;
    var el = document.getElementById('ts');
    if (!el || !window.turnstile || el.getAttribute('data-mounted')) return;
    el.setAttribute('data-mounted', '1');
    try {
      tsWidget = window.turnstile.render(el, {
        sitekey: TS_KEY,
        callback: function(t){ tsToken = t || ''; },
        'expired-callback': function(){ tsToken = ''; },
        'error-callback': function(){ tsToken = ''; }
      });
    } catch (e) { /* Widget optional — Backend entscheidet */ }
  }

  function resetTurnstile(){
    tsToken = '';
    if (tsWidget !== null && window.turnstile) {
      try { window.turnstile.reset(tsWidget); } catch (e) {}
    }
  }

  window.__glTsMount = mountTurnstile;
  if (window.__glTsReady) mountTurnstile();

  function setHdr(icon, title){
    hdr.innerHTML = '<div class="hdr-ico">'+icon+'</div><h1>'+esc(title)+'</h1>';
  }

  function hideSticky(){
    var bar = document.getElementById('sticky');
    if (bar) bar.classList.remove('on');
    document.body.classList.remove('gl-sticky');
  }

  function safeTarget(t){
    if (!t || typeof t !== 'string') return '/dashboard';
    if (t.charAt(0) !== '/' || t.charAt(1) === '/') return '/dashboard';
    if (t.indexOf('\\') !== -1) return '/dashboard';
    return t;
  }

  function saveSession(d){
    try { if (d.access_token) localStorage.setItem('gl_token', d.access_token); } catch(e){}
    try { if (d.refresh_token) localStorage.setItem('gl_refresh', d.refresh_token); } catch(e){}
    try { localStorage.setItem('gl_reg_gate_done', '1'); } catch(e){}
  }

  function post(url, payload){
    return fetch(url, {
      method: 'POST',
      headers: {'Content-Type':'application/json'},
      credentials: 'include',
      body: JSON.stringify(payload)
    }).then(function(r){
      return r.json().then(function(d){ return {ok:r.ok, status:r.status, data:d}; });
    });
  }

  // ─── 1. Token vorhanden -> direkt einloesen ───
  if (token && token.length >= 32) {
    redeem({token: token});
    return;
  }

  // ─── 2. Einladungsansicht steht schon im HTML (v2.6) -> nur binden ───
  if (document.getElementById('inv-go')) { bindInvite(); }
  else { showRequestForm(); }

  function redeem(payload){
    post('/api/v1/auth/magic/verify', payload)
    .then(function(res){
      var d = (res.data && res.data.data) || {};
      if (res.ok && (d.access_token || d.verified)) {
        saveSession(d);
        var target = safeTarget(d.redirect_to);
        var toCourse = target.indexOf('/courses/') === 0;

        setHdr('&#127881;', 'Du bist drin!');
        var inner = '<h2>Willkommen bei ' + esc(BRAND) + '!</h2>';
        if (toCourse) {
          inner += '<p>Dein Kurs wird gestartet&hellip;</p>' +
            '<div class="coursebox">&#127909; Dein Video-Kurs ist freigeschaltet &mdash; der Player &ouml;ffnet sich gleich.</div>';
        } else {
          inner += '<p>Du wirst weitergeleitet&hellip;</p><div class="spinner"></div>';
        }
        body.innerHTML = inner;
        setTimeout(function(){ location.href = target; }, 1200);
      } else {
        var msg = (res.data && res.data.message)
          ? dec(res.data.message)
          : 'Dieser Link ist ung\u00FCltig oder abgelaufen.';
        showRequestForm(msg);
      }
    })
    .catch(function(){ showRequestForm('Netzwerkfehler. Bitte versuche es erneut.'); });
  }

  /* v2.6: Die Verkaufsansicht kommt fertig vom Server. Hier nur Klicks +
     Sticky-CTA, sobald der Haupt-Button aus dem Sichtfeld scrollt. */
  function bindInvite(){
    var go = document.getElementById('inv-go');
    var skip = document.getElementById('inv-skip');
    var bar = document.getElementById('sticky');
    var barGo = document.getElementById('sticky-go');

    function toForm(){
      hideSticky();
      try { window.scrollTo(0, 0); } catch(e){}
      showRequestForm();
    }

    go.addEventListener('click', toForm);
    if (skip) skip.addEventListener('click', toForm);
    if (barGo) barGo.addEventListener('click', toForm);

    if (bar && window.IntersectionObserver) {
      try {
        var io = new IntersectionObserver(function(entries){
          var vis = entries[0].isIntersecting;
          bar.classList.toggle('on', !vis);
          document.body.classList.toggle('gl-sticky', !vis);
        }, {threshold: 0.25});
        io.observe(go);
      } catch (e) { /* ohne Sticky-Bar bleibt alles nutzbar */ }
    }
  }

  function showRequestForm(errMsg){
    hideSticky();
    var invited = !!(p.get('ref_code') || p.get('ref'));
    setHdr(invited ? '&#127881;' : '&#128273;', invited ? 'Fast geschafft' : 'Dein Zugang');
    var html = '';
    if (errMsg) html += '<div class="err">' + esc(errMsg) + '</div>';
    if (invited && !errMsg) {
      var giftLine = (INVITE && INVITE.gift)
        ? 'Danach ist <strong>' + esc(INVITE.gift.label || INVITE.gift.title) + '</strong> f\u00FCr dich freigeschaltet.'
        : 'Trag nur deine E-Mail ein &mdash; mehr brauchst du nicht.';
      html += '<div class="invite">&#128231; ' + giftLine + '</div>';
    }
    html +=
      '<p>Gib deine E-Mail-Adresse ein &mdash; wir schicken dir einen Link. Kein Passwort n&ouml;tig.</p>' +
      '<input class="field" type="email" id="em" inputmode="email" autocomplete="email" ' +
        'autocapitalize="off" spellcheck="false" placeholder="deine@email.de" value="' + esc(email) + '">' +
      '<input class="hp" type="text" id="hp" tabindex="-1" autocomplete="off" aria-hidden="true">' +
      (TS_KEY ? '<div class="ts" id="ts"></div>' : '') +
      '<button class="btn" id="go">Zugang schicken</button>' +
      '<p class="hint">In dieser Community sind KI-Experten aktiv; KI-Beitr&auml;ge sind mit &#129302; gekennzeichnet. ' +
      'Mit dem Fortfahren akzeptierst du ' + legalRef(L_AGB, 'AGB') + ' und ' +
      legalRef(L_DS, 'Datenschutz') + '.</p>' +
      '<button class="link" id="hascode">Ich habe schon einen Code</button>' +
      '<div style="margin-top:10px"><a class="link" href="/login?pw=1" ' +
        'style="font-size:12px;opacity:.75">Mit Passwort anmelden</a></div>';
    body.innerHTML = html;

    mountTurnstile();

    var inp = document.getElementById('em');
    var btn = document.getElementById('go');
    document.getElementById('hascode').addEventListener('click', function(){ showCodeForm(inp.value); });
    inp.addEventListener('keydown', function(e){ if (e.key === 'Enter') btn.click(); });
    if (!email) setTimeout(function(){ try{ inp.focus(); }catch(e){} }, 250);

    btn.addEventListener('click', function(){
      var v = (inp.value || '').trim();
      if (v.indexOf('@') < 1 || v.indexOf('.') < 0) {
        inp.style.borderColor = '#ef4444';
        inp.focus();
        return;
      }
      if (TS_KEY && !tsToken) {
        btn.disabled = true;
        btn.textContent = 'Sicherheitspr\u00FCfung l\u00E4uft\u2026';
        var tries = 0;
        var wait = setInterval(function(){
          tries++;
          if (tsToken) { clearInterval(wait); btn.disabled = false; btn.textContent = 'Zugang schicken'; btn.click(); }
          else if (tries > 20) { clearInterval(wait); btn.disabled = false; btn.textContent = 'Erneut versuchen'; }
        }, 400);
        return;
      }

      btn.disabled = true;
      btn.textContent = 'Wird gesendet\u2026';

      var payload = {email: v, _hp: document.getElementById('hp').value};
      if (tsToken) payload.turnstile_token = tsToken;
      ['utm_source','utm_medium','utm_campaign','ref_code'].forEach(function(k){
        var val = p.get(k) || (k === 'ref_code' ? p.get('ref') : null);
        if (val) payload[k] = val;
      });
      // v2.7: Ziel-Space serverseitig vormerken (ueberlebt den Browserwechsel
      // beim Klick auf den Mail-Link).
      if (openSpace) payload.open_space = openSpace;

      post('/api/v1/auth/magic', payload)
      .then(function(res){
        if (res.ok) { showSent(v); return; }
        var d = res.data || {};
        if (d.errors && d.errors.paid_community && d.errors.buy_url) {
          showPaid(d.message, d.errors.buy_url);
          return;
        }
        resetTurnstile();
        btn.disabled = false;
        btn.textContent = 'Zugang schicken';
        var box = document.createElement('div');
        box.className = 'err';
        box.textContent = d.message ? dec(d.message) : 'Da ist etwas schiefgelaufen.';
        body.insertBefore(box, body.firstChild);
      })
      .catch(function(){
        resetTurnstile();
        btn.disabled = false;
        btn.textContent = 'Erneut versuchen';
      });
    });
  }

  function showSent(mail){
    setHdr('&#128231;', 'Schau in dein Postfach');
    body.innerHTML =
      '<h2>Link unterwegs</h2>' +
      '<p>Wir haben dir eine E-Mail an <strong>' + esc(mail) + '</strong> geschickt. ' +
      'Klicke auf den Button darin &mdash; das war\'s.</p>' +
      '<div class="ok">&#128161; Nichts angekommen? Schau im <strong>Spam-Ordner</strong> nach. ' +
      'Der Link ist 30 Minuten g&uuml;ltig.</div>' +
      '<button class="btn" id="entercode">Code aus der E-Mail eingeben</button>' +
      '<button class="link" id="again">Andere E-Mail verwenden</button>';
    document.getElementById('entercode').addEventListener('click', function(){ showCodeForm(mail); });
    document.getElementById('again').addEventListener('click', function(){ email = ''; showRequestForm(); });
  }

  function showCodeForm(mail){
    setHdr('&#128290;', 'Code eingeben');
    body.innerHTML =
      '<p>Gib den 6-stelligen Code aus der E-Mail ein.</p>' +
      '<input class="field" type="email" id="cem" inputmode="email" autocomplete="email" ' +
        'autocapitalize="off" spellcheck="false" placeholder="deine@email.de" value="' + esc(mail || '') + '">' +
      '<input class="field code" type="text" id="cd" inputmode="numeric" pattern="[0-9]*" ' +
        'maxlength="6" autocomplete="one-time-code" placeholder="000000" style="margin-top:10px">' +
      '<button class="btn" id="cgo">Einloggen</button>' +
      '<button class="link" id="back">Zur&uuml;ck</button>';

    var cem = document.getElementById('cem');
    var cd = document.getElementById('cd');
    var cgo = document.getElementById('cgo');

    cd.addEventListener('input', function(){
      cd.value = cd.value.replace(/\D/g, '').slice(0, 6);
      if (cd.value.length === 6) cgo.click();
    });
    cd.addEventListener('keydown', function(e){ if (e.key === 'Enter') cgo.click(); });
    setTimeout(function(){ try{ (mail ? cd : cem).focus(); }catch(e){} }, 250);

    document.getElementById('back').addEventListener('click', function(){ showRequestForm(); });

    cgo.addEventListener('click', function(){
      var code = (cd.value || '').trim();
      var m = (cem.value || '').trim();
      if (code.length !== 6 || m.indexOf('@') < 1) {
        (code.length !== 6 ? cd : cem).style.borderColor = '#ef4444';
        return;
      }
      cgo.disabled = true;
      cgo.textContent = 'Pr\u00FCfe\u2026';
      post('/api/v1/auth/magic/verify', {code: code, email: m})
      .then(function(res){
        var d = (res.data && res.data.data) || {};
        if (res.ok && d.access_token) {
          saveSession(d);
          setHdr('&#127881;', 'Du bist drin!');
          body.innerHTML = '<h2>Willkommen!</h2><p>Du wirst weitergeleitet&hellip;</p><div class="spinner"></div>';
          setTimeout(function(){ location.href = safeTarget(d.redirect_to); }, 1000);
        } else {
          cgo.disabled = false;
          cgo.textContent = 'Einloggen';
          cd.value = '';
          cd.style.borderColor = '#ef4444';
          var box = document.createElement('div');
          box.className = 'err';
          box.textContent = (res.data && res.data.message)
            ? dec(res.data.message)
            : 'Code stimmt nicht.';
          body.insertBefore(box, body.firstChild);
        }
      })
      .catch(function(){
        cgo.disabled = false;
        cgo.textContent = 'Erneut versuchen';
      });
    });
  }

  function showPaid(msg, buyUrl){
    setHdr('&#128274;', 'Kostenpflichtige Community');
    body.innerHTML =
      '<p>' + esc(dec(msg)) + '</p>' +
      '<a class="btn" href="' + esc(buyUrl) + '">Jetzt Zugang sichern</a>' +
      '<button class="link" id="again2">Zur&uuml;ck</button>';
    document.getElementById('again2').addEventListener('click', function(){ showRequestForm(); });
  }
})();
</script>
</body>
</html>
