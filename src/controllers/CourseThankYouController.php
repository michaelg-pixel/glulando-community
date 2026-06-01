<?php
/**
 * glulando.de — Course Thank You Controller v1.4
 *
 * Oeffentliche Dankesseite nach DS24-Kauf eines Kurses/Bundles.
 *  - URL: /kurs/danke/{slug}?token={token}  (Mail-Backup mit echtem Token)
 *  - URL: /kurs/danke/{slug}?order_id={oid} (DS24-Redirect, ohne Token)
 *  - Token validiert gegen course_access_tokens (7 Tage gueltig, einmalig).
 *  - Generiert JWT fuer Auto-Login + leitet auf Player weiter.
 *  - Rendert HTML-Seite mit Pflicht-Hinweis "Abbuchung durch Digistore24 GmbH".
 *
 * v1.4 (Jun 2026): + order_id-Fallback. DS24 haengt beim Redirect order_id an
 *                  die Thank-You-URL an, kennt aber unser course_access_token
 *                  nicht. Ohne gueltiges Token wird der User jetzt ueber
 *                  course_enrollments (order_id + course_id) gefunden und der
 *                  Auto-Login-JWT direkt erzeugt -> Kaeufer landet auch beim
 *                  ersten Redirect (ohne Token) direkt im Player. Mail-Link mit
 *                  echtem Token bleibt als Backup (MemberDigistoreController).
 * v1.3 (Mai 2026): BUGFIX makeJwt() — bekam ein Array, Auth::createAccessToken()
 *                  erwartet aber ein User-Objekt (->id/->tenant_id/->role). JWT-
 *                  Erzeugung schlug fehl -> Auto-Login kaputt, User sah faelschlich
 *                  "Link abgelaufen". Fix: User-SELECT um tenant_id+role erweitert,
 *                  Objekt direkt an createAccessToken uebergeben. Toter
 *                  generateAccessToken-Pfad entfernt (Methode existiert nicht).
 * v1.2 (Mai 2026): Status-Filter 'published' entfernt — auch Draft-Kurse zeigbar,
 *                  damit Admin seine Thank-You-URL testen kann (Inhalt der Page
 *                  ist nur Titel+Thumbnail+Login-CTA, kein Risiko).
 * v1.1 (Mai 2026): Thumbnail des Kurses wird oben angezeigt (wenn vorhanden).
 *
 * Nicht via JSON-API — gibt direkt HTML zurueck.
 */
namespace Glulando\Controllers;

use Glulando\Core\Auth;
use Glulando\Core\Database;

class CourseThankYouController
{
    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    public function show(array $params): void
    {
        $slug  = (string)($params['slug'] ?? '');
        $token = (string)($_GET['token'] ?? '');
        $orderId = trim((string)($_GET['order_id'] ?? ''));

        $courseOrBundle = $this->loadEntity($slug);
        if (!$courseOrBundle) {
            $this->renderError('Kurs nicht gefunden', 'Der angeforderte Kurs existiert nicht oder wurde entfernt.');
            return;
        }

        $autoLoginJwt = null;
        $user = null;

        // 1. Bevorzugt: echtes Token (Mail-Backup-Link)
        if ($token !== '') {
            $tokenRow = $this->db->queryOne(
                "SELECT token, user_id, course_id, bundle_id, expires_at, used_at
                 FROM course_access_tokens WHERE token = ? LIMIT 1",
                [$token]
            );

            if ($tokenRow && strtotime((string)$tokenRow->expires_at) > time()) {
                // v1.3: tenant_id + role mitladen — Auth::createAccessToken()
                // erwartet ein vollstaendiges User-Objekt (->id/->tenant_id/->role).
                $user = $this->db->queryOne(
                    "SELECT id, email, first_name, last_name, name, tenant_id, role
                     FROM users WHERE id = ?",
                    [(int)$tokenRow->user_id]
                );
                if ($user) {
                    $this->db->execute(
                        "UPDATE course_access_tokens SET used_at = NOW() WHERE token = ? AND used_at IS NULL",
                        [$token]
                    );
                    $autoLoginJwt = $this->makeJwt($user);
                }
            }
        }

        // 2. v1.4: Fallback ueber order_id (DS24-Redirect ohne Token). Nur fuer
        // Kurse — Bundle-Enrollments laufen ueber course_enrollments je Kurs,
        // hier reicht der spaetere Mail-Link. User muss ein aktives Enrollment
        // mit dieser order_id auf diesem Kurs haben (verhindert Fremdzugriff).
        if (!$user && $orderId !== '' && $courseOrBundle['kind'] === 'course') {
            $user = $this->findUserByOrder($orderId, (int)$courseOrBundle['id']);
            if ($user) {
                $autoLoginJwt = $this->makeJwt($user);
            }
        }

        $playerUrl = $this->buildPlayerUrl($courseOrBundle, $autoLoginJwt);
        $this->renderPage($courseOrBundle, $user, $playerUrl, $autoLoginJwt !== null);
    }

    /**
     * v1.4: Findet den frisch enrollten User ueber die DS24-order_id und den
     * Kurs. Liefert ein vollstaendiges User-Objekt fuer createAccessToken().
     */
    private function findUserByOrder(string $orderId, int $courseId): ?object
    {
        if ($orderId === '' || $courseId <= 0) return null;
        return $this->db->queryOne(
            "SELECT u.id, u.email, u.first_name, u.last_name, u.name, u.tenant_id, u.role
             FROM course_enrollments e
             JOIN users u ON u.id = e.user_id
             WHERE e.order_id = ? AND e.course_id = ? AND e.status = 'active'
             ORDER BY e.id DESC LIMIT 1",
            [$orderId, $courseId]
        );
    }

    private function loadEntity(string $slug): ?array
    {
        if ($slug === '') return null;

        // 1. Kurs (Status-Filter entfernt v1.2 — auch Draft erlaubt für Admin-Test)
        $course = $this->db->queryOne(
            "SELECT id, title, slug, thumbnail_url, webapp_id, 'course' AS kind
             FROM courses WHERE slug = ? LIMIT 1",
            [$slug]
        );
        if ($course) {
            return [
                'kind'      => 'course',
                'id'        => (int)$course->id,
                'title'     => (string)$course->title,
                'slug'      => (string)$course->slug,
                'thumbnail' => (string)($course->thumbnail_url ?? ''),
                'subdomain' => $this->getSubdomain((int)$course->webapp_id),
            ];
        }

        // 2. Bundle
        $bundle = $this->db->queryOne(
            "SELECT id, name AS title, slug, webapp_id, 'bundle' AS kind
             FROM course_bundles WHERE slug = ? LIMIT 1",
            [$slug]
        );
        if ($bundle) {
            return [
                'kind'      => 'bundle',
                'id'        => (int)$bundle->id,
                'title'     => (string)$bundle->title,
                'slug'      => (string)$bundle->slug,
                'thumbnail' => '',
                'subdomain' => $this->getSubdomain((int)$bundle->webapp_id),
            ];
        }

        return null;
    }

    private function getSubdomain(int $webappId): string
    {
        $row = $this->db->queryOne("SELECT subdomain FROM webapps WHERE id = ?", [$webappId]);
        return (string)($row->subdomain ?? 'app');
    }

    /**
     * v1.3: Erwartet ein User-Objekt (nicht Array). Auth::createAccessToken()
     * liest ->id/->tenant_id/->role. Vorher wurde ein Array uebergeben ->
     * Fatal/leerer Token -> Auto-Login kaputt.
     */
    private function makeJwt(object $user): ?string
    {
        try {
            return (new Auth())->createAccessToken($user);
        } catch (\Throwable $e) {
            error_log('[CourseThankYou] JWT-Erzeugung fehlgeschlagen: ' . $e->getMessage());
        }
        return null;
    }

    private function buildPlayerUrl(array $entity, ?string $jwt): string
    {
        $base = "https://{$entity['subdomain']}.glulando.de";
        $hash = $entity['kind'] === 'bundle'
            ? "#/bundles/" . rawurlencode($entity['slug'])
            : "#/courses/" . rawurlencode($entity['slug']) . "/learn";
        $url = $base . '/' . $hash;
        if ($jwt) $url .= (str_contains($url, '?') ? '&' : '?') . 'token=' . urlencode($jwt);
        return $url;
    }

    private function renderPage(array $entity, ?object $user, string $playerUrl, bool $autoLogin): void
    {
        $title = htmlspecialchars($entity['title']);
        $emailLine = $user
            ? '<strong>' . htmlspecialchars((string)$user->email) . '</strong>'
            : 'die im Kauf angegebene Email';
        $ctaLabel = $autoLogin ? 'Jetzt zum Kurs &rarr;' : 'Zum Login &rarr;';
        $ctaUrl = $autoLogin ? $playerUrl : ('https://' . htmlspecialchars($entity['subdomain']) . '.glulando.de/login');

        $thumbBlock = '';
        if (!empty($entity['thumbnail'])) {
            $thumb = htmlspecialchars($entity['thumbnail']);
            $thumbBlock = "<div class='thumb-wrap'><img src='{$thumb}' alt='' loading='lazy'></div>";
        }

        $expiredHint = ($user === null && (!empty($_GET['token']) || !empty($_GET['order_id'])))
            ? '<p style="margin:12px 0 0;font-size:13px;color:#dc2626;">Der Zugangs-Link ist abgelaufen oder ungueltig. Bitte melde dich mit deiner Email und dem Passwort aus der Bestaetigungsmail an.</p>'
            : '';

        http_response_code(200);
        header('Content-Type: text/html; charset=utf-8');

        echo "<!DOCTYPE html>
<html lang='de'>
<head>
<meta charset='UTF-8'>
<meta name='viewport' content='width=device-width,initial-scale=1'>
<meta name='robots' content='noindex,nofollow'>
<title>Kauf erfolgreich &mdash; {$title}</title>
<style>
*{box-sizing:border-box}
body{margin:0;padding:0;background:#f4f4f5;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif;color:#1e293b;-webkit-font-smoothing:antialiased}
.wrap{min-height:100vh;display:flex;align-items:center;justify-content:center;padding:16px}
.card{background:#fff;border-radius:14px;max-width:520px;width:100%;padding:28px 24px;box-shadow:0 10px 40px rgba(0,0,0,.08);text-align:center}
.thumb-wrap{margin:-8px 0 18px;border-radius:10px;overflow:hidden;background:#f1f5f9;aspect-ratio:16/9;display:flex;align-items:center;justify-content:center}
.thumb-wrap img{width:100%;height:100%;object-fit:cover;display:block}
.icon{font-size:48px;margin-bottom:6px}
h1{margin:0 0 6px;font-size:22px;color:#0f172a}
.subtitle{margin:0 0 20px;font-size:15px;color:#475569;line-height:1.5}
.title-box{background:#f0fdf4;border:1px solid #86efac;border-radius:10px;padding:14px 18px;margin:0 0 20px}
.title-box small{display:block;font-size:11px;color:#16a34a;font-weight:700;text-transform:uppercase;letter-spacing:.5px;margin-bottom:4px}
.title-box strong{font-size:17px;color:#0f172a}
.info-row{padding:12px 16px;border:1px solid #e2e8f0;border-radius:8px;margin:0 0 14px;font-size:14px;line-height:1.5;text-align:left;color:#475569}
.info-row .label{font-size:11px;color:#94a3b8;text-transform:uppercase;font-weight:600;letter-spacing:.3px;display:block;margin-bottom:3px}
.ds24-hint{background:#fef9ec;border:1px solid #fcd34d;border-radius:8px;padding:12px 14px;margin:0 0 20px;font-size:13px;color:#78350f;text-align:center}
.cta{display:inline-block;background:#4f46e5;color:#fff;text-decoration:none;font-weight:600;font-size:16px;padding:14px 32px;border-radius:10px;margin:8px 0;width:100%;max-width:320px}
.cta:hover{background:#4338ca}
.support{margin-top:20px;font-size:12px;color:#94a3b8}
.support a{color:#64748b;text-decoration:underline}
@media (max-width:480px){.card{padding:20px 16px} h1{font-size:20px} .thumb-wrap{margin:-4px 0 14px}}
</style>
</head>
<body>
<div class='wrap'>
  <div class='card'>
    {$thumbBlock}
    <div class='icon'>&#9989;</div>
    <h1>Kauf erfolgreich!</h1>
    <p class='subtitle'>Willkommen zu deinem Kurs.</p>

    <div class='title-box'>
      <small>Dein Zugang</small>
      <strong>&#127891; {$title}</strong>
    </div>

    <div class='info-row'>
      <span class='label'>&#128231; Deine Zugangsdaten</span>
      Wir haben dir eine Email mit deinen Zugangsdaten an {$emailLine} gesendet.
    </div>

    <div class='ds24-hint'>
      &#128179; Abbuchung erfolgt durch <strong>Digistore24 GmbH</strong>
    </div>

    <a class='cta' href='{$ctaUrl}'>{$ctaLabel}</a>
    {$expiredHint}

    <div class='support'>
      Probleme? Schreibe an <a href='mailto:support@glulando.de'>support@glulando.de</a>
    </div>
  </div>
</div>
</body>
</html>";
    }

    private function renderError(string $title, string $message): void
    {
        http_response_code(404);
        header('Content-Type: text/html; charset=utf-8');
        $title = htmlspecialchars($title);
        $message = htmlspecialchars($message);
        echo "<!DOCTYPE html><html lang='de'><head><meta charset='UTF-8'><meta name='viewport' content='width=device-width,initial-scale=1'><title>{$title}</title>
<style>body{margin:0;font-family:-apple-system,sans-serif;background:#f4f4f5;color:#1e293b;display:flex;align-items:center;justify-content:center;min-height:100vh;padding:16px}.box{background:#fff;border-radius:12px;padding:32px;max-width:420px;text-align:center;box-shadow:0 8px 24px rgba(0,0,0,.08)}h1{margin:0 0 8px;font-size:20px}p{color:#64748b;margin:0 0 16px}a{color:#4f46e5;text-decoration:none;font-weight:600}</style>
</head><body><div class='box'><div style='font-size:48px;margin-bottom:8px'>&#10060;</div><h1>{$title}</h1><p>{$message}</p><a href='https://glulando.de'>&larr; Zur Startseite</a></div></body></html>";
    }
}
