<?php
/**
 * glulando.de — Ratgeber Haupt-Übersicht (SSR) v1.0
 * Listet alle Silos mit Seitenzahl. Erwartet im Scope: $silosVar (array von {silo,cnt}).
 */
$silos = $silosVar;
$canonical = 'https://glulando.de/ratgeber/';
$meta = [
    'title'       => 'Ratgeber: Online Geld verdienen – seriöse Wege | Glulando',
    'description' => 'Praxisnahe Ratgeber rund ums Online Geld verdienen: passives Einkommen, Nebenjob, Affiliate, KI. Ehrliche Zahlen, kostenlose Anleitungen.',
    'canonical'   => $canonical,
    'active'      => 'ratgeber',
];

// Kurze Beschreibungen je bekanntem Silo (Fallback: generisch)
$siloDesc = [
    'online-geld-verdienen' => 'Seriöse Wege, online Geld zu verdienen — vom ersten Euro bis zum skalierbaren Einkommen.',
    'geld-verdienen-mit-ki' => 'Wie du mit KI-Tools echtes Geld verdienst — konkrete Methoden, ehrlich erklärt.',
    'passives-einkommen'    => 'Passive Einkommensquellen aufbauen — realistisch, mit Zahlen und Startkapital-Übersicht.',
    'nebenjob'              => 'Seriöse Nebenjobs von zuhause — flexibel, ortsunabhängig, mit Verdienst-Überblick.',
    'affiliate-marketing'   => 'Affiliate Marketing für Anfänger — vom ersten Setup bis zur ersten Provision.',
    'online-business-starten' => 'Dein Online-Business von Grund auf — Schritt für Schritt zum ersten Umsatz.',
];

require __DIR__ . '/marketing/_layout-start.php';
?>
<style>
.rgi-wrap{max-width:980px;margin:0 auto;padding:0 24px}
.rgi-head{text-align:center;padding:48px 0 36px;max-width:680px;margin:0 auto}
.rgi-head h1{font-size:clamp(2rem,5vw,3rem);margin-bottom:14px}
.rgi-head p{color:var(--mute);font-size:17px}
.rgi-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:18px;padding-bottom:64px}
.rgi-card{display:block;background:#fff;border:1px solid var(--border);border-radius:var(--r);padding:24px;transition:transform .25s,box-shadow .25s,border-color .25s}
.rgi-card:hover{transform:translateY(-4px);box-shadow:var(--shadow);border-color:var(--gold)}
.rgi-card h2{font-size:1.15rem;margin-bottom:8px;color:var(--ink)}
.rgi-card p{font-size:13.5px;color:var(--mute);line-height:1.55;margin-bottom:14px}
.rgi-card .cnt{font-size:12px;color:#a48530;font-weight:700}
@media(max-width:880px){.rgi-grid{grid-template-columns:repeat(2,1fr)}}
@media(max-width:600px){.rgi-grid{grid-template-columns:1fr}}
</style>

<div class="rgi-wrap">
  <header class="rgi-head">
    <span class="chip chip-gold mb-12">Ratgeber</span>
    <h1>Online Geld verdienen — <span class="gold-grad">ehrlich erklärt</span></h1>
    <p>Praxisnahe Anleitungen ohne leere Versprechen. Wähle ein Thema und leg los.</p>
  </header>
  <?php if (empty($silos)): ?>
    <p style="text-align:center;color:var(--mute);padding-bottom:60px">Bald gibt es hier die ersten Ratgeber.</p>
  <?php else: ?>
  <div class="rgi-grid">
    <?php foreach ($silos as $s):
        $label = ucwords(str_replace('-', ' ', $s->silo));
        $desc = $siloDesc[$s->silo] ?? ('Alle Ratgeber rund um ' . mb_strtolower($label) . '.');
    ?>
      <a class="rgi-card" href="/ratgeber/<?= htmlspecialchars($s->silo) ?>/">
        <h2><?= htmlspecialchars($label) ?></h2>
        <p><?= htmlspecialchars($desc) ?></p>
        <span class="cnt"><?= (int)$s->cnt ?> <?= ((int)$s->cnt === 1 ? 'Ratgeber' : 'Ratgeber') ?> →</span>
      </a>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
</div>
<?php require __DIR__ . '/marketing/_layout-end.php'; ?>
