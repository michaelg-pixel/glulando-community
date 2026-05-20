<?php
/**
 * ContentRecommendPushService v2.1
 * KI-gesteuerte Kurs/Webinar-Empfehlungen via Push.
 *
 * v2.1: FIX - URLs als Slug bauen statt numerischer ID.
 *       SPA-Route ist /courses/:slug; bei /courses/47 lieferte API 404.
 *       Push-Klick landete daher auf "Kurs nicht gefunden". Slug aus
 *       courses.slug genutzt; Fallback auf ID wenn slug leer.
 * v2.0: KI-personalisierte Push-Texte fuer course_new + course_continue
 *       via PushTextPersonalizer (Gemini Flash). Fallback auf Templates.
 * v1.0: Regelbasiert, statische Templates.
 *
 * Laeuft im Daily-Cron. Max 1 Empfehlung pro Member pro 5 Tage.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class ContentRecommendPushService
{
    private Database $db;
    private SmartPushService $smartPush;
    private ?PushTextPersonalizer $personalizer = null;
    private const COOLDOWN_DAYS  = 5;
    private const MAX_PER_RUN    = 500;
    private const KI_TYPES       = ['course_new', 'course_continue'];

    public function __construct()
    {
        $this->db        = Database::getInstance();
        $this->smartPush = new SmartPushService();
    }

    public function run(): array
    {
        $stats = ['sent' => 0, 'skipped' => 0, 'checked' => 0, 'ki' => 0];

        $webapps = $this->db->query(
            "SELECT w.id, w.name, w.bubble_coach_name
             FROM webapps w WHERE w.status = 'active'"
        );

        foreach ($webapps as $wa) {
            if ($stats['sent'] >= self::MAX_PER_RUN) break;
            $r = $this->processWebapp($wa);
            $stats['sent']    += $r['sent'];
            $stats['skipped'] += $r['skipped'];
            $stats['checked'] += $r['checked'];
            $stats['ki']      += $r['ki'];
        }

        return $stats;
    }

    private function processWebapp(object $wa): array
    {
        $r = ['sent' => 0, 'skipped' => 0, 'checked' => 0, 'ki' => 0];
        $wid = (int)$wa->id;
        $coachName = $wa->bubble_coach_name ?: $wa->name ?: 'Dein Coach';

        // v2.1: slug mitselektieren fuer Push-URL-Aufbau
        $courses = $this->db->query(
            "SELECT id, title, description, slug FROM courses
             WHERE webapp_id = ? AND status = 'published'
             ORDER BY created_at DESC LIMIT 30", [$wid]
        );
        $webinars = $this->db->query(
            "SELECT id, title, description, scheduled_at, type FROM webinars
             WHERE webapp_id = ? AND status IN ('upcoming','live')
             ORDER BY created_at DESC LIMIT 20", [$wid]
        );

        if (empty($courses) && empty($webinars)) return $r;

        $recentlyPushed = $this->getRecentlyRecommended($wid);

        $members = $this->db->query(
            "SELECT u.id, u.name, u.first_name, u.last_login_at
             FROM users u
             JOIN push_subscriptions ps ON ps.user_id = u.id
               AND ps.webapp_id = u.webapp_id
             WHERE u.webapp_id = ? AND u.role = 'member' AND u.active = 1
             ORDER BY u.last_login_at DESC LIMIT 500", [$wid]
        );

        foreach ($members as $m) {
            $r['checked']++;
            if (isset($recentlyPushed[(int)$m->id])) {
                $r['skipped']++; continue;
            }

            $rec = $this->findBestRecommendation(
                $wid, (int)$m->id, $courses, $webinars
            );
            if (!$rec) { $r['skipped']++; continue; }

            $name = $m->first_name ?: $m->name ?: 'Hey';

            // v2.0: KI-Personalisierung fuer course_new + course_continue
            $msg = null;
            if (in_array($rec['type'], self::KI_TYPES)) {
                $msg = $this->tryPersonalize(
                    $wid, (int)$m->id, $rec, $name, $coachName
                );
                if ($msg) $r['ki']++;
            }

            // Fallback: statisches Template
            if (!$msg) {
                $msg = $this->buildStaticMessage($rec, $name, $coachName);
            }

            $scheduled = $this->smartPush->schedule(
                $wid, (int)$m->id, 'content_recommend',
                $msg['title'], $msg['body'], $msg['url']
            );

            if ($scheduled) {
                $this->logRecommendation($wid, (int)$m->id, $rec,
                    isset($msg['ki']) && $msg['ki']);
                $r['sent']++;
            } else {
                $r['skipped']++;
            }
        }

        return $r;
    }

    /**
     * v2.0: KI-personalisierter Push-Text.
     * Gibt null zurueck bei Fehler → Caller nutzt statisches Template.
     */
    private function tryPersonalize(
        int $wid, int $userId, array $rec, string $name, string $coach
    ): ?array {
        if (!$this->personalizer) {
            $this->personalizer = new PushTextPersonalizer();
        }

        $type = match ($rec['type']) {
            'course_new'      => 'course_recommend',
            'course_continue' => 'course_continue',
            default           => null,
        };
        if (!$type) return null;

        $context = [
            'course_title' => $rec['title'] ?? '',
            'progress'     => $rec['progress'] ?? 0,
        ];

        $result = $this->personalizer->personalize(
            $wid, $userId, $type, $name, $coach, $context
        );

        if ($result) {
            $result['url'] = $rec['url'] ?? '/courses';
            $result['ki']  = true;
        }

        return $result;
    }

    /**
     * v2.1: Helper - baut Kurs-URL aus Slug (Fallback ID), URL-encoded.
     */
    private function courseUrl($course): string
    {
        $slug = '';
        if (is_object($course)) {
            $slug = trim((string)($course->slug ?? ''));
            $id   = (int)($course->course_id ?? $course->id ?? 0);
        } else {
            $slug = trim((string)($course['slug'] ?? ''));
            $id   = (int)($course['course_id'] ?? $course['id'] ?? 0);
        }
        if ($slug !== '') return '/courses/' . rawurlencode($slug);
        return '/courses/' . $id;
    }

    private function findBestRecommendation(
        int $wid, int $userId, array $courses, array $webinars
    ): ?array {
        $completed = $this->db->query(
            "SELECT course_id FROM course_progress
             WHERE user_id = ? AND completed = 1", [$userId]
        );
        $completedIds = array_map(fn($r) => (int)$r->course_id, $completed);

        // v2.1: slug mitselektieren fuer course_continue-URL
        $inProgress = $this->db->query(
            "SELECT cp.course_id, cp.progress_percent, c.title, c.slug
             FROM course_progress cp
             JOIN courses c ON c.id = cp.course_id
             WHERE cp.user_id = ? AND cp.completed = 0
               AND cp.progress_percent > 10
             ORDER BY cp.updated_at DESC LIMIT 1", [$userId]
        );

        $enrolled = $this->db->query(
            "SELECT course_id FROM course_enrollments WHERE user_id = ?",
            [$userId]
        );
        $enrolledIds = array_map(fn($r) => (int)$r->course_id, $enrolled);

        // Prio 1: Kurs fortsetzen
        if (!empty($inProgress)) {
            $ip = $inProgress[0];
            return [
                'type'     => 'course_continue',
                'id'       => (int)$ip->course_id,
                'title'    => $ip->title,
                'progress' => (int)$ip->progress_percent,
                'url'      => $this->courseUrl($ip),
            ];
        }

        // Prio 2: Neues Webinar
        foreach ($webinars as $w) {
            if (!$w->scheduled_at) continue;
            $hoursUntil = (strtotime($w->scheduled_at) - time()) / 3600;
            if ($hoursUntil > 0 && $hoursUntil <= 72) {
                $reg = $this->db->queryOne(
                    "SELECT id FROM webinar_registrations
                     WHERE webinar_id = ? AND user_id = ?",
                    [$w->id, $userId]
                );
                if (!$reg) {
                    return [
                        'type'  => 'webinar_new',
                        'id'    => (int)$w->id,
                        'title' => $w->title,
                        'url'   => '/webinars/' . $w->id,
                    ];
                }
            }
        }

        // Prio 3: Neuer Kurs
        foreach ($courses as $c) {
            if (in_array((int)$c->id, $enrolledIds)) continue;
            if (in_array((int)$c->id, $completedIds)) continue;
            $relevance = 0;
            if (!empty($completedIds)) {
                $relevance = $this->calcTopicRelevance(
                    $c, $completedIds, $wid
                );
            }
            if ($relevance > 0 || !empty($completedIds)) {
                return [
                    'type'      => 'course_new',
                    'id'        => (int)$c->id,
                    'title'     => $c->title,
                    'relevance' => $relevance,
                    'url'       => $this->courseUrl($c),
                ];
            }
        }

        // Prio 4: Evergreen Webinar
        foreach ($webinars as $w) {
            if ($w->type !== 'evergreen') continue;
            $watched = $this->db->queryOne(
                "SELECT id FROM webinar_watch_progress
                 WHERE webinar_id = ? AND user_id = ?",
                [$w->id, $userId]
            );
            if (!$watched) {
                return [
                    'type'  => 'webinar_evergreen',
                    'id'    => (int)$w->id,
                    'title' => $w->title,
                    'url'   => '/webinars/' . $w->id,
                ];
            }
        }

        return null;
    }

    private function calcTopicRelevance(
        object $newCourse, array $completedIds, int $wid
    ): float {
        if (empty($completedIds)) return 0;
        $ph = implode(',', array_fill(0, count($completedIds), '?'));
        $rows = $this->db->query(
            "SELECT title, description FROM courses WHERE id IN ({$ph})",
            $completedIds
        );
        $newText = mb_strtolower(
            ($newCourse->title ?? '') . ' ' . ($newCourse->description ?? '')
        );
        $score = 0;
        foreach ($rows as $ct) {
            $words = array_filter(
                preg_split('/[\s,;.!?]+/',
                    mb_strtolower($ct->title . ' ' . ($ct->description ?? ''))
                ),
                fn($w) => mb_strlen($w) > 4
            );
            foreach ($words as $w) {
                if (mb_strpos($newText, $w) !== false) $score += 0.2;
            }
        }
        return min(1.0, $score);
    }

    /**
     * Statische Templates (Fallback wenn KI fehlschlaegt).
     */
    private function buildStaticMessage(
        array $rec, string $name, string $coach
    ): array {
        return match ($rec['type']) {
            'course_continue' => [
                'title' => "{$name}, mach weiter!",
                'body'  => "Du bist bei {$rec['progress']}% in "
                    . "\"{$rec['title']}\". Nur noch ein Stueck!",
                'url'   => $rec['url'],
            ],
            'course_new' => [
                'title' => "{$coach} empfiehlt dir",
                'body'  => "\"{$rec['title']}\" passt perfekt zu deinem "
                    . "bisherigen Fortschritt. Schau es dir an!",
                'url'   => $rec['url'],
            ],
            'webinar_new' => [
                'title' => "Neues Webinar fuer dich!",
                'body'  => "\"{$rec['title']}\" startet bald. "
                    . "Sichere dir deinen Platz!",
                'url'   => $rec['url'],
            ],
            'webinar_evergreen' => [
                'title' => "{$coach} hat einen Tipp",
                'body'  => "Schau dir \"{$rec['title']}\" an — passt zu "
                    . "deinem aktuellen Stand.",
                'url'   => $rec['url'],
            ],
            default => [
                'title' => 'Neuer Inhalt fuer dich',
                'body'  => "\"{$rec['title']}\" wartet auf dich.",
                'url'   => $rec['url'] ?? '/dashboard',
            ],
        };
    }

    private function getRecentlyRecommended(int $wid): array
    {
        $rows = $this->db->query(
            "SELECT DISTINCT user_id FROM member_engagement_log
             WHERE webapp_id = ? AND action_type = 'content_recommend'
               AND status = 'sent'
               AND created_at >= DATE_SUB(NOW(), INTERVAL ? DAY)",
            [$wid, self::COOLDOWN_DAYS]
        );
        $map = [];
        foreach ($rows as $r) $map[(int)$r->user_id] = true;
        return $map;
    }

    private function logRecommendation(
        int $wid, int $userId, array $rec, bool $wasKi = false
    ): void {
        try {
            $source = $wasKi ? 'ki-personalized' : 'template';
            $this->db->insert(
                "INSERT INTO member_engagement_log
                 (webapp_id, user_id, action_type, channel, title, body,
                  url, ai_reasoning, status)
                 VALUES (?, ?, 'content_recommend', 'push', ?, ?, ?, ?, 'sent')",
                [
                    $wid, $userId,
                    $rec['title'] ?? '',
                    $rec['type'] . " ({$source})",
                    $rec['url'] ?? '/',
                    "Typ: {$rec['type']}, ID: {$rec['id']}, Source: {$source}"
                ]
            );
        } catch (\Throwable $e) { /* silent */ }
    }
}
