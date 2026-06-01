<?php
/**
 * glulando.de — Öffentlicher Community-Hub (SSR) v1.1
 * Erwartet im Scope: $wa (webapp), $posts (array), $robots (string),
 *   $legal (array<{label,url}>)
 *
 * Eigenes schlankes Layout mit Tenant-Branding (kein Marketing-Layout, damit
 * robots frei steuerbar + Community-Branding statt Glulando-Nav).
 * v1.1 01.06.2026: Rechtslinks pro Community im Footer.
 */
use Glulando\Controllers\CommunityPublicController as CPC;

$pc        = $wa->primary_color ?: '#1E40AF';
$base      = 'https://glulando.de/c/' . rawurlencode($wa->subdomain);
$joinUrl   = 'https://' . $wa->subdomain . '.glulando.de/register';
$name      = $wa->name ?: $wa->subdomain;
$nicheTxt  = $wa->niche ? (' – ' . $wa->niche) : '';
$title     = $name . $nicheTxt . ' | Community';
$descRaw   = $wa->description ?: ('Werde Teil der Community ' . $name . '. Lies mit und tritt kostenlos bei.');
$desc      = mb_substr(trim(preg_replace('/\s+/', ' ', $descRaw)), 0, 200);
$ogImg     = $wa->cover_image_url ?: ($wa->logo_url ?: 'https://glulando.de/assets/og-image.png');
$legal     = $legal ?? [];

if (!function_exists('cpub_posturl')) {
    function cpub_posturl(string $base, object $p): string {
        $slug = $p->public_slug ?: CPC::slugify((string)($p->content ?? ''));
        return $base . '/' . (int)$p->id . '-' . $slug;
    }
    function cpub_text(?string $s): string {
        return nl2br(htmlspecialchars(trim((string)$s), ENT_QUOTES, 'UTF-8'));
    }
    function cpub_excerpt(?string $s, int $n = 240): string {
        $s = trim(preg_replace('/\s+/', ' ', (string)$s));
        return htmlspecialchars(mb_strlen($s) > $n ? mb_substr($s, 0, $n) . '…' : $s, ENT_QUOTES, 'UTF-8');
    }
}

// Person-Schema (E-E-A-T) nur wenn Coach-Profil sichtbar
$sameAs = [];
if (!empty($wa->coach_social_links)) {
    $dec = json_decode($wa->coach_social_links, true);
    if (is_array($dec)) foreach ($dec as $v) { if (is_string($v) && str_starts_with($v, 'http')) $sameAs[] = $v; }
}
?><!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= htmlspecialchars($title) ?></title>
<meta name="description" content="<?= htmlspecialchars($desc) ?>">
<meta name="robots" content="<?= htmlspecialchars($robots) ?>">
<link rel="canonical" href="<?= htmlspecialchars($base) ?>">
<meta property="og:type" content="website">
<meta property="og:title" content="<?= htmlspecialchars($title) ?>">
<meta property="og:description" content="<?= htmlspecialchars($desc) ?>">
<meta property="og:url" content="<?= htmlspecialchars($base) ?>">
<meta property="og:image" content="<?= htmlspecialchars($ogImg) ?>">
<meta property="og:locale" content="de_DE">
<meta name="twitter:card" content="summary_large_image">
<meta name="theme-color" content="<?= htmlspecialchars($pc) ?>">
<script type="application/ld+json"><?= json_encode([
    '@context'=>'https://schema.org','@type'=>'CollectionPage',
    'name'=>$title,'description'=>$desc,'url'=>$base,
    'isPartOf'=>['@type'=>'WebSite','name'=>'Glulando','url'=>'https://glulando.de'],
], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_HEX_TAG) ?></script>
<script type="application/ld+json"><?= json_encode([
    '@context'=>'https://schema.org','@type'=>'BreadcrumbList','itemListElement'=>[
        ['@type'=>'ListItem','position'=>1,'name'=>'Start','item'=>'https://glulando.de/'],
        ['@type'=>'ListItem','position'=>2,'name'=>$name,'item'=>$base],
    ],
], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_HEX_TAG) ?></script>
<?php if (!empty($wa->coach_profile_visible) && !empty($wa->coach_display_name)): ?>
<script type="application/ld+json"><?= json_encode(array_filter([
    '@context'=>'https://schema.org','@type'=>'Person',
    'name'=>$wa->coach_display_name,'description'=>$wa->coach_bio ?: null,
    'image'=>$wa->coach_avatar_url ?: null,'sameAs'=>$sameAs ?: null,
]), JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_HEX_TAG) ?></script>
<?php endif; ?>
<style>
*,*::before,*::after{margin:0;padding:0;box-sizing:border-box}
:root{--pc:<?= htmlspecialchars($pc) ?>;--ink:#15151a;--mute:#666;--border:#ececea;--bg:#fafaf7;--surf:#fff;--r:14px}
body{font-family:-apple-system,BlinkMacSystemFont,'Inter','Segoe UI',Roboto,sans-serif;background:var(--bg);color:var(--ink);line-height:1.6;-webkit-text-size-adjust:100%}
img{max-width:100%;display:block}a{color:inherit;text-decoration:none}
.wrap{max-width:680px;margin:0 auto;padding:0 16px}
.top{position:sticky;top:0;z-index:10;background:rgba(255,255,255,.9);backdrop-filter:blur(12px);border-bottom:1px solid var(--border)}
.top-in{max-width:680px;margin:0 auto;padding:10px 16px;display:flex;align-items:center;gap:10px}
.top .logo{width:34px;height:34px;border-radius:9px;object-fit:cover;background:var(--pc);flex-shrink:0;display:grid;place-items:center;color:#fff;font-weight:900;font-size:16px}
.top .nm{font-weight:800;font-size:15px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.top .cta{margin-left:auto;background:var(--pc);color:#fff;font-weight:700;font-size:13.5px;padding:9px 15px;border-radius:10px;white-space:nowrap}
.cover{width:100%;aspect-ratio:16/7;object-fit:cover;border-radius:var(--r);margin:16px 0 0;border:1px solid var(--border)}
.head{padding:20px 0 8px}
.head h1{font-size:clamp(1.5rem,4.5vw,2rem);line-height:1.2;letter-spacing:-.02em}
.head .meta{color:var(--mute);font-size:13.5px;margin-top:8px;display:flex;gap:12px;flex-wrap:wrap}
.head .desc{margin-top:14px;color:#3a3a3a;font-size:15.5px}
.feed{padding:18px 0 8px;display:flex;flex-direction:column;gap:14px}
.card{display:block;background:var(--surf);border:1px solid var(--border);border-radius:var(--r);padding:16px;transition:border-color .15s,transform .15s}
.card:hover{border-color:var(--pc);transform:translateY(-1px)}
.card .ph{display:flex;align-items:center;gap:10px;margin-bottom:10px}
.card .av{width:36px;height:36px;border-radius:50%;object-fit:cover;background:var(--pc);flex-shrink:0;display:grid;place-items:center;color:#fff;font-weight:800;font-size:14px}
.card .who{font-weight:700;font-size:14px}
.card .badge{font-size:10.5px;font-weight:700;color:var(--pc);background:color-mix(in srgb,var(--pc) 12%,#fff);padding:2px 7px;border-radius:6px;margin-left:6px}
.card .tx{font-size:15px;color:#222;overflow-wrap:break-word}
.card .pimg{width:100%;border-radius:10px;margin-top:10px;border:1px solid var(--border)}
.card .ft{display:flex;gap:14px;color:var(--mute);font-size:13px;margin-top:11px}
.join{background:var(--pc);color:#fff;border-radius:var(--r);padding:22px;text-align:center;margin:22px 0}
.join h2{font-size:1.2rem;color:#fff;margin-bottom:6px}
.join p{color:rgba(255,255,255,.88);font-size:14px;margin-bottom:14px}
.join a{display:inline-block;background:#fff;color:var(--pc);font-weight:800;font-size:15px;padding:12px 24px;border-radius:11px}
.coach{display:flex;gap:14px;align-items:center;background:var(--surf);border:1px solid var(--border);border-radius:var(--r);padding:16px;margin:18px 0}
.coach .av{width:52px;height:52px;border-radius:50%;object-fit:cover;background:var(--pc);flex-shrink:0;display:grid;place-items:center;color:#fff;font-weight:800;font-size:20px}
.coach .nm{font-weight:700;font-size:14.5px}.coach .hl{font-size:13px;color:var(--mute)}.coach .bio{font-size:13px;color:var(--mute);margin-top:4px}
.foot{text-align:center;color:var(--mute);font-size:12.5px;padding:24px 0 32px;border-top:1px solid var(--border);margin-top:18px}
.foot a{color:var(--pc);font-weight:700}
.legal{display:flex;flex-wrap:wrap;justify-content:center;gap:6px 14px;margin-bottom:14px}
.legal a{color:var(--mute);font-weight:600;font-size:12.5px}
.legal a:hover{color:var(--pc)}
.empty{text-align:center;color:var(--mute);padding:40px 0;font-size:15px}
@media(max-width:560px){.head{padding:16px 0 4px}}
</style>
</head>
<body>
<header class="top">
  <div class="top-in">
    <?php if ($wa->logo_url): ?><img class="logo" src="<?= htmlspecialchars($wa->logo_url) ?>" alt="<?= htmlspecialchars($name) ?>"><?php else: ?><span class="logo"><?= htmlspecialchars(mb_substr($name,0,1)) ?></span><?php endif; ?>
    <span class="nm"><?= htmlspecialchars($name) ?></span>
    <a class="cta" href="<?= htmlspecialchars($joinUrl) ?>">Beitreten</a>
  </div>
</header>

<main class="wrap">
  <?php if ($wa->cover_image_url): ?><img class="cover" src="<?= htmlspecialchars($wa->cover_image_url) ?>" alt="<?= htmlspecialchars($name) ?>"><?php endif; ?>

  <section class="head">
    <h1><?= htmlspecialchars($name) ?></h1>
    <div class="meta">
      <?php if ($wa->niche): ?><span>📂 <?= htmlspecialchars($wa->niche) ?></span><?php endif; ?>
      <?php if ((int)$wa->members_count > 0): ?><span>👥 <?= (int)$wa->members_count ?> Mitglieder</span><?php endif; ?>
    </div>
    <?php if ($wa->description): ?><p class="desc"><?= cpub_text($wa->description) ?></p><?php endif; ?>
  </section>

  <section class="feed">
    <?php if (!$posts): ?>
      <div class="empty">Hier ist noch nichts öffentlich. Schau bald wieder vorbei.</div>
    <?php else: foreach ($posts as $p):
      $who = $p->display_name_override ?: 'Community';
      $url = cpub_posturl($base, $p);
    ?>
      <a class="card" href="<?= htmlspecialchars($url) ?>">
        <div class="ph">
          <?php if ($p->avatar_url_override): ?><img class="av" src="<?= htmlspecialchars($p->avatar_url_override) ?>" alt=""><?php else: ?><span class="av"><?= htmlspecialchars(mb_substr($who,0,1)) ?></span><?php endif; ?>
          <span class="who"><?= htmlspecialchars($who) ?><?php if ((int)$p->is_ai_generated === 1): ?><span class="badge">🤖 KI-Experte</span><?php endif; ?></span>
        </div>
        <div class="tx"><?= cpub_excerpt($p->content) ?></div>
        <?php if ($p->image_url): ?><img class="pimg" src="<?= htmlspecialchars($p->image_url) ?>" alt="" loading="lazy"><?php endif; ?>
        <div class="ft"><span>❤️ <?= (int)$p->likes_count ?></span><span>💬 <?= (int)$p->comments_count ?></span></div>
      </a>
    <?php endforeach; endif; ?>
  </section>

  <section class="join">
    <h2>Werde Teil von <?= htmlspecialchars($name) ?></h2>
    <p>Mitlesen ist frei. Zum Mitreden, Kommentieren und für alle Inhalte: kostenlos beitreten.</p>
    <a href="<?= htmlspecialchars($joinUrl) ?>">Jetzt kostenlos beitreten</a>
  </section>

  <?php if (!empty($wa->coach_profile_visible) && !empty($wa->coach_display_name)): ?>
  <aside class="coach">
    <?php if ($wa->coach_avatar_url): ?><img class="av" src="<?= htmlspecialchars($wa->coach_avatar_url) ?>" alt=""><?php else: ?><span class="av"><?= htmlspecialchars(mb_substr($wa->coach_display_name,0,1)) ?></span><?php endif; ?>
    <div>
      <div class="nm"><?= htmlspecialchars($wa->coach_display_name) ?></div>
      <?php if ($wa->coach_headline): ?><div class="hl"><?= htmlspecialchars($wa->coach_headline) ?></div><?php endif; ?>
      <?php if ($wa->coach_bio): ?><div class="bio"><?= cpub_excerpt($wa->coach_bio, 180) ?></div><?php endif; ?>
    </div>
  </aside>
  <?php endif; ?>

  <footer class="foot">
    <?php if ($legal): ?>
    <nav class="legal" aria-label="Rechtliches">
      <?php foreach ($legal as $l): ?>
        <a href="<?= htmlspecialchars($l['url']) ?>" rel="nofollow"><?= htmlspecialchars($l['label']) ?></a>
      <?php endforeach; ?>
    </nav>
    <?php endif; ?>
    Diese Community läuft auf <a href="https://glulando.de/">Glulando</a> — erstelle deine eigene KI-Community.
  </footer>
</main>
</body>
</html>
