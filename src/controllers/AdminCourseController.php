<?php
/**
 * glulando.de — Admin Course Controller v1.12
 * v1.12: BUNDLES bekommen ein Auto-Thumbnail (Collage aus den Kurs-Covern der
 *       enthaltenen Kurse, BundleThumbnailService). createBundle() generiert es
 *       automatisch, wenn kein thumbnail_url uebergeben wurde. updateBundle()
 *       regeneriert es, wenn sich die Kursauswahl aendert UND kein manuelles
 *       Cover gesetzt ist. thumbnail_url ist ueberschreibbar (manuelle URL im
 *       Modal) und wird jetzt in listCourses (Bundle-Query) mitgeliefert, damit
 *       die Bundle-Karten es zeigen. active (Publish-Status) wird ebenfalls
 *       ausgeliefert, sodass Bundles wie Kurse veroeffentlicht werden koennen.
 *       Fail-safe: schlaegt die Collage fehl, wird ohne Cover gespeichert.
 * v1.11: copyCourse() kopiert jetzt PDF-Anhaenge MIT. Bisher wurde resource_id
 *       der Lektionen auf NULL gesetzt -> nach Loeschen des Quellkurses waren
 *       die Datei-Downloads in der Kopie weg. Jetzt wird pro Lektion mit
 *       resource_id die pdf_resources-Zeile in die ZIEL-Community dupliziert
 *       (neue ID, gleicher file_path -> physische Datei wird geteilt, nicht
 *       verschoben). duplicateResource() haelt einen Cache, sodass dieselbe
 *       Quell-Resource nur einmal dupliziert wird, auch wenn mehrere Lektionen
 *       sie nutzen. Preis wird weiterhin mitkopiert. DS24-Produkt-ID bleibt
 *       bewusst LEER (zwei Kurse duerfen nie dasselbe DS24-Produkt teilen ->
 *       sonst Verkaufs-/IPN-Chaos); der Toast weist den Admin darauf hin.
 * v1.10: copyCourse() setzt audience IMMER auf 'community'. Eine Kopie landet
 *       in der Community-Kursliste der Ziel-Community. Quellkurse mit
 *       audience='mitglied' wurden bisher 1:1 uebernommen -> Vorschau (Auge)
 *       und Player filtern aber strikt audience='community' (MemberCourse v2.1)
 *       -> 404 "Kurs nicht gefunden". Fix verhindert das fuer kuenftige Kopien.
 * v1.9: + copyCourse() / copyTargets(). Admin kann einen Kurs (inkl. Module +
 *       Lektionen) in eine ANDERE Community kopieren, in der er Moderator ist.
 *       Ziel-Tenant muss das video_courses-Feature besitzen. Payment-IDs
 *       (DS24/Stripe) werden NICHT mitkopiert (produktspezifisch), Status=draft.
 * v1.8: + buttons (CTA-Buttons pro Lektion: Label + Link). Spalte
 *       course_videos.buttons (JSON) wird in courseDetail als Array
 *       ausgeliefert und in create/updateLesson via sanitizeButtons()
 *       gespeichert (max. 5 Buttons, nur http(s)-URLs).
 * v1.7: + Sofort-Push beim manuellen Veroeffentlichen. Wechselt der Status in
 *       updateCourse() von draft -> published, wird ContentNotificationService
 *       ::notifyNewContent() direkt mit Slug + Thumbnail aufgerufen, sodass die
 *       "Kurs ansehen"-Push einen funktionierenden Deep-Link (/courses/{slug})
 *       hat — ohne auf den 2h-Cron zu warten. Duplikat-Schutz
 *       (content_notifications_sent) verhindert Doppel-Push mit dem Cron.
 *       Fail-silent: Push-Fehler blockieren das Speichern nicht.
 * v1.6: updateLesson akzeptiert jetzt module_id (Lektion per Drag&Drop in ein
 *       anderes Modul DESSELBEN Kurses verschieben). Ownership wird geprueft
 *       (validTargetModule): Modul + Lektion muessen zum gleichen Kurs der
 *       WebApp gehoeren, sonst wird der Modulwechsel ignoriert.
 * v1.5: + category (Kurse in selbst definierbare Kategorien einordnen).
 *       Wird in listCourses/courseDetail ausgeliefert + in create/update gespeichert.
 * v1.4: + points_unlock_cost (Kurs per Gamification-Punkten freischalten).
 *       0 = aus. Wird in create/update gespeichert + in listCourses/courseDetail
 *       ausgeliefert, damit der Editor das Feld vorbelegen kann.
 * v1.3: + resource_id/resource_name an Lektionen (Admin haengt PDF/Datei an Lektion).
 *       Nutzt vorhandenes Resource-System (PdfResourceController::upload -> /resources/{id}).
 * v1.2: + fixed_unlock_date Support fuer drip_type='fixed_date'
 *       courseDetail liefert es jetzt, createModule + updateModule akzeptieren es.
 * v1.1: + courseDetail (Module + Lektionen geschachtelt) fuer Editor-UI
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\FeatureService;
use Glulando\Services\ContentNotificationService;
use Glulando\Services\BundleThumbnailService;

class AdminCourseController
{
    private Database $db;
    private FeatureService $features;
    private const FEATURE_KEY = 'video_courses';

    public function __construct()
    {
        $this->db       = Database::getInstance();
        $this->features = new FeatureService();
    }

    public function featureStatus(array $params): void
    {
        $tid = $this->tid();
        $hasFeature = $this->features->hasPurchased($tid, self::FEATURE_KEY);
        $feature = $this->features->getFeature(self::FEATURE_KEY);

        Response::success([
            'has_feature'  => $hasFeature,
            'feature_key'  => self::FEATURE_KEY,
            'price_eur'    => $feature?->price_eur ? (float)$feature->price_eur : null,
            'digistore_id' => $feature?->digistore_product_id ?? null,
            'checkout_url' => $feature?->digistore_product_id
                ? "https://www.digistore24.com/product/{$feature->digistore_product_id}"
                : null,
        ]);
    }

    // ───────────────────────────────────────────────────────────────
    // Kurse
    // ───────────────────────────────────────────────────────────────
    public function listCourses(array $params): void
    {
        $this->requireFeature();
        $wid = $this->wid();

        $courses = $this->db->query(
            "SELECT id, title, slug, description, sales_headline, thumbnail_url,
                    price, points_unlock_cost, category, digistore_product_id, ds24_thankyou_url, status,
                    sort_order, created_at,
                    (SELECT COUNT(*) FROM course_enrollments
                     WHERE course_id = c.id AND status = 'active') AS enrollment_count,
                    (SELECT COUNT(*) FROM course_modules WHERE course_id = c.id) AS module_count
             FROM courses c
             WHERE webapp_id = ?
             ORDER BY sort_order ASC, created_at DESC",
            [$wid]
        );
        // v1.12: + thumbnail_url + active (Publish-Status) fuer die Bundle-Karten.
        $bundles = $this->db->query(
            "SELECT id, name AS title, slug, description, thumbnail_url,
                    bundle_price AS price, digistore_product_id, ds24_thankyou_url,
                    active, active AS status, courses, created_at
             FROM course_bundles
             WHERE webapp_id = ?
             ORDER BY created_at DESC",
            [$wid]
        );
        Response::success(['courses' => $courses, 'bundles' => $bundles]);
    }

    public function courseDetail(array $params): void
    {
        $this->requireFeature();
        $wid = $this->wid();
        $id  = (int)($params['id'] ?? 0);
        if (!$this->ownsCourse($id, $wid)) { Response::error('Kurs nicht gefunden', 404); return; }

        $course = $this->db->queryOne(
            "SELECT id, title, slug, description, sales_headline, sales_bullets,
                    thumbnail_url, price, points_unlock_cost, category, digistore_product_id, ds24_thankyou_url,
                    status, created_at
             FROM courses WHERE id = ?",
            [$id]
        );

        // v1.2: + fixed_unlock_date
        $modules = $this->db->query(
            "SELECT id, title, description, sort_order, drip_type, drip_days, fixed_unlock_date
             FROM course_modules WHERE course_id = ? ORDER BY sort_order ASC, id ASC",
            [$id]
        );

        // v1.3: + resource_id/resource_name
        $lessons = $this->db->query(
            "SELECT id, module_id, title, description, video_url, thumbnail_url,
                    sort_order, is_free_preview, drip_days, duration_seconds,
                    resource_id, resource_name, buttons
             FROM course_videos WHERE course_id = ? ORDER BY sort_order ASC, id ASC",
            [$id]
        );

        foreach ($modules as $m) {
            $m->lessons = array_values(array_filter($lessons, fn($l) => (int)$l->module_id === (int)$m->id));
        }

        // v1.8: buttons (JSON) zu Array dekodieren, damit der Editor sie vorbelegen kann
        foreach ($lessons as $l) {
            if (isset($l->buttons) && is_string($l->buttons) && $l->buttons !== '') {
                $dec = json_decode($l->buttons, true);
                $l->buttons = is_array($dec) ? $dec : [];
            } else {
                $l->buttons = [];
            }
        }

        Response::success(['course' => $course, 'modules' => $modules]);
    }

    public function createCourse(array $params): void
    {
        $this->requireFeature();
        $wid = $this->wid();
        $in  = $this->json();

        $errors = $this->validateCourse($in, true);
        if ($errors) { Response::error('Validierungsfehler', 422, $errors); return; }

        $slug = $this->makeSlug($wid, 'courses', $in['title']);
        $id = $this->db->insert(
            "INSERT INTO courses
                (webapp_id, title, slug, description, sales_headline, sales_bullets,
                 thumbnail_url, price, points_unlock_cost, category, digistore_product_id, ds24_thankyou_url,
                 payment_provider, status, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'digistore', 'draft', NOW())",
            [
                $wid,
                trim($in['title']),
                $slug,
                trim((string)($in['description'] ?? '')),
                trim((string)($in['sales_headline'] ?? '')),
                isset($in['sales_bullets']) ? json_encode($in['sales_bullets']) : null,
                trim((string)($in['thumbnail_url'] ?? '')),
                (float)($in['price'] ?? 0),
                max(0, (int)($in['points_unlock_cost'] ?? 0)),
                (mb_substr(trim((string)($in['category'] ?? '')), 0, 100) ?: null),
                trim((string)($in['digistore_product_id'] ?? '')),
                trim((string)($in['ds24_thankyou_url'] ?? '')),
            ]
        );
        Response::success(['id' => $id, 'slug' => $slug], 'Kurs angelegt', 201);
    }

    public function updateCourse(array $params): void
    {
        $this->requireFeature();
        $wid = $this->wid();
        $id  = (int)($params['id'] ?? 0);
        if (!$this->ownsCourse($id, $wid)) { Response::error('Kurs nicht gefunden', 404); return; }

        // v1.7: alten Status laden, um draft->published zu erkennen.
        $before = $this->db->queryOne(
            "SELECT status, slug, title, thumbnail_url FROM courses WHERE id = ? LIMIT 1",
            [$id]
        );
        $wasPublished = ($before->status ?? '') === 'published';

        $in = $this->json();
        $allowed = ['title','description','sales_headline','sales_bullets','thumbnail_url',
                    'price','points_unlock_cost','category','digistore_product_id','ds24_thankyou_url','status','sort_order'];
        $set = []; $vals = [];
        foreach ($allowed as $k) {
            if (!array_key_exists($k, $in)) continue;
            $v = $in[$k];
            if ($k === 'sales_bullets') $v = json_encode($v);
            elseif ($k === 'price') $v = (float)$v;
            elseif ($k === 'points_unlock_cost') $v = max(0, (int)$v);
            elseif ($k === 'sort_order') $v = (int)$v;
            elseif ($k === 'category') $v = (mb_substr(trim((string)$v), 0, 100) ?: null);
            elseif ($k === 'status') {
                if (!in_array($v, ['draft','published'], true)) continue;
            }
            else $v = trim((string)$v);
            $set[] = "$k = ?";
            $vals[] = $v;
        }
        if (!$set) { Response::error('Keine Aenderungen', 422); return; }
        $vals[] = $id;
        $this->db->execute("UPDATE courses SET " . implode(', ', $set) . " WHERE id = ?", $vals);

        // v1.7: Sofort-Push wenn Status JETZT auf 'published' wechselt (draft->published).
        // Duplikat-Schutz in ContentNotificationService verhindert Doppel-Push mit Cron.
        // Fail-silent — ein Push-Fehler darf das Speichern nie blockieren.
        $nowPublished = array_key_exists('status', $in) && $in['status'] === 'published';
        if ($nowPublished && !$wasPublished) {
            try {
                $title = array_key_exists('title', $in) && trim((string)$in['title']) !== ''
                    ? trim((string)$in['title'])
                    : (string)($before->title ?? 'Neuer Kurs');
                $thumb = array_key_exists('thumbnail_url', $in) && trim((string)$in['thumbnail_url']) !== ''
                    ? trim((string)$in['thumbnail_url'])
                    : (string)($before->thumbnail_url ?? '');
                $slug = (string)($before->slug ?? '');
                (new ContentNotificationService())->notifyNewContent(
                    $wid, 'course', $id, $title, ($thumb ?: null), null, $slug
                );
            } catch (\Throwable $e) {
                error_log('[AdminCourse] publish-push: ' . $e->getMessage());
            }
        }

        Response::success(null, 'Aktualisiert');
    }

    public function deleteCourse(array $params): void
    {
        $this->requireFeature();
        $wid = $this->wid();
        $id  = (int)($params['id'] ?? 0);
        if (!$this->ownsCourse($id, $wid)) { Response::error('Kurs nicht gefunden', 404); return; }
        $this->db->execute("DELETE FROM courses WHERE id = ?", [$id]);
        Response::success(null, 'Geloescht');
    }

    /**
     * v1.9: Kurs in eine ANDERE Community kopieren (inkl. Module + Lektionen).
     * Quelle = aktiver wid. Ziel = body.target_webapp_id.
     * Bedingungen:
     *  - Admin muss Moderator BEIDER Communities sein (oder superadmin).
     *  - Ziel-Tenant muss das video_courses-Feature besitzen.
     * v1.11: PDF-Anhaenge werden mitkopiert (pdf_resources-Zeile in Ziel-
     *        Community dupliziert, gleicher file_path). Preis wird mitkopiert.
     *        DS24-Produkt-ID bleibt bewusst leer (kein geteiltes Produkt),
     *        Status = draft.
     */
    public function copyCourse(array $params): void
    {
        $this->requireFeature();
        $srcWid = $this->wid();
        $id     = (int)($params['id'] ?? 0);
        if (!$this->ownsCourse($id, $srcWid)) { Response::error('Kurs nicht gefunden', 404); return; }

        $in        = $this->json();
        $targetWid = (int)($in['target_webapp_id'] ?? 0);
        if ($targetWid <= 0)        { Response::error('Ziel-Community fehlt', 422); return; }
        if ($targetWid === $srcWid) { Response::error('Quelle und Ziel sind identisch', 422); return; }

        $userId = $this->authUserId();
        $role   = $this->dbRole($userId);
        $target = $this->db->queryOne("SELECT id, tenant_id, name FROM webapps WHERE id = ? AND status = 'active'", [$targetWid]);
        if (!$target) { Response::error('Ziel-Community nicht gefunden', 404); return; }
        if ($role !== 'superadmin') {
            $acc = $this->db->queryOne(
                "SELECT id FROM user_community_memberships WHERE user_id = ? AND webapp_id = ? AND role = 'moderator'",
                [$userId, $targetWid]
            );
            if (!$acc) { Response::error('Kein Zugriff auf die Ziel-Community', 403); return; }
        }
        if (!$this->features->hasPurchased((int)$target->tenant_id, self::FEATURE_KEY)) {
            Response::error('Ziel-Community hat das Videokurs-Modul nicht freigeschaltet', 402);
            return;
        }

        $src = $this->db->queryOne("SELECT * FROM courses WHERE id = ?", [$id]);
        if (!$src) { Response::error('Kurs nicht gefunden', 404); return; }

        $newTitle = trim((string)($in['title'] ?? '')) ?: ((string)$src->title . ' (Kopie)');
        $newSlug  = $this->makeSlug($targetWid, 'courses', $newTitle);

        // v1.11: Cache Quell-resource_id -> [neue id, name], damit dieselbe
        // PDF-Resource nur einmal in die Ziel-Community dupliziert wird.
        $resourceMap = [];

        try {
            $this->db->beginTransaction();

            $newCourseId = $this->db->insert(
                "INSERT INTO courses
                    (webapp_id, audience, title, slug, description, sales_headline, sales_bullets,
                     thumbnail_url, price, points_unlock_cost, category, billing_type,
                     payment_provider, status, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'none', 'draft', NOW())",
                [
                    $targetWid,
                    // v1.10: Kopie landet in der Community-Kursliste der Ziel-
                    // Community -> immer 'community'. Mitglieder-Quellkurse
                    // (audience='mitglied') wuerden sonst per Vorschau/Player
                    // 404 ausloesen (MemberCourse v2.1 filtert community-only).
                    'community',
                    $newTitle, $newSlug,
                    $src->description, $src->sales_headline, $src->sales_bullets,
                    $src->thumbnail_url, $src->price, $src->points_unlock_cost,
                    $src->category, ($src->billing_type ?? 'one_time'),
                ]
            );

            // Module kopieren (alte ID -> neue ID merken)
            $mods   = $this->db->query("SELECT * FROM course_modules WHERE course_id = ? ORDER BY sort_order ASC, id ASC", [$id]);
            $modMap = [];
            foreach ($mods as $m) {
                $newMid = $this->db->insert(
                    "INSERT INTO course_modules (course_id, title, description, sort_order, drip_type, drip_days, fixed_unlock_date)
                     VALUES (?, ?, ?, ?, ?, ?, ?)",
                    [$newCourseId, $m->title, $m->description, $m->sort_order, $m->drip_type, $m->drip_days, $m->fixed_unlock_date]
                );
                $modMap[(int)$m->id] = (int)$newMid;
            }

            // Lektionen kopieren. v1.11: PDF-Anhang (resource_id) wird in die
            // Ziel-Community dupliziert und die neue ID gesetzt.
            $lessons = $this->db->query("SELECT * FROM course_videos WHERE course_id = ? ORDER BY sort_order ASC, id ASC", [$id]);
            $count   = 0;
            foreach ($lessons as $l) {
                $newMid = $modMap[(int)$l->module_id] ?? null;
                if ($newMid === null) continue; // Lektion ohne gemapptes Modul ueberspringen

                // v1.11: resource_id -> in Ziel-Community duplizieren (cached).
                $newResId   = null;
                $newResName = null;
                $srcResId   = (int)($l->resource_id ?? 0);
                if ($srcResId > 0) {
                    if (!array_key_exists($srcResId, $resourceMap)) {
                        $resourceMap[$srcResId] = $this->duplicateResource($srcResId, $srcWid, $targetWid);
                    }
                    if ($resourceMap[$srcResId] !== null) {
                        $newResId   = $resourceMap[$srcResId]['id'];
                        $newResName = $resourceMap[$srcResId]['name'];
                    }
                }
                // Fallback: konnte die Resource nicht dupliziert werden, aber die
                // Lektion hatte einen Datei-Namen -> Namen behalten (ohne Link).
                if ($newResName === null && !empty($l->resource_name)) {
                    $newResName = $l->resource_name;
                }

                $this->db->insert(
                    "INSERT INTO course_videos
                        (course_id, module_id, title, description, video_url, thumbnail_url,
                         sort_order, is_free_preview, drip_days, resource_id, resource_name, buttons)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                    [$newCourseId, $newMid, $l->title, $l->description, $l->video_url, $l->thumbnail_url,
                     $l->sort_order, $l->is_free_preview, $l->drip_days, $newResId, $newResName, $l->buttons]
                );
                $count++;
            }

            $this->db->commit();
            Response::success(
                ['id' => $newCourseId, 'slug' => $newSlug, 'modules' => count($modMap), 'lessons' => $count],
                'Kurs nach "' . $target->name . '" kopiert. Hinweis: Bitte in der Kopie eine eigene Digistore24-Produkt-ID hinterlegen, bevor du sie veroeffentlichst.',
                201
            );
        } catch (\Throwable $e) {
            try { if ($this->db->getPdo()->inTransaction()) $this->db->rollBack(); } catch (\Throwable $e2) {}
            Response::error('Kopier-Fehler: ' . $e->getMessage(), 500);
        }
    }

    /**
     * v1.11: PDF-Resource in eine ANDERE Community duplizieren.
     * Legt eine neue pdf_resources-Zeile in der Ziel-WebApp an, die auf
     * denselben file_path zeigt (physische Datei wird geteilt, nicht kopiert).
     * Dadurch bleibt der Download in der Kurs-Kopie auch dann erhalten, wenn der
     * Quellkurs spaeter geloescht wird (deleteCourse ruehrt pdf_resources nicht an).
     * Gibt ['id'=>int,'name'=>string] zurueck oder null (Quelle nicht gefunden).
     * Wird innerhalb der copyCourse()-Transaktion aufgerufen.
     */
    private function duplicateResource(int $srcResourceId, int $srcWid, int $targetWid): ?array
    {
        if ($srcResourceId <= 0) return null;
        // Nur eigene, aktive Resourcen der Quell-Community sind kopierbar.
        $r = $this->db->queryOne(
            "SELECT title, description, file_path, file_size, thumbnail_url, icon, is_public
             FROM pdf_resources
             WHERE id = ? AND webapp_id = ? AND status = 'active' LIMIT 1",
            [$srcResourceId, $srcWid]
        );
        if (!$r) return null;

        $newId = $this->db->insert(
            "INSERT INTO pdf_resources
                (webapp_id, title, description, file_path, file_size, thumbnail_url,
                 status, is_public, icon, created_at)
             VALUES (?, ?, ?, ?, ?, ?, 'active', 1, ?, NOW())",
            [
                $targetWid,
                $r->title,
                $r->description,
                $r->file_path,
                $r->file_size,
                $r->thumbnail_url,
                // is_public = 1 fest: ein Lektions-Anhang muss ueber /resources/{id}
                // abrufbar sein (view() gated nur auf is_public=1, nicht webapp).
                $r->icon,
            ]
        );
        return ['id' => (int)$newId, 'name' => (string)$r->title];
    }

    /**
     * v1.9: Liste der Communities, in die der aktuelle Admin Kurse kopieren darf
     * (alle Moderator-Communities ausser der aktuellen). Fuer das Kopier-Modal.
     */
    public function copyTargets(array $params): void
    {
        $this->requireFeature();
        $srcWid = $this->wid();
        $userId = $this->authUserId();
        $role   = $this->dbRole($userId);

        if ($role === 'superadmin') {
            $rows = $this->db->query(
                "SELECT id, name, emoji FROM webapps WHERE status = 'active' AND id != ? ORDER BY name ASC",
                [$srcWid]
            );
        } else {
            $rows = $this->db->query(
                "SELECT w.id, w.name, w.emoji FROM webapps w
                 JOIN user_community_memberships ucm ON ucm.webapp_id = w.id
                 WHERE ucm.user_id = ? AND ucm.role = 'moderator'
                   AND w.status = 'active' AND w.id != ?
                 ORDER BY w.name ASC",
                [$userId, $srcWid]
            );
        }
        Response::success(['targets' => $rows ?: []]);
    }

    // ───────────────────────────────────────────────────────────────
    // Module (v1.2: fixed_unlock_date)
    // ───────────────────────────────────────────────────────────────
    public function createModule(array $params): void
    {
        $this->requireFeature();
        $wid = $this->wid();
        $courseId = (int)($params['id'] ?? 0);
        if (!$this->ownsCourse($courseId, $wid)) { Response::error('Kurs nicht gefunden', 404); return; }

        $in = $this->json();
        if (empty(trim((string)($in['title'] ?? '')))) { Response::error('Titel erforderlich', 422); return; }

        $dripType = $in['drip_type'] ?? 'immediate';
        if (!in_array($dripType, ['immediate','days_after_enrollment','days_after_previous','fixed_date'], true)) {
            $dripType = 'immediate';
        }
        $fixedDate = $this->validDatetime($in['fixed_unlock_date'] ?? null);

        $next = $this->db->queryOne("SELECT COALESCE(MAX(sort_order),0)+1 AS n FROM course_modules WHERE course_id = ?", [$courseId]);
        $sortOrder = isset($in['sort_order']) ? (int)$in['sort_order'] : (int)$next->n;

        $id = $this->db->insert(
            "INSERT INTO course_modules (course_id, title, description, sort_order, drip_type, drip_days, fixed_unlock_date)
             VALUES (?, ?, ?, ?, ?, ?, ?)",
            [$courseId, trim($in['title']), trim((string)($in['description'] ?? '')),
             $sortOrder, $dripType, (int)($in['drip_days'] ?? 0), $fixedDate]
        );
        Response::success(['id' => $id], 'Modul angelegt', 201);
    }

    public function updateModule(array $params): void
    {
        $this->requireFeature();
        $wid = $this->wid();
        $id  = (int)($params['id'] ?? 0);
        if (!$this->ownsModule($id, $wid)) { Response::error('Modul nicht gefunden', 404); return; }

        $in = $this->json();
        $allowed = ['title','description','sort_order','drip_type','drip_days','fixed_unlock_date'];
        $set = []; $vals = [];
        foreach ($allowed as $k) {
            if (!array_key_exists($k, $in)) continue;
            $v = $in[$k];
            if (in_array($k, ['sort_order','drip_days'], true)) $v = (int)$v;
            elseif ($k === 'drip_type' && !in_array($v, ['immediate','days_after_enrollment','days_after_previous','fixed_date'], true)) continue;
            elseif ($k === 'fixed_unlock_date') $v = $this->validDatetime($v);
            else $v = trim((string)$v);
            $set[] = "$k = ?";
            $vals[] = $v;
        }
        if (!$set) { Response::error('Keine Aenderungen', 422); return; }
        $vals[] = $id;
        $this->db->execute("UPDATE course_modules SET " . implode(', ', $set) . " WHERE id = ?", $vals);
        Response::success(null, 'Aktualisiert');
    }

    public function deleteModule(array $params): void
    {
        $this->requireFeature();
        $wid = $this->wid();
        $id  = (int)($params['id'] ?? 0);
        if (!$this->ownsModule($id, $wid)) { Response::error('Modul nicht gefunden', 404); return; }
        $this->db->execute("DELETE FROM course_modules WHERE id = ?", [$id]);
        Response::success(null, 'Geloescht');
    }

    // ───────────────────────────────────────────────────────────────
    // Lektionen
    // ───────────────────────────────────────────────────────────────
    public function createLesson(array $params): void
    {
        $this->requireFeature();
        $wid = $this->wid();
        $moduleId = (int)($params['id'] ?? 0);
        $mod = $this->db->queryOne(
            "SELECT m.id, m.course_id FROM course_modules m
             JOIN courses c ON c.id = m.course_id
             WHERE m.id = ? AND c.webapp_id = ?",
            [$moduleId, $wid]
        );
        if (!$mod) { Response::error('Modul nicht gefunden', 404); return; }

        $in = $this->json();
        if (empty(trim((string)($in['title'] ?? '')))) { Response::error('Titel erforderlich', 422); return; }

        $next = $this->db->queryOne("SELECT COALESCE(MAX(sort_order),0)+1 AS n FROM course_videos WHERE module_id = ?", [$moduleId]);
        $sortOrder = isset($in['sort_order']) ? (int)$in['sort_order'] : (int)$next->n;

        // v1.3: resource_id muss eine eigene, oeffentliche Resource sein (Ownership-Check)
        $resId   = $this->validResourceId($in['resource_id'] ?? null, $wid);
        $resName = $resId ? mb_substr(trim((string)($in['resource_name'] ?? '')), 0, 255) : null;

        $id = $this->db->insert(
            "INSERT INTO course_videos
                (course_id, module_id, title, description, video_url, thumbnail_url,
                 sort_order, is_free_preview, drip_days, resource_id, resource_name, buttons)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
            [(int)$mod->course_id, $moduleId, trim($in['title']),
             trim((string)($in['description'] ?? '')),
             trim((string)($in['video_url'] ?? '')),
             trim((string)($in['thumbnail_url'] ?? '')),
             $sortOrder,
             (int)(bool)($in['is_free_preview'] ?? false),
             (int)($in['drip_days'] ?? 0),
             $resId, $resName,
             $this->sanitizeButtons($in['buttons'] ?? null)]
        );
        Response::success(['id' => $id], 'Lektion angelegt', 201);
    }

    public function updateLesson(array $params): void
    {
        $this->requireFeature();
        $wid = $this->wid();
        $id  = (int)($params['id'] ?? 0);
        if (!$this->ownsLesson($id, $wid)) { Response::error('Lektion nicht gefunden', 404); return; }

        $in = $this->json();
        // v1.6: + module_id (Lektion per Drag&Drop in anderes Modul desselben Kurses verschieben)
        $allowed = ['title','description','video_url','thumbnail_url','sort_order',
                    'is_free_preview','drip_days','resource_id','resource_name','module_id','buttons'];
        $set = []; $vals = [];
        foreach ($allowed as $k) {
            if (!array_key_exists($k, $in)) continue;
            $v = $in[$k];
            if (in_array($k, ['sort_order','drip_days'], true)) $v = (int)$v;
            elseif ($k === 'is_free_preview') $v = (int)(bool)$v;
            elseif ($k === 'buttons') $v = $this->sanitizeButtons($v);
            elseif ($k === 'module_id') {
                // v1.6: Ziel-Modul muss zum selben Kurs wie die Lektion gehoeren
                $v = $this->validTargetModule($id, $v, $wid);
                if ($v === null) continue; // ungueltig -> Modulwechsel ignorieren
            }
            elseif ($k === 'resource_id') {
                // v1.3: 0/null/'' -> Datei entfernen; sonst Ownership pruefen
                $v = ($v === null || $v === '' || (int)$v === 0)
                    ? null
                    : $this->validResourceId($v, $wid);
            }
            elseif ($k === 'resource_name') $v = mb_substr(trim((string)$v), 0, 255) ?: null;
            else $v = trim((string)$v);
            $set[] = "$k = ?";
            $vals[] = $v;
        }
        if (!$set) { Response::error('Keine Aenderungen', 422); return; }
        $vals[] = $id;
        $this->db->execute("UPDATE course_videos SET " . implode(', ', $set) . " WHERE id = ?", $vals);
        Response::success(null, 'Aktualisiert');
    }

    public function deleteLesson(array $params): void
    {
        $this->requireFeature();
        $wid = $this->wid();
        $id  = (int)($params['id'] ?? 0);
        if (!$this->ownsLesson($id, $wid)) { Response::error('Lektion nicht gefunden', 404); return; }
        $this->db->execute("DELETE FROM course_videos WHERE id = ?", [$id]);
        Response::success(null, 'Geloescht');
    }

    // ───────────────────────────────────────────────────────────────
    // Bundles
    // ───────────────────────────────────────────────────────────────
    public function createBundle(array $params): void
    {
        $this->requireFeature();
        $wid = $this->wid();
        $in  = $this->json();

        if (empty(trim((string)($in['name'] ?? '')))) { Response::error('Name erforderlich', 422); return; }
        if (empty($in['courses']) || !is_array($in['courses'])) { Response::error('Mindestens 1 Kurs erforderlich', 422); return; }

        $courseIds = array_map('intval', $in['courses']);
        $check = $this->db->queryOne(
            "SELECT COUNT(*) AS n FROM courses WHERE webapp_id = ? AND id IN (" . implode(',', array_fill(0, count($courseIds), '?')) . ")",
            array_merge([$wid], $courseIds)
        );
        if ((int)$check->n !== count($courseIds)) { Response::error('Ungueltige Kurs-IDs', 422); return; }

        // v1.12: Thumbnail — manuelle URL hat Vorrang, sonst Auto-Collage aus
        // den Kurs-Covern. Fail-safe: bleibt leer, wenn die Collage scheitert.
        $thumb = trim((string)($in['thumbnail_url'] ?? ''));
        if ($thumb === '') {
            $thumb = (string)($this->autoBundleThumb($wid, $courseIds) ?? '');
        }

        $slug = $this->makeSlug($wid, 'course_bundles', $in['name']);
        $id = $this->db->insert(
            "INSERT INTO course_bundles
                (webapp_id, name, slug, description, thumbnail_url, courses, bundle_price,
                 digistore_product_id, ds24_thankyou_url, active)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1)",
            [$wid, trim($in['name']), $slug, trim((string)($in['description'] ?? '')),
             ($thumb ?: null), json_encode($courseIds), (float)($in['bundle_price'] ?? 0),
             trim((string)($in['digistore_product_id'] ?? '')),
             trim((string)($in['ds24_thankyou_url'] ?? ''))]
        );
        Response::success(['id' => $id, 'slug' => $slug, 'thumbnail_url' => ($thumb ?: null)], 'Bundle angelegt', 201);
    }

    public function updateBundle(array $params): void
    {
        $this->requireFeature();
        $wid = $this->wid();
        $id  = (int)($params['id'] ?? 0);
        $row = $this->db->queryOne("SELECT id, courses, thumbnail_url FROM course_bundles WHERE id = ? AND webapp_id = ?", [$id, $wid]);
        if (!$row) { Response::error('Bundle nicht gefunden', 404); return; }

        $in = $this->json();
        // v1.12: + thumbnail_url (manuell ueberschreibbar) + active (Publish-Toggle).
        $allowed = ['name','description','thumbnail_url','courses','bundle_price','digistore_product_id','ds24_thankyou_url','active'];
        $set = []; $vals = [];
        $coursesChanged = false;
        $manualThumb    = false;
        foreach ($allowed as $k) {
            if (!array_key_exists($k, $in)) continue;
            $v = $in[$k];
            if ($k === 'courses') { $v = json_encode(array_map('intval', (array)$v)); $coursesChanged = true; }
            elseif ($k === 'bundle_price') $v = (float)$v;
            elseif ($k === 'active') $v = (int)(bool)$v;
            elseif ($k === 'thumbnail_url') { $v = trim((string)$v); if ($v !== '') $manualThumb = true; else $v = null; }
            else $v = trim((string)$v);
            $set[] = "$k = ?";
            $vals[] = $v;
        }
        if (!$set) { Response::error('Keine Aenderungen', 422); return; }
        $vals[] = $id;
        $this->db->execute("UPDATE course_bundles SET " . implode(', ', $set) . " WHERE id = ?", $vals);

        // v1.12: Cover regenerieren, wenn sich die Kursauswahl geaendert hat UND
        // kein manuelles Cover mitgeschickt wurde UND bisher keins existiert
        // (oder das alte ein Auto-Cover war). Fail-safe.
        if ($coursesChanged && !$manualThumb) {
            $old = trim((string)($row->thumbnail_url ?? ''));
            $wasAuto = $old === '' || strpos($old, '/bundles/') !== false;
            if ($wasAuto) {
                $courseIds = array_map('intval', (array)$in['courses']);
                $newThumb = $this->autoBundleThumb($wid, $courseIds);
                if ($newThumb) {
                    $this->db->execute("UPDATE course_bundles SET thumbnail_url = ? WHERE id = ?", [$newThumb, $id]);
                }
            }
        }

        Response::success(null, 'Aktualisiert');
    }

    public function deleteBundle(array $params): void
    {
        $this->requireFeature();
        $wid = $this->wid();
        $id  = (int)($params['id'] ?? 0);
        $this->db->execute("DELETE FROM course_bundles WHERE id = ? AND webapp_id = ?", [$id, $wid]);
        Response::success(null, 'Geloescht');
    }

    /**
     * v1.12: Auto-Collage aus den Kurs-Thumbnails der uebergebenen Kurs-IDs.
     * Holt bis zu 4 nicht-leere Cover (in Auswahl-Reihenfolge) und laesst den
     * BundleThumbnailService daraus ein 16:9-Bundle-Cover bauen.
     * Gibt die oeffentliche URL zurueck oder null (kein Cover moeglich).
     * Fail-safe — jeder Fehler -> null (Bundle wird ohne Cover gespeichert).
     */
    private function autoBundleThumb(int $wid, array $courseIds): ?string
    {
        try {
            $courseIds = array_values(array_filter(array_map('intval', $courseIds), fn($x) => $x > 0));
            if (!$courseIds) return null;

            $place = implode(',', array_fill(0, count($courseIds), '?'));
            $rows = $this->db->query(
                "SELECT id, thumbnail_url FROM courses
                 WHERE webapp_id = ? AND id IN ($place)
                   AND thumbnail_url IS NOT NULL AND thumbnail_url <> ''",
                array_merge([$wid], $courseIds)
            );
            if (!$rows) return null;

            // in Auswahl-Reihenfolge sortieren
            $byId = [];
            foreach ($rows as $r) { $byId[(int)$r->id] = (string)$r->thumbnail_url; }
            $urls = [];
            foreach ($courseIds as $cid) {
                if (isset($byId[$cid])) $urls[] = $byId[$cid];
            }
            if (!$urls) return null;

            return BundleThumbnailService::generate($wid, $urls);
        } catch (\Throwable $e) {
            error_log('[AdminCourse] autoBundleThumb: ' . $e->getMessage());
            return null;
        }
    }

    // ───────────────────────────────────────────────────────────────
    // Helpers
    // ───────────────────────────────────────────────────────────────
    /**
     * v1.6: Prueft, ob das Ziel-Modul existiert, der WebApp gehoert und zum
     * gleichen Kurs wie die Lektion gehoert. Gibt module_id (int) oder null zurueck.
     */
    private function validTargetModule(int $lessonId, $moduleId, int $wid): ?int
    {
        $mid = (int)$moduleId;
        if ($mid <= 0) return null;
        $r = $this->db->queryOne(
            "SELECT m.id FROM course_modules m
             JOIN courses c ON c.id = m.course_id
             JOIN course_videos v ON v.course_id = c.id
             WHERE m.id = ? AND v.id = ? AND c.webapp_id = ?
             LIMIT 1",
            [$mid, $lessonId, $wid]
        );
        return $r ? $mid : null;
    }

    /**
     * v1.3: Prueft, ob die resource_id zu einer oeffentlichen Resource dieser
     * WebApp gehoert. Verhindert, dass fremde Resource-IDs an Lektionen gehaengt
     * werden. Gibt die ID zurueck oder null.
     */
    private function validResourceId($v, int $wid): ?int
    {
        $rid = (int)$v;
        if ($rid <= 0) return null;
        $r = $this->db->queryOne(
            "SELECT id FROM pdf_resources WHERE id = ? AND webapp_id = ? AND status = 'active' LIMIT 1",
            [$rid, $wid]
        );
        return $r ? $rid : null;
    }

    /**
     * v1.8: Button-Liste fuer eine Lektion bereinigen.
     * Erwartet ein Array von {label, url}. Gibt JSON-String zurueck oder null
     * (Spalte course_videos.buttons ist JSON, NULL = keine Buttons).
     * - max. 5 Buttons
     * - label max. 80 Zeichen, url max. 500 Zeichen
     * - nur http(s)-URLs werden akzeptiert
     */
    private function sanitizeButtons($v): ?string
    {
        if ($v === null || $v === '' || $v === '[]') return null;
        if (is_string($v)) {
            $decoded = json_decode($v, true);
            $v = is_array($decoded) ? $decoded : [];
        }
        if (!is_array($v)) return null;

        $out = [];
        foreach ($v as $b) {
            if (!is_array($b)) continue;
            $label = trim((string)($b['label'] ?? ''));
            $url   = trim((string)($b['url'] ?? ''));
            if ($label === '' || $url === '') continue;
            if (!preg_match('#^https?://#i', $url)) continue;
            $out[] = [
                'label' => mb_substr($label, 0, 80),
                'url'   => mb_substr($url, 0, 500),
            ];
            if (count($out) >= 5) break;
        }
        return $out ? json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null;
    }

    /** v1.2: ISO/HTML datetime-local Strings -> MySQL DATETIME, leer -> NULL */
    private function validDatetime($v): ?string
    {
        if ($v === null || $v === '') return null;
        $ts = strtotime((string)$v);
        if ($ts === false) return null;
        return date('Y-m-d H:i:s', $ts);
    }

    private function requireFeature(): void
    {
        if (!$this->features->hasPurchased($this->tid(), self::FEATURE_KEY)) {
            Response::error('Videokurs-Modul nicht aktiviert. Bitte erst freischalten.', 402);
            exit;
        }
    }

    private function validateCourse(array $in, bool $isCreate): array
    {
        $errors = [];
        if ($isCreate && empty(trim((string)($in['title'] ?? '')))) $errors[] = 'Titel erforderlich';
        if (isset($in['price']) && (float)$in['price'] < 0) $errors[] = 'Preis darf nicht negativ sein';
        return $errors;
    }

    private function ownsCourse(int $id, int $wid): bool
    {
        if ($id <= 0) return false;
        $r = $this->db->queryOne("SELECT id FROM courses WHERE id = ? AND webapp_id = ?", [$id, $wid]);
        return $r !== null;
    }

    private function ownsModule(int $id, int $wid): bool
    {
        if ($id <= 0) return false;
        $r = $this->db->queryOne(
            "SELECT m.id FROM course_modules m JOIN courses c ON c.id = m.course_id
             WHERE m.id = ? AND c.webapp_id = ?",
            [$id, $wid]
        );
        return $r !== null;
    }

    private function ownsLesson(int $id, int $wid): bool
    {
        if ($id <= 0) return false;
        $r = $this->db->queryOne(
            "SELECT v.id FROM course_videos v JOIN courses c ON c.id = v.course_id
             WHERE v.id = ? AND c.webapp_id = ?",
            [$id, $wid]
        );
        return $r !== null;
    }

    private function makeSlug(int $wid, string $table, string $title): string
    {
        $base = strtolower(preg_replace('/[^a-z0-9]+/i', '-', $title));
        $base = trim($base, '-');
        if ($base === '') $base = 'kurs';
        $slug = $base;
        $i = 2;
        while ($this->db->queryOne("SELECT id FROM $table WHERE webapp_id = ? AND slug = ?", [$wid, $slug])) {
            $slug = $base . '-' . $i++;
        }
        return $slug;
    }

    private function wid(): int
    {
        $w = (int)($GLOBALS['webapp_id'] ?? 0);
        if ($w <= 0) { Response::error('Webapp-Kontext fehlt', 400); exit; }
        return $w;
    }

    private function tid(): int
    {
        $wid = $this->wid();
        $r = $this->db->queryOne("SELECT tenant_id FROM webapps WHERE id = ?", [$wid]);
        $t = (int)($r->tenant_id ?? 0);
        if ($t <= 0) { Response::error('Tenant-Kontext fehlt', 400); exit; }
        return $t;
    }

    private function authUserId(): int
    {
        $u = $GLOBALS['auth_user'] ?? null;
        if ($u) {
            if (!empty($u->id))  return (int)$u->id;
            if (!empty($u->sub)) return (int)$u->sub;
        }
        return (int)($GLOBALS['auth_user_id'] ?? 0);
    }

    private function dbRole(int $userId): string
    {
        if ($userId <= 0) return '';
        $r = $this->db->queryOne("SELECT role FROM users WHERE id = ?", [$userId]);
        return $r ? (string)($r->role ?? '') : '';
    }

    private function json(): array
    {
        return json_decode(file_get_contents('php://input'), true) ?: [];
    }
}
