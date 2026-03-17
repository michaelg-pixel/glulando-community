<?php
/**
 * glulando.de — Branding Public Controller v1.1
 * v1.1: + sidebar_labels aus webapp_settings
 * Liefert Branding-Daten fuer den Member-Bereich (readonly)
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class BrandingPublicController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /** GET /webapp/branding */
    public function get(array $params = []): void
    {
        $wid = $GLOBALS['webapp_id'] ?? null;
        if (!$wid) { Response::error('Keine WebApp.', 404); return; }

        $b = $this->db->queryOne(
            "SELECT name, logo_url, favicon_url, primary_color, secondary_color, accent_color,
                    font_family, welcome_message, login_bg_url, footer_links, social_links,
                    powered_by_visible, dark_mode, custom_css, onboarding_text
             FROM webapps WHERE id = ?", [$wid]);

        if (!$b) { Response::error('WebApp nicht gefunden.', 404); return; }

        // Sidebar-Labels aus webapp_settings laden
        $lblRow = $this->db->queryOne(
            "SELECT setting_value FROM webapp_settings WHERE webapp_id = ? AND setting_key = 'sidebar_labels' LIMIT 1",
            [$wid]
        );
        $sidebarLabels = $lblRow ? json_decode($lblRow->setting_value, true) : [];

        Response::success([
            'name' => $b->name,
            'logo_url' => $b->logo_url,
            'favicon_url' => $b->favicon_url,
            'primary_color' => $b->primary_color ?: '#1E40AF',
            'secondary_color' => $b->secondary_color ?: '#6B7280',
            'accent_color' => $b->accent_color ?: '#F59E0B',
            'font_family' => $b->font_family ?: 'Inter',
            'welcome_message' => $b->welcome_message,
            'login_bg_url' => $b->login_bg_url,
            'footer_links' => json_decode($b->footer_links ?: '[]', true),
            'social_links' => json_decode($b->social_links ?: '{}', true),
            'powered_by_visible' => (bool)$b->powered_by_visible,
            'dark_mode' => (bool)$b->dark_mode,
            'custom_css' => $b->custom_css,
            'onboarding_text' => $b->onboarding_text,
            'sidebar_labels' => $sidebarLabels ?: new \stdClass(),
        ]);
    }
}
