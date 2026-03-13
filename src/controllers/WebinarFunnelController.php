<?php
/**
 * WebinarFunnelController v1.0 — 4-Seiten-Funnel
 * 
 * Seite 1: /w/{slug}        → Anmeldung (WebinarLandingController)
 * Seite 2: /w/{slug}/live    → Webinar-Raum (nur bestaetigte Teilnehmer)
 * Seite 3: /w/{slug}/replay  → Replay (nur wenn replay_available)
 * Seite 4: /w/{slug}/danke   → Danke-Seite mit CTA
 *
 * Alle Seiten teilen das gleiche Branding der Landing-Config.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;

class WebinarFunnelController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    // ═══════════════════════════════════════════════════════════
    //  SEITE 2: WEBINAR-RAUM (/w/{slug}/live)
    // ═══════════════════════════════════════════════════════════

    public function live(string $slug = ''): void
    {
        $w = $this->loadWebinar($slug);
        if (!$w) { $this->show404(); return; }

        // Zugang pruefen: E-Mail aus Query-Param oder Session
        $email = $this->getViewerEmail();
        $reg = null;
        if ($w->registration_required && $email) {
            $reg = $this->db->queryOne(
                "SELECT id, confirmed, attended FROM webinar_registrations 
                 WHERE webinar_id = ? AND email = ? AND confirmed = 1 LIMIT 1",
                [$w->id, $email]
            );
            if (!$reg) {
                header("Location: /w/{$slug}?access=denied");
                exit;
            }
            // attended markieren
            if (!$reg->attended) {
                $this->db->execute(
                    "UPDATE webinar_registrations SET attended = 1 WHERE id = ?",
                    [$reg->id]
                );
            }
        }

        $cfg = $this->getConfig($w);
        $fakeChats = $this->db->query(
            "SELECT name, message, show_at_second FROM webinar_fake_chats 
             WHERE webinar_id = ? ORDER BY show_at_second ASC",
            [$w->id]
        );

        $data = [
            'webinar'   => $w,
            'cfg'       => $cfg,
            'fakeChats' => $fakeChats,
            'page'      => 'live',
        ];

        $this->renderFunnelPage($data);
    }

    // ═══════════════════════════════════════════════════════════
    //  SEITE 3: REPLAY (/w/{slug}/replay)
    // ═══════════════════════════════════════════════════════════

    public function replay(string $slug = ''): void
    {
        $w = $this->loadWebinar($slug);
        if (!$w || !$w->replay_available) { $this->show404(); return; }

        $cfg = $this->getConfig($w);
        $data = [
            'webinar' => $w,
            'cfg'     => $cfg,
            'page'    => 'replay',
        ];

        $this->renderFunnelPage($data);
    }

    // ═══════════════════════════════════════════════════════════
    //  SEITE 4: DANKE (/w/{slug}/danke)
    // ═══════════════════════════════════════════════════════════

    public function danke(string $slug = ''): void
    {
        $w = $this->loadWebinar($slug);
        if (!$w) { $this->show404(); return; }

        $cfg = $this->getConfig($w);
        $tyConfig = $w->thank_you_config ? json_decode($w->thank_you_config, true) : [];

        $data = [
            'webinar'     => $w,
            'cfg'         => $cfg,
            'tyConfig'    => $tyConfig,
            'page'        => 'danke',
        ];

        $this->renderFunnelPage($data);
    }

    // ═══════════════════════════════════════════════════════════
    //  HELPERS
    // ═══════════════════════════════════════════════════════════

    private function loadWebinar(string $slug): ?object
    {
        if (empty($slug)) return null;
        return $this->db->queryOne(
            "SELECT w.*, wa.subdomain FROM webinars w
             JOIN webapps wa ON wa.id = w.webapp_id
             WHERE w.slug = ? LIMIT 1",
            [$slug]
        );
    }

    private function getConfig(object $w): array
    {
        return $w->landing_config ? json_decode($w->landing_config, true) : [];
    }

    private function getViewerEmail(): string
    {
        // 1. Query-Param (aus E-Mail-Link)
        $email = trim(strtolower($_GET['email'] ?? ''));
        if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
            // In Cookie speichern fuer Folgeseiten
            setcookie('gl_webinar_email', $email, time() + 86400 * 7, '/', '', true, true);
            return $email;
        }
        // 2. Cookie
        return trim(strtolower($_COOKIE['gl_webinar_email'] ?? ''));
    }

    private function renderFunnelPage(array $data): void
    {
        ob_start();
        extract($data);
        $viewFile = __DIR__ . '/../../public/views/webinar-funnel.php';
        if (file_exists($viewFile)) {
            require $viewFile;
        } else {
            // Inline-Fallback
            $this->renderInlineFunnel($data);
        }
        $html = ob_get_clean();
        header('Content-Type: text/html; charset=UTF-8');
        echo $html;
        exit;
    }

    private function renderInlineFunnel(array $data): void
    {
        $w = $data['webinar'];
        $cfg = $data['cfg'] ?? [];
        $page = $data['page'];
        $accent = $cfg['accent_color'] ?? '#6366f1';
        $title = htmlspecialchars($w->title ?? 'Webinar');
        $slug = htmlspecialchars($w->slug ?? '');

        echo "<!DOCTYPE html><html lang='de'><head><meta charset='UTF-8'><meta name='viewport' content='width=device-width,initial-scale=1'>";
        echo "<title>{$title}</title>";
        echo "<style>*{margin:0;padding:0;box-sizing:border-box}body{font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',sans-serif;background:#0f172a;color:#e2e8f0;min-height:100vh;display:flex;flex-direction:column;align-items:center;padding:20px}";
        echo ".container{max-width:800px;width:100%;margin:0 auto}";
        echo ".video-wrap{position:relative;width:100%;padding-bottom:56.25%;background:#1e293b;border-radius:12px;overflow:hidden;margin:20px 0}";
        echo ".video-wrap iframe,.video-wrap video{position:absolute;top:0;left:0;width:100%;height:100%}";
        echo ".cta-box{background:linear-gradient(135deg,{$accent},#7c3aed);padding:24px;border-radius:12px;text-align:center;margin:20px 0}";
        echo ".cta-btn{display:inline-block;background:#fff;color:#1e293b;padding:14px 32px;border-radius:8px;font-weight:700;text-decoration:none;font-size:16px}";
        echo ".nav-links{display:flex;gap:12px;margin:20px 0;flex-wrap:wrap}.nav-links a{color:#94a3b8;text-decoration:none;font-size:14px;padding:8px 16px;border-radius:6px;border:1px solid #334155}";
        echo ".nav-links a:hover,.nav-links a.active{color:#fff;border-color:{$accent};background:rgba(99,102,241,0.1)}";
        echo "@media(max-width:600px){body{padding:12px}.cta-btn{width:100%;display:block}}</style></head><body>";
        echo "<div class='container'>";
        echo "<h1 style='font-size:24px;margin-bottom:4px;text-align:center;'>{$title}</h1>";

        // Navigation
        echo "<div class='nav-links' style='justify-content:center;'>";
        echo "<a href='/w/{$slug}'" . ($page === 'landing' ? " class='active'" : "") . ">Anmeldung</a>";
        echo "<a href='/w/{$slug}/live'" . ($page === 'live' ? " class='active'" : "") . ">Webinar</a>";
        if ($w->replay_available) {
            echo "<a href='/w/{$slug}/replay'" . ($page === 'replay' ? " class='active'" : "") . ">Aufzeichnung</a>";
        }
        echo "</div>";

        if ($page === 'live' || $page === 'replay') {
            $videoUrl = htmlspecialchars($w->video_url ?? '');
            echo "<div class='video-wrap'>";
            if (str_contains($videoUrl, 'youtube') || str_contains($videoUrl, 'youtu.be')) {
                preg_match('/(?:v=|\/)([\w-]{11})/', $videoUrl, $m);
                $ytId = $m[1] ?? '';
                echo "<iframe src='https://www.youtube.com/embed/{$ytId}?autoplay=1&rel=0' allow='autoplay;fullscreen' allowfullscreen></iframe>";
            } elseif (!empty($videoUrl)) {
                echo "<video src='{$videoUrl}' controls autoplay playsinline></video>";
            } else {
                echo "<div style='position:absolute;top:50%;left:50%;transform:translate(-50%,-50%);text-align:center;'><p style='font-size:18px;'>Video wird vorbereitet...</p></div>";
            }
            echo "</div>";

            // CTA (nach cta_timestamp)
            if (!empty($w->cta_url)) {
                $ctaText = htmlspecialchars($w->cta_button_text ?: 'Jetzt sichern');
                $ctaUrl = htmlspecialchars($w->cta_url);
                echo "<div class='cta-box'>";
                if (!empty($w->cta_text)) echo "<p style='margin-bottom:12px;font-size:18px;'>" . htmlspecialchars($w->cta_text) . "</p>";
                echo "<a href='{$ctaUrl}' class='cta-btn'>{$ctaText}</a>";
                echo "</div>";
            }
        } elseif ($page === 'danke') {
            $tyConfig = $data['tyConfig'] ?? [];
            $headline = htmlspecialchars($tyConfig['headline'] ?? 'Vielen Dank!');
            $text = htmlspecialchars($tyConfig['text'] ?? 'Du hast den richtigen Schritt gemacht.');
            echo "<div style='text-align:center;padding:60px 20px;'>";
            echo "<div style='font-size:48px;margin-bottom:16px;'>✅</div>";
            echo "<h2 style='font-size:28px;margin-bottom:12px;'>{$headline}</h2>";
            echo "<p style='color:#94a3b8;font-size:16px;max-width:480px;margin:0 auto 24px;'>{$text}</p>";
            if (!empty($tyConfig['cta_url'])) {
                $ctaText = htmlspecialchars($tyConfig['cta_text'] ?? 'Weiter');
                echo "<a href='" . htmlspecialchars($tyConfig['cta_url']) . "' class='cta-btn'>{$ctaText}</a>";
            }
            echo "</div>";
        }

        echo "</div></body></html>";
    }

    private function show404(): void
    {
        http_response_code(404);
        echo '<!DOCTYPE html><html><head><meta charset="UTF-8"><title>Nicht gefunden</title></head><body style="font-family:sans-serif;text-align:center;padding:60px;background:#0f172a;color:#e2e8f0;"><h1>404</h1><p>Seite nicht gefunden.</p></body></html>';
        exit;
    }
}
