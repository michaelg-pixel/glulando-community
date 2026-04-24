<?php
/**
 * glulando.de — Course Launch Hub Controller v1.3
 * v1.3: + 7-Tage-Launch-Content Action (ContentFlow-gated)
 * v1.2: + Community-Ankuendigung Action (action:'announcement')
 * v1.1: + E-Mail-Launch-Sequenz (action:'email_sequence', triggert API-Call)
 *
 * Liefert nach Kurs-Erstellung alle Daten fuer den Launch-Hub.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\FeatureService;
use Glulando\Helpers\DigistoreCheckoutHelper;

class CourseLaunchHubController
{
    private Database $db;
    private FeatureService $features;

    public function __construct()
    {
        $this->db       = Database::getInstance();
        $this->features = new FeatureService();
    }

    public function hub(array $params): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert', 401); return; }

        $wid      = (int) ($GLOBALS['webapp_id'] ?? 0);
        $uid      = (int) ($user->sub ?? 0);
        $courseId = (int) ($params['id'] ?? 0);

        if (!$wid || !$courseId) { Response::error('Parameter fehlen', 422); return; }

        $course = $this->db->queryOne(
            "SELECT id, title, salespage_id, thankyou_page_id, duration_total
             FROM courses WHERE id = ? AND webapp_id = ? LIMIT 1",
            [$courseId, $wid]
        );
        if (!$course) { Response::error('Kurs nicht gefunden', 404); return; }

        $lessonCount = 0;
        try {
            $r = $this->db->queryOne(
                "SELECT COUNT(*) AS n FROM course_chapters WHERE course_id = ?",
                [$courseId]
            );
            $lessonCount = (int) ($r->n ?? 0);
        } catch (\Throwable $e) {}

        $spSlug = null; $tySlug = null;
        if ($course->salespage_id) {
            $sp = $this->db->queryOne("SELECT slug FROM landing_pages WHERE id = ?", [$course->salespage_id]);
            $spSlug = $sp->slug ?? null;
        }
        if ($course->thankyou_page_id) {
            $ty = $this->db->queryOne("SELECT slug FROM landing_pages WHERE id = ?", [$course->thankyou_page_id]);
            $tySlug = $ty->slug ?? null;
        }

        $durationSec = (int) ($course->duration_total ?? 0);
        if ($durationSec < 1 && $lessonCount > 0) $durationSec = $lessonCount * 120;
        $durationMin = (int) round($durationSec / 60);

        $pageBuilder   = $this->getFeatureGate('page_builder', $wid, $uid);
        $funnelBuilder = $this->getFeatureGate('funnel_builder', $wid, $uid);
        $contentFlow   = $this->getFeatureGate('contentflow', $wid, $uid);

        $seqExists = $this->db->queryOne(
            "SELECT id FROM email_sequences
             WHERE webapp_id = ? AND trigger_type = 'course_enrolled'
               AND JSON_EXTRACT(trigger_config, '$.course_id') = ?
             LIMIT 1",
            [$wid, $courseId]
        );

        $announced = $this->db->queryOne(
            "SELECT COUNT(*) AS n FROM posts
             WHERE webapp_id = ? AND linked_type = 'course' AND linked_id = ?",
            [$wid, $courseId]
        );
        $hasAnnouncement = ((int) ($announced->n ?? 0)) > 0;

        $spaceCount = $this->db->queryOne(
            "SELECT COUNT(*) AS n FROM community_spaces
             WHERE webapp_id = ? AND status = 'active' AND is_archived = 0",
            [$wid]
        );
        $hasSpaces = ((int) ($spaceCount->n ?? 0)) > 0;

        // v1.3: Schon 7-Tage-Plan angelegt?
        $planExists = $this->db->queryOne(
            "SELECT COUNT(*) AS n FROM content_calendar
             WHERE webapp_id = ? AND notes LIKE ? AND status IN ('draft','scheduled')",
            [$wid, '%course_launch:' . $courseId . '%']
        );
        $hasLaunchPlan = ((int) ($planExists->n ?? 0)) > 0;

        $actions = [];

        $actions[] = [
            'key'      => 'view_course',
            'icon'     => '📚',
            'title'    => 'Kurs ansehen',
            'subtitle' => 'Deine Lektionen im Member-Bereich',
            'action'   => 'navigate',
            'url'      => '/admin/courses',
            'primary'  => true,
            'enabled'  => true,
        ];

        if ($course->salespage_id) {
            $actions[] = $this->buildGatedAction(
                'edit_salespage', '🎨', 'Verkaufsseite bearbeiten',
                'Texte, Farben, CTA anpassen',
                '/admin/page-builder/' . $course->salespage_id,
                $pageBuilder
            );
        }

        if ($course->thankyou_page_id) {
            $actions[] = $this->buildGatedAction(
                'edit_thankyou', '🎁', 'Dankeseite bearbeiten',
                'Was der Kaeufer nach dem Kauf sieht',
                '/admin/page-builder/' . $course->thankyou_page_id,
                $pageBuilder
            );
        }

        $actions[] = [
            'key'      => 'email_sequence',
            'icon'     => '📧',
            'title'    => $seqExists ? 'Launch-Mails ansehen' : 'Launch-Mails erstellen',
            'subtitle' => $seqExists ? '5 Mails bereits bereit' : 'KI erstellt 5 Mails fuer dich',
            'action'   => 'email_sequence',
            'url'      => '/api/v1/admin/course-coach/email-sequence/generate',
            'course_id' => $courseId,
            'enabled'  => true,
            'locked'   => false,
        ];

        if ($hasSpaces) {
            $actions[] = [
                'key'       => 'announcement',
                'icon'      => '📣',
                'title'     => $hasAnnouncement ? 'Ankuendigung erneut senden' : 'Community informieren',
                'subtitle'  => $hasAnnouncement ? 'Schon angekuendigt' : 'Post in relevanten Spaces',
                'action'    => 'announcement',
                'course_id' => $courseId,
                'enabled'   => true,
                'locked'    => false,
            ];
        }

        // v1.3: 7-Tage-Launch-Plan (ContentFlow)
        if (!empty($contentFlow['enabled'])) {
            $actions[] = [
                'key'       => 'launch_plan',
                'icon'      => '📱',
                'title'     => $hasLaunchPlan ? '7-Tage-Plan ansehen' : '7-Tage-Launch-Plan erstellen',
                'subtitle'  => $hasLaunchPlan ? 'Bereits in ContentFlow' : 'Teaser → Launch → Last Call',
                'action'    => 'launch_plan',
                'course_id' => $courseId,
                'enabled'   => true,
                'locked'    => false,
            ];
        } else {
            // Locked-Variante mit Upgrade-URL
            $priceTxt = !empty($contentFlow['price_eur'])
                ? ' · ' . number_format($contentFlow['price_eur'], 0, ',', '.') . '€'
                : '';
            $actions[] = [
                'key'      => 'launch_plan',
                'icon'     => '🔒',
                'title'    => '7-Tage-Launch-Plan',
                'subtitle' => 'ContentFlow freischalten' . $priceTxt,
                'action'   => 'upgrade',
                'url'      => $contentFlow['upgrade_url'] ?? '/admin/features',
                'enabled'  => true,
                'locked'   => true,
            ];
        }

        // Launch-Funnel
        $actions[] = $this->buildGatedAction(
            'create_funnel', '🚀', 'Launch-Funnel erstellen',
            'Opt-in + Sales + Upsell automatisiert',
            '/admin/funnels?template=course-launch&course_id=' . $courseId,
            $funnelBuilder
        );

        Response::success([
            'course' => [
                'id'    => (int) $course->id,
                'title' => $course->title,
            ],
            'stats' => [
                'lessons'             => $lessonCount,
                'duration_min'        => $durationMin,
                'has_sales'           => !empty($course->salespage_id),
                'has_email_sequence'  => !empty($seqExists),
                'has_announcement'    => $hasAnnouncement,
                'has_launch_plan'     => $hasLaunchPlan,
            ],
            'salespage_slug' => $spSlug,
            'thankyou_slug'  => $tySlug,
            'actions'        => $actions,
        ]);
    }

    private function getFeatureGate(string $key, int $wid, int $uid): array
    {
        $flag = $this->db->queryOne(
            "SELECT enabled FROM feature_flags WHERE webapp_id = ? AND feature = ? LIMIT 1",
            [$wid, $key]
        );
        $enabled = $flag && (int) $flag->enabled === 1;

        if ($enabled) return ['enabled' => true];

        $feature = $this->db->queryOne(
            "SELECT label, digistore_product_id, price_eur
             FROM platform_features WHERE feature_key = ? LIMIT 1",
            [$key]
        );

        $upgradeUrl = '/admin/features';
        $priceEur   = null;
        if ($feature && !empty($feature->digistore_product_id)) {
            $base = "https://www.digistore24.com/product/{$feature->digistore_product_id}";
            try {
                $upgradeUrl = DigistoreCheckoutHelper::buildUrl($base, $uid, "feature_{$key}");
            } catch (\Throwable $e) { $upgradeUrl = $base; }
            $priceEur = $feature->price_eur ? (float) $feature->price_eur : null;
        }

        return [
            'enabled'     => false,
            'upgrade_url' => $upgradeUrl,
            'price_eur'   => $priceEur,
            'label'       => $feature->label ?? $key,
        ];
    }

    private function buildGatedAction(string $key, string $icon, string $title,
                                      string $subtitle, string $targetUrl, array $gate): array
    {
        if (!empty($gate['enabled'])) {
            return [
                'key'      => $key,
                'icon'     => $icon,
                'title'    => $title,
                'subtitle' => $subtitle,
                'action'   => 'navigate',
                'url'      => $targetUrl,
                'enabled'  => true,
                'locked'   => false,
            ];
        }

        $priceTxt = !empty($gate['price_eur'])
            ? ' · ' . number_format($gate['price_eur'], 0, ',', '.') . '€'
            : '';

        return [
            'key'      => $key,
            'icon'     => '🔒',
            'title'    => $title,
            'subtitle' => 'Feature freischalten' . $priceTxt,
            'action'   => 'upgrade',
            'url'      => $gate['upgrade_url'] ?? '/admin/features',
            'enabled'  => true,
            'locked'   => true,
        ];
    }
}
