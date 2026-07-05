<?php
/**
 * glulando.de — PushCampaignController v1.2
 * v1.2: + abAnalytics() (GET /campaign/analytics/ab) — rein lesende A/B-
 *       Auswertung. Paart campaign_ab_a/_b mit gleichem body+url im 60s-
 *       Sende-Fenster und ermittelt pro Kampagne den CTR-Gewinner. KEIN
 *       Versand-Eingriff, keine Schema-Aenderung.
 * v1.1: FIX — schedule() akzeptiert jetzt segment='self' (geplanter Test-Push
 *       an sich selbst). Vorher wurde 'self' still auf 'all' zurueckgesetzt —
 *       ein geplanter "Nur ich"-Push waere an ALLE gegangen. Versand-Aufloesung
 *       fuer 'self' erfolgt im Cron (push-schedule-runner v1.1).
 * v1.0: Kampagnen-Endpoints fuer /admin/push (PushController bleibt unveraendert):
 *   GET  /options        — Segmente + letzte Posts (Post-Picker)
 *   GET  /target-count   — Live-Empfaenger-Vorschau
 *   POST /send           — Sofort-Versand mit Aktions-Targeting + optional A/B-Titel
 *   POST /schedule       — Geplanter Push (Quiet-Hours 22–8 -> 08:00) oder
 *                          Launch-Sequenz (3 Pushes: Tag 0 / +2 / +4)
 *   GET  /scheduled      — Liste geplanter + zuletzt verarbeiteter Pushes
 *   POST /scheduled/{id}/cancel — Stornieren
 * Tageslimit ('unlimited_push_notifications') greift via PushTargetService.
 */

namespace Glulando\Controllers;

use Glulando\Services\PushService;
use Glulando\Services\PushTargetService;
use Glulando\Core\Database;
use Glulando\Core\Response;

class PushCampaignController
{
    private PushService $push;
    private PushTargetService $targets;
    private Database $db;

    public function __construct()
    {
        $this->push    = new PushService();
        $this->targets = new PushTargetService();
        $this->db      = Database::getInstance();
    }

    private function authUserId(): int
    {
        $u = $GLOBALS['auth_user'] ?? null;
        return $u ? (int)($u->sub ?? $u->id ?? 0) : 0;
    }

    private function tenantId(): int
    {
        $u = $GLOBALS['auth_user'] ?? null;
        $tid = (int)($u->tid ?? 0);
        if ($tid > 0) return $tid;
        $uid = $this->authUserId();
        if ($uid > 0) {
            $row = $this->db->queryOne("SELECT tenant_id FROM users WHERE id = ?", [$uid]);
            if ($row) return (int)$row->tenant_id;
        }
        return 0;
    }

    /** Absolute URL fuer Cross-Subdomain-Pushes (kompakt, analog PushController::makeAbsolute). */
    private function makeAbsolute(string $url, int $webappId): string
    {
        $url = trim($url);
        $base = 'https://glulando.de';
        $wa = $this->db->queryOne("SELECT subdomain FROM webapps WHERE id = ? LIMIT 1", [$webappId]);
        if ($wa && !empty($wa->subdomain)) $base = 'https://' . $wa->subdomain . '.glulando.de';
        if ($url === '') return $base . '/';
        if (preg_match('#^\s*(https?)://#i', $url, $m)) {
            return strtolower($m[1]) . '://' . substr($url, strlen($m[0]));
        }
        if ($url[0] !== '/') $url = '/' . $url;
        return $base . $url;
    }

    /** Payload aus Request-Daten (Titel/Body Pflicht vorher pruefen). */
    private function buildPayload(array $data, int $webappId): array
    {
        $p = [
            'title' => mb_substr(trim($data['title'] ?? ''), 0, 250),
            'body'  => trim($data['body'] ?? ''),
            'url'   => $this->makeAbsolute($data['url'] ?? '/dashboard', $webappId),
        ];
        if (!empty($data['image'])) $p['image'] = $data['image'];
        if (!empty($data['actions']) && is_array($data['actions'])) {
            $p['actions'] = array_slice($data['actions'], 0, 2);
        }
        if (!empty($data['actionUrls']) && is_array($data['actionUrls'])) {
            $abs = [];
            foreach ($data['actionUrls'] as $k => $v) $abs[$k] = $this->makeAbsolute((string)$v, $webappId);
            $p['actionUrls'] = $abs;
        }
        return $p;
    }

    private function logStart(int $webappId, int $userId, string $target, string $source, array $payload): int
    {
        try {
            return (int)$this->db->insert(
                "INSERT INTO push_send_log (webapp_id, sender_user_id, target_type, title, body, url, image_url, source) VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
                [$webappId, $userId, $target, mb_substr($payload['title'] ?? '', 0, 250), $payload['body'] ?? '', $payload['url'] ?? '', $payload['image'] ?? null, $source]
            );
        } catch (\Throwable $e) {
            error_log('[PushCampaign] logStart: ' . $e->getMessage());
            return 0;
        }
    }

    private function logComplete(int $logId, array $result): void
    {
        if ($logId <= 0) return;
        try {
            $this->db->execute("UPDATE push_send_log SET sent_count = ?, failed_count = ? WHERE id = ?",
                [(int)($result['sent'] ?? 0), (int)($result['failed'] ?? 0), $logId]);
        } catch (\Throwable $e) {}
    }

    private function limitBlockResponse(int $webappId): ?array
    {
        if (!$this->targets->dailyLimitReached($webappId, $this->tenantId())) return null;
        $checkout = null;
        $feat = $this->db->queryOne("SELECT digistore_product_id FROM platform_features WHERE feature_key = 'unlimited_push_notifications' LIMIT 1");
        if ($feat && !empty($feat->digistore_product_id)) $checkout = "https://www.digistore24.com/product/{$feat->digistore_product_id}";
        return ['sent' => 0, 'failed' => 0, 'blocked' => true, 'upgrade_required' => true,
                'message' => 'Tageslimit erreicht. Schalte unbegrenzte Push-Nachrichten frei.',
                'upgrade_url' => $checkout];
    }

    // ── GET /options ──
    public function options(array $params = []): void
    {
        $webappId = (int)($GLOBALS['webapp_id'] ?? 0);
        if (!$webappId) { Response::error('Keine WebApp', 400); return; }
        Response::success([
            'segments' => [
                ['key' => 'all',          'label' => 'Alle Abonnenten'],
                ['key' => 'active',       'label' => 'Aktive (Login ≤ 7 Tage)'],
                ['key' => 'inactive',     'label' => 'Inaktive (Login > 7 Tage)'],
                ['key' => 'ghost',        'label' => 'Nie eingeloggt'],
                ['key' => 'new_7d',       'label' => 'Neu beigetreten (7 Tage)'],
                ['key' => 'post_engaged', 'label' => 'Hat Post geliked/kommentiert', 'needs_post' => true],
                ['key' => 'rsvp_going',   'label' => 'Event-Zusage (RSVP)', 'needs_post' => true],
            ],
            'posts' => $this->targets->recentPosts($webappId, 20),
        ]);
    }

    // ── GET /target-count ──
    public function targetCount(array $params = []): void
    {
        $webappId = (int)($GLOBALS['webapp_id'] ?? 0);
        if (!$webappId) { Response::error('Keine WebApp', 400); return; }
        $segment = (string)($_GET['segment'] ?? 'all');
        $postId  = (int)($_GET['post_id'] ?? 0);
        Response::success(['count' => $this->targets->countTargets($webappId, $segment, $postId)]);
    }

    // ── POST /send — Sofort-Versand mit Targeting + optional A/B ──
    public function send(array $params = []): void
    {
        $webappId = (int)($GLOBALS['webapp_id'] ?? 0);
        $userId   = $this->authUserId();
        if (!$webappId) { Response::error('Keine WebApp', 400); return; }

        $block = $this->limitBlockResponse($webappId);
        if ($block !== null) { echo json_encode($block); return; }

        $data = json_decode(file_get_contents('php://input'), true) ?? [];
        if (trim($data['title'] ?? '') === '' || trim($data['body'] ?? '') === '') {
            Response::error('Titel und Nachricht sind Pflicht.', 422); return;
        }
        $segment = (string)($data['segment'] ?? 'all');
        $postId  = (int)($data['post_id'] ?? 0);
        $titleB  = mb_substr(trim($data['title_b'] ?? ''), 0, 250);

        $subs = $this->targets->resolveSubscriptions($webappId, $segment, $postId);
        if (empty($subs)) { echo json_encode(['sent' => 0, 'failed' => 0, 'message' => 'Keine Empfänger im Segment.']); return; }

        $payload = $this->buildPayload($data, $webappId);
        $total   = ['sent' => 0, 'failed' => 0];

        if ($titleB !== '') {
            // A/B: Split nach user_id gerade/ungerade
            $a = []; $b = [];
            foreach ($subs as $s) {
                $uid = (int)(is_array($s) ? ($s['user_id'] ?? 0) : ($s->user_id ?? 0));
                ($uid % 2 === 0) ? $a[] = $s : $b[] = $s;
            }
            foreach ([['A', $a, $payload['title']], ['B', $b, $titleB]] as [$v, $list, $t]) {
                if (empty($list)) continue;
                $pl = $payload; $pl['title'] = $t;
                $logId = $this->logStart($webappId, $userId, 'campaign', 'campaign_ab_' . strtolower($v), $pl);
                if ($logId) $pl['send_log_id'] = $logId;
                $r = $this->push->sendToSubscriptionList($webappId, $list, $pl, 'admin_pushes');
                $this->logComplete($logId, $r);
                $total['sent'] += (int)$r['sent']; $total['failed'] += (int)$r['failed'];
            }
            $total['ab'] = true;
        } else {
            $logId = $this->logStart($webappId, $userId, 'campaign', 'campaign', $payload);
            if ($logId) $payload['send_log_id'] = $logId;
            $r = $this->push->sendToSubscriptionList($webappId, $subs, $payload, 'admin_pushes');
            $this->logComplete($logId, $r);
            $total = ['sent' => (int)$r['sent'], 'failed' => (int)$r['failed']];
            if (!empty($r['skipped'])) $total['skipped'] = $r['skipped'];
        }
        $total['segment'] = $segment;
        echo json_encode($total);
    }

    // ── POST /schedule — Einzel-Planung oder Launch-Sequenz ──
    public function schedule(array $params = []): void
    {
        $webappId = (int)($GLOBALS['webapp_id'] ?? 0);
        $userId   = $this->authUserId();
        if (!$webappId) { Response::error('Keine WebApp', 400); return; }

        $data = json_decode(file_get_contents('php://input'), true) ?? [];
        if (trim($data['title'] ?? '') === '' || trim($data['body'] ?? '') === '') {
            Response::error('Titel und Nachricht sind Pflicht.', 422); return;
        }
        $sendAtRaw = trim($data['send_at'] ?? '');
        try { $sendAt = new \DateTime($sendAtRaw); } catch (\Throwable $e) { Response::error('Ungültiges Datum.', 422); return; }
        if ($sendAt <= new \DateTime()) { Response::error('Zeitpunkt muss in der Zukunft liegen.', 422); return; }

        // v1.1: 'self' explizit erlaubt (geplanter Test an sich selbst)
        $rawSeg   = (string)($data['segment'] ?? 'all');
        $segment  = ($rawSeg === 'self' || in_array($rawSeg, PushTargetService::SEGMENTS, true)) ? $rawSeg : 'all';
        $postId   = (int)($data['post_id'] ?? 0);
        $titleB   = mb_substr(trim($data['title_b'] ?? ''), 0, 250) ?: null;
        $sequence = ($data['sequence'] ?? '') === 'launch3';
        $payload  = $this->buildPayload($data, $webappId);

        $items = [[$payload, $sendAt]];
        $seqGroup = null;
        if ($sequence) {
            $seqGroup = 'launch3-' . time();
            $p2 = $payload; $p2['title'] = mb_substr('⏰ Nur noch 2 Tage: ' . $payload['title'], 0, 250);
            $p2['body'] = 'Die Zeit läuft — sichere dir jetzt deinen Platz, bevor es zu spät ist.';
            $p3 = $payload; $p3['title'] = mb_substr('🔥 Letzte Chance: ' . $payload['title'], 0, 250);
            $p3['body'] = 'Heute ist der letzte Tag. Danach ist das Angebot vorbei!';
            $items[] = [$p2, (clone $sendAt)->modify('+2 days')];
            $items[] = [$p3, (clone $sendAt)->modify('+4 days')];
        }

        $created = []; $shiftedAny = false;
        foreach ($items as [$pl, $dt]) {
            [$dt, $shifted] = PushTargetService::applyQuietHours($dt);
            if ($shifted) $shiftedAny = true;
            $id = $this->db->insert(
                "INSERT INTO push_scheduled (webapp_id, sender_user_id, payload, segment, target_post_id, title_b, sequence_group, send_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
                [$webappId, $userId, json_encode($pl, JSON_UNESCAPED_UNICODE), $segment, $postId ?: null, $titleB, $seqGroup, $dt->format('Y-m-d H:i:s')]
            );
            $created[] = ['id' => (int)$id, 'send_at' => $dt->format('Y-m-d H:i:s'), 'title' => $pl['title']];
        }
        Response::success(['scheduled' => $created, 'quiet_hours_shifted' => $shiftedAny],
            $sequence ? 'Launch-Sequenz (3 Pushes) geplant' : 'Push geplant');
    }

    // ── GET /scheduled ──
    public function scheduledList(array $params = []): void
    {
        $webappId = (int)($GLOBALS['webapp_id'] ?? 0);
        if (!$webappId) { Response::error('Keine WebApp', 400); return; }
        $rows = $this->db->query(
            "SELECT id, payload, segment, target_post_id, title_b, sequence_group, send_at, status, error
             FROM push_scheduled WHERE webapp_id = ?
             ORDER BY (status = 'scheduled') DESC, send_at ASC LIMIT 30",
            [$webappId]
        );
        $out = [];
        foreach ($rows as $r) {
            $pl = json_decode((string)$r->payload, true) ?: [];
            $out[] = [
                'id' => (int)$r->id, 'title' => $pl['title'] ?? '', 'body' => mb_substr($pl['body'] ?? '', 0, 100),
                'segment' => $r->segment, 'post_id' => $r->target_post_id ? (int)$r->target_post_id : null,
                'ab' => !empty($r->title_b), 'sequence' => $r->sequence_group,
                'send_at' => $r->send_at, 'status' => $r->status, 'error' => $r->error,
            ];
        }
        Response::success(['items' => $out]);
    }

    // ── GET /analytics/ab — A/B-Kampagnen auswerten (rein lesend) ──
    // Paart campaign_ab_a/_b mit gleichem body+url im selben Sende-Fenster
    // und ermittelt den CTR-Gewinner. Kein Versand-Eingriff, kein Schema-Change.
    public function abAnalytics(array $params = []): void
    {
        $webappId = (int)($GLOBALS['webapp_id'] ?? 0);
        if (!$webappId) { Response::error('Keine WebApp', 400); return; }

        $rows = $this->db->query(
            "SELECT id, source, title, body, url, sent_count, clicked_count, created_at
             FROM push_send_log
             WHERE webapp_id = ? AND source IN ('campaign_ab_a','campaign_ab_b')
             ORDER BY created_at DESC LIMIT 200",
            [$webappId]
        );

        $aList = []; $bList = [];
        foreach ($rows as $r) {
            ($r->source === 'campaign_ab_a') ? $aList[] = $r : $bList[] = $r;
        }

        $ctrOf = function ($x): float {
            $sent = (int)$x->sent_count;
            return $sent > 0 ? round((int)$x->clicked_count * 100 / $sent, 1) : 0.0;
        };

        $usedB = [];
        $pairs = [];
        foreach ($aList as $a) {
            $tA = strtotime((string)$a->created_at);
            $matchIdx = -1;
            foreach ($bList as $i => $b) {
                if (isset($usedB[$i])) continue;
                if ((string)$b->body !== (string)$a->body || (string)$b->url !== (string)$a->url) continue;
                if (abs(strtotime((string)$b->created_at) - $tA) > 60) continue;
                $matchIdx = $i; break;
            }
            if ($matchIdx < 0) continue;
            $b = $bList[$matchIdx];
            $usedB[$matchIdx] = true;

            $ctrA = $ctrOf($a); $ctrB = $ctrOf($b);
            $winner = 'tie';
            if ($ctrA > $ctrB) $winner = 'a';
            elseif ($ctrB > $ctrA) $winner = 'b';

            $pairs[] = [
                'created_at' => $a->created_at,
                'body'       => mb_substr((string)$a->body, 0, 100),
                'a' => ['title' => $a->title, 'sent' => (int)$a->sent_count, 'clicked' => (int)$a->clicked_count, 'ctr' => $ctrA],
                'b' => ['title' => $b->title, 'sent' => (int)$b->sent_count, 'clicked' => (int)$b->clicked_count, 'ctr' => $ctrB],
                'winner' => $winner,
            ];
        }
        Response::success(['pairs' => $pairs]);
    }

    // ── POST /scheduled/{id}/cancel ──
    public function cancel(array $params = []): void
    {
        $webappId = (int)($GLOBALS['webapp_id'] ?? 0);
        $id = (int)($params['id'] ?? 0);
        if (!$webappId || !$id) { Response::error('Ungültige Anfrage', 400); return; }
        $n = $this->db->execute(
            "UPDATE push_scheduled SET status = 'cancelled' WHERE id = ? AND webapp_id = ? AND status = 'scheduled'",
            [$id, $webappId]
        );
        if ($n) Response::success(['cancelled' => true], 'Geplanter Push storniert');
        else Response::error('Nicht gefunden oder bereits verarbeitet.', 404);
    }
}
