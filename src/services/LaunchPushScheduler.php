<?php
/**
 * glulando.de — Launch Push Scheduler v3.0
 * v3.0: Reads from editable drafts (LaunchContentController), falls back to SERIES
 *       Includes AI images in posts + push payloads
 * Cron: GET /api/v1/cron/launch?secret=CRON_SECRET (stündlich)
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class LaunchPushScheduler
{
    private Database $db;
    private const LAUNCH_DATE = '2026-06-11';
    private const LAUNCH_HOUR = 19;

    // Fallback if no drafts generated — push-only entries (no post content)
    private const FALLBACK = [
        ['offset'=>0,'hour'=>19,'tag'=>'launch-live','title'=>'DER LIFETIME DEAL IST LIVE!','body'=>'Schau jetzt in die Community!'],
        ['offset'=>6,'hour'=>20,'tag'=>'launch-d6-final-evening','title'=>'Noch 4 Stunden!','body'=>'Letzte Chance!'],
        ['offset'=>11,'hour'=>10,'tag'=>'launch-w2-reminder','title'=>'Deine letzte Chance!','body'=>'2. Welle laeuft.'],
        ['offset'=>14,'hour'=>21,'tag'=>'launch-w2-final-evening','title'=>'Noch 3 Stunden!','body'=>'Dann ist der Deal Geschichte.'],
    ];

    public function __construct() { $this->db = Database::getInstance(); }

    public function run(): array
    {
        return [
            'slots'   => $this->autoIncrementSlots(),
            'content' => $this->processContent(),
            'soldout' => $this->checkSoldOut(),
        ];
    }

    private function processContent(): array
    {
        $total = (int)$this->getSetting('launch_slots_total');
        $sold  = (int)$this->getSetting('launch_slots_sold');
        if ($sold >= $total && $total > 0) return ['skipped' => 'sold_out'];

        $day  = $this->getDayOffset();
        $hour = (int)date('H');
        if ($day === 0 && $hour < self::LAUNCH_HOUR) return ['waiting' => 'before_launch_hour'];

        $log  = json_decode($this->getSetting('launch_pushes_sent') ?: '[]', true);
        $sent = [];

        // Load drafts or fallback
        $drafts = $this->loadDrafts();
        $items  = !empty($drafts) ? $this->draftsToItems($drafts) : $this->fallbackItems();

        foreach ($items as $item) {
            if ($item['offset'] !== $day || $hour < $item['hour']) continue;
            if (in_array($item['tag'], $log)) continue;

            // Create community post if content exists
            $postId = null;
            if (!empty($item['post'])) {
                $postId = $this->createPost($item['post'], $item['image_url'] ?? null, $item['pin'] ?? false);
            }

            // Send push with optional image banner
            $push = ['title' => $item['title'], 'body' => $item['body'], 'tag' => $item['tag']];
            if (!empty($item['image_url'])) $push['image'] = $item['image_url'];
            $this->broadcastPush($push);

            // Mark draft as published
            $this->markDraftPublished($item['tag'], $postId);

            $log[] = $item['tag'];
            $sent[] = $item['tag'];
        }

        if (!empty($sent)) $this->setSetting('launch_pushes_sent', json_encode($log));
        return ['day' => $day, 'hour' => $hour, 'sent' => $sent];
    }

    private function loadDrafts(): array
    {
        $row = $this->db->queryOne("SELECT `value` FROM platform_settings WHERE `key`='launch_content_drafts'");
        if (!$row || empty($row->value)) return [];
        $drafts = json_decode($row->value, true);
        return is_array($drafts) ? $drafts : [];
    }

    private function draftsToItems(array $drafts): array
    {
        $items = [];
        foreach ($drafts as $d) {
            if (($d['status'] ?? '') === 'skipped') continue;
            $items[] = [
                'offset'    => (int)($d['offset'] ?? 0),
                'hour'      => (int)($d['hour'] ?? 10),
                'tag'       => $d['tag'] ?? '',
                'title'     => $d['push_title'] ?? '',
                'body'      => $d['push_body'] ?? '',
                'post'      => $d['post'] ?? null,
                'image_url' => $d['image_url'] ?? null,
                'pin'       => ($d['tag'] ?? '') === 'launch-w2-open',
            ];
        }
        // Add push-only entries not in drafts (launch-live, evening reminders)
        $draftTags = array_column($items, 'tag');
        foreach (self::FALLBACK as $fb) {
            if (!in_array($fb['tag'], $draftTags)) {
                $items[] = array_merge($fb, ['post' => null, 'image_url' => null, 'pin' => false]);
            }
        }
        return $items;
    }

    private function fallbackItems(): array
    {
        return array_map(fn($fb) => array_merge($fb, ['post' => null, 'image_url' => null, 'pin' => false]), self::FALLBACK);
    }

    private function markDraftPublished(string $tag, ?int $postId): void
    {
        $drafts = $this->loadDrafts();
        $changed = false;
        foreach ($drafts as &$d) {
            if (($d['tag'] ?? '') === $tag) {
                $d['status'] = 'published';
                if ($postId) $d['post_id'] = $postId;
                $changed = true;
                break;
            }
        }
        if ($changed) {
            $this->db->execute(
                "UPDATE platform_settings SET `value`=? WHERE `key`='launch_content_drafts'",
                [json_encode($drafts, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]
            );
        }
    }

    private function createPost(string $content, ?string $imageUrl, bool $pin): ?int
    {
        $wa = $this->db->queryOne("SELECT id FROM webapps WHERE status='active' ORDER BY id LIMIT 1");
        if (!$wa) return null;
        $wid = (int)$wa->id;
        $admin = $this->db->queryOne("SELECT u.id FROM users u JOIN webapps w ON w.tenant_id=u.tenant_id WHERE w.id=? AND u.role='admin' ORDER BY u.id LIMIT 1", [$wid]);
        if (!$admin) return null;
        return $this->db->insert(
            "INSERT INTO posts (webapp_id,user_id,content,image_url,media_type,likes_count,comments_count,is_pinned,created_at,last_activity_at) VALUES(?,?,?,?,'none',0,0,?,NOW(),NOW())",
            [$wid, (int)$admin->id, $content, $imageUrl, $pin ? 1 : 0]
        ) ?: null;
    }

    private function autoIncrementSlots(): array
    {
        $since = $this->getSetting('launch_slot_last_check') ?: '2026-01-01 00:00:00';
        $rows = $this->db->query("SELECT COUNT(*) as cnt FROM audit_log WHERE action='member_ds24_ipn' AND old_value LIKE 'payment:%' AND created_at > ?", [$since]);
        $n = (int)($rows[0]->cnt ?? 0);
        if ($n > 0) { $c = (int)$this->getSetting('launch_slots_sold'); $this->setSetting('launch_slots_sold', (string)($c + $n)); }
        $this->setSetting('launch_slot_last_check', date('Y-m-d H:i:s'));
        return ['new_sales' => $n];
    }

    private function checkSoldOut(): array
    {
        $total = (int)$this->getSetting('launch_slots_total');
        $sold  = (int)$this->getSetting('launch_slots_sold');
        if ($sold < $total || $total <= 0) return ['sold_out' => false];
        $log = json_decode($this->getSetting('launch_pushes_sent') ?: '[]', true);
        if (in_array('launch-soldout', $log)) return ['sold_out' => true];
        $this->broadcastPush(['title'=>'AUSVERKAUFT!','body'=>"Alle {$total} Lizenzen vergeben!",'tag'=>'launch-soldout']);
        $log[] = 'launch-soldout';
        $this->setSetting('launch_pushes_sent', json_encode($log));
        return ['sold_out' => true, 'push_sent' => true];
    }

    private function broadcastPush(array $p): void
    {
        $was = $this->db->query("SELECT id FROM webapps WHERE status='active'");
        $svc = new PushService();
        $p['url'] = $p['url'] ?? '/dashboard';
        foreach ($was as $wa) {
            $id = is_object($wa) ? (int)$wa->id : (int)$wa['id'];
            try { $svc->sendToWebApp($id, $p); } catch (\Throwable $e) { error_log("[LaunchPush] {$id}: ".$e->getMessage()); }
        }
    }

    private function getDayOffset(): int
    {
        $launch = new \DateTime(self::LAUNCH_DATE);
        $today  = new \DateTime('today');
        return (int)$launch->diff($today)->format('%r%a');
    }

    private function getSetting(string $k): string
    { $r = $this->db->queryOne("SELECT `value` FROM platform_settings WHERE `key`=?",[$k]); return $r?($r->value??''):''; }

    private function setSetting(string $k, string $v): void
    { $this->db->execute("INSERT INTO platform_settings (`key`,`value`) VALUES(?,?) ON DUPLICATE KEY UPDATE `value`=VALUES(`value`)",[$k,$v]); }
}
