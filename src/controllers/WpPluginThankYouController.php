<?php
/**
 * glulando.de — WP-Plugin Thank-You Controller v1.3 (06.08.2026)
 *
 * v1.3 06.08.2026: + Bonus-Kurs-Hinweis. Hat das gekaufte Plugin ein
 *       linked_course_id auf einen publizierten Kurs, sieht der Kaeufer
 *       das JETZT direkt auf der Danke-Seite (eigener Block + zusaetzlicher
 *       Schritt in der Anleitung). Vorher war der Kurs zwar automatisch
 *       freigeschaltet (WpPluginLicenseService::enrollLinkedCourse), aber
 *       der Kaeufer erfuhr nirgends davon. Rein additiv — ohne verknuepften
 *       Kurs ist die Seite identisch zu v1.2.
 * v1.2 12.06.2026: Ziel-Community-Routing. Wenn das Plugin eine
 *       target_webapp_id gesetzt hat, wird der Kaeufer zur Register-Seite
 *       DIESER Community (eigene Subdomain) geleitet statt zur Haupt-
 *       community (app.glulando.de). Lizenz bleibt ueber die Kauf-Email
 *       korrekt zugeordnet, egal in welcher Community registriert wird.
 * v1.1 20.05.2026: CTA auf /register (statt /login) — DSGVO-konformer
 *       Doppel-Opt-In-Flow: Kaeufer erstellt aktiv seinen Account mit
 *       der Kauf-Email. Plus deutlicher Anleitungs-Block "So findest
 *       du dein Plugin in der Community" direkt auf der Seite.
 * v1.0 20.05.2026: Initial.
 */
namespace Glulando\Controllers;

use Glulando\Core\Database;

class WpPluginThankYouController
{
    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    public function show(array $params): void
    {
        $slug = strtolower(trim((string)($params['slug'] ?? '')));
        if ($slug === '' || !preg_match('/^[a-z0-9][a-z0-9\-]{0,99}$/', $slug)) {
            $this->renderError('Plugin nicht gefunden'); return;
        }

        $plugin = $this->db->queryOne(
            "SELECT id, slug, name, description, current_version,
                    cover_url, thank_you_text, status, target_webapp_id,
                    linked_course_id
               FROM wp_plugins
              WHERE slug = ?
              LIMIT 1",
            [$slug]
        );

        if (!$plugin) { $this->renderError('Plugin nicht gefunden'); return; }

        // DS24 reicht die Kauf-Email als Query-Parameter "email" durch
        // (Thank-You-URL kann z.B. mit ?email=[email] konfiguriert werden).
        $buyerEmail = '';
        if (!empty($_GET['email'])) {
            $candidate = filter_var(trim((string)$_GET['email']), FILTER_VALIDATE_EMAIL);
            if ($candidate) $buyerEmail = $candidate;
        }

        // v1.2: Ziel-Community-Subdomain aufloesen (falls gesetzt).
        // NULL/0 -> Hauptcommunity (app.glulando.de).
        $targetSubdomain = '';
        if (!empty($plugin->target_webapp_id)) {
            $wa = $this->db->queryOne(
                "SELECT subdomain FROM webapps
                  WHERE id = ? AND status = 'active' LIMIT 1",
                [(int)$plugin->target_webapp_id]
            );
            if ($wa && !empty($wa->subdomain)) {
                $sub = strtolower(trim((string)$wa->subdomain));
                if (preg_match('/^[a-z0-9][a-z0-9\-]{0,99}$/', $sub)) {
                    $targetSubdomain = $sub;
                }
            }
        }

        // v1.3: Verknuepften Bonus-Kurs laden (nur wenn published).
        // Fail-silent: bei DB-Problem bleibt die Seite exakt wie v1.2.
        $course = null;
        if (!empty($plugin->linked_course_id)) {
            try {
                $course = $this->db->queryOne(
                    "SELECT c.id, c.title,
                            (SELECT COUNT(*) FROM course_videos WHERE course_id = c.id) AS lesson_count
                       FROM courses c
                      WHERE c.id = ? AND c.status = 'published'
                      LIMIT 1",
                    [(int)$plugin->linked_course_id]
                );
            } catch (\Throwable $e) {
                error_log('[WpPluginThankYou] Kurs-Lookup: ' . $e->getMessage());
                $course = null;
            }
        }

        $this->renderPage($plugin, $buyerEmail, $targetSubdomain, $course);
    }

    private function renderPage(object $p, string $buyerEmail = '', string $targetSubdomain = '', ?object $course = null): void
    {
        $meta = [
            'title'       => 'Kauf erfolgreich — ' . $p->name . ' | Glulando',
            'description' => 'Vielen Dank fuer deinen Kauf. Erstelle jetzt deinen Account, um dein Plugin abzurufen.',
            'canonical'   => 'https://glulando.de/plugin/danke/' . urlencode($p->slug),
            'active'      => '',
        ];

        $name    = htmlspecialchars((string)$p->name, ENT_QUOTES);
        $desc    = htmlspecialchars((string)($p->description ?? ''), ENT_QUOTES);
        $version = htmlspecialchars((string)($p->current_version ?? '1.0.0'), ENT_QUOTES);
        $cover   = !empty($p->cover_url) ? htmlspecialchars((string)$p->cover_url, ENT_QUOTES) : '';
        $custom  = !empty($p->thank_you_text)
            ? '<div style="margin:18px 0;padding:14px 18px;background:var(--surface);border:1px solid var(--border);border-radius:10px;font-size:14.5px;color:var(--ink-2);line-height:1.6">' . nl2br(htmlspecialchars((string)$p->thank_you_text, ENT_QUOTES)) . '</div>'
            : '';

        $coverBlock = $cover
            ? '<div style="margin:0 auto 28px;max-width:280px"><img src="' . $cover . '" alt="' . $name . '" style="width:100%;height:auto;border-radius:14px;box-shadow:0 24px 60px -16px rgba(15,15,15,.25);display:block" loading="eager"></div>'
            : '<div style="margin:0 auto 28px;width:280px;height:380px;background:linear-gradient(135deg,#1E3A8A,#1E40AF);border-radius:14px;display:flex;align-items:center;justify-content:center;font-size:96px">&#128268;</div>';

        // v1.3: Bonus-Kurs-Block + zusaetzlicher Anleitungsschritt.
        // Beide leer, wenn kein verknuepfter Kurs existiert.
        $courseBlock = '';
        $courseStep  = '';
        if ($course) {
            $courseTitle = htmlspecialchars((string)$course->title, ENT_QUOTES);
            $lessonCount = (int)($course->lesson_count ?? 0);
            $lessonTxt   = $lessonCount > 0 ? $lessonCount . ' Lektionen' : 'Videokurs';
            $courseBlock = '<div style="background:#faf5ff;border:1px solid #d8b4fe;border-radius:10px;padding:18px 22px;margin:22px 0 0;text-align:left">'
                . '<div style="font-weight:700;font-size:14px;color:#7e22ce;margin-bottom:8px">&#127891; Inklusive: Bonus-Videokurs</div>'
                . '<p style="font-size:14px;color:var(--ink-2);line-height:1.55;margin:0 0 6px"><strong>' . $courseTitle . '</strong> &middot; ' . $lessonTxt . '</p>'
                . '<p style="font-size:12.5px;color:var(--mute);line-height:1.55;margin:0">Der Kurs wird deinem Account automatisch freigeschaltet &mdash; sobald du ihn unten mit deiner Kauf-E-Mail erstellst.</p>'
                . '</div>';
            $courseStep = '<li>Deinen <strong>Bonus-Kurs</strong> startest du an derselben Stelle &mdash; direkt unter diesem Plugin</li>';
        }

        // Register-Flow statt Login — DSGVO-konformer Account-Aufbau.
        // v1.2: Wenn Ziel-Community gesetzt -> deren Subdomain, sonst app (Haupt).
        $registerHost = $targetSubdomain !== ''
            ? $targetSubdomain . '.glulando.de'
            : 'app.glulando.de';
        $registerUrl = 'https://' . $registerHost . '/register';
        if ($buyerEmail !== '') {
            $registerUrl .= '?email=' . urlencode($buyerEmail);
        }
        $registerUrlEsc = htmlspecialchars($registerUrl, ENT_QUOTES);
        $emailHint = $buyerEmail !== ''
            ? '<div style="margin-top:10px;font-size:12.5px;color:var(--mute)">Wir haben deine Kauf-Adresse vorausgefuellt: <strong style="color:var(--ink-2)">' . htmlspecialchars($buyerEmail, ENT_QUOTES) . '</strong></div>'
            : '<div style="margin-top:10px;font-size:12.5px;color:var(--mute)">Wichtig: Verwende dieselbe E-Mail-Adresse wie beim Kauf &mdash; nur so wird dein Plugin automatisch deinem Account zugeordnet.</div>';

        require __DIR__ . '/../../public/views/marketing/_layout-start.php';
        ?>
        <main style="padding:60px 0 40px;background:var(--bg);min-height:60vh">
          <div class="container" style="max-width:680px">
            <div style="text-align:center;margin-bottom:32px">
              <div style="display:inline-flex;align-items:center;gap:8px;padding:6px 14px;border-radius:999px;background:#e8f5ec;border:1px solid #a8d8be;color:#1a8c63;font-size:13px;font-weight:700;margin-bottom:18px">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><polyline points="20 6 9 17 4 12"/></svg>
                Kauf erfolgreich
              </div>
              <h1 style="font-size:clamp(1.8rem,4vw,2.6rem);margin-bottom:10px">Vielen Dank!</h1>
              <p style="color:var(--mute);font-size:16px;max-width:480px;margin:0 auto;line-height:1.55">
                Dein Kauf von <strong style="color:var(--ink)"><?= $name ?></strong> war erfolgreich.
              </p>
            </div>

            <?= $coverBlock ?>

            <div style="background:#fff;border:1px solid var(--border);border-radius:14px;padding:28px;box-shadow:var(--shadow);text-align:center">
              <div style="display:inline-block;padding:4px 12px;background:var(--gold-bg);border:1px solid var(--gold);border-radius:6px;font-size:12px;font-weight:700;color:#8a6a1f;letter-spacing:.3px;margin-bottom:14px">
                v<?= $version ?>
              </div>
              <h2 style="font-size:22px;margin-bottom:8px"><?= $name ?></h2>
              <?php if ($desc !== ''): ?>
                <p style="color:var(--mute);font-size:14.5px;line-height:1.6;margin-bottom:18px"><?= $desc ?></p>
              <?php endif; ?>

              <?= $custom ?>

              <?= $courseBlock ?>

              <!-- Schritt 1: Account erstellen -->
              <div style="background:#eef2ff;border:1px solid #c7d2fe;border-radius:10px;padding:18px 22px;margin:24px 0 18px;text-align:left">
                <div style="font-weight:700;font-size:14px;color:#3730a3;margin-bottom:8px">
                  &#128272; Schritt 1: Erstelle deinen kostenlosen Account
                </div>
                <p style="font-size:13.5px;color:var(--ink-2);line-height:1.6;margin:0">
                  Damit du dein Plugin abrufen kannst, brauchst du einen Glulando-Account. Das geht in 30 Sekunden &mdash; ganz ohne weitere Kosten.
                </p>
              </div>

              <a href="<?= $registerUrlEsc ?>" class="btn btn-primary" style="width:100%;max-width:360px;margin:0 auto;display:inline-flex">
                Jetzt Account erstellen &rarr;
              </a>
              <?= $emailHint ?>

              <!-- Schritt 2: Wo finde ich mein Plugin -->
              <div style="background:#f0fdf4;border:1px solid #86efac;border-radius:10px;padding:18px 22px;margin:28px 0 18px;text-align:left">
                <div style="font-weight:700;font-size:14px;color:#15803d;margin-bottom:10px">
                  &#128221; Schritt 2: So findest du alles
                </div>
                <ol style="margin:0;padding-left:20px;font-size:13.5px;color:var(--ink-2);line-height:1.7">
                  <li>Nach dem Login &ouml;ffnest du <strong>Mein Bereich &rarr; Meine Plugins</strong></li>
                  <li>Dort findest du deinen <strong>Lizenz-Schl&uuml;ssel</strong> sowie den Download-Link</li>
                  <?= $courseStep ?>
                  <li>WordPress-Installation: <em>Plugins &rarr; Neu hinzuf&uuml;gen &rarr; Plugin hochladen</em></li>
                  <li>Nach Aktivierung deinen Lizenz-Schl&uuml;ssel in den Plugin-Einstellungen eintragen</li>
                </ol>
              </div>

              <div style="background:var(--gold-bg);border:1px solid var(--gold);border-radius:10px;padding:14px 20px;margin:18px 0 0;text-align:left">
                <p style="font-size:13px;color:var(--ink-2);line-height:1.55;margin:0">
                  &#128231; Du bekommst zus&auml;tzlich eine Best&auml;tigungs-E-Mail von <strong>Digistore24</strong> mit deiner Rechnung. Pr&uuml;fe auch den Spam-Ordner.
                </p>
              </div>

              <div style="margin-top:24px;padding-top:18px;border-top:1px solid var(--border);font-size:12.5px;color:var(--mute);line-height:1.5">
                &#128179; Abbuchung erfolgt durch <strong style="color:var(--ink-2)">Digistore24 GmbH</strong>
                <br>
                <span style="font-size:11.5px;color:var(--dim)">Bei Fragen: <a href="mailto:support@glulando.de" style="color:#8a6a1f;font-weight:600">support@glulando.de</a></span>
              </div>
            </div>
          </div>
        </main>
        <?php
        require __DIR__ . '/../../public/views/marketing/_layout-end.php';
    }

    private function renderError(string $message): void
    {
        $meta = ['title' => 'Plugin nicht gefunden | Glulando', 'description' => '', 'canonical' => 'https://glulando.de/', 'active' => ''];
        $msg = htmlspecialchars($message, ENT_QUOTES);
        http_response_code(404);
        require __DIR__ . '/../../public/views/marketing/_layout-start.php';
        echo '<main style="padding:80px 0;background:var(--bg);min-height:60vh"><div class="container" style="max-width:520px;text-align:center"><div style="font-size:64px;margin-bottom:16px">&#10071;&#65039;</div><h1 style="margin-bottom:10px">' . $msg . '</h1><p style="color:var(--mute);margin-bottom:24px">Der angeforderte Link ist ungueltig oder das Plugin existiert nicht mehr.</p><a href="https://glulando.de" class="btn btn-primary">&larr; Zur Startseite</a></div></main>';
        require __DIR__ . '/../../public/views/marketing/_layout-end.php';
    }
}
