<?php
/**
 * glulando.de — Ratgeber Haupt-Übersicht (SSR) v2.0
 *
 * v2.0 01.06.2026: Anti-Bounce-Redesign.
 *  - Trust-Bar mit Stats (Anzahl Ratgeber, ehrlich, kostenlos, aktuell)
 *  - Top-3 Artikel-Preview je Silo-Card (direkte interne Klicks)
 *  - FAQ-Section mit Schema.org FAQPage (Rich-Snippets)
 *  - Community-CTA am Ende
 * v1.0: Initial.
 *
 * Erwartet im Scope:
 *  - $silosVar       array<{silo,cnt}>
 *  - $topPerSiloVar  array<silo => array<{slug,h1}>>  (Top-3 Longtails)
 *  - $totalCountVar  int   (Gesamtzahl aller Ratgeber)
 */
$silos      = $silosVar;
$topPerSilo = $topPerSiloVar ?? [];
$totalCount = (int)($totalCountVar ?? 0);

$canonical = 'https://glulando.de/ratgeber/';
$meta = [
    'title'       => 'Ratgeber: Online Geld verdienen – seriöse Wege | Glulando',
    'description' => 'Praxisnahe Ratgeber rund ums Online Geld verdienen: passives Einkommen, Nebenjob, Affiliate, KI. Ehrliche Zahlen, kostenlose Anleitungen.',
    'canonical'   => $canonical,
    'active'      => 'ratgeber',
];

$siloDesc = [
    'online-geld-verdienen'   => 'Seriöse Wege, online Geld zu verdienen — vom ersten Euro bis zum skalierbaren Einkommen.',
    'geld-verdienen-mit-ki'   => 'Wie du mit KI-Tools echtes Geld verdienst — konkrete Methoden, ehrlich erklärt.',
    'passives-einkommen'      => 'Passive Einkommensquellen aufbauen — realistisch, mit Zahlen und Startkapital-Übersicht.',
    'nebenjob'                => 'Seriöse Nebenjobs von zuhause — flexibel, ortsunabhängig, mit Verdienst-Überblick.',
    'affiliate-marketing'     => 'Affiliate Marketing für Anfänger — vom ersten Setup bis zur ersten Provision.',
    'online-business-starten' => 'Dein Online-Business von Grund auf — Schritt für Schritt zum ersten Umsatz.',
];

// Icon-Pfade (24x24 viewBox, stroke=currentColor) — je Silo, Fallback Sparkle.
$siloIcon = [
    'online-geld-verdienen'   => '<circle cx="12" cy="12" r="9"/><path d="M15 9.5C14.5 8.5 13.4 8 12 8c-1.7 0-3 .9-3 2.2 0 1 .7 1.6 2 2l2 .6c1.3.4 2 1 2 2 0 1.3-1.3 2.2-3 2.2-1.4 0-2.5-.5-3-1.5M12 6.5v1.5M12 16v1.5"/>',
    'geld-verdienen-mit-ki'   => '<path d="M12 3l1.8 4.2L18 9l-4.2 1.8L12 15l-1.8-4.2L6 9l4.2-1.8z"/><path d="M19 14l.9 2.1L22 17l-2.1.9L19 20l-.9-2.1L16 17l2.1-.9z"/>',
    'passives-einkommen'      => '<path d="M3 12h18M12 3v18"/><circle cx="12" cy="12" r="9"/>',
    'nebenjob'                => '<circle cx="12" cy="12" r="9"/><polyline points="12 7 12 12 15 14"/>',
    'affiliate-marketing'     => '<path d="M10 13a5 5 0 007.5.5l3-3a5 5 0 00-7-7l-1.5 1.5"/><path d="M14 11a5 5 0 00-7.5-.5l-3 3a5 5 0 007 7l1.5-1.5"/>',
    'online-business-starten' => '<path d="M5 19l5-5M14 5h5v5M19 5l-8 8-3-3-5 5"/>',
];
$fallbackIcon = '<path d="M12 3l1.8 4.2L18 9l-4.2 1.8L12 15l-1.8-4.2L6 9l4.2-1.8z"/>';

// FAQ-Inhalt (für Schema.org + HTML doppelt verwendet)
$faqs = [
    ['Sind die Ratgeber wirklich kostenlos?',
     'Ja, vollständig. Keine Anmeldung nötig, kein Abo, keine Bezahlschranke. Wir finanzieren uns über unsere Community-Plattform — die Ratgeber sind unser Beitrag für alle, die ehrliche Antworten suchen.'],
    ['Wie aktuell sind die Inhalte?',
     'Alle Ratgeber wurden 2026 verfasst oder zuletzt überprüft. Verdienstangaben, Plattform-Bedingungen und rechtliche Hinweise spiegeln den aktuellen Stand wider. Veraltete Inhalte werden entfernt, nicht "auffrisiert".'],
    ['Brauche ich Vorerfahrung?',
     'Nein. Jeder Ratgeber ist so geschrieben, dass auch Einsteiger ohne technisches oder kaufmännisches Vorwissen mitkommen. Wo wir Begriffe nutzen, erklären wir sie.'],
    ['Was ist der Unterschied zu YouTube oder anderen Blogs?',
     'Wir versprechen keine 5-stelligen Monatsumsätze im ersten Monat. Stattdessen: realistische Zahlen, ehrliche Hürden und nachvollziehbare Schritte. Wer schnelles Geld sucht, ist hier falsch — wer aufbauen will, richtig.'],
];
$faqJsonLd = ['@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => []];
foreach ($faqs as $f) {
    $faqJsonLd['mainEntity'][] = [
        '@type' => 'Question', 'name' => $f[0],
        'acceptedAnswer' => ['@type' => 'Answer', 'text' => $f[1]]
    ];
}

require __DIR__ . '/marketing/_layout-start.php';
?>
<script type="application/ld+json"><?= json_encode($faqJsonLd, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) ?></script>
<style>
.rgi-wrap{max-width:1100px;margin:0 auto;padding:0 24px}
.rgi-head{text-align:center;padding:56px 0 28px;max-width:720px;margin:0 auto}
.rgi-head h1{margin-bottom:16px}
.rgi-head .lead{margin:0 auto}
.rgi-stats{display:flex;flex-wrap:wrap;justify-content:center;gap:10px;margin:24px 0 8px}
.rgi-stats .chip{font-size:12.5px}
.rgi-grid{display:grid;grid-template-columns:repeat(2,1fr);gap:22px;padding:28px 0 56px}
.rgi-card{background:#fff;border:1px solid var(--border);border-radius:var(--r);padding:26px;display:flex;flex-direction:column;transition:transform .25s,box-shadow .25s,border-color .25s}
.rgi-card:hover{transform:translateY(-3px);box-shadow:var(--shadow);border-color:var(--gold)}
.rgi-card-head{display:flex;align-items:center;gap:14px;margin-bottom:10px}
.rgi-card .card-icon{margin-bottom:0;flex-shrink:0;width:42px;height:42px}
.rgi-card h2{font-size:1.2rem;margin:0;line-height:1.25}
.rgi-card h2 a{color:var(--ink)}
.rgi-card h2 a:hover{color:#a48530}
.rgi-card .desc{font-size:14px;color:var(--mute);line-height:1.55;margin-bottom:16px}
.rgi-top{list-style:none;display:flex;flex-direction:column;gap:8px;margin-bottom:16px;padding-top:14px;border-top:1px dashed var(--border)}
.rgi-top li a{display:flex;align-items:flex-start;gap:9px;padding:6px 0;font-size:13.5px;color:var(--ink-2);line-height:1.45;transition:color .15s}
.rgi-top li a:hover{color:#a48530}
.rgi-top li a::before{content:"›";color:var(--gold);font-weight:900;font-size:16px;line-height:1.2;flex-shrink:0}
.rgi-card-cta{margin-top:auto;font-size:13px;font-weight:700;color:#a48530;display:inline-flex;align-items:center;gap:6px}
.rgi-card-cta:hover{color:#8a6a1f}
.rgi-faq{padding:48px 0 16px;border-top:1px solid var(--border)}
.rgi-faq h2{text-align:center;margin-bottom:32px}
.rgi-faq-list{max-width:760px;margin:0 auto;display:flex;flex-direction:column;gap:10px}
.rgi-faq details{background:#fff;border:1px solid var(--border);border-radius:var(--r);padding:18px 22px;transition:border-color .2s}
.rgi-faq details[open]{border-color:var(--gold)}
.rgi-faq summary{cursor:pointer;font-weight:700;color:var(--ink);font-size:15.5px;list-style:none;display:flex;justify-content:space-between;align-items:center;gap:12px}
.rgi-faq summary::-webkit-details-marker{display:none}
.rgi-faq summary::after{content:"+";font-size:24px;color:var(--gold);font-weight:400;line-height:1;transition:transform .2s}
.rgi-faq details[open] summary::after{content:"−"}
.rgi-faq details p{color:var(--mute);font-size:14.5px;line-height:1.65;margin-top:12px}
.rgi-cta{text-align:center;padding:48px 24px 72px;margin-top:32px;background:var(--gold-bg);border-radius:var(--r);border:1px solid var(--gold)}
.rgi-cta h3{font-size:1.5rem;margin-bottom:10px}
.rgi-cta p{color:var(--mute);max-width:520px;margin:0 auto 20px;font-size:15px}
@media(max-width:760px){
  .rgi-head{padding:36px 0 20px}
  .rgi-grid{grid-template-columns:1fr;gap:16px;padding:20px 0 40px}
  .rgi-card{padding:22px}
  .rgi-card h2{font-size:1.1rem}
  .rgi-faq{padding:36px 0 12px}
  .rgi-cta{padding:36px 20px 48px}
}
</style>

<div class="rgi-wrap">
  <header class="rgi-head">
    <span class="eyebrow"><span class="dot"></span>Wissensbasis · Aktualisiert 2026</span>
    <h1>Online Geld verdienen — <span class="gold-grad">ehrlich erklärt</span></h1>
    <p class="lead">Praxisnahe Anleitungen ohne leere Versprechen. Echte Zahlen, klare Schritte, keine Kurs-Verkaufsmaschen.</p>
    <div class="rgi-stats">
      <?php if ($totalCount > 0): ?>
        <span class="chip chip-gold">📚 <?= $totalCount ?> Ratgeber</span>
      <?php endif; ?>
      <span class="chip chip-accent">✓ Ehrlich erklärt</span>
      <span class="chip">🆓 100% kostenlos</span>
      <span class="chip">🇩🇪 Made in Germany</span>
    </div>
  </header>

  <?php if (empty($silos)): ?>
    <p style="text-align:center;color:var(--mute);padding:40px 0 60px">Bald gibt es hier die ersten Ratgeber.</p>
  <?php else: ?>
  <div class="rgi-grid">
    <?php foreach ($silos as $s):
        $sl    = $s->silo;
        $label = ucwords(str_replace('-', ' ', $sl));
        $desc  = $siloDesc[$sl] ?? ('Alle Ratgeber rund um ' . mb_strtolower($label) . '.');
        $icon  = $siloIcon[$sl] ?? $fallbackIcon;
        $top   = $topPerSilo[$sl] ?? [];
        $url   = '/ratgeber/' . htmlspecialchars($sl) . '/';
    ?>
      <article class="rgi-card">
        <div class="rgi-card-head">
          <div class="card-icon">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><?= $icon ?></svg>
          </div>
          <h2><a href="<?= $url ?>"><?= htmlspecialchars($label) ?></a></h2>
        </div>
        <p class="desc"><?= htmlspecialchars($desc) ?></p>

        <?php if (!empty($top)): ?>
        <ul class="rgi-top">
          <?php foreach ($top as $t): ?>
            <li><a href="/ratgeber/<?= htmlspecialchars($sl) ?>/<?= htmlspecialchars($t->slug) ?>"><?= htmlspecialchars($t->h1) ?></a></li>
          <?php endforeach; ?>
        </ul>
        <?php endif; ?>

        <a class="rgi-card-cta" href="<?= $url ?>">Alle <?= (int)$s->cnt ?> Ratgeber ansehen →</a>
      </article>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>

  <section class="rgi-faq" aria-labelledby="rgi-faq-h">
    <h2 id="rgi-faq-h">Häufige Fragen</h2>
    <div class="rgi-faq-list">
      <?php foreach ($faqs as $i => $f): ?>
        <details<?= $i === 0 ? ' open' : '' ?>>
          <summary><?= htmlspecialchars($f[0]) ?></summary>
          <p><?= htmlspecialchars($f[1]) ?></p>
        </details>
      <?php endforeach; ?>
    </div>
  </section>

  <aside class="rgi-cta">
    <h3>Mehr als nur lesen — austauschen.</h3>
    <p>In unserer KI-Community findest du Gleichgesinnte, KI-Experten und konkrete Umsetzungs-Pläne. Ohne Geschwafel, ohne Hype.</p>
    <a href="https://community.glulando.de/register" class="btn btn-primary">Community kostenlos beitreten</a>
  </aside>
</div>

<?php require __DIR__ . '/marketing/_layout-end.php'; ?>
