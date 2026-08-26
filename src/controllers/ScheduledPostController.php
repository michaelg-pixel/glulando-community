<?php
/**
 * glulando.de — Scheduled Post Controller v3.8
 * v3.8 (26.08.2026): + E-MAIL-BENACHRICHTIGUNG FUER GEPLANTE POSTS.
 *      Luecke bis v3.7: Der Composer-Schalter "E-Mail: AN" wurde nur in
 *      PostController::create() ausgewertet (notify_email=1 ->
 *      PostMailNotifyService::queue()). Beim Planen ging der Wert verloren —
 *      scheduled_posts hatte die Spalte nicht — und der Publish-Pfad im Cron
 *      (run.php::publishScheduledPosts) kannte den Mail-Job nicht. Ergebnis:
 *      Push + Glocke gingen raus, die Mail nie.
 *      Neu: Spalte scheduled_posts.notify_email (TINYINT, Default 0) wird in
 *      store()/update() gespeichert und beim Publish in die post_mail_queue
 *      uebergeben.
 *      WARUM UEBER EIN STATIC-FLAG und nicht direkt im Cron: beide
 *      Publish-Pfade (publishNow + run.php) rufen erst
 *      buildPublishMetadata($sp) und danach sendPublishPush($wid,$postId,...)
 *      auf. buildPublishMetadata sieht die Zeile (und damit notify_email),
 *      sendPublishPush kennt die neue post_id. Das Flag ueberbrueckt genau
 *      diese Luecke — so bleibt run.php (grosse, kritische Datei) unberuehrt
 *      und der Mailversand haengt an EINER Stelle.
 *      Sicherungen: Flag wird bei jedem buildPublishMetadata-Aufruf neu
 *      gesetzt und beim Verbrauch sofort zurueckgesetzt; PostMailNotifyService
 *      ::queue() ist idempotent (INSERT IGNORE auf UNIQUE(webapp_id,post_id))
 *      und fail-silent. Wiederkehrende Posts (generateRecurring) erben
 *      notify_email BEWUSST NICHT — eine Serie wuerde sonst die ganze Liste
 *      mehrfach anmailen.
 * v3.7 (24.07.2026): + SCARCITY-PREIS-GUARD. buildPublishMetadata() prueft den
 *      scarcity_text jetzt via ScarcityClaimGuard::sanitizeForPost() gegen den
 *      echten Preis des verknuepften Produkts, BEVOR er nach posts.metadata
 *      kopiert wird. Anlass (Vorfall 24.07.2026): Die Kampagnen-KI erzeugte
 *      "Nur diese Woche kostenlos!" fuer einen Kurs mit 97 EUR. Der Text lag
 *      in scheduled_posts UND — beim Publish dorthin kopiert — in
 *      posts.metadata.scarcity.text. Eine Korrektur nur in scheduled_posts
 *      blieb daher im Feed wirkungslos, weil das Banner aus posts.metadata
 *      liest. Der Guard sitzt bewusst hier, weil BEIDE Publish-Pfade
 *      (publishNow + run.php::publishScheduledPosts) durch diese Methode
 *      laufen — ein Eingriff, zwei Pfade abgesichert. Faengt auch Alt-Bestand
 *      und manuell eingetragene Texte. Fail-safe: ist der Preis nicht
 *      ermittelbar, bleibt der Text unveraendert.
 * v3.6 (31.05.2026): FIX — sendPublishPush() linkte Auto-Post-Pushes +
 *      In-App-Notifications auf /posts/{id}. Das ist KEINE SPA-Route ->
 *      "Seite nicht gefunden". Korrekt: /dashboard?openPost={id}
 *      (community-wa-open-post-from-url.js oeffnet den Post-Detail).
 * v3.5 (26.05.2026): + Dead-CTA-Guard. buildPublishMetadata() bereinigt jetzt
 *      $sp->content VOR dem Publish: enthaelt der Text eine CTA-Phrase
 *      ("Klicke hier", "Link in Bio" etc.) OHNE dass ein echter Link gesetzt
 *      ist (kein cta_url, kein linked_id, kein countdown), wird der betroffene
 *      Satz entfernt. Verhindert "verirrte" KI-/Seed-Posts wie
 *      "...Klicke hier fuer Empfehlungen" ohne Button (Post 1715, Yoga).
 *      Greift in BEIDEN Publish-Pfaden (run.php::publishScheduledPosts + publishNow),
 *      weil $sp ein Objekt ist und buildPublishMetadata() in beiden VOR dem
 *      content-INSERT aufgerufen wird -> Mutation wirkt im aufrufenden Scope.
 *      Defensiv: faellt der Text zu kurz aus, bleibt das Original erhalten.
 * v3.4 (11.05.2026): + KI-Seeding-Support
 *   - index(): liefert is_ai_generated, seeding_source, display_name_override,
 *     avatar_url_override, fake_member_id im Calendar-Response (Frontend nutzt
 *     diese fuer 🤖-Lila-Faerbung + Filter).
 *   - publishNow(): uebernimmt die 4 KI-Felder beim INSERT in posts +
 *     auto-pin Welcome-Post (seeding_source='signup_30day_seed_welcome') fuer 7 Tage.
 *   - + bulkDeleteSeed(): loescht alle scheduled Posts mit seeding_source LIKE
 *     'signup_30day_seed%' (status IN scheduled/draft). Published bleiben.
 * v3.3 (11.05.2026): CROSS-COMMUNITY-FIX — webapp() akzeptiert jetzt webapp_id
 *        aus JSON-Body (POST/PATCH) oder Query-String (GET/DELETE). Damit landen
 *        Schedule-Posts in der richtigen Community, auch wenn der Member nur
 *        via user_community_memberships verbunden ist (nicht via tenant_id).
 *        Vorher: jeder Schedule-Post wanderte in die Heim-Webapp des Tenants.
 * v3.2 (11.05.2026): TIMEZONE-FIX — speichert scheduled_at und countdown-Felder
 *        jetzt konsequent als UTC (gmdate) in der DB. PHP-Default-TZ ist
 *        Europe/Berlin, DB ist UTC. Vorher landeten Berlin-Wallclock-Strings
 *        in der UTC-DB, wodurch der Cron-Vergleich `scheduled_at <= NOW()`
 *        2h (CEST) bzw. 1h (CET) zu spät matchte. Frontend interpretiert
 *        DB-Strings ab v3.2 ebenfalls als UTC.
 * v3.1: + countdown_banner_color
 * v3.0.1: Bugfix sanitizeCountdown — Past-Check entfernt.
 * v3.0: + Countdown-Felder
 * v2.9: + normalizeMediaType()
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\ScarcityClaimGuard;
use Glulando\Services\PostMailNotifyService;

class ScheduledPostController
{
    private Database $db;
    private const VALID_LINKED = ['course','webinar','vsl','coaching'];
    private const LINKED_TABLES = ['course'=>'courses','webinar'=>'webinars','vsl'=>'vsls','coaching'=>'coaching_sessions'];
    private const VALID_CTA_STYLES = ['classic','sunset','purple','gold','dark','outline','fire','neon'];
    private const VALID_MEDIA_TYPES = ['image','video','bunny_video','none'];
    private const VALID_BANNER_COLORS = ['green','blue','purple','red','orange','dark'];
    private const PAST_TOLERANCE_SEC = 7200;
    private const MAX_SCARCITY_HOURS = 720;

    /* v3.8: Bruecke zwischen buildPublishMetadata() (kennt die Zeile) und
       sendPublishPush() (kennt die neue post_id). Wird bei jedem
       buildPublishMetadata-Aufruf neu gesetzt und beim Verbrauch geleert. */
    private static int $mailNotifyPending = 0;

    /* v3.5: CTA-Phrasen, die ohne echten Link sinnlos sind (Kleinschreibung). */
    private const DEAD_CTA_PHRASES = [
        'klicke hier', 'klick hier', 'hier klicken', 'klicke auf den link',
        'klick auf den link', 'klicke auf den button', 'link in bio',
        'link in der bio', 'link in der beschreibung', 'link unten',
    ];

    public function __construct() { $this->db = Database::getInstance(); }

    public function index(): void
    {
        $user = $this->auth(); $webapp = $this->webapp($user);
        $month = $_GET['month'] ?? date('Y-m');
        $start = $month . '-01 00:00:00';
        $end = date('Y-m-t 23:59:59', strtotime($start));

        $posts = $this->db->query(
            "SELECT sp.id, sp.content, sp.media_url, sp.media_type, sp.image_url, sp.status, sp.scheduled_at,
                    sp.published_post_id, sp.recurrence, sp.recurrence_end, sp.linked_type, sp.linked_id,
                    sp.scarcity_text, sp.scarcity_hours, sp.cta_url, sp.cta_text, sp.cta_style,
                    sp.countdown_target, sp.countdown_label, sp.countdown_emoji, sp.countdown_cta_expires,
                    sp.countdown_banner_color, sp.notify_email,
                    sp.is_ai_generated, sp.fake_member_id, sp.display_name_override, sp.avatar_url_override, sp.seeding_source,
                    CASE
                        WHEN sp.linked_type = 'course' THEN (SELECT title FROM courses WHERE id = sp.linked_id LIMIT 1)
                        WHEN sp.linked_type = 'webinar' THEN (SELECT title FROM webinars WHERE id = sp.linked_id LIMIT 1)
                        WHEN sp.linked_type = 'vsl' THEN (SELECT title FROM vsls WHERE id = sp.linked_id LIMIT 1)
                        WHEN sp.linked_type = 'coaching' THEN (SELECT title FROM coaching_sessions WHERE id = sp.linked_id LIMIT 1)
                        ELSE NULL
                    END as linked_name
             FROM scheduled_posts sp
             WHERE sp.webapp_id = ? AND sp.user_id = ? AND sp.scheduled_at BETWEEN ? AND ?
             ORDER BY sp.scheduled_at ASC",
            [$webapp->id, $user->sub, $start, $end]
        );

        $calendar = [];
        foreach ($posts as $p) {
            $day = substr($p->scheduled_at, 0, 10);
            $calendar[$day][] = [
                'id' => $p->id, 'content' => mb_substr($p->content, 0, 120),
                'full_content' => $p->content, 'media_url' => $p->media_url,
                'media_type' => $p->media_type, 'image_url' => $p->image_url ?? null,
                'status' => $p->status, 'scheduled_at' => $p->scheduled_at,
                'published_post_id' => $p->published_post_id,
                'recurrence' => $p->recurrence ?? 'none',
                'linked_type' => $p->linked_type ?? null,
                'linked_id' => $p->linked_id ?? null,
                'linked_name' => $p->linked_name ?? null,
                'scarcity_text' => $p->scarcity_text ?? null,
                'scarcity_hours' => $p->scarcity_hours !== null ? (int)$p->scarcity_hours : null,
                'cta_url' => $p->cta_url ?? null,
                'cta_text' => $p->cta_text ?? null,
                'cta_style' => $p->cta_style ?? null,
                'countdown_target' => $p->countdown_target ?? null,
                'countdown_label' => $p->countdown_label ?? null,
                'countdown_emoji' => $p->countdown_emoji ?? null,
                'countdown_cta_expires' => $p->countdown_cta_expires ?? null,
                'countdown_banner_color' => $p->countdown_banner_color ?? 'green',
                // v3.8: E-Mail-Benachrichtigung (Composer-Schalter)
                'notify_email' => (int)($p->notify_email ?? 0),
                // v3.4: KI-Seeding-Felder
                'is_ai_generated' => (int)($p->is_ai_generated ?? 0),
                'fake_member_id' => $p->fake_member_id ? (int)$p->fake_member_id : null,
                'display_name_override' => $p->display_name_override ?? null,
                'avatar_url_override' => $p->avatar_url_override ?? null,
                'seeding_source' => $p->seeding_source ?? null,
            ];
        }
        Response::success(['calendar' => $calendar, 'month' => $month]);
    }

    public function store(): void
    {
        $user = $this->auth();
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        /* v3.3: webapp_id aus Body bevorzugen (mit Membership-Check) */
        $webapp = $this->webapp($user, $input);

        $content = trim($input['content'] ?? '');
        $scheduledAt = $input['scheduled_at'] ?? null;
        $status = in_array($input['status'] ?? '', ['draft','scheduled']) ? $input['status'] : 'scheduled';
        $recurrence = in_array($input['recurrence'] ?? '', ['none','daily','weekly','biweekly','monthly']) ? $input['recurrence'] : 'none';
        $recurrenceEnd = $input['recurrence_end'] ?? null;
        $linkedType = in_array($input['linked_type'] ?? '', self::VALID_LINKED) ? $input['linked_type'] : null;
        $linkedId = $linkedType ? ((int)($input['linked_id'] ?? 0) ?: null) : null;
        $imageUrl = $input['image_url'] ?? null;
        /* v3.8: E-Mail-Schalter aus dem Composer. Default 0 — eine Mail an die
           ganze Liste muss bewusst ausgeloest werden. */
        $notifyEmail = !empty($input['notify_email']) ? 1 : 0;
        [$scarcityText, $scarcityHours] = $this->sanitizeScarcity($input);
        [$ctaUrl, $ctaText, $ctaStyle] = $this->sanitizeCta($input);
        [$cdTarget, $cdLabel, $cdEmoji, $cdCtaExpires, $cdBannerColor] = $this->sanitizeCountdown($input);

        if (empty($content)) Response::error('Inhalt darf nicht leer sein.', 422);
        if (mb_strlen($content) > 5000) Response::error('Max 5000 Zeichen.', 422);
        if (!$scheduledAt) Response::error('Datum erforderlich.', 422);
        $ts = strtotime($scheduledAt);
        if (!$ts) Response::error('Ungueltiges Datumsformat.', 422);
        if ($ts < time() - self::PAST_TOLERANCE_SEC) {
            Response::error(sprintf('Geplante Zeit liegt zu weit in der Vergangenheit. (Jetzt: %s, geplant: %s)', date('d.m.Y H:i', time()), date('d.m.Y H:i', $ts)), 422);
        }

        if ($linkedType && $linkedId) {
            $table = self::LINKED_TABLES[$linkedType] ?? null;
            if ($table) {
                $exists = $this->db->queryOne("SELECT id FROM {$table} WHERE id = ? AND webapp_id = ?", [$linkedId, $webapp->id]);
                if (!$exists) { $linkedType = null; $linkedId = null; }
            }
        }

        /* v3.2: gmdate() statt date() → schreibt UTC in die UTC-DB */
        $parentId = $this->db->insert(
            "INSERT INTO scheduled_posts (webapp_id, user_id, content, media_url, media_type, image_url, status, notify_email, scheduled_at, recurrence, recurrence_end, linked_type, linked_id, scarcity_text, scarcity_hours, cta_url, cta_text, cta_style, countdown_target, countdown_label, countdown_emoji, countdown_cta_expires, countdown_banner_color) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
            [$webapp->id, $user->sub, $content, $input['media_url'] ?? null, $input['media_type'] ?? null, $imageUrl, $status, $notifyEmail, gmdate('Y-m-d H:i:s', $ts), $recurrence, $recurrenceEnd, $linkedType, $linkedId, $scarcityText, $scarcityHours, $ctaUrl, $ctaText, $ctaStyle, $cdTarget, $cdLabel, $cdEmoji, $cdCtaExpires, $cdBannerColor]
        );

        if ($recurrence !== 'none') {
            $this->generateRecurring($webapp->id, $user->sub, $parentId, $content, $input['media_url'] ?? null, $input['media_type'] ?? null, $imageUrl, $status, $ts, $recurrence, $recurrenceEnd, $linkedType, $linkedId, $scarcityText, $scarcityHours, $ctaUrl, $ctaText, $ctaStyle);
        }
        Response::success(['id' => $parentId], 'Post geplant.', 201);
    }

    private function sanitizeScarcity(array $input): array
    {
        $text = trim((string)($input['scarcity_text'] ?? ''));
        $hours = isset($input['scarcity_hours']) ? (int)$input['scarcity_hours'] : 0;
        if ($text === '' || $hours < 1) return [null, null];
        if (mb_strlen($text) > 120) $text = mb_substr($text, 0, 120);
        if ($hours > self::MAX_SCARCITY_HOURS) $hours = self::MAX_SCARCITY_HOURS;
        return [$text, $hours];
    }

    private function sanitizeCta(array $input): array
    {
        $url = trim((string)($input['cta_url'] ?? ''));
        $text = trim((string)($input['cta_text'] ?? ''));
        $style = trim((string)($input['cta_style'] ?? 'classic'));
        if ($url === '') return [null, null, null];
        if (!filter_var($url, FILTER_VALIDATE_URL) || !preg_match('#^https?://#i', $url)) return [null, null, null];
        $url = mb_substr($url, 0, 500);
        $text = $text !== '' ? mb_substr($text, 0, 80) : 'Jetzt sichern';
        $style = in_array($style, self::VALID_CTA_STYLES, true) ? $style : 'classic';
        return [$url, $text, $style];
    }

    /* v3.2: gmdate() statt date() → UTC */
    private function sanitizeCountdown(array $input): array
    {
        $target = trim((string)($input['countdown_target'] ?? ''));
        if ($target === '') return [null, null, null, null, 'green'];
        $tts = strtotime($target);
        if (!$tts) return [null, null, null, null, 'green'];
        $label = mb_substr(trim((string)($input['countdown_label'] ?? 'Launch Countdown')), 0, 60);
        $emoji = mb_substr(trim((string)($input['countdown_emoji'] ?? "\xF0\x9F\x9A\x80")), 0, 8);
        $ctaExp = trim((string)($input['countdown_cta_expires'] ?? ''));
        $ctaExpOut = null;
        if ($ctaExp !== '') {
            $ets = strtotime($ctaExp);
            if ($ets && $ets > $tts) $ctaExpOut = gmdate('Y-m-d H:i:s', $ets);
        }
        $color = trim((string)($input['countdown_banner_color'] ?? 'green'));
        if (!in_array($color, self::VALID_BANNER_COLORS, true)) $color = 'green';
        return [gmdate('Y-m-d H:i:s', $tts), $label ?: 'Launch Countdown', $emoji ?: "\xF0\x9F\x9A\x80", $ctaExpOut, $color];
    }

    /* v3.2: gmdate() statt date() → UTC
       v3.8: notify_email wird BEWUSST NICHT vererbt — eine wiederkehrende Serie
             wuerde sonst die ganze Liste mehrfach anmailen. */
    private function generateRecurring(int $wid, int $uid, int $parentId, string $content, ?string $mediaUrl, ?string $mediaType, ?string $imageUrl, string $status, int $startTs, string $recurrence, ?string $endDate, ?string $linkedType = null, ?int $linkedId = null, ?string $scarcityText = null, ?int $scarcityHours = null, ?string $ctaUrl = null, ?string $ctaText = null, ?string $ctaStyle = null): void
    {
        /* Countdown wird bewusst NICHT auf wiederkehrende Posts kopiert. */
        $intervals = ['daily'=>'+1 day','weekly'=>'+1 week','biweekly'=>'+2 weeks','monthly'=>'+1 month'];
        $interval = $intervals[$recurrence] ?? null;
        if (!$interval) return;
        $maxEnd = $endDate ? strtotime($endDate) : strtotime('+12 weeks', $startTs);
        $current = strtotime($interval, $startTs);
        while ($current <= $maxEnd && $current <= strtotime('+6 months')) {
            $this->db->insert(
                "INSERT INTO scheduled_posts (webapp_id, user_id, content, media_url, media_type, image_url, status, scheduled_at, recurrence, recurrence_end, recurrence_parent_id, linked_type, linked_id, scarcity_text, scarcity_hours, cta_url, cta_text, cta_style) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                [$wid, $uid, $content, $mediaUrl, $mediaType, $imageUrl, $status, gmdate('Y-m-d H:i:s', $current), $recurrence, $endDate, $parentId, $linkedType, $linkedId, $scarcityText, $scarcityHours, $ctaUrl, $ctaText, $ctaStyle]
            );
            $current = strtotime($interval, $current);
        }
    }

    public function update(array $params): void
    {
        $user = $this->auth();
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        /* v3.3: webapp_id aus Body bevorzugen (mit Membership-Check) */
        $webapp = $this->webapp($user, $input);
        $id = (int)($params['id'] ?? 0);
        $post = $this->db->queryOne("SELECT id, status FROM scheduled_posts WHERE id = ? AND webapp_id = ? AND user_id = ?", [$id, $webapp->id, $user->sub]);
        if (!$post) Response::error('Nicht gefunden.', 404);
        if ($post->status === 'published') Response::error('Bereits veroeffentlicht.', 422);
        $sets = []; $vals = [];
        if (isset($input['content'])) { $sets[] = 'content = ?'; $vals[] = trim($input['content']); }
        if (isset($input['scheduled_at'])) {
            $ts = strtotime($input['scheduled_at']);
            if ($ts && $ts >= time() - self::PAST_TOLERANCE_SEC) {
                /* v3.2: gmdate() → UTC */
                $sets[] = 'scheduled_at = ?'; $vals[] = gmdate('Y-m-d H:i:s', $ts);
            }
        }
        if (isset($input['status']) && in_array($input['status'], ['draft', 'scheduled'])) { $sets[] = 'status = ?'; $vals[] = $input['status']; }
        /* v3.8: E-Mail-Schalter nachtraeglich aenderbar (solange nicht published) */
        if (array_key_exists('notify_email', $input)) { $sets[] = 'notify_email = ?'; $vals[] = !empty($input['notify_email']) ? 1 : 0; }
        if (isset($input['media_url'])) { $sets[] = 'media_url = ?'; $vals[] = $input['media_url']; $sets[] = 'media_type = ?'; $vals[] = $input['media_type'] ?? null; }
        if (array_key_exists('image_url', $input)) { $sets[] = 'image_url = ?'; $vals[] = $input['image_url']; }
        if (array_key_exists('linked_type', $input)) {
            $lt = in_array($input['linked_type'] ?? '', self::VALID_LINKED) ? $input['linked_type'] : null;
            $li = $lt ? ((int)($input['linked_id'] ?? 0) ?: null) : null;
            $sets[] = 'linked_type = ?'; $vals[] = $lt;
            $sets[] = 'linked_id = ?'; $vals[] = $li;
        }
        if (array_key_exists('scarcity_text', $input) || array_key_exists('scarcity_hours', $input)) {
            [$st, $sh] = $this->sanitizeScarcity($input);
            $sets[] = 'scarcity_text = ?'; $vals[] = $st;
            $sets[] = 'scarcity_hours = ?'; $vals[] = $sh;
        }
        if (array_key_exists('cta_url', $input) || array_key_exists('cta_text', $input) || array_key_exists('cta_style', $input)) {
            [$cu, $ct, $cs] = $this->sanitizeCta($input);
            $sets[] = 'cta_url = ?'; $vals[] = $cu;
            $sets[] = 'cta_text = ?'; $vals[] = $ct;
            $sets[] = 'cta_style = ?'; $vals[] = $cs;
        }
        if (array_key_exists('countdown_target', $input) || array_key_exists('countdown_label', $input) || array_key_exists('countdown_emoji', $input) || array_key_exists('countdown_cta_expires', $input) || array_key_exists('countdown_banner_color', $input)) {
            [$cdt, $cdl, $cde, $cdx, $cdc] = $this->sanitizeCountdown($input);
            $sets[] = 'countdown_target = ?'; $vals[] = $cdt;
            $sets[] = 'countdown_label = ?'; $vals[] = $cdl;
            $sets[] = 'countdown_emoji = ?'; $vals[] = $cde;
            $sets[] = 'countdown_cta_expires = ?'; $vals[] = $cdx;
            $sets[] = 'countdown_banner_color = ?'; $vals[] = $cdc;
        }
        if (empty($sets)) Response::error('Nichts zu aktualisieren.', 422);
        $vals[] = $id;
        $this->db->execute("UPDATE scheduled_posts SET " . implode(', ', $sets) . " WHERE id = ?", $vals);
        Response::success(null, 'Aktualisiert.');
    }

    public function destroy(array $params): void
    {
        $user = $this->auth(); $webapp = $this->webapp($user);
        $id = (int)($params['id'] ?? 0);
        /* v3.3: Fallback - falls webapp() die Heim-Webapp liefert, der Post aber
           in einer anderen Community des Members liegt, suche ueber alle dem User
           zugaengliche Webapps (user_id-Filter schuetzt vor Cross-User). */
        $post = $this->db->queryOne("SELECT id, webapp_id, status FROM scheduled_posts WHERE id = ? AND user_id = ?", [$id, $user->sub]);
        if (!$post) Response::error('Nicht gefunden.', 404);
        if ($post->status === 'published') Response::error('Bereits veroeffentlicht.', 422);
        $this->db->execute("DELETE FROM scheduled_posts WHERE recurrence_parent_id = ? AND status != 'published'", [$id]);
        $this->db->execute("DELETE FROM scheduled_posts WHERE id = ?", [$id]);
        Response::success(null, 'Geloescht.');
    }

    /**
     * v3.4: Bulk-Delete fuer KI-Seeding-Posts.
     * DELETE /admin/scheduled-posts/bulk?source=signup_30day_seed
     * Loescht alle scheduled/draft Posts mit seeding_source LIKE 'signup_30day_seed%'.
     * Published Posts bleiben unangetastet.
     * Optional ?source=... fuer spezifischen Marker; Default = alle signup-Seeds.
     */
    public function bulkDeleteSeed(array $params = []): void
    {
        $user = $this->auth(); $webapp = $this->webapp($user);
        $source = trim((string)($_GET['source'] ?? 'signup_30day_seed'));
        if (!preg_match('/^[a-z0-9_]{3,40}$/', $source)) {
            Response::error('Ungueltiger source-Parameter.', 422);
        }
        // LIKE-Pattern zulassen: 'signup_30day_seed' matched auch 'signup_30day_seed_welcome'
        $likePattern = $source . '%';

        $countRow = $this->db->queryOne(
            "SELECT COUNT(*) as cnt FROM scheduled_posts
             WHERE webapp_id = ? AND user_id = ? AND status IN ('scheduled','draft')
               AND seeding_source LIKE ?",
            [$webapp->id, $user->sub, $likePattern]
        );
        $count = (int)($countRow->cnt ?? 0);

        if ($count === 0) {
            Response::success(['deleted' => 0], 'Keine KI-Seed-Posts zum Loeschen.');
        }

        $this->db->execute(
            "DELETE FROM scheduled_posts
             WHERE webapp_id = ? AND user_id = ? AND status IN ('scheduled','draft')
               AND seeding_source LIKE ?",
            [$webapp->id, $user->sub, $likePattern]
        );
        Response::success(['deleted' => $count], "{$count} KI-Seed-Posts geloescht.");
    }

    /* v3.4: publishNow uebernimmt KI-Felder + auto-pin Welcome-Post */
    public function publishNow(array $params): void
    {
        $user = $this->auth(); $webapp = $this->webapp($user);
        $id = (int)($params['id'] ?? 0);
        $sp = $this->db->queryOne("SELECT * FROM scheduled_posts WHERE id = ? AND webapp_id = ? AND user_id = ? AND status IN ('draft','scheduled')", [$id, $webapp->id, $user->sub]);
        if (!$sp) Response::error('Nicht gefunden oder bereits veroeffentlicht.', 404);

        // v3.5: buildPublishMetadata bereinigt $sp->content (Dead-CTA-Guard) als Seiteneffekt.
        // v3.8: setzt zusaetzlich das Mail-Flag fuer sendPublishPush().
        $metadataJson = self::buildPublishMetadata($sp);
        $linkedTypeOut = !empty($sp->cta_url) ? null : $sp->linked_type;
        $linkedIdOut = !empty($sp->cta_url) ? null : $sp->linked_id;

        $isAi       = (int)($sp->is_ai_generated ?? 0);
        $fakeMid    = $sp->fake_member_id ?? null;
        $nameOv     = $sp->display_name_override ?? null;
        $avatarOv   = $sp->avatar_url_override ?? null;
        $isWelcome  = ($sp->seeding_source ?? '') === 'signup_30day_seed_welcome';
        $isPinned   = $isWelcome ? 1 : 0;
        $boostUntil = $isWelcome ? gmdate('Y-m-d H:i:s', time() + 7*86400) : null;

        $postId = $this->db->insert(
            "INSERT INTO posts (webapp_id, user_id, content, media_url, media_type, image_url, likes_count, comments_count, is_pinned, boost_until, is_ai_generated, fake_member_id, display_name_override, avatar_url_override, linked_type, linked_id, metadata, created_at, last_activity_at) VALUES (?, ?, ?, ?, ?, ?, 0, 0, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())",
            [$webapp->id, $user->sub, $sp->content, $sp->media_url, self::normalizeMediaType($sp->media_type), $sp->image_url ?? null, $isPinned, $boostUntil, $isAi, $fakeMid, $nameOv, $avatarOv, $linkedTypeOut, $linkedIdOut, $metadataJson]
        );
        $this->db->execute("UPDATE scheduled_posts SET status = 'published', published_post_id = ? WHERE id = ?", [$postId, $id]);

        try { self::sendPublishPush((int)$webapp->id, (int)$postId, (string)$sp->content); } catch (\Throwable $e) {}

        Response::success(['post_id' => $postId], 'Sofort veroeffentlicht.');
    }

    public static function normalizeMediaType(?string $mt): string
    {
        $mt = trim((string)$mt);
        return in_array($mt, self::VALID_MEDIA_TYPES, true) ? $mt : 'none';
    }

    /**
     * v3.5: Dead-CTA-Guard. Entfernt Saetze mit CTA-Phrasen ("Klicke hier" etc.),
     * wenn der Post KEINEN echten Link besitzt (kein cta_url, kein linked_id,
     * kein countdown). Konservativ: nur ganze Saetze mit Phrase, und nur wenn
     * danach noch genug Text uebrig bleibt — sonst Original behalten.
     */
    private static function hasRealLink(object $sp): bool
    {
        if (!empty($sp->cta_url)) return true;
        if (!empty($sp->countdown_target)) return true;
        if (!empty($sp->linked_type) && !empty($sp->linked_id)) return true;
        return false;
    }

    private static function stripDeadCta(string $content, object $sp): string
    {
        $content = trim($content);
        if ($content === '' || self::hasRealLink($sp)) return $content;

        $lower = mb_strtolower($content);
        $hasPhrase = false;
        foreach (self::DEAD_CTA_PHRASES as $ph) {
            if (mb_strpos($lower, $ph) !== false) { $hasPhrase = true; break; }
        }
        if (!$hasPhrase) return $content;

        // In Saetze splitten (an . ! ? gefolgt von Whitespace) und Phrasen-Saetze entfernen.
        $sentences = preg_split('/(?<=[.!?])\s+/u', $content) ?: [$content];
        $kept = [];
        foreach ($sentences as $s) {
            $sl = mb_strtolower($s);
            $drop = false;
            foreach (self::DEAD_CTA_PHRASES as $ph) {
                if (mb_strpos($sl, $ph) !== false) { $drop = true; break; }
            }
            if (!$drop) $kept[] = $s;
        }
        $cleaned = trim(implode(' ', $kept));

        // Defensiv: nicht verstuemmeln. Zu kurz -> Original behalten.
        if (mb_strlen($cleaned) < 15) return $content;
        return $cleaned;
    }

    /* v3.2: scarcity expires_at jetzt UTC (gmdate)
       v3.5: bereinigt $sp->content (Dead-CTA-Guard) als Seiteneffekt — wirkt in
             beiden Publish-Pfaden (publishNow + run.php::publishScheduledPosts),
             da $sp ein Objekt ist und diese Methode in beiden VOR dem
             content-INSERT aufgerufen wird.
       v3.7: + Scarcity-Preis-Guard. Der Verknappungstext wird gegen den echten
             Preis des verknuepften Produkts geprueft, BEVOR er nach
             posts.metadata kopiert wird. Das Feed-Banner liest aus
             posts.metadata — ohne diese Pruefung wandert eine falsche
             Gratis-Behauptung dauerhaft in den veroeffentlichten Post.
       v3.8: + merkt sich notify_email fuer sendPublishPush() (siehe Kopf). */
    public static function buildPublishMetadata(object $sp): ?string
    {
        // v3.8: Flag bei JEDEM Aufruf neu setzen (kein Leak zwischen Cron-Zeilen).
        self::$mailNotifyPending = (int)($sp->notify_email ?? 0) === 1 ? 1 : 0;

        // v3.5: Dead-CTA-Guard zuerst — mutiert $sp->content im aufrufenden Scope.
        if (isset($sp->content)) {
            $sp->content = self::stripDeadCta((string)$sp->content, $sp);
        }

        $meta = [];
        // v3.7: Preis-Wahrheit pruefen, bevor der Text in den Post wandert.
        $text = ScarcityClaimGuard::sanitizeForPost($sp);
        if ($text === '') $text = null;
        $hours = isset($sp->scarcity_hours) ? (int)$sp->scarcity_hours : 0;
        if ($text && $hours > 0) {
            $meta['scarcity'] = ['text' => $text, 'expires_at' => gmdate('Y-m-d H:i:s', time() + $hours * 3600)];
        }
        if (!empty($sp->cta_url)) {
            $style = $sp->cta_style ?? 'classic';
            if (!in_array($style, self::VALID_CTA_STYLES, true)) $style = 'classic';
            $meta['cta'] = [
                'style' => $style,
                'primary' => ['url' => (string)$sp->cta_url, 'text' => (string)($sp->cta_text ?: 'Jetzt sichern')]
            ];
        }
        if (!empty($sp->countdown_target)) {
            $meta['countdown_target'] = (string)$sp->countdown_target;
            $meta['countdown_label']  = (string)($sp->countdown_label ?? 'Launch Countdown');
            $meta['countdown_emoji']  = (string)($sp->countdown_emoji ?? "\xF0\x9F\x9A\x80");
            if (!empty($sp->countdown_cta_expires)) $meta['countdown_cta_expires'] = (string)$sp->countdown_cta_expires;
            if (!empty($sp->cta_url)) $meta['countdown_url'] = (string)$sp->cta_url;
            $color = (string)($sp->countdown_banner_color ?? 'green');
            if (!in_array($color, self::VALID_BANNER_COLORS, true)) $color = 'green';
            $meta['countdown_banner_color'] = $color;
        }
        return $meta ? json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null;
    }

    /* v3.2: scarcity expires_at jetzt UTC (gmdate) */
    public static function buildScarcityMetadata(?string $text, ?int $hours): ?string
    {
        if (!$text || !$hours || $hours < 1) return null;
        return json_encode(['scarcity' => ['text' => $text, 'expires_at' => gmdate('Y-m-d H:i:s', time() + $hours * 3600)]], JSON_UNESCAPED_UNICODE);
    }

    public static function sendPublishPush(int $webappId, int $postId, string $content): void
    {
        /* v3.8: E-Mail-Job zuerst — er darf nicht an einem Fehler in der
           Notification-Schleife haengen bleiben. queue() ist idempotent und
           fail-silent, der eigentliche Versand laeuft im Minuten-Cron
           (PostMailNotifyService). */
        if (self::$mailNotifyPending === 1) {
            self::$mailNotifyPending = 0;
            try { PostMailNotifyService::queue($webappId, $postId); } catch (\Throwable $e) {}
        }

        $db = Database::getInstance();
        $members = $db->query("SELECT DISTINCT user_id FROM user_community_memberships WHERE webapp_id = ? AND (muted = 0 OR muted IS NULL)", [$webappId]);
        $preview = mb_substr(trim(strip_tags($content)), 0, 100);
        $title = 'Neuer Beitrag in deiner Community';
        // v3.6: FIX — /posts/{id} ist keine SPA-Route -> "Seite nicht gefunden".
        // Korrekter Deep-Link in die WA-Shell: /dashboard?openPost={id}
        $link = '/dashboard?openPost=' . $postId;
        foreach ($members as $m) {
            try {
                $db->insert(
                    "INSERT INTO notifications (user_id, webapp_id, type, title, message, link, is_read, created_at) VALUES (?, ?, 'community_post', ?, ?, ?, 0, NOW())",
                    [$m->user_id, $webappId, $title, $preview ?: 'Jetzt ansehen', $link]
                );
            } catch (\Throwable $e) {}
        }
        if (class_exists('\\Glulando\\Services\\SmartPushService') && method_exists('\\Glulando\\Services\\SmartPushService', 'broadcastToCommunity')) {
            try { \Glulando\Services\SmartPushService::broadcastToCommunity($webappId, $title, $preview ?: 'Jetzt ansehen', $link); } catch (\Throwable $e) {}
        }
    }

    public function bestTime(): void
    {
        $user = $this->auth(); $webapp = $this->webapp($user);
        $rows = $this->db->query("SELECT HOUR(p.created_at) as h, DAYOFWEEK(p.created_at) as dow, AVG(p.likes_count + p.comments_count) as engagement FROM posts p WHERE p.webapp_id = ? AND p.created_at > DATE_SUB(NOW(), INTERVAL 90 DAY) GROUP BY h, dow HAVING COUNT(*) >= 1 ORDER BY engagement DESC LIMIT 5", [$webapp->id]);
        $dayNames = ['','So','Mo','Di','Mi','Do','Fr','Sa'];
        $suggestions = [];
        foreach ($rows as $r) { $suggestions[] = ['day' => $dayNames[(int)$r->dow] ?? '?', 'hour' => str_pad((int)$r->h, 2, '0', STR_PAD_LEFT) . ':00', 'engagement' => round((float)$r->engagement, 1)]; }
        if (empty($suggestions)) { $suggestions = [['day'=>'Mo','hour'=>'09:00','engagement'=>0],['day'=>'Mi','hour'=>'12:00','engagement'=>0],['day'=>'Fr','hour'=>'18:00','engagement'=>0]]; }
        Response::success(['suggestions' => $suggestions]);
    }

    private function auth(): object { $u = $GLOBALS['auth_user'] ?? null; if (!$u) { Response::error('Nicht autorisiert', 401); exit; } return $u; }

    /**
     * v3.3: webapp_id-Resolver mit Cross-Community-Support.
     * Reihenfolge: 1) Body (POST/PATCH JSON), 2) Query (GET/DELETE), 3) Fallback Heim-Webapp.
     * Sicherheit: Bei expliziter webapp_id MUSS User entweder Tenant-Owner ODER
     * Community-Member sein – sonst Fallback auf Heim-Webapp.
     */
    private function webapp(object $user, ?array $input = null): object
    {
        $db = Database::getInstance();
        $uid = (int)$user->sub;

        $reqWid = 0;
        if (is_array($input) && !empty($input['webapp_id'])) {
            $reqWid = (int)$input['webapp_id'];
        } elseif (!empty($_GET['webapp_id'])) {
            $reqWid = (int)$_GET['webapp_id'];
        }

        if ($reqWid > 0) {
            $ok = $db->queryOne(
                "SELECT w.id, w.tenant_id FROM webapps w
                 WHERE w.id = ? AND w.status = 'active' AND (
                    EXISTS (SELECT 1 FROM users u WHERE u.id = ? AND u.tenant_id = w.tenant_id)
                    OR EXISTS (SELECT 1 FROM user_community_memberships m WHERE m.user_id = ? AND m.webapp_id = w.id)
                 ) LIMIT 1",
                [$reqWid, $uid, $uid]
            );
            if ($ok) return $ok;
        }

        $w = $db->queryOne("SELECT w.id, w.tenant_id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id WHERE u.id = ? AND w.status = 'active' LIMIT 1", [$uid]);
        if (!$w) { Response::error('Keine WebApp.', 404); exit; }
        return $w;
    }
}
