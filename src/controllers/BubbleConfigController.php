<?php
/**
 * glulando.de — Bubble Config Controller v2.8
 * v2.8: RESTORED — Datei war zerstoert (nur Fragment uebrig)
 * v2.7: getHistory ORDER BY id DESC
 * v2.6: Branding-Image + Chat-Color in getConfig/getSettings/updateSettings
 * v2.5: GET /bubble/history mit Reactions
 * v2.4: Keyword-Gedaechtnis
 * v2.3: Voice-Felder
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\ProductRecommendationService;
use Glulando\Services\OnboardingAutoStart;
use Glulando\Services\AgentLearningService;

class BubbleConfigController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /** GET /bubble/config */
    public function getConfig(array $params = []): void
    {
        $wid = $GLOBALS['webapp_id'] ?? null;
        if (!$wid) { Response::error('Keine WebApp.', 404); return; }
        $w = $this->db->queryOne(
            "SELECT name, agent_avatar_url, bubble_coach_name, primary_color,
                    bubble_chat_color, bubble_branding_image, logo_url,
                    footer_links, social_links
             FROM webapps WHERE id = ?", [$wid]
        );
        if (!$w) { Response::error('WebApp nicht gefunden.', 404); return; }

        $user = $GLOBALS['auth_user'] ?? null;
        if ($user) {
            try { OnboardingAutoStart::checkAndStart($wid, $user->sub); } catch (\Exception $e) {}
        }

        $fl = is_string($w->footer_links) ? json_decode($w->footer_links, true) : ($w->footer_links ?: []);
        $sl = is_string($w->social_links) ? json_decode($w->social_links, true) : ($w->social_links ?: []);

        Response::success([
            'coach_name'      => $w->bubble_coach_name ?: $w->name ?: 'KI-Coach',
            'avatar_url'      => $w->agent_avatar_url,
            'primary_color'   => $w->primary_color ?: '#6366f1',
            'chat_color'      => $w->bubble_chat_color ?: null,
            'branding_image'  => $w->bubble_branding_image ?: null,
            'logo_url'        => $w->logo_url ?: null,
            'footer_links'    => is_array($fl) ? $fl : [],
            'social_links'    => is_array($sl) ? $sl : [],
        ]);
    }

    /** GET /bubble/history */
    public function getHistory(array $params = []): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        $wid = $GLOBALS['webapp_id'] ?? null;
        if (!$user || !$wid) { Response::error('Nicht autorisiert.', 401); return; }

        $limit = min((int)($_GET['limit'] ?? 20), 60);
        $rows = $this->db->query(
            "SELECT id, role, content, created_at FROM chat_messages
             WHERE webapp_id = ? AND user_id = ? AND agent_key = 'coach'
             ORDER BY id DESC LIMIT ?",
            [$wid, $user->sub, $limit]
        );

        $msgIds = array_map(fn($r) => (int)$r->id, $rows);
        $reactions = [];
        if (!empty($msgIds)) {
            $ph = implode(',', array_fill(0, count($msgIds), '?'));
            $rr = $this->db->query(
                "SELECT message_id, emoji, user_id FROM chat_message_reactions WHERE message_id IN ({$ph})",
                $msgIds
            );
            foreach ($rr as $r) {
                $mid = (int)$r->message_id;
                if (!isset($reactions[$mid])) $reactions[$mid] = [];
                $reactions[$mid][] = ['emoji' => $r->emoji, 'user_id' => (int)$r->user_id];
            }
        }

        $messages = array_reverse(array_map(function($r) use ($reactions) {
            $content = $r->content;
            if ($r->role === 'assistant') {
                $content = preg_replace('/\s*##ACTIONS##.*?##ACTIONS##/s', '', $content);
                $content = trim($content);
            }
            return [
                'id'        => (int)$r->id,
                'role'      => $r->role,
                'content'   => $content,
                'time'      => $r->created_at,
                'reactions' => $reactions[(int)$r->id] ?? [],
            ];
        }, $rows));

        Response::success(['messages' => $messages]);
    }

    /** POST /bubble/track-click */
    public function trackProductClick(array $params = []): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        $wid = $GLOBALS['webapp_id'] ?? null;
        if (!$user || !$wid) { Response::error('Nicht autorisiert.', 401); return; }

        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $productId = (int)($input['product_id'] ?? 0);
        if (!$productId) { Response::error('product_id fehlt.', 422); return; }

        try {
            ProductRecommendationService::logEvent($wid, 'product_click', $user->sub, $productId);
        } catch (\Exception $e) {}

        Response::success(['tracked' => true]);
    }

    /** GET /bubble/keywords */
    public function getKeywords(array $params = []): void
    {
        $wid = $GLOBALS['webapp_id'] ?? null;
        if (!$wid) { Response::error('Keine WebApp.', 404); return; }

        try {
            $rows = $this->db->query(
                "SELECT observation_key, observation_value, metadata
                 FROM agent_observations
                 WHERE webapp_id = ? AND observation_type = 'nav_keyword'
                 ORDER BY updated_at DESC LIMIT 100",
                [$wid]
            );
            $keywords = [];
            foreach ($rows as $r) {
                $meta = json_decode($r->metadata, true) ?: [];
                $keywords[] = [
                    'keyword' => $r->observation_key,
                    'route'   => $meta['route'] ?? $r->observation_value,
                    'label'   => $meta['label'] ?? '',
                ];
            }
            Response::success(['keywords' => $keywords]);
        } catch (\Exception $e) {
            Response::success(['keywords' => []]);
        }
    }

    /** POST /bubble/keywords/learn */
    public function learnKeyword(array $params = []): void
    {
        $wid = $GLOBALS['webapp_id'] ?? null;
        if (!$wid) { Response::error('Keine WebApp.', 404); return; }

        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $keyword = trim($input['keyword'] ?? '');
        $route   = trim($input['route'] ?? '');
        $label   = trim($input['label'] ?? '');

        if (!$keyword || !$route) { Response::error('keyword + route erforderlich.', 422); return; }

        try {
            (new AgentLearningService())->observe($wid, 'nav_keyword', $keyword, [
                'route'   => $route,
                'label'   => $label,
                'summary' => "Navigation: \"{$keyword}\" -> {$route}",
            ]);
        } catch (\Exception $e) {
            Response::error('Speichern fehlgeschlagen.', 500);
            return;
        }

        Response::success(['learned' => $keyword, 'route' => $route]);
    }

    /** GET /admin/bubble/settings */
    public function getSettings(array $params = []): void
    {
        $wid = $GLOBALS['webapp_id'] ?? null;
        if (!$wid) { Response::error('Keine WebApp.', 404); return; }

        $w = $this->db->queryOne(
            "SELECT name, agent_avatar_url, bubble_coach_name, primary_color,
                    bubble_voice_enabled, bubble_voice_provider, bubble_voice_id,
                    bubble_branding_image, bubble_chat_color
             FROM webapps WHERE id = ?", [$wid]
        );
        if (!$w) { Response::error('WebApp nicht gefunden.', 404); return; }

        Response::success([
            'coach_name'     => $w->bubble_coach_name ?: '',
            'avatar_url'     => $w->agent_avatar_url ?: '',
            'bubble_color'   => $w->primary_color ?: '#6366f1',
            'chat_color'     => $w->bubble_chat_color ?: '',
            'branding_image' => $w->bubble_branding_image ?: '',
            'webapp_name'    => $w->name ?: '',
            'voice_enabled'  => (bool)($w->bubble_voice_enabled ?? false),
            'voice_provider' => $w->bubble_voice_provider ?: 'elevenlabs',
            'voice_id'       => $w->bubble_voice_id ?: '',
        ]);
    }

    /** PATCH /admin/bubble/settings */
    public function updateSettings(array $params = []): void
    {
        $wid = $GLOBALS['webapp_id'] ?? null;
        if (!$wid) { Response::error('Keine WebApp.', 404); return; }

        $body = json_decode(file_get_contents('php://input'), true) ?: [];
        $updates = [];
        $vals = [];

        if (isset($body['coach_name'])) {
            $updates[] = 'bubble_coach_name = ?';
            $vals[] = trim(substr($body['coach_name'], 0, 100)) ?: null;
        }
        if (isset($body['bubble_color']) && preg_match('/^#[0-9a-fA-F]{6}$/', $body['bubble_color'])) {
            $updates[] = 'primary_color = ?';
            $vals[] = $body['bubble_color'];
        }
        if (isset($body['chat_color'])) {
            if ($body['chat_color'] === '' || $body['chat_color'] === null) {
                $updates[] = 'bubble_chat_color = NULL';
            } elseif (preg_match('/^#[0-9a-fA-F]{6}$/', $body['chat_color'])) {
                $updates[] = 'bubble_chat_color = ?';
                $vals[] = $body['chat_color'];
            }
        }
        if (isset($body['branding_image'])) {
            $img = trim(substr($body['branding_image'], 0, 500));
            $updates[] = 'bubble_branding_image = ?';
            $vals[] = $img ?: null;
        }
        if (isset($body['voice_enabled'])) {
            $updates[] = 'bubble_voice_enabled = ?';
            $vals[] = $body['voice_enabled'] ? 1 : 0;
        }
        if (isset($body['voice_provider'])) {
            $a = ['elevenlabs', 'openai', 'google'];
            $updates[] = 'bubble_voice_provider = ?';
            $vals[] = in_array($body['voice_provider'], $a) ? $body['voice_provider'] : 'elevenlabs';
        }
        if (isset($body['voice_id'])) {
            $updates[] = 'bubble_voice_id = ?';
            $vals[] = trim(substr($body['voice_id'], 0, 255)) ?: null;
        }

        if (empty($updates)) { Response::error('Keine Aenderungen.', 400); return; }

        $vals[] = $wid;
        $this->db->execute(
            "UPDATE webapps SET " . implode(', ', $updates) . " WHERE id = ?",
            $vals
        );
        Response::success(['message' => 'Gespeichert.']);
    }

    /** POST /admin/bubble/avatar */
    public function uploadAvatar(array $params = []): void
    {
        $wid = $GLOBALS['webapp_id'] ?? null;
        if (!$wid) { Response::error('Keine WebApp.', 404); return; }
        if (empty($_FILES['file'])) { Response::error('Keine Datei.', 400); return; }

        $file = $_FILES['file'];
        $allowed = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
        if (!in_array($file['type'], $allowed)) { Response::error('Nur JPG/PNG/GIF/WebP.', 400); return; }
        if ($file['size'] > 2 * 1024 * 1024) { Response::error('Max 2 MB.', 400); return; }

        $ext = match($file['type']) {
            'image/jpeg' => 'jpg', 'image/png' => 'png',
            'image/gif' => 'gif', 'image/webp' => 'webp', default => 'jpg',
        };
        $dir = $_SERVER['DOCUMENT_ROOT'] . '/uploads/avatars';
        if (!is_dir($dir)) mkdir($dir, 0755, true);
        $fname = 'bubble-' . $wid . '-' . time() . '.' . $ext;

        if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $fname)) {
            Response::error('Upload fehlgeschlagen.', 500);
            return;
        }

        $url = '/uploads/avatars/' . $fname;
        $this->db->execute("UPDATE webapps SET agent_avatar_url = ? WHERE id = ?", [$url, $wid]);
        Response::success(['avatar_url' => $url]);
    }

    /** DELETE /admin/bubble/avatar */
    public function removeAvatar(array $params = []): void
    {
        $wid = $GLOBALS['webapp_id'] ?? null;
        if (!$wid) { Response::error('Keine WebApp.', 404); return; }

        $w = $this->db->queryOne("SELECT agent_avatar_url FROM webapps WHERE id = ?", [$wid]);
        if ($w && $w->agent_avatar_url) {
            $f = $_SERVER['DOCUMENT_ROOT'] . $w->agent_avatar_url;
            if (file_exists($f)) @unlink($f);
        }

        $this->db->execute("UPDATE webapps SET agent_avatar_url = NULL WHERE id = ?", [$wid]);
        Response::success(['message' => 'Avatar entfernt.']);
    }
}
