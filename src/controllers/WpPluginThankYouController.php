<?php
/**
 * glulando.de — WP-Plugin Thank-You Controller v1.1 (20.05.2026)
 *
 * v1.1: Cover-Block angepasst fuer transparente PNGs:
 *       - Kein Border-Radius/Box-Shadow am Bild (zerschneidet sonst die Transparenz)
 *       - drop-shadow filter statt box-shadow (folgt der Alpha-Kontur)
 *       - kein eigener Hintergrund am Container
 *
 * Oeffentliche Dankesseite nach DS24-Kauf eines WordPress-Plugins.
 *  - URL: https://glulando.de/plugin/danke/{slug}
 *  - Nutzt das Marketing-Layout (_layout-start.php / _layout-end.php)
 *    → identischer Header + Footer wie glulando.de Hauptseite
 *  - Zeigt: 3D-Cover (transparent), Plugin-Name, Beschreibung, Lizenz-Hinweis,
 *    DS24-Pflichthinweis "Abbuchung durch Digistore24 GmbH"
 *  - Optional: custom thank_you_text vom SuperAdmin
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
                    cover_url, thank_you_text, status
               FROM wp_plugins
              WHERE slug = ?
              LIMIT 1",
            [$slug]
        );

        if (!$plugin) { $this->renderError('Plugin nicht gefunden'); return; }

        $this->renderPage($plugin);
    }

    private function renderPage(object $p): void
    {
        $meta = [
            'title'       => 'Kauf erfolgreich — ' . $p->name . ' | Glulando',
            'description' => 'Vielen Dank fuer deinen Kauf. Deine Lizenz-Daten kommen in den naechsten Minuten per E-Mail.',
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

        // v1.1: drop-shadow statt box-shadow (folgt der Alpha-Kontur transparenter PNGs)
        $coverBlock = $cover
            ? '<div style="margin:0 auto 32px;max-width:300px;text-align:center"><img src="' . $cover . '" alt="' . $name . '" style="width:100%;height:auto;display:block;filter:drop-shadow(0 24px 40px rgba(15,15,15,.18)) drop-shadow(0 6px 12px rgba(15,15,15,.08))" loading="eager"></div>'
            : '<div style="margin:0 auto 32px;width:240px;height:320px;background:linear-gradient(135deg,#dbeafe,#e0e7ff);border-radius:14px;display:flex;align-items:center;justify-content:center;font-size:80px">&#128268;</div>';

        $loginUrl = 'https://app.glulando.de/login';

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

              <div style="background:var(--gold-bg);border:1px solid var(--gold);border-radius:10px;padding:18px 22px;margin:24px 0;text-align:left">
                <div style="font-weight:700;font-size:14px;color:#8a6a1f;margin-bottom:8px">
                  &#128231; Deine Lizenz-Daten kommen per E-Mail
                </div>
                <p style="font-size:13.5px;color:var(--ink-2);line-height:1.6;margin:0">
                  In den naechsten Minuten erhaeltst du eine E-Mail mit deinem Lizenz-Key und dem Plugin-Download. Pruefe auch deinen Spam-Ordner. Login &amp; Verwaltung erfolgen ueber dein Glulando-Dashboard.
                </p>
              </div>

              <a href="<?= $loginUrl ?>" class="btn btn-primary" style="width:100%;max-width:320px;margin:0 auto;display:inline-flex">
                Zum Login &rarr;
              </a>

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
