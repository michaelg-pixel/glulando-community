<?php
/**
 * Community-Feed-Preview (Social-Proof-Block) v1.0 — 23.05.2026
 * Wertet den simplen Community-CTA zu einer lebendigen Feed-Vorschau auf.
 * Erwartet im Scope: $silo (string). Nutzt Layout-CSS-Vars (--gold, --ink, ...).
 *
 * Conversion: 2 Posts (1 Erfolg m. Zahl + 1 KI-Experte) -> Fade -> CTA Beitritt.
 * KI-Posts tragen Pflicht-Badge (EU AI Act Art. 50). Statisch, keine API/Bilder.
 * Posts pro Silo (wartbar: 6 Sets). Headline pro Seite ist im Artikel selbst.
 */
$siloRaw = $silo ?? '';
$feedMap = [
    'online-geld-verdienen' => [
        'title' => 'Online-Geld-verdienen-Community',
        'members' => '3.140', 'active' => '37',
        'posts' => [
            ['SK','#2bd47a','#159b56','Sarah K.','vor 2 Std.',false,
             'Erste <b>180 €</b> diesen Monat nebenbei verdient 🎉 Hätte nie gedacht, dass es so schnell geht!'],
            ['MX','#c79a2e','#a67d1c','Markus · Coach','vor 4 Std.',true,
             '5 seriöse Methoden, online Geld zu verdienen 2026 – ohne Vorkasse-Fallen. Schritt für Schritt 👇'],
        ],
    ],
    'geld-verdienen-mit-ki' => [
        'title' => 'KI-Business-Community',
        'members' => '2.480', 'active' => '29',
        'posts' => [
            ['JL','#2bd47a','#159b56','Jonas L.','vor 1 Std.',
             false,'Mit KI-Bildern auf Etsy diesen Monat <b>240 €</b> gemacht – komplett nebenbei 🤯'],
            ['AI','#c79a2e','#a67d1c','Aylin · KI-Expertin','vor 3 Std.',true,
             'Die 4 KI-Tools, mit denen Einsteiger 2026 wirklich Geld verdienen – inkl. Prompts 👇'],
        ],
    ],
    'passives-einkommen' => [
        'title' => 'Passives-Einkommen-Community',
        'members' => '2.847', 'active' => '31',
        'posts' => [
            ['SK','#2bd47a','#159b56','Sarah K.','vor 2 Std.',false,
             'Erste <b>42 €</b> Dividende angekommen 🎉 Hätte ich vor 6 Monaten nicht gedacht!'],
            ['MF','#c79a2e','#a67d1c','Markus · Coach','vor 4 Std.',true,
             '3 ETF-Strategien für Einsteiger 2026 – ohne Startkapital-Märchen. Schritt für Schritt 👇'],
        ],
    ],
    'nebenjob' => [
        'title' => 'Nebenverdienst-Community',
        'members' => '3.610', 'active' => '44',
        'posts' => [
            ['LP','#2bd47a','#159b56','Lena P.','vor 1 Std.',false,
             'Neben dem Hauptjob jetzt stabil <b>300 €/Monat</b> extra – von zuhause aus 🙌'],
            ['TK','#c79a2e','#a67d1c','Tom · Coach','vor 5 Std.',true,
             'Die 6 seriösesten Online-Nebenjobs 2026 – mit realistischer Verdienst-Übersicht 👇'],
        ],
    ],
    'affiliate-marketing' => [
        'title' => 'Affiliate-Marketing-Community',
        'members' => '2.190', 'active' => '26',
        'posts' => [
            ['DB','#2bd47a','#159b56','David B.','vor 3 Std.',false,
             'Erste Affiliate-Provision über <b>89 €</b> kam heute rein – ohne eigene Website 🎉'],
            ['NS','#c79a2e','#a67d1c','Nina · Mentorin','vor 6 Std.',true,
             'Wie du als Anfänger deine erste Affiliate-Provision in 30 Tagen machst 👇'],
        ],
    ],
    'online-business-starten' => [
        'title' => 'Online-Business-Community',
        'members' => '1.960', 'active' => '24',
        'posts' => [
            ['TB','#2bd47a','#159b56','Tobias B.','vor 5 Std.',false,
             'Erster Verkauf über <b>97 €</b> heute Nacht reingekommen – während ich schlief 🤯'],
            ['NS','#c79a2e','#a67d1c','Nina · Mentorin','vor 6 Std.',true,
             'Welches Online-Business 2026 für Einsteiger ohne Geld wirklich funktioniert 👇'],
        ],
    ],
];
$f = $feedMap[$siloRaw] ?? $feedMap['online-geld-verdienen'];
?>
<style>
.rgf{background:linear-gradient(135deg,var(--gold-bg),#fff);border:1px solid var(--gold);border-radius:var(--r);padding:24px 22px;margin:36px 0}
.rgf-h{font-size:1.25rem;font-weight:800;color:var(--ink);margin-bottom:4px}
.rgf-sub{font-size:13.5px;color:var(--mute);margin-bottom:16px}
.rgf-live{display:flex;align-items:center;gap:10px;background:#fff;border:1px solid var(--border);border-radius:12px;padding:10px 13px;margin-bottom:12px}
.rgf-dot{width:8px;height:8px;border-radius:50%;background:#2bd47a;flex:none;animation:rgfp 1.8s infinite}
@keyframes rgfp{0%{box-shadow:0 0 0 0 rgba(43,212,122,.5)}70%{box-shadow:0 0 0 7px rgba(43,212,122,0)}100%{box-shadow:0 0 0 0 rgba(43,212,122,0)}}
.rgf-live b{font-size:13px;color:var(--ink)}.rgf-live small{font-size:12px;color:var(--mute)}
.rgf-stack{display:flex;margin-left:auto}
.rgf-stack span{width:26px;height:26px;border-radius:50%;border:2px solid #fff;margin-left:-8px;font-size:10px;font-weight:800;color:#fff;display:grid;place-items:center}
.rgf-feed{position:relative;display:flex;flex-direction:column;gap:10px}
.rgf-post{background:#fff;border:1px solid var(--border);border-radius:14px;padding:12px 13px}
.rgf-ph{display:flex;align-items:center;gap:9px;margin-bottom:8px}
.rgf-av{width:34px;height:34px;border-radius:50%;flex:none;display:grid;place-items:center;font-weight:800;font-size:13px;color:#fff}
.rgf-nm{font-size:13px;font-weight:700;color:var(--ink);display:flex;align-items:center;gap:6px;flex-wrap:wrap}
.rgf-bdg{font-size:9px;font-weight:800;padding:2px 6px;border-radius:6px;background:var(--gold-bg);color:#8a6a1f;border:1px solid var(--gold)}
.rgf-tm{font-size:11px;color:var(--mute);font-weight:500}
.rgf-tx{font-size:13.5px;line-height:1.5;color:var(--ink-2)}
.rgf-tx b{color:#8a6a1f}
.rgf-rc{display:flex;gap:14px;margin-top:9px;padding-top:9px;border-top:1px solid var(--border);font-size:12px;color:var(--mute)}
.rgf-fade{position:absolute;left:0;right:0;bottom:0;height:74px;background:linear-gradient(to bottom,rgba(255,255,255,0),var(--gold-bg) 92%);pointer-events:none;border-radius:0 0 14px 14px}
.rgf-cta{display:block;width:100%;margin-top:16px;padding:15px;background:var(--gold);color:var(--ink);font-weight:800;font-size:15.5px;text-align:center;border-radius:12px;text-decoration:none;transition:transform .15s,opacity .15s}
.rgf-cta:hover{transform:translateY(-1px);opacity:.94}
@media(max-width:560px){.rgf{padding:22px 16px}}
</style>

<section class="rgf" aria-label="Community-Vorschau">
  <div class="rgf-h"><?= htmlspecialchars($f['title']) ?></div>
  <div class="rgf-sub">Tausch dich mit Leuten aus, die genau an diesem Thema dran sind — kostenlos dabei.</div>

  <div class="rgf-live">
    <span class="rgf-dot"></span>
    <div><b><?= htmlspecialchars($f['members']) ?> Mitglieder</b><br><small><?= htmlspecialchars($f['active']) ?> gerade aktiv</small></div>
    <div class="rgf-stack" aria-hidden="true">
      <span style="background:#2b8cff">LR</span>
      <span style="background:#2bd47a">KM</span>
      <span style="background:#c79a2e">+</span>
    </div>
  </div>

  <div class="rgf-feed">
    <?php foreach ($f['posts'] as $p): ?>
    <div class="rgf-post">
      <div class="rgf-ph">
        <div class="rgf-av" style="background:linear-gradient(135deg,<?= $p[1] ?>,<?= $p[2] ?>)"><?= htmlspecialchars($p[0]) ?></div>
        <div>
          <div class="rgf-nm"><?= htmlspecialchars($p[3]) ?><?php if ($p[5]): ?> <span class="rgf-bdg">🤖 KI-Experte</span><?php endif; ?></div>
          <div class="rgf-tm"><?= htmlspecialchars($p[4]) ?></div>
        </div>
      </div>
      <div class="rgf-tx"><?= $p[6] // bereits vertrauenswürdiger statischer Text mit <b> ?></div>
    </div>
    <?php endforeach; ?>
    <div class="rgf-fade"></div>
  </div>

  <a class="rgf-cta" href="https://community.glulando.de/register?topic=<?= htmlspecialchars($siloRaw) ?>">Jetzt kostenlos beitreten →</a>
</section>
