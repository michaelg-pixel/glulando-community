<?php
/**
 * glulando.de — WpPluginPromoteService v1.0 (20.05.2026)
 *
 * Generiert organische Community-Posts ueber WP-Plugins im Stil
 * eines zufaelligen KI-Experten der jeweiligen Community.
 *
 * Use-Case: Admin bewirbt WP-Plugin in seiner Community.
 * Output: Draft-Eintrag in scheduled_posts (Admin reviewt + published).
 *
 * Affiliate-Link: nutzt tenants.ds24_affiliate_id falls vorhanden,
 * sonst neutraler Plugin-Link.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class WpPluginPromoteService
{
    private Database $db;
    private AiService $ai;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->ai = new AiService();
    }

    /**
     * Erzeugt einen Post-Draft fuer ein Plugin in der Community.
     *
     * @param int  $webappId   Community
     * @param int  $pluginId   Plugin
     * @param ?int $expertId   Optional: bestimmter KI-Experte. null = Zufall.
     * @param ?int $spaceId    Optional: bestimmter Space. null = Default-Feed.
     * @return array{success:bool, draft_id?:int, content?:string, expert?:array, error?:string}
     */
    public function createDraft(int $webappId, int $pluginId, ?int $expertId = null, ?int $spaceId = null): array
    {
        if ($webappId <= 0 || $pluginId <= 0) {
            return ['success' => false, 'error' => 'webapp/plugin fehlt'];
        }

        $plugin = $this->db->queryOne(
            "SELECT id, slug, name, description, cover_url, is_bundle, linked_course_id, ds24_product_id
               FROM wp_plugins WHERE id = ? AND status != 'disabled'",
            [$pluginId]
        );
        if (!$plugin) return ['success' => false, 'error' => 'Plugin nicht gefunden oder deaktiviert'];

        // Affiliate-ID des Tenants holen (fuer ref-Param)
        $tenant = $this->db->queryOne(
            "SELECT t.ds24_affiliate_id, w.niche, w.name AS community_name
               FROM webapps w
          LEFT JOIN tenants t ON t.id = w.tenant_id
              WHERE w.id = ?",
            [$webappId]
        );

        $expert = $this->pickExpert($webappId, $expertId);
        if (!$expert) return ['success' => false, 'error' => 'Kein aktiver KI-Experte in dieser Community'];

        // KI-Post generieren
        try {
            $postText = $this->generatePostText($plugin, $expert, $tenant);
        } catch (\Throwable $e) {
            error_log('[WpPluginPromote] AI-Fehler: ' . $e->getMessage());
            return ['success' => false, 'error' => 'KI-Generierung fehlgeschlagen: ' . $e->getMessage()];
        }

        // Affiliate-Link bauen
        $refId = $tenant && !empty($tenant->ds24_affiliate_id) ? (string)$tenant->ds24_affiliate_id : '';
        $ctaUrl = 'https://glulando.de/plugin/' . urlencode($plugin->slug);
        if ($refId !== '') $ctaUrl .= '?ref=' . urlencode($refId);

        // Owner-User (Admin) fuer scheduled_posts.user_id
        $ownerId = $this->resolveOwnerUserId($webappId);
        if (!$ownerId) return ['success' => false, 'error' => 'Kein Admin-User in dieser Community'];

        // Default Space falls keiner uebergeben
        if (!$spaceId) {
            $defaultSpace = $this->db->queryOne(
                "SELECT id FROM community_spaces WHERE webapp_id = ? AND is_active = 1
                  ORDER BY position ASC LIMIT 1",
                [$webappId]
            );
            $spaceId = $defaultSpace ? (int)$defaultSpace->id : null;
        }

        // Draft in scheduled_posts speichern (status='draft', kein Auto-Publish!)
        $draftId = $this->db->insert(
            "INSERT INTO scheduled_posts
                (webapp_id, user_id, space_id, content, status,
                 is_ai_generated, fake_member_id,
                 display_name_override, avatar_url_override,
                 seeding_source, scheduled_at,
                 cta_url, cta_text, cta_style, media_url, media_type)
             VALUES (?, ?, ?, ?, 'draft', 1, ?, ?, ?, 'plugin_promote', NOW(), ?, ?, 'primary', ?, ?)",
            [
                $webappId, $ownerId, $spaceId, $postText,
                (int)$expert->id, (string)$expert->display_name, (string)($expert->avatar_url ?? ''),
                $ctaUrl, 'Jetzt ansehen',
                $plugin->cover_url ?: null,
                $plugin->cover_url ? 'image' : null,
            ]
        );

        return [
            'success'  => true,
            'draft_id' => (int)$draftId,
            'content'  => $postText,
            'cta_url'  => $ctaUrl,
            'expert'   => [
                'id'           => (int)$expert->id,
                'display_name' => $expert->display_name,
                'avatar_url'   => $expert->avatar_url,
            ],
            'plugin' => [
                'id'   => (int)$plugin->id,
                'slug' => $plugin->slug,
                'name' => $plugin->name,
            ],
            'has_affiliate_id' => $refId !== '',
        ];
    }

    /**
     * Liste der verfuegbaren (aktiven) Plugins fuer den Admin.
     */
    public function listAvailablePlugins(int $webappId): array
    {
        $rows = $this->db->query(
            "SELECT id, slug, name, description, cover_url, is_bundle, ds24_product_id
               FROM wp_plugins
              WHERE status IN ('active','beta')
           ORDER BY is_bundle DESC, name ASC"
        );
        return array_map(fn($r) => [
            'id'              => (int)$r->id,
            'slug'            => $r->slug,
            'name'            => $r->name,
            'description'     => $r->description,
            'cover_url'       => $r->cover_url,
            'is_bundle'       => (bool)$r->is_bundle,
            'has_ds24_id'     => !empty($r->ds24_product_id),
        ], $rows);
    }

    private function pickExpert(int $webappId, ?int $preferred = null): ?object
    {
        if ($preferred) {
            $e = $this->db->queryOne(
                "SELECT id, display_name, avatar_url, persona_type, specialty, expertise_prompt, writing_tone
                   FROM fake_community_members
                  WHERE id = ? AND webapp_id = ? AND is_active = 1 AND is_ai_agent = 1
                  LIMIT 1",
                [$preferred, $webappId]
            );
            if ($e) return $e;
        }
        // Zufaelliger aktiver Experte (Persona = expert/storyteller bevorzugt)
        return $this->db->queryOne(
            "SELECT id, display_name, avatar_url, persona_type, specialty, expertise_prompt, writing_tone
               FROM fake_community_members
              WHERE webapp_id = ? AND is_active = 1 AND is_ai_agent = 1
                AND (agent_role IN ('community_member','hybrid') OR agent_role IS NULL)
           ORDER BY persona_type = 'expert' DESC, persona_type = 'storyteller' DESC, RAND()
              LIMIT 1",
            [$webappId]
        );
    }

    private function resolveOwnerUserId(int $webappId): ?int
    {
        $row = $this->db->queryOne(
            "SELECT t.owner_user_id
               FROM webapps w
          LEFT JOIN tenants t ON t.id = w.tenant_id
              WHERE w.id = ? LIMIT 1",
            [$webappId]
        );
        return $row && $row->owner_user_id ? (int)$row->owner_user_id : null;
    }

    private function generatePostText(object $plugin, object $expert, ?object $tenant): string
    {
        $niche = $tenant && !empty($tenant->niche) ? (string)$tenant->niche : 'Online-Business';
        $expertName = (string)$expert->display_name;
        $expertStyle = (string)($expert->expertise_prompt ?? '');
        $persona = (string)($expert->persona_type ?? 'expert');

        $pluginDesc = trim((string)($plugin->description ?? ''));
        if ($pluginDesc === '') $pluginDesc = 'Ein neues WordPress-Plugin';

        $system = "Du bist {$expertName}, ein KI-Community-Experte fuer {$niche}. "
            . "Persona-Stil: {$persona}. "
            . ($expertStyle !== '' ? "Dein Stil: " . mb_substr($expertStyle, 0, 400) . "\n\n" : '')
            . "Du schreibst einen Community-Post (KEIN Werbe-Pitch!) in dem du beilaeufig "
            . "ein WordPress-Plugin erwaehnst, das du selbst nutzt oder gerade entdeckt hast. "
            . "Der Post muss organisch wirken \u2014 wie ein echter Erfahrungsbericht. "
            . "WICHTIG: Keine Ueberschrift, kein Marketing-Sprech, keine Listen mit Features. "
            . "Stattdessen: konkretes Problem das du hattest + wie das Plugin geholfen hat + "
            . "kurzer Tipp zur Nutzung. Maximal 4 kurze Absaetze. Schreibe direkt im Du-Stil. "
            . "Schliesse mit einer offenen Frage an die Community.";

        $user = "Plugin-Name: {$plugin->name}\n"
            . "Plugin-Beschreibung: {$pluginDesc}\n"
            . "Schreibe jetzt den Post.";

        $model = $this->ai->resolveModel(1, 'coaching'); // Plattform-webapp_id=1 fuer eigene Keys
        $result = $this->ai->chat($system, [['role' => 'user', 'content' => $user]], $model, 1, 0.85, 600);

        $text = trim((string)($result['content'] ?? ''));
        if ($text === '') throw new \RuntimeException('Leere AI-Antwort');

        // KI-Disclosure-Hinweis ist via fake_member_id automatisch durch member-ai-label.js erkennbar
        return $text;
    }
}
