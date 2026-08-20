<?php
/**
 * glulando.de — PushService v3.0
 * v3.0: + markDeadEndpoint() — meldet ein Push-Dienst eine Subscription als
 *        abgelaufen (410), wurde die Zeile bisher nur geloescht. Der Browser
 *        erfuhr davon nie und schickte sein totes Abo beim naechsten Login
 *        wieder hoch: Zeile wieder da, Versand meldet "sent", angezeigt wird
 *        nichts. Jetzt wird das Endpoint zusaetzlich (SHA-256) in
 *        push_dead_endpoints vermerkt; der Client fragt via
 *        /api/v1/push/endpoint-status nach und legt ein frisches Abo an.
 *        Rein additiv — der bisherige DELETE bleibt unveraendert.
 * v2.9: fixUrl() erweitert (zentraler Link-Wächter, siehe v2.7):
 *        - DEAD_ROUTES + '/feed' und '/community' -> '/dashboard'
 *        - Legacy-Rewrites: '/posts/{id}' + '/community/post/{id}' ->
 *          '/dashboard?openPost={id}'; '/spaces/{id}' ->
 *          '/dashboard?openSpace={id}'. Alte/fehlerhafte Sender koennen
 *          damit keine toten Push-Deep-Links mehr ausliefern.
 * v2.8: + sendToSubscriptionList() — sendet an eine bereits aufgeloeste
 *        Subscription-Liste (z.B. aus PushTargetService). Icon + Umlaute +
 *        Preference-Filter wie sendToWebApp. Fuer Aktions-Targeting (/admin/push
 *        Kampagnen) und geplante Pushes (push_scheduled Cron).
 * v2.7: + sanitizeUrls() — ZENTRALER Schutz gegen kaputte Push-Deep-Links.
 *        Laeuft in sendToSubscriptions() (einziger Punkt, durch den ALLE
 *        Pushes gehen). Repariert automatisch:
 *          - doppeltes Schema ("...deHTTPS://eBay.de" -> "https://eBay.de")
 *          - grossgeschriebenes Schema ("HTTPS://" -> "https://")
 *          - bekannte tote SPA-Routen (DEAD_ROUTES, z.B. /admin/autopilot
 *            -> /admin/home)
 *        Jeder Fund wird in push_url_issues protokolliert (dedupliziert,
 *        occurrences++), damit die Quelle auffindbar bleibt. Greift fuer
 *        data.url, url und data.actionUrls[*].
 * v2.6: + sendToSegment() — Broadcast an Member-Segment (all|active|inactive|ghost).
 * v2.5: + send() Backward-Compat-Wrapper.
 * v2.4: + optional $trigger Parameter -> respektiert user notification_preferences.
 * v2.3: Zentrale Umlaut-Normalisierung via GermanUmlautFixer.
 * v2.2: FIX — ON DUPLICATE KEY auch user_id + webapp_id updaten.
 * v2.1: Auto-inject webapp push_icon_url into payloads missing 'icon'.
 */

namespace Glulando\Services;

use Glulando\Core\Database;
use Glulando\Controllers\PushPreferencesController;
use Minishlink\WebPush\WebPush;
use Minishlink\WebPush\Subscription;

class PushService
{
    private Database $db;
    private ?WebPush $webPush = null;
    private static array $iconCache = [];
    private static array $prefsCache = [];

    /** v2.7/v2.9: Bekannte tote SPA-Routen -> gueltiges Ziel. */
    private const DEAD_ROUTES = [
        '/admin/autopilot' => '/admin/home',
        '/admin/content'   => '/admin/home',
        '/feed'            => '/dashboard',
        '/community'       => '/dashboard',
    ];

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    private function getWebPush(): WebPush
    {
        if ($this->webPush) return $this->webPush;

        $rows = $this->db->query(
            "SELECT `key`, `value` FROM platform_settings WHERE `key` IN ('vapid_public_key','vapid_private_key','vapid_subject')"
        );
        $settings = [];
        foreach ($rows as $r) {
            $key = is_array($r) ? $r['key'] : $r->key;
            $val = is_array($r) ? $r['value'] : $r->value;
            $settings[$key] = $val;
        }

        if (empty($settings['vapid_public_key']) || empty($settings['vapid_private_key'])) {
            throw new \RuntimeException('VAPID Keys nicht konfiguriert.');
        }

        $this->webPush = new WebPush([
            'VAPID' => [
                'subject'    => $settings['vapid_subject'] ?? 'mailto:info@glulando.de',
                'publicKey'  => $settings['vapid_public_key'],
                'privateKey' => $settings['vapid_private_key'],
            ],
        ]);
        $this->webPush->setAutomaticPadding(false);
        return $this->webPush;
    }

    private function resolveIcon(int $webappId): string
    {
        if (isset(self::$iconCache[$webappId])) return self::$iconCache[$webappId];

        $row = $this->db->query(
            "SELECT push_icon_url FROM webapps WHERE id = ? LIMIT 1",
            [$webappId]
        );
        $url = '';
        if (!empty($row)) {
            $url = is_object($row[0]) ? ($row[0]->push_icon_url ?? '') : ($row[0]['push_icon_url'] ?? '');
        }
        $icon = ($url !== '' && $url !== null) ? $url : '/assets/img/icon-192.png';
        self::$iconCache[$webappId] = $icon;
        return $icon;
    }

    private function injectIcon(int $webappId, array $payload): array
    {
        if (empty($payload['icon']) || $payload['icon'] === '/assets/img/icon-192.png') {
            $payload['icon'] = $this->resolveIcon($webappId);
        }
        return $payload;
    }

    private function normalizeUmlauts(array $payload): array
    {
        if (isset($payload['title']) && is_string($payload['title'])) {
            $payload['title'] = GermanUmlautFixer::fix($payload['title']);
        }
        if (isset($payload['body']) && is_string($payload['body'])) {
            $payload['body'] = GermanUmlautFixer::fix($payload['body']);
        }
        if (isset($payload['actions']) && is_array($payload['actions'])) {
            foreach ($payload['actions'] as $i => $action) {
                if (isset($action['title']) && is_string($action['title'])) {
                    $payload['actions'][$i]['title'] = GermanUmlautFixer::fix($action['title']);
                }
            }
        }
        return $payload;
    }

    /**
     * v2.7: Repariert eine einzelne Deep-Link-URL. Gibt [fixedUrl, reasonOrNull].
     * reason !== null => Problem gefunden + korrigiert (oder belassen, wenn nicht reparierbar).
     * v2.9: + Legacy-Routen-Rewrites (/posts/{id}, /spaces/{id}) und
     *       erweiterte DEAD_ROUTES (/feed, /community).
     */
    private function fixUrl(?string $url): array
    {
        if ($url === null || $url === '') return [$url, null];
        $orig = $url;

        // 1) Doppeltes Schema: "...deHTTPS://eBay.de" / "https://a.de/x https://b.de"
        //    -> letztes vollstaendiges http(s)://-Segment gewinnt.
        if (preg_match_all('#https?://#i', $url, $m, PREG_OFFSET_CAPTURE) && count($m[0]) > 1) {
            $lastPos = $m[0][count($m[0]) - 1][1];
            $url = substr($url, $lastPos);
            // Schema des verbleibenden Segments gleich kleinschreiben.
            $url = preg_replace_callback('#^[A-Za-z]+://#', fn($x) => strtolower($x[0]), $url);
            return [$url, 'double_scheme'];
        }

        // 2) Grossgeschriebenes Schema -> kleinschreiben.
        if (preg_match('#^(HTTPS?|Https?)://#', $url)) {
            $url = preg_replace_callback('#^[A-Za-z]+://#', fn($x) => strtolower($x[0]), $url);
            return [$url, 'uppercase_scheme'];
        }

        // 3) v2.9: Legacy-Routen mit ID -> gueltige WA-Shell-Deep-Links.
        //    /posts/{id} + /community/post/{id} existieren NICHT als SPA-Route.
        if (preg_match('#^/(?:posts|community/post)/(\d+)/?$#', $url, $m)) {
            return ['/dashboard?openPost=' . $m[1], 'legacy_post_route'];
        }
        if (preg_match('#^/spaces/(\d+)/?$#', $url, $m)) {
            return ['/dashboard?openSpace=' . $m[1], 'legacy_space_route'];
        }

        // 4) Bekannte tote SPA-Routen (nur fuer relative Pfade / interne Links).
        $path = $url;
        $q = '';
        $hashPos = strpos($url, '#');
        $qPos = strpos($url, '?');
        $cut = false;
        if ($qPos !== false) { $path = substr($url, 0, $qPos); $q = substr($url, $qPos); $cut = true; }
        elseif ($hashPos !== false) { $path = substr($url, 0, $hashPos); $q = substr($url, $hashPos); $cut = true; }
        if (isset(self::DEAD_ROUTES[$path])) {
            $url = self::DEAD_ROUTES[$path] . ($cut ? $q : '');
            return [$url, 'dead_route'];
        }

        return [$orig, null];
    }

    /**
     * v2.7: Sanitisiert alle URL-Felder im Payload (url, data.url, data.actionUrls[*]).
     * Protokolliert jeden Fund in push_url_issues. Best-effort, wirft nie.
     */
    private function sanitizeUrls(array $payload): array
    {
        $title = is_string($payload['title'] ?? null) ? $payload['title'] : null;

        // Top-Level url
        if (isset($payload['url']) && is_string($payload['url'])) {
            [$fixed, $reason] = $this->fixUrl($payload['url']);
            if ($reason !== null) { $this->logUrlIssue($payload['url'], $fixed, $reason, $title); $payload['url'] = $fixed; }
        }

        if (isset($payload['data']) && is_array($payload['data'])) {
            if (isset($payload['data']['url']) && is_string($payload['data']['url'])) {
                [$fixed, $reason] = $this->fixUrl($payload['data']['url']);
                if ($reason !== null) { $this->logUrlIssue($payload['data']['url'], $fixed, $reason, $title); $payload['data']['url'] = $fixed; }
            }
            if (isset($payload['data']['actionUrls']) && is_array($payload['data']['actionUrls'])) {
                foreach ($payload['data']['actionUrls'] as $k => $v) {
                    if (!is_string($v)) continue;
                    [$fixed, $reason] = $this->fixUrl($v);
                    if ($reason !== null) { $this->logUrlIssue($v, $fixed, $reason, $title); $payload['data']['actionUrls'][$k] = $fixed; }
                }
            }
        }

        return $payload;
    }

    private function logUrlIssue(?string $orig, ?string $fixed, string $reason, ?string $title): void
    {
        try {
            $this->db->execute(
                "INSERT INTO push_url_issues (original_url, fixed_url, reason, push_title, occurrences)
                 VALUES (?, ?, ?, ?, 1)
                 ON DUPLICATE KEY UPDATE occurrences = occurrences + 1, fixed_url = VALUES(fixed_url), push_title = VALUES(push_title)",
                [mb_substr((string)$orig, 0, 500), mb_substr((string)$fixed, 0, 500), $reason, $title !== null ? mb_substr($title, 0, 255) : null]
            );
        } catch (\Throwable $e) {
            error_log('[PushService] logUrlIssue: ' . $e->getMessage());
        }
    }

    /**
     * v3.0: Vermerkt ein vom Push-Dienst als abgelaufen gemeldetes Endpoint.
     * Der Client fragt es via /api/v1/push/endpoint-status ab und legt dann ein
     * frisches Abo an. Wird VOR dem DELETE gerufen, damit die user_id noch
     * ermittelbar ist. Best-effort — wirft nie, blockiert nie den Versand.
     */
    private function markDeadEndpoint(string $endpoint): void
    {
        if ($endpoint === '') return;
        try {
            $userId = null;
            $row = $this->db->queryOne(
                "SELECT user_id FROM push_subscriptions WHERE endpoint = ? LIMIT 1",
                [$endpoint]
            );
            if ($row) $userId = (int)($row->user_id ?? 0) ?: null;

            $this->db->execute(
                "INSERT INTO push_dead_endpoints (endpoint_hash, endpoint, user_id)
                 VALUES (?, ?, ?)
                 ON DUPLICATE KEY UPDATE created_at = CURRENT_TIMESTAMP",
                [hash('sha256', $endpoint), mb_substr($endpoint, 0, 500), $userId]
            );
        } catch (\Throwable $e) {
            error_log('[PushService] markDeadEndpoint: ' . $e->getMessage());
        }
    }

    /**
     * v2.4: Filtert Subscriptions basierend auf User-Push-Preferences.
     * Bei $trigger=null kein Filter (Backwards Compatible).
     * Cache pro Request, damit Bulk-Sends keine N+1 Query erzeugen.
     */
    private function filterByPreferences(array $subs, ?string $trigger): array
    {
        if ($trigger === null || empty($subs)) return $subs;

        $filtered = [];
        foreach ($subs as $sub) {
            $uid = (int)(is_array($sub) ? ($sub['user_id'] ?? 0) : ($sub->user_id ?? 0));
            if ($uid <= 0) { $filtered[] = $sub; continue; }
            $cacheKey = $uid . ':' . $trigger;
            if (!isset(self::$prefsCache[$cacheKey])) {
                self::$prefsCache[$cacheKey] = PushPreferencesController::userWants($uid, $trigger);
            }
            if (self::$prefsCache[$cacheKey]) $filtered[] = $sub;
        }
        return $filtered;
    }

    public function getPublicKey(): string
    {
        $rows = $this->db->query(
            "SELECT `value` FROM platform_settings WHERE `key` = 'vapid_public_key' LIMIT 1"
        );
        if (empty($rows)) return '';
        $r = $rows[0];
        return is_array($r) ? ($r['value'] ?? '') : ($r->value ?? '');
    }

    public function subscribe(int $userId, int $webappId, array $data): bool
    {
        $endpoint = $data['endpoint'] ?? '';
        $p256dh   = $data['keys']['p256dh'] ?? '';
        $auth     = $data['keys']['auth'] ?? '';
        $ua       = $data['user_agent'] ?? '';

        if (!$endpoint || !$p256dh || !$auth) return false;

        $this->db->execute(
            "INSERT INTO push_subscriptions (user_id, webapp_id, endpoint, p256dh, auth, user_agent)
             VALUES (?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE user_id = VALUES(user_id), webapp_id = VALUES(webapp_id),
                 p256dh = VALUES(p256dh), auth = VALUES(auth), user_agent = VALUES(user_agent)",
            [$userId, $webappId, $endpoint, $p256dh, $auth, $ua]
        );

        // v3.0: Frisches Abo -> eventuelle Dead-Markierung dieses Endpoints faellt weg.
        try {
            $this->db->execute(
                "DELETE FROM push_dead_endpoints WHERE endpoint_hash = ?",
                [hash('sha256', $endpoint)]
            );
        } catch (\Throwable $e) { /* best-effort */ }

        return true;
    }

    public function unsubscribe(int $userId, string $endpoint): bool
    {
        $this->db->execute(
            "DELETE FROM push_subscriptions WHERE user_id = ? AND endpoint = ?",
            [$userId, $endpoint]
        );
        return true;
    }

    /**
     * v2.5: Backward-Compat-Wrapper fuer alte Aufrufer.
     * Signatur bewusst wie vor dem Refactor: send(userId, webappId, body, title, url).
     * Achtung: $body kommt VOR $title (so rufen die Cron-Runner es auf).
     *
     * @param string|null $trigger optional, siehe sendToUser().
     */
    public function send(int $userId, int $webappId, string $body, string $title = 'Benachrichtigung', ?string $url = null, ?string $trigger = null): array
    {
        $payload = [
            'title' => $title,
            'body'  => $body,
            'url'   => $url ?: '/dashboard',
        ];
        return $this->sendToUser($userId, $webappId, $payload, $trigger);
    }

    /**
     * @param string|null $trigger Lite-Trigger: replies | auto_posts | admin_pushes | affiliate
     *                              null = ignoriert User-Preferences (z.B. fuer Test-Pushes, Welcome).
     */
    public function sendToUser(int $userId, int $webappId, array $payload, ?string $trigger = null): array
    {
        $payload = $this->injectIcon($webappId, $payload);
        $payload = $this->normalizeUmlauts($payload);

        // v2.4: Schneller Pfad — Preferences gleich auf User-Ebene pruefen
        if ($trigger !== null && !PushPreferencesController::userWants($userId, $trigger)) {
            return ['sent' => 0, 'failed' => 0, 'errors' => [], 'skipped' => 1, 'reason' => 'user_pref_off'];
        }

        $subs = $this->db->query(
            "SELECT * FROM push_subscriptions WHERE user_id = ? AND webapp_id = ?",
            [$userId, $webappId]
        );
        return $this->sendToSubscriptions($subs, $payload);
    }

    /**
     * @param string|null $trigger siehe sendToUser. Bei gesetztem Trigger werden Empfaenger
     *                              gefiltert, die diesen Trigger deaktiviert haben.
     */
    public function sendToWebApp(int $webappId, array $payload, ?string $trigger = null): array
    {
        $payload = $this->injectIcon($webappId, $payload);
        $payload = $this->normalizeUmlauts($payload);

        $subs = $this->db->query(
            "SELECT * FROM push_subscriptions WHERE webapp_id = ?",
            [$webappId]
        );

        // v2.4: Per-User-Preferences-Filter
        $totalSubs = count($subs);
        $subs = $this->filterByPreferences($subs, $trigger);
        $skipped = $totalSubs - count($subs);

        $result = $this->sendToSubscriptions($subs, $payload);
        if ($skipped > 0) $result['skipped'] = $skipped;
        return $result;
    }

    /**
     * v2.6: Broadcast an ein Member-Segment.
     * $segment: 'all' | 'active' (Login <=7d) | 'inactive' (Login >7d) | 'ghost' (nie eingeloggt).
     * Filtert ueber users.last_login_at; respektiert zusaetzlich User-Preferences via $trigger.
     */
    public function sendToSegment(int $webappId, array $payload, ?string $trigger, string $segment = 'all'): array
    {
        $payload = $this->injectIcon($webappId, $payload);
        $payload = $this->normalizeUmlauts($payload);

        $cond = '';
        if ($segment === 'inactive') {
            $cond = " AND u.last_login_at IS NOT NULL AND u.last_login_at < (NOW() - INTERVAL 7 DAY)";
        } elseif ($segment === 'active') {
            $cond = " AND u.last_login_at >= (NOW() - INTERVAL 7 DAY)";
        } elseif ($segment === 'ghost') {
            $cond = " AND u.last_login_at IS NULL";
        }
        // 'all' (oder unbekannt) -> kein Zusatzfilter

        $subs = $this->db->query(
            "SELECT ps.* FROM push_subscriptions ps
             JOIN users u ON u.id = ps.user_id
             WHERE ps.webapp_id = ? AND u.status = 'active'" . $cond,
            [$webappId]
        );

        $totalSubs = count($subs);
        $subs = $this->filterByPreferences($subs, $trigger);
        $skipped = $totalSubs - count($subs);

        $result = $this->sendToSubscriptions($subs, $payload);
        $result['segment'] = $segment;
        if ($skipped > 0) $result['skipped'] = $skipped;
        return $result;
    }

    /**
     * v2.8: Sendet an eine bereits aufgeloeste Subscription-Liste (z.B. aus
     * PushTargetService::resolveSubscriptions). Icon-Injection, Umlaut-Fix und
     * Preference-Filter identisch zu sendToWebApp. Fuer Aktions-Targeting
     * und geplante Pushes.
     */
    public function sendToSubscriptionList(int $webappId, array $subs, array $payload, ?string $trigger = null): array
    {
        $payload = $this->injectIcon($webappId, $payload);
        $payload = $this->normalizeUmlauts($payload);

        $totalSubs = count($subs);
        $subs = $this->filterByPreferences($subs, $trigger);
        $skipped = $totalSubs - count($subs);

        $result = $this->sendToSubscriptions($subs, $payload);
        if ($skipped > 0) $result['skipped'] = $skipped;
        return $result;
    }

    private function sendToSubscriptions(array $subs, array $payload): array
    {
        // v2.7: ZENTRALER URL-Schutz — laeuft fuer JEDEN Push, egal welcher Sender.
        $payload = $this->sanitizeUrls($payload);

        if (empty($subs)) return ['sent' => 0, 'failed' => 0, 'errors' => []];

        $wp          = $this->getWebPush();
        $jsonPayload = json_encode($payload, JSON_UNESCAPED_UNICODE);

        foreach ($subs as $sub) {
            $endpoint = is_array($sub) ? $sub['endpoint'] : $sub->endpoint;
            $p256dh   = is_array($sub) ? $sub['p256dh']   : $sub->p256dh;
            $auth     = is_array($sub) ? $sub['auth']      : $sub->auth;

            $subscription = Subscription::create([
                'endpoint'  => $endpoint,
                'publicKey' => $p256dh,
                'authToken' => $auth,
            ]);
            $wp->queueNotification($subscription, $jsonPayload);
        }

        $sent = 0; $failed = 0; $errors = [];

        foreach ($wp->flush() as $report) {
            if ($report->isSuccess()) {
                $sent++;
            } else {
                $failed++;
                if ($report->isSubscriptionExpired()) {
                    // v3.0: erst vermerken (user_id noch auflösbar), dann loeschen
                    $this->markDeadEndpoint((string)$report->getEndpoint());
                    $this->db->execute(
                        "DELETE FROM push_subscriptions WHERE endpoint = ?",
                        [$report->getEndpoint()]
                    );
                }
                $errors[] = $report->getReason();
            }
        }

        return ['sent' => $sent, 'failed' => $failed, 'errors' => $errors];
    }
}
