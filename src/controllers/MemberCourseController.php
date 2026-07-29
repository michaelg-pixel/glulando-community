<?php
/**
 * glulando.de — Member Course Controller v2.8
 * v2.8 29.07.2026: HARD-GATE fuer Coaching-Kurse. Kurse, die ueber ein aktives
 *       DS24-Produkt-Mapping vergeben werden (digistore_product_mappings.
 *       course_ids, siehe TransformationAccessService v1.5), sind KEINE
 *       Einzelprodukte — sie gehoeren ausschliesslich den Kaeuferinnen des
 *       jeweiligen Coachings. Bisher blockierte getPlayer() zwar das Abspielen
 *       (403), aber die Kurskachel erschien weiter in der Kursliste ALLER
 *       Member und getCourse() lieferte die Verkaufsseite aus — inklusive
 *       Titel, Beschreibung, Curriculum und Vorschau-Lektionen. Fuer ein
 *       exklusives 1.500-/2.500-EUR-Programm ist das falsch.
 *       Jetzt gilt: kein aktives Enrollment + kein Admin -> Kurs existiert
 *       fuer diesen User nicht (aus der Liste gefiltert, 404 auf Detail und
 *       Player). Umgesetzt ueber isGatedWithoutAccess(), das den bestehenden
 *       Plugin-Guard (v1.7) um die Mapping-Pruefung erweitert — die 404-Pfade
 *       in getCourse()/getPlayer() bleiben dadurch unveraendert.
 *       course_ids ist eine TEXT-Spalte (kein echtes JSON) -> bewusst
 *       json_decode in PHP statt JSON_CONTAINS, das auf TEXT nicht greift.
 *       Fail-safe: bei Fehler KEIN Gate (regulaere Kurse nie faelschlich
 *       sperren). Additiv, keine Schema-Aenderung.
 * v2.7: + lessons je Modul in getCourse(). Die Sales-View listete bisher NUR
 *       Modulnamen — die Lektionen darunter fehlten komplett, und die als
 *       "Kostenlose Vorschau" markierten Lektionen waren dort nicht als solche
 *       erkennbar. getCourse() haengt jetzt an jedes Modul ein lessons-Array
 *       [{id,title,duration_seconds,is_free_preview,video_url}] an. video_url
 *       wird NUR bei is_free_preview=1 ausgeliefert — bezahlte Lektionen geben
 *       ausschliesslich den Titel preis (kein Leak der Video-Quelle an
 *       Nicht-Kaeufer). Additiv, fail-safe (Fehler -> lessons=[]).
 * v2.6: listCourses() liefert bei Bundles jetzt thumbnail_url mit, damit die
 *       Bundle-Karten im Mitgliederbereich dasselbe Auto-Cover zeigen wie im
 *       Admin. Reine Lese-Erweiterung.
 * v2.5: linkedToolForCourse() liefert das zugeordnete Tool jetzt AUCH, wenn der
 *       Member es (noch) nicht besitzt — mit owned=false + is_paid + price_eur,
 *       damit der Kursplayer einen Kauf-CTA (Orderbump-Upsell) anzeigen kann.
 *       Bei Zugriff: owned=true + signierte ?k=-URL (wie bisher). Ohne Zugriff:
 *       keine URL/kein Token, dafuer Preis-Infos fuer die Paywall. Reine
 *       Lese-Erweiterung, fail-safe (Fehler -> tool=null).
 * v2.4: + getPlayer() liefert das dem Kurs zugeordnete Tool mit (tool: {id,
 *       title, url} | null). Findet ueber generated_tools.linked_course_id das
 *       aktive Tool des Kurses und prueft Member-Zugriff (gratis, gekauft oder
 *       Admin). Bei Zugriff wird eine signierte Tool-URL (?k= HMAC) geliefert,
 *       damit der Player eine "Dein Tool zum Kurs"-Karte anzeigen kann — ohne
 *       Umweg ueber den Space. Additiv, fail-safe (Fehler -> tool=null).
 * v2.3 27.06.2026: + previews (ALLE Vorschau-Lektionen) in getCourse(). Bisher
 *       lieferte getCourse() nur EINE Vorschau-Lektion (preview, LIMIT 1) und
 *       die Sales-View rendert sie gar nicht -> das "Kostenlose Vorschau"-
 *       Haekchen im Editor blieb wirkungslos. getCourse() liefert jetzt
 *       zusaetzlich ein previews-Array [{id,title,video_url,thumbnail_url,
 *       module_title}] aller is_free_preview=1-Lektionen, sortiert nach Modul-
 *       und Lektions-Reihenfolge. preview (Einzel) bleibt rueckwaertskompatibel.
 *       Additiv, fail-safe.
 * v2.2 27.06.2026: + buttons (CTA-Buttons pro Lektion) im Player. getPlayer()
 *       liefert v.buttons (JSON) mit und dekodiert es zu einem Array
 *       [{label,url}], damit der Player sie unter dem Video rendern kann.
 *       Additiv, fail-safe.
 * v2.1 27.06.2026: AUDIENCE-FIX. Kurse mit audience='mitglied' (tenant-loser
 *       /mitglied-Bereich, physisch auf webapp_id=1) erschienen faelschlich in
 *       der Community-Kursliste von community.glulando.de. Alle oeffentlichen
 *       Lese-Pfade (listCourses, getCourse, getPlayer, resolveCourseWid)
 *       filtern jetzt strikt auf audience='community'. Mitglieder-Kurse sind
 *       damit ausschliesslich ueber /mitglied erreichbar. Additiv, fail-safe.
 * v2.0 16.06.2026: CROSS-COMMUNITY-KURS-FIX. Nach dem Member-Context-Switch
 *       (active_webapp_id, AuthMiddleware v2.6) zeigt $GLOBALS['webapp_id'] auf
 *       die zuletzt geoeffnete Community. Kurse einer ANDEREN eigenen Community
 *       (z.B. die 3 KI-Kurse in #1, waehrend aktiv #131) wurden dann per Slug
 *       nicht gefunden -> 404 "Kurs nicht gefunden", obwohl ein aktives
 *       Enrollment existiert. Fix: getCourse()/getPlayer() suchen den Kurs
 *       zuerst in der aktiven Webapp; schlaegt das fehl, wird der Slug in den
 *       UEBRIGEN Communities des Users gesucht (resolveCourseWid(),
 *       strikt membership-gated). Bei Treffer wird die webapp_id fuer DIESEN
 *       Request auf die Kurs-Community umgestellt. Kein Zugriff auf fremde
 *       Kurse (nur eigene Memberships). Fail-safe. Additiv.
 * v1.9 16.06.2026: MULTI-COMMUNITY FIX. wid() akzeptiert jetzt optional
 *       ?webapp_id= aus dem Query — ABER nur, wenn der eingeloggte User in
 *       dieser Community Mitglied ist (user_community_memberships) ODER
 *       Admin/Superadmin ist. Sonst Fallback auf die Subdomain-Webapp.
 *       Behebt: Member sieht beim Community-Wechsel (Switcher, gleiche
 *       Subdomain) immer nur die Kurse der Subdomain-Community statt der
 *       gewaehlten. Gate verhindert zugleich Zugriff auf fremde Kurse.
 * v1.8 15.06.2026: + points_unlock_cost in getCourse() (Sales-View zeigt
 *       Punkte-Freischalt-Button) + in listCourses (Kurskarten-Badge moeglich).
 * v1.7 12.06.2026: + Direktzugriff-Guard fuer plugin-gebundene Kurse.
 *       Ein via wp_plugins.linked_course_id gekoppelter Kurs ist NICHT
 *       einzeln kaufbar und soll auch ueber die Direkt-URL nicht auftauchen.
 *       getCourse()/getPlayer() liefern 404 (statt Kursdaten/Kauf-Seite),
 *       wenn der User keine aktive Lizenz fuer das koppelnde Plugin hat
 *       (Admins ausgenommen -> Vorschau). Schliesst die Luecke, dass die
 *       Detailseite einem Nicht-Kaeufer den Kurs zeigen koennte.
 * v1.6: + Plugin-gebundene Kurse aus der oeffentlichen Kursliste ausblenden.
 * v1.5: + resource_id/resource_name im Player (Datei-Download je Lektion).
 * v1.4: Admin/Owner-Vorschau ohne Enrollment.
 * v1.3: BUGFIX Collation-Mismatch (video_id utf8mb4_general_ci).
 * v1.2: + fixed_unlock_date Support fuer drip_type='fixed_date'.
 * v1.1: BUGFIX video_id Schema + MemberActivityHooks::onVideoCompleted.
 * v1.0: Initial
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\MemberActivityHooks;

class MemberCourseController
{
    private Database $db;

    /** v2.8: Prozess-Cache fuer mappingGatedCourseIds() (Map id => true). */
    private ?array $gatedIds = null;

    public function __construct() { $this->db = Database::getInstance(); }

    public function listCourses(array $params): void
    {
        $wid = $this->wid();
        $uid = $this->uid();

        // v1.6: Plugin-gebundene Kurse nur fuer Lizenzinhaber sichtbar.
        //  - Kurs NICHT in wp_plugins.linked_course_id referenziert  -> fuer alle
        //  - Kurs referenziert + User hat aktive Lizenz dafuer        -> sichtbar
        //  - Kurs referenziert + keine Lizenz                         -> ausgeblendet
        // v2.1: NUR audience='community' — Mitglieder-Kurse (audience='mitglied',
        //       physisch auf webapp_id=1) gehoeren ausschliesslich nach /mitglied.
        $courses = $this->db->query(
            "SELECT c.id, c.title, c.slug, c.description, c.sales_headline,
                    c.thumbnail_url, c.price, c.points_unlock_cost, c.digistore_product_id,
                    c.ds24_thankyou_url, c.created_at,
                    (SELECT COUNT(*) FROM course_modules WHERE course_id = c.id) AS module_count,
                    (SELECT COUNT(*) FROM course_videos WHERE course_id = c.id) AS lesson_count,
                    (SELECT id FROM course_enrollments
                     WHERE course_id = c.id AND user_id = ? AND status = 'active' LIMIT 1) AS enrollment_id
             FROM courses c
             WHERE c.webapp_id = ? AND c.status = 'published' AND c.audience = 'community'
               AND (
                     c.id NOT IN (
                         SELECT linked_course_id FROM wp_plugins
                         WHERE linked_course_id IS NOT NULL
                     )
                     OR c.id IN (
                         SELECT p.linked_course_id
                         FROM wp_plugins p
                         JOIN wp_plugin_licenses l ON l.plugin_id = p.id
                         WHERE p.linked_course_id IS NOT NULL
                           AND l.user_id = ?
                           AND l.status = 'active'
                           AND (l.expires_at IS NULL OR l.expires_at >= NOW())
                     )
                   )
             ORDER BY c.sort_order ASC, c.created_at DESC",
            [$uid, $wid, $uid]
        );

        // v2.8: Coaching-Kurse (aus digistore_product_mappings.course_ids) sind
        // fuer Nicht-Teilnehmerinnen komplett unsichtbar — nicht nur gesperrt.
        // Die Filterung laeuft bewusst in PHP: course_ids ist eine TEXT-Spalte,
        // JSON_CONTAINS greift darauf nicht zuverlaessig.
        $gated   = $this->mappingGatedCourseIds();
        $isAdmin = $this->isAdmin();
        $visible = [];
        foreach (($courses ?: []) as $c) {
            $c->has_access = !empty($c->enrollment_id) || $isAdmin;
            if (!$c->has_access && isset($gated[(int)$c->id])) continue;
            $c->progress_pct = !empty($c->enrollment_id) ? $this->calcProgress((int)$c->id, $uid) : 0;
            $visible[] = $c;
        }

        // v2.6: + thumbnail_url — Bundle-Karten zeigen das Auto-Cover.
        $bundles = $this->db->query(
            "SELECT id, name AS title, slug, description, thumbnail_url, courses,
                    bundle_price AS price, digistore_product_id, ds24_thankyou_url
             FROM course_bundles WHERE webapp_id = ? AND active = 1
             ORDER BY created_at DESC",
            [$wid]
        );

        Response::success(['courses' => $visible, 'bundles' => $bundles]);
    }

    public function getCourse(array $params): void
    {
        $uid  = $this->uid();
        $slug = trim((string)($params['slug'] ?? ''));
        // v2.0: webapp_id fuer DIESEN Slug aufloesen (aktive Webapp zuerst,
        // sonst andere eigene Communities des Users) -> behebt 404 nach
        // Member-Context-Switch.
        $wid  = $this->resolveCourseWid($slug, $uid);

        // v2.1: NUR Community-Kurse — Mitglieder-Kurse hier unsichtbar.
        $course = $this->db->queryOne(
            "SELECT id, title, slug, description, sales_headline, sales_bullets,
                    thumbnail_url, price, points_unlock_cost, digistore_product_id,
                    ds24_thankyou_url, created_at
             FROM courses WHERE webapp_id = ? AND slug = ? AND status = 'published'
               AND audience = 'community'",
            [$wid, $slug]
        );
        if (!$course) { Response::error('Kurs nicht gefunden', 404); return; }

        $enrollment = $this->db->queryOne(
            "SELECT id, enrolled_at FROM course_enrollments
             WHERE course_id = ? AND user_id = ? AND status = 'active'",
            [$course->id, $uid]
        );

        // v1.7: Plugin-gebundener Kurs ohne Lizenz/Enrollment -> 404 (nicht
        // einzeln kaufbar, soll fuer Nicht-Kaeufer gar nicht existieren).
        // v2.8: gilt jetzt genauso fuer Coaching-Kurse aus dem DS24-Mapping.
        // Admins duerfen zur Vorschau durch.
        if (!$enrollment && !$this->isAdmin()
            && $this->isGatedWithoutAccess((int)$course->id, $uid)) {
            Response::error('Kurs nicht gefunden', 404);
            return;
        }

        $course->has_access = $enrollment !== null || $this->isAdmin();

        // v1.8: Punktestand des Members fuer den Freischalt-Button mitliefern,
        // damit die Sales-View "Du hast X / benoetigt Y" anzeigen kann.
        $course->points_unlock_cost = (int)($course->points_unlock_cost ?? 0);
        $course->user_points = $course->points_unlock_cost > 0 ? $this->userBalance($wid, $uid) : 0;

        $modules = $this->db->query(
            "SELECT id, title, sort_order,
                    (SELECT COUNT(*) FROM course_videos WHERE module_id = m.id) AS lesson_count
             FROM course_modules m WHERE course_id = ? ORDER BY sort_order ASC, id ASC",
            [$course->id]
        );

        // v2.7: Lektionen je Modul fuer das Curriculum der Sales-View.
        // WICHTIG: video_url wird nur bei is_free_preview=1 ausgeliefert —
        // bezahlte Lektionen geben nur Titel/Dauer preis.
        $this->attachLessons($modules, (int)$course->id);

        // v2.3: ALLE Vorschau-Lektionen (is_free_preview=1, mit Video) — fuer
        // die oeffentliche Sales-View. Nur Lektionen mit Video-URL, damit kein
        // leerer Vorschau-Eintrag entsteht. Sortiert nach Modul- + Lektions-
        // Reihenfolge. module_title fuer Gruppierung im Frontend.
        $previews = $this->db->query(
            "SELECT v.id, v.title, v.video_url, v.thumbnail_url, v.duration_seconds,
                    m.title AS module_title
             FROM course_videos v
             JOIN course_modules m ON m.id = v.module_id
             WHERE v.course_id = ? AND v.is_free_preview = 1
               AND v.video_url IS NOT NULL AND v.video_url <> ''
             ORDER BY m.sort_order ASC, v.sort_order ASC, v.id ASC",
            [$course->id]
        );

        // v2.3: preview (Einzel) bleibt rueckwaertskompatibel = erste Vorschau.
        $preview = $previews[0] ?? null;

        Response::success([
            'course'   => $course,
            'modules'  => $modules,
            'preview'  => $preview,
            'previews' => $previews ?: [],
        ]);
    }

    /**
     * v2.7: Haengt an jedes Modul ein lessons-Array an (Curriculum der
     * Sales-View). Ein einziger Query fuer alle Module, danach Zuordnung in
     * PHP — kein N+1.
     *
     * Datenschutz/Leak-Schutz: video_url wird NUR fuer Lektionen mit
     * is_free_preview=1 uebernommen. Fuer bezahlte Lektionen ist video_url
     * immer null, damit ein Nicht-Kaeufer die Videoquelle nicht aus der
     * API-Antwort auslesen kann.
     *
     * Fail-safe: bei Fehler bekommt jedes Modul ein leeres lessons-Array,
     * die Sales-View faellt damit auf das bisherige Verhalten zurueck.
     *
     * @param array $modules Liste der Modul-Objekte (by reference via Objekt)
     */
    private function attachLessons(array $modules, int $courseId): void
    {
        foreach ($modules as $m) { $m->lessons = []; }
        if ($courseId <= 0 || !$modules) return;

        try {
            $rows = $this->db->query(
                "SELECT id, module_id, title, duration_seconds, is_free_preview, video_url
                   FROM course_videos
                  WHERE course_id = ?
                  ORDER BY sort_order ASC, id ASC",
                [$courseId]
            );
            if (!$rows) return;

            $byModule = [];
            foreach ($rows as $r) {
                $isFree = (int)($r->is_free_preview ?? 0) === 1;
                $url    = (string)($r->video_url ?? '');
                $byModule[(int)$r->module_id][] = [
                    'id'               => (int)$r->id,
                    'title'            => (string)$r->title,
                    'duration_seconds' => (int)($r->duration_seconds ?? 0),
                    'is_free_preview'  => $isFree ? 1 : 0,
                    // Nur Vorschau-Lektionen geben die Videoquelle preis.
                    'video_url'        => ($isFree && $url !== '') ? $url : null,
                ];
            }

            foreach ($modules as $m) {
                $mid = (int)$m->id;
                $m->lessons = $byModule[$mid] ?? [];
            }
        } catch (\Throwable $e) {
            error_log('[MemberCourse] attachLessons-Fehler Kurs#' . $courseId . ': ' . $e->getMessage());
            foreach ($modules as $m) { $m->lessons = []; }
        }
    }

    public function getPlayer(array $params): void
    {
        $uid  = $this->uid();
        $slug = trim((string)($params['slug'] ?? ''));
        // v2.0: siehe getCourse() — Slug ueber eigene Communities aufloesen.
        $wid  = $this->resolveCourseWid($slug, $uid);

        // v2.1: NUR Community-Kurse.
        $course = $this->db->queryOne(
            "SELECT id, title, slug, description, thumbnail_url
             FROM courses WHERE webapp_id = ? AND slug = ? AND status = 'published'
               AND audience = 'community'",
            [$wid, $slug]
        );
        if (!$course) { Response::error('Kurs nicht gefunden', 404); return; }

        $enrollment = $this->db->queryOne(
            "SELECT id, enrolled_at FROM course_enrollments
             WHERE course_id = ? AND user_id = ? AND status = 'active'",
            [$course->id, $uid]
        );

        // v1.4: Admin/Owner-Vorschau ohne Enrollment. Sonst 403.
        // v1.7: Bei plugin-gebundenem Kurs ohne Lizenz -> 404 (nicht 403),
        //       damit der Kurs fuer Nicht-Kaeufer wie nicht-existent wirkt.
        // v2.8: Gleiches Verhalten fuer Coaching-Kurse aus dem DS24-Mapping.
        $isAdminPreview = false;
        if (!$enrollment) {
            if ($this->isAdmin()) {
                $isAdminPreview = true;
            } elseif ($this->isGatedWithoutAccess((int)$course->id, $uid)) {
                Response::error('Kurs nicht gefunden', 404);
                return;
            } else {
                Response::error('Kein Zugriff. Bitte erst kaufen.', 403);
                return;
            }
        }

        // v1.2: fixed_unlock_date mitladen
        $modules = $this->db->query(
            "SELECT id, title, description, sort_order, drip_type, drip_days, fixed_unlock_date
             FROM course_modules WHERE course_id = ? ORDER BY sort_order ASC, id ASC",
            [$course->id]
        );

        // v1.3: COLLATE-Fix — video_id ist utf8mb4_general_ci, CAST liefert
        //       sonst utf8mb4_0900_ai_ci -> Illegal mix of collations
        // v1.5: + resource_id/resource_name (Datei-Download je Lektion)
        // v2.2: + buttons (CTA-Buttons pro Lektion)
        $lessons = $this->db->query(
            "SELECT v.id, v.module_id, v.title, v.description, v.video_url,
                    v.thumbnail_url, v.sort_order, v.is_free_preview, v.drip_days,
                    v.duration_seconds, v.resource_id, v.resource_name, v.buttons,
                    (SELECT 1 FROM course_progress
                     WHERE video_id = CAST(v.id AS CHAR) COLLATE utf8mb4_general_ci
                       AND user_id = ? AND course_id = ? AND completed = 1 LIMIT 1) AS completed
             FROM course_videos v
             WHERE v.course_id = ? ORDER BY v.sort_order ASC, v.id ASC",
            [$uid, $course->id, $course->id]
        );

        // v2.2: buttons (JSON) zu Array dekodieren. Fail-safe -> leeres Array.
        foreach ($lessons as $l) {
            if (isset($l->buttons) && is_string($l->buttons) && $l->buttons !== '') {
                $dec = json_decode($l->buttons, true);
                $l->buttons = is_array($dec) ? $dec : [];
            } else {
                $l->buttons = [];
            }
        }

        // v1.4: Bei Admin-Vorschau enrolledAt weit in der Vergangenheit ->
        //       alle Module sofort entsperrt.
        $enrolledAt = $isAdminPreview
            ? (time() - 315360000) // ~10 Jahre
            : strtotime((string)$enrollment->enrolled_at);
        $now = time();

        $prevModuleUnlockedAt = $enrolledAt;
        foreach ($modules as $m) {
            $unlockAt = $isAdminPreview ? $enrolledAt : $this->moduleUnlockTimestamp($m, $enrolledAt, $prevModuleUnlockedAt);
            $m->unlocked  = $unlockAt <= $now;
            $m->unlock_at = $unlockAt > $now ? date('c', $unlockAt) : null;
            $m->lessons   = [];
            $prevModuleUnlockedAt = $unlockAt;

            foreach ($lessons as $l) {
                if ((int)$l->module_id !== (int)$m->id) continue;
                $lessonUnlock = $isAdminPreview ? $unlockAt : ($unlockAt + ((int)$l->drip_days * 86400));
                $l->unlocked  = $m->unlocked && $lessonUnlock <= $now;
                $l->unlock_at = $lessonUnlock > $now ? date('c', $lessonUnlock) : null;
                $l->completed = !empty($l->completed);
                $m->lessons[] = $l;
            }
        }

        $progressPct = $isAdminPreview ? 0 : $this->calcProgress((int)$course->id, $uid);

        // v2.4: Zugeordnetes Tool des Kurses (falls vorhanden + Zugriff).
        $tool = $this->linkedToolForCourse((int)$course->id, $wid, $uid, $isAdminPreview);

        Response::success([
            'course'         => $course,
            'modules'        => $modules,
            'enrolled_at'    => $isAdminPreview ? null : $enrollment->enrolled_at,
            'progress_pct'   => $progressPct,
            'admin_preview'  => $isAdminPreview,
            'tool'           => $tool,
        ]);
    }

    public function myProgress(array $params): void
    {
        $uid = $this->uid();
        $wid = $this->wid();

        $rows = $this->db->query(
            "SELECT c.id, c.title, c.slug, c.thumbnail_url,
                    (SELECT COUNT(*) FROM course_videos WHERE course_id = c.id) AS total,
                    (SELECT COUNT(*) FROM course_progress
                     WHERE user_id = ? AND course_id = c.id AND completed = 1) AS done
             FROM course_enrollments e
             JOIN courses c ON c.id = e.course_id
             WHERE e.user_id = ? AND e.status = 'active' AND c.webapp_id = ?
             ORDER BY e.enrolled_at DESC",
            [$uid, $uid, $wid]
        );

        foreach ($rows as $r) {
            $r->progress_pct = (int)$r->total > 0 ? (int)round((int)$r->done / (int)$r->total * 100) : 0;
        }

        Response::success(['progress' => $rows]);
    }

    public function markComplete(array $params): void
    {
        $uid = $this->uid();
        $wid = $this->wid();
        $id  = (int)($params['id'] ?? 0);

        $lesson = $this->db->queryOne(
            "SELECT v.id, v.course_id FROM course_videos v
             WHERE v.id = ? AND EXISTS (
                 SELECT 1 FROM course_enrollments
                 WHERE course_id = v.course_id AND user_id = ? AND status = 'active'
             )",
            [$id, $uid]
        );
        if (!$lesson) { Response::error('Kein Zugriff auf Lektion', 403); return; }

        $videoIdStr = (string)$id;
        $courseId = (int)$lesson->course_id;

        $existing = $this->db->queryOne(
            "SELECT id, completed FROM course_progress
             WHERE user_id = ? AND course_id = ? AND video_id = ?",
            [$uid, $courseId, $videoIdStr]
        );

        $wasAlreadyComplete = $existing && (int)$existing->completed === 1;

        if ($existing) {
            if (!$wasAlreadyComplete) {
                $this->db->execute(
                    "UPDATE course_progress
                     SET completed = 1, completed_at = NOW(), progress_percent = 100
                     WHERE id = ?",
                    [(int)$existing->id]
                );
            }
        } else {
            $this->db->execute(
                "INSERT INTO course_progress
                    (user_id, course_id, video_id, completed, completed_at, progress_percent)
                 VALUES (?, ?, ?, 1, NOW(), 100)",
                [$uid, $courseId, $videoIdStr]
            );
        }

        if (!$wasAlreadyComplete) {
            try {
                MemberActivityHooks::onVideoCompleted($uid, $wid, $courseId);
            } catch (\Throwable $e) {
                error_log('[MemberCourse] Hook-Fehler: ' . $e->getMessage());
            }
        }

        $pct = $this->calcProgress($courseId, $uid);
        Response::success(['progress_pct' => $pct], 'Lektion abgeschlossen');
    }

    public function markIncomplete(array $params): void
    {
        $uid = $this->uid();
        $id  = (int)($params['id'] ?? 0);

        $lesson = $this->db->queryOne("SELECT course_id FROM course_videos WHERE id = ?", [$id]);
        if (!$lesson) { Response::success(null, 'Bereits offen'); return; }

        $this->db->execute(
            "DELETE FROM course_progress
             WHERE user_id = ? AND course_id = ? AND video_id = ?",
            [$uid, (int)$lesson->course_id, (string)$id]
        );
        Response::success(null, 'Zurueckgesetzt');
    }

    // ───────────────────────────────────────────────────────────────
    // Helpers
    // ───────────────────────────────────────────────────────────────

    /**
     * v2.8: IDs aller Kurse, die ueber ein AKTIVES DS24-Produkt-Mapping
     * vergeben werden (digistore_product_mappings.course_ids).
     *
     * Diese Kurse sind Bestandteil eines Coachings und werden ausschliesslich
     * ueber TransformationAccessService::grant() per Enrollment freigeschaltet.
     * Sie sind nicht einzeln kaufbar und sollen fuer alle anderen Mitglieder
     * gar nicht erst sichtbar sein.
     *
     * Bewusst json_decode in PHP statt JSON_CONTAINS: course_ids ist als TEXT
     * angelegt, nicht als JSON-Spalte — JSON-Funktionen greifen darauf nicht
     * zuverlaessig (bekannte Projekt-Falle bei DS24-JSON-Spalten).
     *
     * Prozess-Cache: der Wert wird pro Request nur einmal geladen; die Tabelle
     * hat eine Handvoll Zeilen, der Query ist billig.
     *
     * Fail-safe: bei Fehler leere Liste = KEIN Gate. Ein Problem hier darf
     * niemals regulaere Kurse fuer alle Mitglieder unsichtbar machen.
     *
     * @return array<int,bool> Map courseId => true
     */
    private function mappingGatedCourseIds(): array
    {
        if ($this->gatedIds !== null) return $this->gatedIds;

        $out = [];
        try {
            $rows = $this->db->query(
                "SELECT course_ids FROM digistore_product_mappings
                  WHERE active = 1 AND course_ids IS NOT NULL AND course_ids <> ''"
            );
            foreach (($rows ?: []) as $r) {
                $ids = json_decode((string)($r->course_ids ?? ''), true);
                if (!is_array($ids)) continue;
                foreach ($ids as $v) {
                    $i = (int)$v;
                    if ($i > 0) $out[$i] = true;
                }
            }
        } catch (\Throwable $e) {
            error_log('[MemberCourse] mappingGatedCourseIds-Fehler: ' . $e->getMessage());
            $out = [];
        }

        $this->gatedIds = $out;
        return $out;
    }

    /**
     * v2.8: Gesamt-Gate fuer die Detail- und Player-Route.
     * true = dieser Kurs soll fuer diesen User wie nicht-existent wirken (404).
     *
     * Aufrufer haben Enrollment und Admin-Rolle bereits ausgeschlossen.
     * Zwei Quellen:
     *   1. Coaching-Kurs aus digistore_product_mappings.course_ids (v2.8)
     *   2. Plugin-gebundener Kurs ohne aktive Lizenz (v1.7)
     */
    private function isGatedWithoutAccess(int $courseId, int $uid): bool
    {
        if ($courseId <= 0) return false;

        $gated = $this->mappingGatedCourseIds();
        if (isset($gated[$courseId])) return true;

        return $this->isPluginGatedWithoutAccess($courseId, $uid);
    }

    /**
     * v2.5: Das dem Kurs zugeordnete Tool (generated_tools.linked_course_id)
     * fuer die Player-Anzeige aufloesen.
     *
     * Rueckgabe (fail-safe -> null bei Fehler / kein Tool):
     *  - Tool vorhanden + Zugriff (gratis / gekauft / Admin):
     *      {id, title, owned:true, is_paid, price_eur, url:"/tool/{id}?k=..."}
     *  - Tool vorhanden, aber NICHT gekauft (bezahltes Orderbump-Tool):
     *      {id, title, owned:false, is_paid:true, price_eur, url:null}
     *    -> der Player zeigt dann einen Kauf-CTA (DS24-Checkout via Paywall).
     *
     * @return array{id:int,title:string,owned:bool,is_paid:bool,price_eur:?float,url:?string}|null
     */
    private function linkedToolForCourse(int $courseId, int $wid, int $uid, bool $isAdminPreview): ?array
    {
        if ($courseId <= 0) return null;
        try {
            $tool = $this->db->queryOne(
                "SELECT id, title, is_paid, price_eur FROM generated_tools
                  WHERE linked_course_id = ? AND webapp_id = ? AND status = 'active'
                  ORDER BY id DESC LIMIT 1",
                [$courseId, $wid]
            );
            if (!$tool) return null;

            $toolId  = (int)$tool->id;
            $isPaid  = !empty($tool->is_paid);
            $price   = isset($tool->price_eur) ? (float)$tool->price_eur : null;

            $owned = !$isPaid || $isAdminPreview || $this->isAdmin();
            if (!$owned) {
                $p = $this->db->queryOne(
                    "SELECT id FROM tool_purchases
                      WHERE tool_id = ? AND user_id = ? AND status = 'active' LIMIT 1",
                    [$toolId, $uid]
                );
                $owned = $p !== null;
            }

            $url = $owned
                ? '/tool/' . $toolId . '?k=' . ToolSalesController::accessToken($toolId)
                : null;

            return [
                'id'        => $toolId,
                'title'     => (string)$tool->title,
                'owned'     => $owned,
                'is_paid'   => $isPaid,
                'price_eur' => $price,
                'url'       => $url,
            ];
        } catch (\Throwable $e) {
            error_log('[MemberCourse] linkedToolForCourse-Fehler Kurs#' . $courseId . ': ' . $e->getMessage());
            return null;
        }
    }

    /**
     * v2.0: webapp_id fuer einen Kurs-Slug aufloesen.
     * Reihenfolge:
     *   1. Aktive Webapp (wid()) — schneller Pfad, kein Verhaltenswechsel im
     *      Normalfall.
     *   2. Falls der Slug dort nicht als published existiert: in den UEBRIGEN
     *      Communities des Users suchen (user_community_memberships), neueste
     *      Membership zuerst. Nur eigene Memberships -> kein Fremdzugriff.
     * v2.1: Beide Lookups strikt audience='community' — Mitglieder-Kurse
     *       werden nie ueber den Community-Pfad aufgeloest.
     * Liefert immer eine int-webapp_id zurueck (Default = aktive Webapp), damit
     * der nachgelagerte Kurs-Lookup unveraendert weiterlaeuft (404 bleibt 404,
     * wenn der Slug nirgends in eigenen Communities existiert).
     * Fail-safe: bei Fehler aktive Webapp.
     */
    private function resolveCourseWid(string $slug, int $uid): int
    {
        $active = $this->wid();
        $slug = trim($slug);
        if ($slug === '' || $uid <= 0) return $active;

        try {
            // 1) In aktiver Webapp vorhanden? -> nichts aendern.
            $here = $this->db->queryOne(
                "SELECT 1 AS ok FROM courses
                  WHERE webapp_id = ? AND slug = ? AND status = 'published'
                    AND audience = 'community' LIMIT 1",
                [$active, $slug]
            );
            if ($here) return $active;

            // 2) In anderen eigenen Communities suchen (membership-gated).
            //    Admin/Superadmin: nicht eingeschraenkt auf Memberships — aber
            //    der Kurs muss als published existieren; wir nehmen die erste
            //    passende Webapp. Fuer reine Member: nur Webapps mit Membership.
            if ($this->isAdmin()) {
                $row = $this->db->queryOne(
                    "SELECT webapp_id FROM courses
                      WHERE slug = ? AND status = 'published' AND audience = 'community'
                      ORDER BY (webapp_id = ?) DESC, id DESC LIMIT 1",
                    [$slug, $active]
                );
                return $row ? (int)$row->webapp_id : $active;
            }

            $row = $this->db->queryOne(
                "SELECT c.webapp_id
                   FROM courses c
                   JOIN user_community_memberships ucm
                     ON ucm.webapp_id = c.webapp_id AND ucm.user_id = ?
                  WHERE c.slug = ? AND c.status = 'published' AND c.audience = 'community'
                  ORDER BY ucm.joined_at DESC, c.id DESC
                  LIMIT 1",
                [$uid, $slug]
            );
            return $row ? (int)$row->webapp_id : $active;
        } catch (\Throwable $e) {
            error_log('[MemberCourse] resolveCourseWid-Fehler Slug "' . $slug . '": ' . $e->getMessage());
            return $active;
        }
    }

    /**
     * v1.8: Live-Punktestand des Members (gleiche Aggregation wie
     * GamificationService::getProfile). Fail-safe -> 0 bei Fehler.
     */
    private function userBalance(int $wid, int $uid): int
    {
        try {
            $row = $this->db->queryOne(
                "SELECT COALESCE(SUM(CASE WHEN type IN ('earn','admin','refund') THEN points ELSE -points END), 0) AS total
                 FROM gamification_points WHERE user_id = ? AND webapp_id = ?",
                [$uid, $wid]
            );
            return (int)($row->total ?? 0);
        } catch (\Throwable $e) {
            return 0;
        }
    }

    /**
     * v1.7: Ist dieser Kurs an ein Plugin gekoppelt (linked_course_id) UND
     * der User hat KEINE aktive Lizenz fuer das koppelnde Plugin?
     * -> true: Kurs soll fuer diesen User wie nicht-existent behandelt werden.
     * Reine SELECT-Pruefung, fail-safe (bei Fehler: false = kein Gate, damit
     * regulaere Kurse nie faelschlich blockiert werden).
     */
    private function isPluginGatedWithoutAccess(int $courseId, int $uid): bool
    {
        if ($courseId <= 0) return false;
        try {
            $linked = $this->db->queryOne(
                "SELECT 1 AS gated FROM wp_plugins
                  WHERE linked_course_id = ? LIMIT 1",
                [$courseId]
            );
            if (!$linked) return false; // nicht plugin-gebunden -> kein Gate

            $hasLicense = $this->db->queryOne(
                "SELECT 1 AS ok
                   FROM wp_plugins p
                   JOIN wp_plugin_licenses l ON l.plugin_id = p.id
                  WHERE p.linked_course_id = ?
                    AND l.user_id = ?
                    AND l.status = 'active'
                    AND (l.expires_at IS NULL OR l.expires_at >= NOW())
                  LIMIT 1",
                [$courseId, $uid]
            );
            return $hasLicense === null; // keine Lizenz -> gated
        } catch (\Throwable $e) {
            error_log('[MemberCourse] Plugin-Gate-Check-Fehler Kurs#' . $courseId . ': ' . $e->getMessage());
            return false; // fail-safe: lieber kein Gate als regulaeren Kurs sperren
        }
    }

    private function calcProgress(int $courseId, int $uid): int
    {
        $total = $this->db->queryOne("SELECT COUNT(*) AS n FROM course_videos WHERE course_id = ?", [$courseId]);
        $totalN = (int)($total->n ?? 0);
        if ($totalN === 0) return 0;
        $done = $this->db->queryOne(
            "SELECT COUNT(*) AS n FROM course_progress
             WHERE user_id = ? AND course_id = ? AND completed = 1",
            [$uid, $courseId]
        );
        return (int)round((int)($done->n ?? 0) / $totalN * 100);
    }

    /**
     * v1.2: fixed_date nutzt jetzt fixed_unlock_date-Spalte.
     * Fallback bei NULL: enrollmentDatum (= sofort offen).
     */
    private function moduleUnlockTimestamp(object $m, int $enrolledAt, int $prevModuleUnlockedAt): int
    {
        $days = (int)($m->drip_days ?? 0);
        switch ($m->drip_type ?? 'immediate') {
            case 'days_after_enrollment':
                return $enrolledAt + $days * 86400;
            case 'days_after_previous':
                return $prevModuleUnlockedAt + $days * 86400;
            case 'fixed_date':
                $fixed = $m->fixed_unlock_date ?? null;
                if ($fixed) {
                    $ts = strtotime((string)$fixed);
                    if ($ts !== false) return $ts;
                }
                return $enrolledAt; // Fallback: sofort offen
            case 'immediate':
            default:
                return $enrolledAt;
        }
    }

    /**
     * v1.9: Aktive Webapp/Community fuer Kurse.
     * Standard ist die Subdomain-Webapp ($GLOBALS['webapp_id']). Wird per
     * Query ?webapp_id= eine andere Community angefragt (Member-Switcher,
     * gleiche Subdomain), wird diese NUR akzeptiert, wenn der User dort
     * Mitglied ist (user_community_memberships) oder Admin/Superadmin.
     * Andernfalls Fallback auf die Subdomain-Webapp -> kein Zugriff auf
     * fremde Kurse moeglich.
     */
    private function wid(): int
    {
        $default = (int)($GLOBALS['webapp_id'] ?? 0);

        $requested = (int)($_GET['webapp_id'] ?? 0);
        if ($requested > 0 && $requested !== $default && $this->userMayAccessWebapp($requested)) {
            return $requested;
        }

        if ($default <= 0) { Response::error('Webapp-Kontext fehlt', 400); exit; }
        return $default;
    }

    /**
     * v1.9: Darf der eingeloggte User Kurse dieser Webapp sehen?
     * - Admin/Superadmin: ja (Vorschau)
     * - sonst: nur wenn Mitglied in user_community_memberships
     * Fail-safe -> false (kein Zugriff) bei Fehler.
     */
    private function userMayAccessWebapp(int $webappId): bool
    {
        if ($webappId <= 0) return false;
        if ($this->isAdmin()) return true;
        try {
            $u = $GLOBALS['auth_user'] ?? null;
            $uid = (int)($u->id ?? $u->sub ?? (is_array($u) ? ($u['id'] ?? $u['sub'] ?? 0) : 0));
            if ($uid <= 0) return false;
            $row = $this->db->queryOne(
                "SELECT 1 AS ok FROM user_community_memberships
                  WHERE user_id = ? AND webapp_id = ? LIMIT 1",
                [$uid, $webappId]
            );
            return $row !== null;
        } catch (\Throwable $e) {
            error_log('[MemberCourse] Membership-Check-Fehler Webapp#' . $webappId . ': ' . $e->getMessage());
            return false;
        }
    }

    private function uid(): int
    {
        $u = $GLOBALS['auth_user'] ?? null;
        $id = $u->id ?? $u->sub ?? (is_array($u) ? ($u['id'] ?? $u['sub'] ?? 0) : 0);
        $id = (int)$id;
        if ($id <= 0) { Response::error('Auth fehlt', 401); exit; }
        return $id;
    }

    /**
     * v1.4: Ist der eingeloggte User Admin/Superadmin dieses Tenants?
     * Rolle wird aus dem Auth-User gelesen (Objekt oder Array).
     */
    private function isAdmin(): bool
    {
        $u = $GLOBALS['auth_user'] ?? null;
        if (!$u) return false;
        $role = $u->role ?? (is_array($u) ? ($u['role'] ?? '') : '');
        return in_array((string)$role, ['admin', 'superadmin'], true);
    }
}
