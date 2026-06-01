<?php
/**
 * glulando.de — Öffentlicher Community-Post (SSR) v1.1
 * Erwartet im Scope: $wa (webapp), $post (object), $related (array),
 *   $robots (string), $legal (array<{label,url}>)
 * Read-only Einzelpost + Soft-Wall (Kommentieren nur nach Beitritt).
 * v1.1 01.06.2026: Rechtslinks pro Community im Footer.
 */
use Glulando\Controllers\CommunityPublicController as CPC;

$pc      = $wa->primary_color ?: '#1E40AF';
$base    = 'https://glulando.de/c/' . rawurlencode($wa->subdomain);
$joinUrl = 'https://' . $wa->subdomain . '.glulando.de/register';
$name    = $wa->name ?: $wa->subdomain;
$who     = $post->display_name_override ?: 'Community';
$legal   = $legal ?? [];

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

$canonical = cpub_posturl($base, $post);
$plain     = trim(preg_replace('/\s+/', ' ', (string)$post->content));
$titleTxt  = mb_strlen($plain) > 65 ? mb_substr($plain, 0, 65) . '…' : ($plain ?: 'Beitrag');
$title     = $titleTxt . ' | ' . $name;
$desc      = mb_substr($plain, 0, 200);
$ogImg     = $post->image_url ?: ($wa->cover_image_url ?: ($wa->logo_url ?: 'https://glulando.de/assets/og-image.png'));
?><!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= htmlspecialchars($title) ?></title>
<meta name="description" content="<?= htmlspecialchars($desc) ?>">
<meta name="robots" content="<?= htmlspecialchars($robots) ?>">
<link rel="canonical" href="<?= htmlspecialchars($canonical) ?>">
<meta property="og:type" content="article">
<meta property="og:title" content="<?= htmlspecialchars($title) ?>">
<meta property="og:description" content="<?= htmlspecialchars($desc) ?>">
<meta property="og:url" content="<?= htmlspecialchars($canonical) ?>">
<meta property="og:image" content="<?= htmlspecialchars($ogImg) ?>">
<meta property="og:locale" content="de_DE">
<meta name="twitter:card" content="summary_large_image">
<meta name="theme-color" content="<?= htmlspecialchars($pc) ?>">
<script type="application/ld+json"><?= json_encode(array_filter([
    '@context'=>'https://schema.org','@type'=>'Article',
    'headline'=>$titleTxt,'articleBody'=>$plain ?: null,
    'image'=>$post->image_url ?: null,
    'datePublished'=>!empty($post->created_at) ? date('c', strtotime($post->created_at)) : null,
    'author'=>['@type'=>'Person','name'=>$who],
    'publisher'=>['@type'=>'Organization','name'=>'Glulando','url'=>'https://glulando.de'],
    'mainEntityOfPage'=>$canonical,
]), JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_HEX_TAG) ?></script>
<script type="application/ld+json"><?= json_encode([
    '@context'=>'https://schema.org','@type'=>'BreadcrumbList','itemListElement'=>[
        ['@type'=>'ListItem','position'=>1,'name'=>'Start','item'=>'https://glulando.de/'],
        ['@type'=>'ListItem','position'=>2,'name'=>$name,'item'=>$base],
        ['@type'=>'ListItem','position'=>3,'name'=>$titleTxt,'item'=>$canonical],
    ],
], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_HEX_TAG) ?></script>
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
.bc{font-size:13px;color:var(--mute);padding:16px 0 4px;display:flex;gap:7px;flex-wrap:wrap}
.bc a{color:var(--mute)}.bc a:hover{color:var(--pc)}
.post{background:var(--surf);border:1px solid var(--border);border-radius:var(--r);padding:20px;margin-top:8px}
.post .ph{display:flex;align-items:center;gap:11px;margin-bottom:14px}
.post .av{width:42px;height:42px;border-radius:50%;object-fit:cover;background:var(--pc);flex-shrink:0;display:grid;place-items:center;color:#fff;font-weight:800;font-size:16px}
.post .who{font-weight:700;font-size:15px}
.post .dt{font-size:12.5px;color:var(--mute)}
.post .badge{font-size:10.5px;font-weight:700;color:var(--pc);background:color-mix(in srgb,var(--pc) 12%,#fff);padding:2px 7px;border-radius:6px;margin-left:6px}
.post .tx{font-size:16.5px;color:#1d1d1d;line-height:1.7;overflow-wrap:break-word}
.post .pimg{width:100%;border-radius:11px;margin-top:14px;border:1px solid var(--border)}
.post .ft{display:flex;gap:16px;color:var(--mute);font-size:13.5px;margin-top:15px;padding-top:14px;border-top:1px solid var(--border)}
.wall{background:var(--surf);border:1px dashed var(--border);border-radius:var(--r);padding:20px;text-align:center;margin:14px 0;color:var(--mute);font-size:14px}
.wall b{color:var(--ink)}
.join{background:var(--pc);color:#fff;border-radius:var(--r);padding:22px;text-align:center;margin:14px 0}
.join h2{font-size:1.2rem;color:#fff;margin-bottom:6px}
.join p{color:rgba(255,255,255,.88);font-size:14px;margin-bottom:14px}
.join a{display:inline-block;background:#fff;color:var(--pc);font-weight:800;font-size:15px;padding:12px 24px;border-radius:11px}
.rel{margin:22px 0}
.rel h3{font-size:1.05rem;margin-bottom:12px}
.rel a{display:block;background:var(--surf);border:1px solid var(--border);border-radius:11px;padding:13px 15px;margin-bottom:10px;font-size:14.5px;color:#222;transition:border-color .15s}
.rel a:hover{border-color:var(--pc)}
.foot{text-align:center;color:var(--mute);font-size:12.5px;padding:24px 0 32px;border-top:1px solid var(--border);margin-top:8px}
.foot a{color:var(--pc);font-weight:700}
.legal{display:flex;flex-wrap:wrap;justify-content:center;gap:6px 14px;margin-bottom:14px}
.legal a{color:var(--mute);font-weight:600;font-size:12.5px}
.legal a:hover{color:var(--pc)}
</style>
</head>
<body>
<header class="top">
  <div class="top-in">
    <a href="<?= htmlspecialchars($base) ?>" style="display:flex;align-items:center;gap:10px;min-width:0">
      <?php if ($wa->logo_url): ?><img class="logo" src="<?= htmlspecialchars($wa->logo_url) ?>" alt="<?= htmlspecialchars($name) ?>"><?php else: ?><span class="logo"><?= htmlspecialchars(mb_substr($name,0,1)) ?></span><?php endif; ?>
      <span class="nm"><?= htmlspecialchars($name) ?></span>
    </a>
    <a class="cta" href="<?= htmlspecialchars($joinUrl) ?>">Beitreten</a>
  </div>
</header>

<main class="wrap">
  <nav class="bc" aria-label="Brotkrumen">
    <a href="/">Start</a><span>›</span>
    <a href="<?= htmlspecialchars($base) ?>"><?= htmlspecialchars($name) ?></a><span>›</span>
    <span>Beitrag</span>
  </nav>

  <article class="post">
    <div class="ph">
      <?php if ($post->avatar_url_override): ?><img class="av" src="<?= htmlspecialchars($post->avatar_url_override) ?>" alt=""><?php else: ?><span class="av"><?= htmlspecialchars(mb_substr($who,0,1)) ?></span><?php endif; ?>
      <div>
        <div class="who"><?= htmlspecialchars($who) ?><?php if ((int)$post->is_ai_generated === 1): ?><span class="badge">🤖 KI-Experte</span><?php endif; ?></div>
        <?php if ($post->created_at): ?><div class="dt"><?= date('d.m.Y', strtotime($post->created_at)) ?></div><?php endif; ?>
      </div>
    </div>
    <div class="tx"><?= cpub_text($post->content) ?></div>
    <?php if ($post->image_url): ?><img class="pimg" src="<?= htmlspecialchars($post->image_url) ?>" alt="" loading="lazy"><?php endif; ?>
    <div class="ft"><span>❤️ <?= (int)$post->likes_count ?></span><span>💬 <?= (int)$post->comments_count ?> Kommentare</span></div>
  </article>

  <div class="wall">💬 <b><?= (int)$post->comments_count ?> Kommentare</b> in der Community — zum Mitlesen und Mitreden kostenlos beitreten.</div>

  <section class="join">
    <h2>Mitreden in <?= htmlspecialchars($name) ?></h2>
    <p>Kommentieren, Fragen stellen und alle Inhalte sehen — kostenlos.</p>
    <a href="<?= htmlspecialchars($joinUrl) ?>">Jetzt kostenlos beitreten</a>
  </section>

  <?php if ($related): ?>
  <section class="rel">
    <h3>Weitere Beiträge</h3>
    <?php foreach ($related as $r): ?>
      <a href="<?= htmlspecialchars(cpub_posturl($base, $r)) ?>"><?= cpub_excerpt($r->content, 110) ?></a>
    <?php endforeach; ?>
  </section>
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
