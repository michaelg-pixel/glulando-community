<?php
/**
 * glulando.de — WpPluginPromoteService v1.3 (30.05.2026)
 *
 * v1.3:
 *   - Zeitfenster-Ende: promote_end_at. Nach Ablauf wird nicht mehr beworben.
 *   - Keyword-Relevanz-Check (isRelevant): Plugin-Name+Beschreibung vs.
 *     Community-Nische. Bei 0 Wort-Ueberschneidung -> Draft uebersprungen
 *     (weiche Sicherung gegen Fehlzuordnung, z.B. Finanz-Plugin in Yoga).
 *     Greift nur im Cron-Lauf (force=false). Manueller Button (force=true)
 *     ueberspringt auch diesen Check.
 *
 * v1.2:
 *   - Promote-Gating: ein Plugin wird nur beworben wenn
 *       promote_enabled=1 UND (promote_start_at IS NULL OR <= NOW())
 *       UND webapp_id in promote_webapp_ids (JSON-Array).
 *   - runDuePromotions(): Cron-Einstieg, legt DRAFTS an (Freigabe durch Admin).
 *   - createDraft() prueft das Gating ebenfalls (force=true ueberspringt es).
 *
 * v1.1 Bugfix:
 *   - community_spaces hat KEIN is_active / position. Korrekte Spalten:
 *     status='active' + sort_order + is_archived=0
 *
 * Generiert organische Community-Posts ueber WP-Plugins im Stil
 * eines zufaelligen KI-Experten der jeweiligen Community.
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
     * Cron-Einstieg: alle freigeschalteten, faelligen Plugins durchgehen
     * und je erlaubter & relevanter Community einen Draft anlegen.
     * Anti-Spam: pro Plugin max. 1 Lauf alle 7 Tage (promote_last_run_at).
     */
    public function runDuePromotions(int $minDaysBetweenRuns = 7): array
    {
        $plugins = $this->db->query(
            "SELECT id, name, description, promote_webapp_ids, promote_last_run_at
               FROM wp_plugins
              WHERE promote_enabled = 1
                AND status != 'disabled'
                AND (promote_start_at IS NULL OR promote_start_at <= NOW())
                AND (promote_end_at IS NULL OR promote_end_at >= NOW())
                AND (promote_last_run_at IS NULL
                     OR promote_last_run_at <= DATE_SUB(NOW(), INTERVAL ? DAY))",
            [$minDaysBetweenRuns]
        );

        $created = 0;
        $skipped = 0;
        $irrelevant = 0;
        foreach ($plugins as $p) {
            $webappIds = $this->parseWebappIds($p->promote_webapp_ids);
            if (empty($webappIds)) { $skipped++; continue; }

            foreach ($webappIds as $wid) {
                // Weiche Relevanz-Sicherung vor der teuren KI-Generierung
                if (!$this->isRelevant($p, (int)$wid)) {
                    $irrelevant++;
                    error_log("[WpPluginPromote] Plugin #{$p->id} nicht relevant fuer webapp {$wid} - uebersprungen");
                    continue;
                }
                $res = $this->createDraft((int)$wid, (int)$p->id, null, null, true);
                if (!empty($res['success'])) $created++; else $skipped++;
            }

            $this->db->execute(
                "UPDATE wp_plugins SET promote_last_run_at = NOW() WHERE id = ?",
                [(int)$p->id]
            );
        }

        return ['success' => true, 'drafts_created' => $created, 'skipped' => $skipped,
                'irrelevant' => $irrelevant, 'plugins_processed' => count($plugins)];
    }

    /**
     * @param bool $force true = Gating + Relevanz ueberspringen (manueller Button)
     */
    public function createDraft(int $webappId, int $pluginId, ?int $expertId = null, ?int $spaceId = null, bool $force = false): array
    {
        if ($webappId <= 0 || $pluginId <= 0) {
            return ['success' => false, 'error' => 'webapp/plugin fehlt'];
        }

        $plugin = $this->db->queryOne(
            "SELECT id, slug, name, description, cover_url, is_bundle, linked_course_id, ds24_product_id,
                    promote_enabled, promote_start_at, promote_end_at, promote_webapp_ids
               FROM wp_plugins WHERE id = ? AND status != 'disabled'",
            [$pluginId]
        );
        if (!$plugin) return ['success' => false, 'error' => 'Plugin nicht gefunden oder deaktiviert'];

        if (!$force && !$this->isEligible($plugin, $webappId)) {
            return ['success' => false, 'error' => 'Plugin fuer diese Community nicht freigeschaltet'];
        }

        $tenant = $this->db->queryOne(
            "SELECT t.ds24_affiliate_id, w.niche, w.name AS community_name
               FROM webapps w
          LEFT JOIN tenants t ON t.id = w.tenant_id
              WHERE w.id = ?",
            [$webappId]
        );

        $expert = $this->pickExpert($webappId, $expertId);
        if (!$expert) return ['success' => false, 'error' => 'Kein aktiver KI-Experte in dieser Community'];

        try {
            $postText = $this->generatePostText($plugin, $expert, $tenant);
        } catch (\Throwable $e) {
            error_log('[WpPluginPromote] AI-Fehler: ' . $e->getMessage());
            return ['success' => false, 'error' => 'KI-Generierung fehlgeschlagen: ' . $e->getMessage()];
        }

        // Affiliate-Link
        $refId = $tenant && !empty($tenant->ds24_affiliate_id) ? (string)$tenant->ds24_affiliate_id : '';
        $ctaUrl = 'https://glulando.de/plugin/' . urlencode($plugin->slug);
        if ($refId !== '') $ctaUrl .= '?ref=' . urlencode($refId);

        $ownerId = $this->resolveOwnerUserId($webappId);
        if (!$ownerId) return ['success' => false, 'error' => 'Kein Admin-User in dieser Community'];

        // v1.1: korrekte Spalten — status='active', sort_order, is_archived=0
        if (!$spaceId) {
            $defaultSpace = $this->db->queryOne(
                "SELECT id FROM community_spaces
                  WHERE webapp_id = ? AND status = 'active' AND (is_archived = 0 OR is_archived IS NULL)
               ORDER BY sort_order ASC, id ASC LIMIT 1",
                [$webappId]
            );
            $spaceId = $defaultSpace ? (int)$defaultSpace->id : null;
        }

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

    /** Prueft Gating: enabled + Zeitfenster (start/end) + webapp_ids-Whitelist */
    private function isEligible(object $plugin, int $webappId): bool
    {
        if ((int)($plugin->promote_enabled ?? 0) !== 1) return false;
        $now = time();
        if (!empty($plugin->promote_start_at) && strtotime((string)$plugin->promote_start_at) > $now) {
            return false;
        }
        if (!empty($plugin->promote_end_at) && strtotime((string)$plugin->promote_end_at) < $now) {
            return false;
        }
        $allowed = $this->parseWebappIds($plugin->promote_webapp_ids ?? null);
        return in_array($webappId, $allowed, true);
    }

    /**
     * Weicher Keyword-Relevanz-Check: Plugin-Name+Beschreibung vs.
     * Community-Nische+Name. Mind. 1 gemeinsames bedeutsames Wort (>=4 Zeichen).
     * Wenn die Community keine Nische gesetzt hat -> immer relevant (kein Filter).
     */
    private function isRelevant(object $plugin, int $webappId): bool
    {
        $webapp = $this->db->queryOne(
            "SELECT niche, name FROM webapps WHERE id = ?",
            [$webappId]
        );
        if (!$webapp) return false;

        $nicheText = trim((string)($webapp->niche ?? '') . ' ' . (string)($webapp->name ?? ''));
        if ($nicheText === '') return true; // keine Nische -> nicht filtern

        $pluginText = (string)($plugin->name ?? '') . ' ' . (string)($plugin->description ?? '');

        $nicheWords  = $this->keywords($nicheText);
        $pluginWords = $this->keywords($pluginText);
        if (empty($nicheWords) || empty($pluginWords)) return true; // zu wenig Signal -> nicht filtern

        foreach ($pluginWords as $w) {
            if (in_array($w, $nicheWords, true)) return true;
        }
        return false;
    }

    /** Normalisiert Text zu bedeutsamen Wortstaemmen (>=4 Zeichen, ohne Stopwords) */
    private function keywords(string $text): array
    {
        $text = mb_strtolower($text);
        $text = str_replace(['ä','ö','ü','ß'], ['a','o','u','ss'], $text);
        $text = preg_replace('/[^a-z0-9 ]+/', ' ', $text);
        $parts = preg_split('/\s+/', (string)$text, -1, PREG_SPLIT_NO_EMPTY);

        $stop = ['und','oder','der','die','das','fuer','mit','von','dein','deine','plugin',
                 'wordpress','community','online','tool','app','pro','best','beste'];
        $out = [];
        foreach ($parts as $p) {
            if (mb_strlen($p) < 4) continue;
            if (in_array($p, $stop, true)) continue;
            $out[] = $p;
        }
        return array_values(array_unique($out));
    }

    /** JSON-Array oder CSV → int[] */
    private function parseWebappIds($raw): array
    {
        if ($raw === null || $raw === '') return [];
        $decoded = is_array($raw) ? $raw : json_decode((string)$raw, true);
        if (!is_array($decoded)) return [];
        return array_values(array_filter(array_map('intval', $decoded), fn($v) => $v > 0));
    }

    public function listAvailablePlugins(int $webappId): array
    {
        $rows = $this->db->query(
            "SELECT id, slug, name, description, cover_url, is_bundle, ds24_product_id
               FROM wp_plugins
              WHERE status IN ('active','beta')
           ORDER BY is_bundle DESC, name ASC"
        );
        return array_map(fn($r) => [
            'id'          => (int)$r->id,
            'slug'        => $r->slug,
            'name'        => $r->name,
            'description' => $r->description,
            'cover_url'   => $r->cover_url,
            'is_bundle'   => (bool)$r->is_bundle,
            'has_ds24_id' => !empty($r->ds24_product_id),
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

        $model = $this->ai->resolveModel(1, 'coaching');
        $result = $this->ai->chat($system, [['role' => 'user', 'content' => $user]], $model, 1, 0.85, 600);

        $text = trim((string)($result['content'] ?? ''));
        if ($text === '') throw new \RuntimeException('Leere AI-Antwort');
        return $text;
    }
}
