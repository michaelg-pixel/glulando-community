<?php
/**
 * glulando.de — Branding Controller v1.9 (Lite)
 * v1.9 15.05.2026: isValidMediaUrl() akzeptiert jetzt auch /assets/...
 *       (Default-Plattform-Assets wie /assets/img/default-logo.png).
 *       Vorher: Beim Speichern wurde der Default-Favicon-Wert als ungueltig
 *       abgelehnt und blockierte gleichzeitige andere Aenderungen.
 * v1.8: + autoGenerate() — Trigger fuer BrandingAutoGenService.
 *       Body: {niche: string, community_name?: string}
 *       Generiert Logo (fal.ai) + Slogan + Farben (AI) und speichert direkt.
 *       Onboarding ruft den Service direkt PHP-seitig auf (nicht via HTTP).
 * v1.7: Lite-Cleanup: E-Mail-Felder, custom_css, custom_domains-Query entfernt.
 * v1.6: + Push Notification Icon (push_icon_url)
 * v1.5: + Dashboard Config (Welcome Video/Text, Featured Content)
 * v1.4: + Push-Banner Customization (Farben, Texte, Emoji, Bild)
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\BrandingAutoGenService;

class BrandingController
{
    private Database $db;
    private array $allowedFonts = ['Inter','Poppins','Roboto','Open Sans','Montserrat','Lato','Nunito','Raleway'];

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function get(array $params = []): void
    {
        $wid = $GLOBALS['webapp_id'];
        $row = $this->db->query(
            "SELECT name, logo_url, favicon_url, primary_color, secondary_color, accent_color,
                    footer_links, social_links, font_family, welcome_message, login_bg_url,
                    powered_by_visible, subdomain, dark_mode, onboarding_text,
                    push_banner_enabled, push_banner_title, push_banner_text,
                    push_banner_btn_text, push_banner_btn_emoji, push_banner_bg_color,
                    push_banner_text_color, push_banner_btn_color, push_banner_btn_text_color,
                    push_banner_image_url, push_banner_icon, push_icon_url,
                    dashboard_welcome_video, dashboard_welcome_text, dashboard_featured_json
             FROM webapps WHERE id = ?", [$wid]);
        if (empty($row)) { Response::error('WebApp nicht gefunden.', 404); return; }

        $b = $row[0];
        $b->footer_links = json_decode($b->footer_links ?: '[]', false);
        $b->social_links = json_decode($b->social_links ?: '{}', false);
        $b->dashboard_featured = json_decode($b->dashboard_featured_json ?: '{}', false);
        unset($b->dashboard_featured_json);
        $b->dark_mode = (bool)$b->dark_mode;
        $b->push_banner_enabled = (bool)($b->push_banner_enabled ?? true);

        Response::success(['branding' => $b, 'allowed_fonts' => $this->allowedFonts]);
    }

    /**
     * v1.8: Auto-Generierung.
     * POST /api/admin/branding/auto-generate
     * Body: { "niche": "Fitness", "community_name": "Anna Coaching" }
     */
    public function autoGenerate(array $params = []): void
    {
        $wid = (int)($GLOBALS['webapp_id'] ?? 0);
        if ($wid <= 0) { Response::error('WebApp-ID fehlt.', 400); return; }

        $data = json_decode(file_get_contents('php://input'), true) ?: [];
        $niche = trim((string)($data['niche'] ?? ''));
        $communityName = trim((string)($data['community_name'] ?? ''));

        if ($niche === '') { Response::error('Nische erforderlich.', 422); return; }
        if (mb_strlen($niche) > 100) { Response::error('Nische zu lang (max 100 Zeichen).', 422); return; }
        if (mb_strlen($communityName) > 100) { Response::error('Community-Name zu lang.', 422); return; }

        try {
            $svc = new BrandingAutoGenService($wid);
            $result = $svc->generate($niche, $communityName);
            Response::success([
                'message'  => 'Branding erfolgreich generiert.',
                'branding' => $result,
            ]);
        } catch (\Throwable $e) {
            error_log("[BrandingController::autoGenerate] " . $e->getMessage());
            Response::error('Generierung fehlgeschlagen: ' . $e->getMessage(), 500);
        }
    }

    public function update(array $params = []): void
    {
        $wid = $GLOBALS['webapp_id'];
        $data = json_decode(file_get_contents('php://input'), true);
        if (!$data) { Response::error('Keine Daten.', 422); return; }

        $sets = []; $vals = [];

        if (isset($data['name'])) {
            $name = mb_substr(trim($data['name']), 0, 100);
            if ($name === '') { Response::error('Name darf nicht leer sein.', 422); return; }
            $sets[] = "name = ?"; $vals[] = $name;
        }

        foreach (['logo_url','favicon_url','login_bg_url','push_banner_image_url','dashboard_welcome_video','push_icon_url'] as $f) {
            if (isset($data[$f])) {
                $v = trim($data[$f]);
                if ($v !== '' && !$this->isValidMediaUrl($v)) {
                    Response::error("Ungueltige URL fuer {$f}.", 422); return;
                }
                $sets[] = "{$f} = ?"; $vals[] = $v ?: null;
            }
        }

        foreach (['primary_color','secondary_color','accent_color',
                   'push_banner_bg_color','push_banner_text_color',
                   'push_banner_btn_color','push_banner_btn_text_color'] as $c) {
            if (isset($data[$c])) {
                if (!preg_match('/^#[0-9A-Fa-f]{6}$/', $data[$c])) {
                    Response::error("Ungueltiger Farbcode fuer {$c}.", 422); return;
                }
                $sets[] = "{$c} = ?"; $vals[] = $data[$c];
            }
        }

        if (isset($data['font_family'])) {
            if (!in_array($data['font_family'], $this->allowedFonts)) {
                Response::error('Font nicht erlaubt.', 422); return;
            }
            $sets[] = "font_family = ?"; $vals[] = $data['font_family'];
        }

        if (isset($data['footer_links'])) {
            $links = $data['footer_links'];
            if (!is_array($links) || count($links) > 6) {
                Response::error('Maximal 6 Footer-Links.', 422); return;
            }
            foreach ($links as $l) {
                if (empty($l['label']) || empty($l['url'])) {
                    Response::error('Jeder Link braucht label und url.', 422); return;
                }
            }
            $sets[] = "footer_links = ?"; $vals[] = json_encode($links, JSON_UNESCAPED_UNICODE);
        }

        if (isset($data['social_links'])) {
            $allowed = ['instagram','youtube','tiktok','facebook','linkedin','twitter','website'];
            $social = [];
            foreach ($data['social_links'] as $k => $v) {
                if (in_array($k, $allowed) && is_string($v)) $social[$k] = trim($v);
            }
            $sets[] = "social_links = ?"; $vals[] = json_encode($social, JSON_UNESCAPED_UNICODE);
        }

        // Dashboard Featured Content (JSON) — bleibt fuer abwaertskompatibilitaet
        if (isset($data['dashboard_featured'])) {
            $feat = $data['dashboard_featured'];
            if (is_array($feat) && !empty($feat['type'])) {
                $clean = [
                    'type'        => mb_substr($feat['type'] ?? '', 0, 50),
                    'title'       => mb_substr($feat['title'] ?? '', 0, 200),
                    'description' => mb_substr($feat['description'] ?? '', 0, 500),
                    'link'        => mb_substr($feat['link'] ?? '', 0, 500),
                    'image_url'   => mb_substr($feat['image_url'] ?? '', 0, 500),
                ];
                $sets[] = "dashboard_featured_json = ?";
                $vals[] = json_encode($clean, JSON_UNESCAPED_UNICODE);
            } else {
                $sets[] = "dashboard_featured_json = ?"; $vals[] = null;
            }
        }

        // Text fields with max lengths (E-Mail-Felder entfernt: sender_name, reply_to_email)
        $textFields = [
            'welcome_message' => 500, 'onboarding_text' => 500,
            'push_banner_title' => 200, 'push_banner_text' => 500,
            'push_banner_btn_text' => 100, 'dashboard_welcome_text' => 500
        ];
        foreach ($textFields as $f => $max) {
            if (isset($data[$f])) {
                $sets[] = "{$f} = ?"; $vals[] = mb_substr(trim($data[$f]), 0, $max);
            }
        }

        // Emoji fields
        foreach (['push_banner_icon','push_banner_btn_emoji'] as $f) {
            if (isset($data[$f])) {
                $sets[] = "{$f} = ?"; $vals[] = mb_substr(trim($data[$f]), 0, 10);
            }
        }

        // Boolean fields
        foreach (['powered_by_visible','dark_mode','push_banner_enabled'] as $f) {
            if (isset($data[$f])) {
                $sets[] = "{$f} = ?"; $vals[] = $data[$f] ? 1 : 0;
            }
        }

        if (empty($sets)) { Response::error('Keine Aenderungen.', 422); return; }

        $vals[] = $wid;
        $this->db->query("UPDATE webapps SET " . implode(', ', $sets) . " WHERE id = ?", $vals);
        Response::success(['message' => 'Branding gespeichert.']);
    }

    /**
     * v1.9: Akzeptiert: vollstaendige URLs, /uploads/..., /assets/...
     * /assets/ sind statische Plattform-Default-Assets (default-logo.png etc.)
     */
    private function isValidMediaUrl(string $v): bool
    {
        if (filter_var($v, FILTER_VALIDATE_URL)) return true;
        if (preg_match('#^/uploads/[a-zA-Z0-9_./-]+$#', $v)) return true;
        if (preg_match('#^/assets/[a-zA-Z0-9_./-]+$#', $v)) return true;
        return false;
    }
}
