<?php
/**
 * glulando.de — Course Thank You Controller v2.9
 *
 * Oeffentliche Dankesseite nach DS24-Kauf eines Kurses/Bundles.
 *  - URL: /kurs/danke/{slug}?token={token}     (Mail-Backup mit echtem Token)
 *  - URL: /kurs/danke/{slug}?order_id={oid}     (DS24-Redirect)
 *  - URL: /kurs/danke/{slug}?email={email}      (DS24-Redirect, race-fester Fallback)
 *  - Token validiert gegen course_access_tokens (7 Tage gueltig, einmalig).
 *  - Generiert JWT fuer Auto-Login + leitet weiter.
 *  - Rendert HTML-Seite mit Pflicht-Hinweis "Abbuchung durch Digistore24 GmbH".
 *
 * v2.9 (25.06.2026): + Mitglieder-Kurse (audience='mitglied', webapp_id=1).
 *                  loadEntity() liefert jetzt 'audience' mit. buildPlayerUrl()
 *                  leitet fuer Mitglieder-Kurse auf den tenant-losen
 *                  Mitgliederbereich https://glulando.de/mitglied/kurs/{slug}/
 *                  lernen statt auf die Community-Subdomain /courses/{slug}/learn
 *                  (die es im /mitglied-Kontext nicht gibt). Login-Fallback in
 *                  renderPage() ebenfalls auf https://glulando.de/mitglied.
 *                  Damit ist /kurs/danke/{slug} die korrekte DS24-Thank-You-URL
 *                  fuer Mitglieder-Kurse.
 * v2.8 (02.06.2026): FIX endlose Warteseite beim ERNEUTEN Klick auf den Mail-
 *                  Backup-Link. Ein bereits verbrauchtes (used_at) oder
 *                  abgelaufenes Token liess show() keinen User mehr finden ->
 *                  renderWaiting() reloadte endlos, obwohl Account + Consent
 *                  laengst existierten. Jetzt loest das Token den User AUCH bei
 *                  verbrauchtem/abgelaufenem Token auf; bei vorhandenem Consent
 *                  -> direkter Auto-Login zum Player. tokenForConsent wird nur
 *                  bei noch gueltigem Token gesetzt (verbrauchtes Token wird
 *                  nicht erneut als used markiert).
 * v2.7 (02.06.2026): + Rechts-Footer (Impressum/Datenschutz/AGB/Widerruf) des
 *                  Community-Admins auf ALLEN Kauf-Seiten (Consent, Warteseite,
 *                  Danke-Seite). renderLegalFooter() laedt die published
 *                  legal_pages des Tenants (Fallback auf Plattform-Pages bei
 *                  fehlenden Typen) und zeigt nur vorhandene Links, verlinkt auf
 *                  https://{subdomain}.glulando.de/legal/{type}.
 * v2.6 (02.06.2026): Redirect-Ziel fuer KURSE zurueck auf /courses/{slug}/learn.
 * v2.5 (Jun 2026): Redirect-Ziel auf /courses?tab=mine (in v2.6 rueckgaengig).
 * v2.4 (Jun 2026): Warteseite reloadt ZEITBASIERT (max 30s) statt per Zaehler.
 * v2.3 (Jun 2026): Reload-Zaehler pro Kauf (order_id/token) statt global.
 * v2.2 (Jun 2026): IPN-Race-Warteseite (Auto-Reload statt Login-Meldung).
 * v2.1 (Jun 2026): acceptConsent setzt tos_accepted_at ZUERST und idempotent.
 * v2.0 (Jun 2026): buildPlayerUrl baut ECHTEN Pfad statt Hash.
 * v1.9 (Jun 2026): liest DS24-Parameter buyer_email (unverschluesselt).
 * v1.8 (Jun 2026): + Retry in findUserByOrder gegen Race Condition (4x700ms).
 * v1.7 (Jun 2026): + Email-Fallback (race-fest, sekundaer).
 * v1.6 (Jun 2026): Consent-POST-Endpoint auf /api/v1/kurs/consent umgestellt.
 * v1.5 (Jun 2026): + DSGVO-Consent-Gate (AGB, Datenschutz, KI Pflicht).
 * v1.4 (Jun 2026): + order_id-Fallback (DS24-Redirect ohne Token).
 * v1.3 (Mai 2026): BUGFIX makeJwt() — User-Objekt statt Array.
 * v1.2 (Mai 2026): Status-Filter 'published' entfernt.
 * v1.1 (Mai 2026): Thumbnail des Kurses wird oben angezeigt.
 *
 * Nicht via JSON-API — gibt direkt HTML zurueck (ausser acceptConsent: JSON).
 */
namespace Glulando\Controllers;

use Glulando\Core\Auth;
use Glulando\Core\Database;
use Glulando\Core\Response;

class CourseThankYouController
{
    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    public function show(array $params): void
    {
        $slug  = (string)($params['slug'] ?? '');
        $token = (string)($_GET['token'] ?? '');
        $orderId = trim((string)($_GET['order_id'] ?? ''));
        // v1.9: DS24 haengt bei aktivem "Bestelldaten anhaengen" buyer_email
        // (unverschluesselt) an. Bevorzugt nutzen; ?email= ist Fallback fuer
        // manuell gesetzte [CUSTOMER_EMAIL]-Platzhalter.
        $email = trim((string)($_GET['buyer_email'] ?? $_GET['email'] ?? ''));

        $courseOrBundle = $this->loadEntity($slug);
        if (!$courseOrBundle) {
            $this->renderError('Kurs nicht gefunden', 'Der angeforderte Kurs existiert nicht oder wurde entfernt.');
            return;
        }

        $autoLoginJwt = null;
        $user = null;
        $tokenForConsent = '';

        // 1. Bevorzugt: echtes Token (Mail-Backup-Link). Token NICHT sofort als
        // used markieren — erst nach evtl. Consent.
        // v2.8: Token loest den User AUCH dann auf, wenn es bereits verbraucht
        // (used_at) oder abgelaufen ist. Sonst landete jeder erneute Klick auf
        // den Mail-Backup-Link (z.B. nach erfolgtem Kauf) auf der endlosen
        // Warteseite ("Dein Zugang wird vorbereitet"), obwohl Account + Consent
        // laengst existieren. tokenForConsent wird NUR bei noch gueltigem Token
        // gesetzt (damit ein verbrauchtes Token nicht erneut als used markiert
        // wird). Bei vorhandenem Consent -> direkter Auto-Login zum Player.
        if ($token !== '') {
            $tokenRow = $this->db->queryOne(
                "SELECT token, user_id, course_id, bundle_id, expires_at, used_at
                 FROM course_access_tokens WHERE token = ? LIMIT 1",
                [$token]
            );
            if ($tokenRow) {
                $user = $this->db->queryOne(
                    "SELECT id, email, first_name, last_name, name, tenant_id, role, tos_accepted_at
                     FROM users WHERE id = ?",
                    [(int)$tokenRow->user_id]
                );
                $stillValid = ($tokenRow->used_at === null && strtotime((string)$tokenRow->expires_at) > time());
                if ($user && $stillValid) $tokenForConsent = $token;
            }
        }

        // 2. v1.4: Fallback ueber order_id (DS24-Redirect). Nur Kurse.
        if (!$user && $orderId !== '' && $courseOrBundle['kind'] === 'course') {
            $user = $this->findUserByOrder($orderId, (int)$courseOrBundle['id']);
        }

        // 3. v1.7: Race-fester Email-Fallback. Wenn der Redirect schneller war als
        // der IPN (order_id noch nicht enrolled), ueber Email+Kurs aufloesen.
        if (!$user && $email !== '' && $courseOrBundle['kind'] === 'course') {
            $user = $this->findUserByEmail($email, (int)$courseOrBundle['id']);
        }

        // 4. v1.5: Consent-Gate.
        if ($user && empty($user->tos_accepted_at)) {
            $this->renderConsent($courseOrBundle, $user, $tokenForConsent, $orderId, $email);
            return;
        }

        // 5. Consent vorhanden (oder Bestandskunde) -> Auto-Login freigeben.
        if ($user) {
            if ($tokenForConsent !== '') {
                $this->db->execute(
                    "UPDATE course_access_tokens SET used_at = NOW() WHERE token = ? AND used_at IS NULL",
                    [$tokenForConsent]
                );
            }
            $autoLoginJwt = $this->makeJwt($user);
        }

        // v2.2: IPN-Race. Kein User gefunden, obwohl ein Kauf-Identifikator
        // (order_id/email/token) vorlag -> der DS24-Redirect war schneller als
        // der IPN-Webhook (Enrollment/Account noch nicht geschrieben). Statt der
        // irrefuehrenden Login-Meldung (Neukunde hat noch kein Passwort) zeigen
        // wir eine Warteseite, die sich automatisch neu laedt, bis der IPN durch
        // ist und das Consent-Formular erscheint.
        // v2.8: Greift nur noch bei order_id/email (Token loest den User jetzt
        // immer auf -> kein verbrauchtes Token mehr in der Wartelogik).
        if (!$user && ($token !== '' || $orderId !== '' || $email !== '')) {
            // v2.3: Reload an diesen Kauf binden (order_id > token > email).
            $waitKey = $orderId !== '' ? $orderId : ($token !== '' ? $token : $email);
            $this->renderWaiting($courseOrBundle, $waitKey);
            return;
        }

        $playerUrl = $this->buildPlayerUrl($courseOrBundle, $autoLoginJwt);
        $this->renderPage($courseOrBundle, $user, $playerUrl, $autoLoginJwt !== null);
    }

    /**
     * v1.5/v1.6/v1.7: POST /api/v1/kurs/consent — Einwilligung erfassen.
     * Erwartet: slug, (token ODER order_id ODER email), tos, privacy, ai (Pflicht),
     * marketing/push (optional). User-Identitaet serverseitig erneut validiert.
     * v2.8: Token validiert User auch verbraucht/abgelaufen (gleiche Logik wie
     *       show()); usedToken wird nur bei noch gueltigem Token gesetzt.
     */
    public function acceptConsent(array $params): void
    {
        $in = json_decode(file_get_contents('php://input'), true) ?: [];
        $slug    = (string)($in['slug'] ?? '');
        $token   = (string)($in['token'] ?? '');
        $orderId = trim((string)($in['order_id'] ?? ''));
        $email   = trim((string)($in['buyer_email'] ?? $in['email'] ?? ''));

        $entity = $this->loadEntity($slug);
        if (!$entity || $entity['kind'] !== 'course') { Response::error('Kurs nicht gefunden', 404); return; }

        if (empty($in['tos']) || empty($in['privacy']) || empty($in['ai'])) {
            Response::error('Bitte akzeptiere AGB, Datenschutz und den KI-Hinweis.', 422);
            return;
        }

        // User sicher aufloesen: Token > order_id > email
        $user = null;
        $usedToken = '';
        if ($token !== '') {
            $tokenRow = $this->db->queryOne(
                "SELECT token, user_id, expires_at, used_at FROM course_access_tokens WHERE token = ? LIMIT 1",
                [$token]
            );
            if ($tokenRow) {
                $user = $this->db->queryOne(
                    "SELECT id, email, first_name, last_name, name, tenant_id, role FROM users WHERE id = ?",
                    [(int)$tokenRow->user_id]
                );
                $stillValid = ($tokenRow->used_at === null && strtotime((string)$tokenRow->expires_at) > time());
                if ($user && $stillValid) $usedToken = $token;
            }
        }
        if (!$user && $orderId !== '') {
            $user = $this->findUserByOrder($orderId, (int)$entity['id']);
        }
        if (!$user && $email !== '') {
            $user = $this->findUserByEmail($email, (int)$entity['id']);
        }
        if (!$user) { Response::error('Sitzung ungueltig. Bitte oeffne den Link aus deiner E-Mail erneut.', 403); return; }

        $uid = (int)$user->id;
        $tid = (int)$user->tenant_id;
        $ip  = $this->clientIp();
        $ua  = mb_substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 500);

        // v2.1: tos_accepted_at ZUERST setzen (kritischer Flag-Write, idempotent
        // via COALESCE). Sonst kann ein Fehler NACH dem consent_log-Schreiben
        // dazu fuehren, dass das Log voll ist, tos_accepted_at aber NULL bleibt
        // -> User landet bei jedem erneuten Aufruf wieder im Consent-/Login-Loop
        // ("Zugangs-Link abgelaufen"). Reihenfolge bewusst vor logConsent.
        $this->db->execute(
            "UPDATE users SET tos_accepted_at = COALESCE(tos_accepted_at, NOW()), registration_ip = COALESCE(registration_ip, ?) WHERE id = ?",
            [$ip, $uid]
        );

        $this->logConsent($uid, $tid, 'tos', '1.0', $ip, $ua);
        $this->logConsent($uid, $tid, 'datenschutz', '1.0', $ip, $ua);
        $this->logConsent($uid, $tid, 'ai_disclosure', '1.0', $ip, $ua);
        $this->logConsent($uid, $tid, 'ai_profiling', '1.0', $ip, $ua);
        if (!empty($in['marketing'])) $this->logConsent($uid, $tid, 'marketing_email', '1.0', $ip, $ua);
        if (!empty($in['push']))      $this->logConsent($uid, $tid, 'push', '1.0', $ip, $ua);

        $this->ensureMembership($uid, (int)$entity['webapp_id']);

        if ($usedToken !== '') {
            $this->db->execute("UPDATE course_access_tokens SET used_at = NOW() WHERE token = ? AND used_at IS NULL", [$usedToken]);
        }
        $jwt = $this->makeJwt($user);
        $playerUrl = $this->buildPlayerUrl($entity, $jwt);

        Response::success(['redirect' => $playerUrl], 'Einwilligung gespeichert');
    }

    /** v1.5: consent_log-Eintrag (Audit-Trail). */
    private function logConsent(int $uid, int $tid, string $type, string $version, ?string $ip, ?string $ua): void
    {
        try {
            $this->db->insert(
                "INSERT INTO consent_log (user_id, tenant_id, consent_type, version, action, ip_address, user_agent)
                 VALUES (?, ?, ?, ?, 'accepted', ?, ?)",
                [$uid, $tid, $type, $version, $ip, $ua]
            );
        } catch (\Throwable $e) {
            error_log('[CourseThankYou] consent_log Fehler (' . $type . '): ' . $e->getMessage());
        }
    }

    /** v1.5: Community-Membership anlegen falls fehlt (Kurs-Webapp). */
    private function ensureMembership(int $uid, int $webappId): void
    {
        if ($uid <= 0 || $webappId <= 0) return;
        try {
            $ex = $this->db->queryOne(
                "SELECT id FROM user_community_memberships WHERE user_id = ? AND webapp_id = ?",
                [$uid, $webappId]
            );
            if ($ex) return;
            $this->db->insert(
                "INSERT INTO user_community_memberships (user_id, webapp_id, role, joined_at) VALUES (?, ?, 'member', NOW())",
                [$uid, $webappId]
            );
            $this->db->execute("UPDATE webapps SET members_count = members_count + 1 WHERE id = ?", [$webappId]);
        } catch (\Throwable $e) {
            error_log('[CourseThankYou] ensureMembership Fehler: ' . $e->getMessage());
        }
    }

    private function clientIp(): ?string
    {
        $ip = $_SERVER['HTTP_CF_CONNECTING_IP']
            ?? $_SERVER['HTTP_X_FORWARDED_FOR']
            ?? $_SERVER['REMOTE_ADDR']
            ?? null;
        if ($ip !== null) $ip = substr(trim(explode(',', $ip)[0]), 0, 45);
        return $ip;
    }

    /**
     * v1.4: Findet den frisch enrollten User ueber die DS24-order_id und Kurs.
     * v1.5: + tos_accepted_at fuer das Consent-Gate.
     * v1.8: + Retry. Der DS24-Browser-Redirect kommt oft Sekunden VOR dem
     *       IPN-Webhook, der das Enrollment schreibt. Statt sofort aufzugeben,
     *       wird bis zu 4x mit 700ms Pause erneut geprueft (max ~2.8s).
     */
    private function findUserByOrder(string $orderId, int $courseId): ?object
    {
        if ($orderId === '' || $courseId <= 0) return null;
        $sql = "SELECT u.id, u.email, u.first_name, u.last_name, u.name, u.tenant_id, u.role, u.tos_accepted_at
                FROM course_enrollments e
                JOIN users u ON u.id = e.user_id
                WHERE e.order_id = ? AND e.course_id = ? AND e.status = 'active'
                ORDER BY e.id DESC LIMIT 1";
        for ($attempt = 0; $attempt < 4; $attempt++) {
            $row = $this->db->queryOne($sql, [$orderId, $courseId]);
            if ($row) return $row;
            if ($attempt < 3) usleep(700000); // 700ms warten, dann IPN erneut pruefen
        }
        return null;
    }

    /**
     * v1.7: Race-fester Fallback ueber Kauf-Email + Kurs. Setzt ein AKTIVES
     * Enrollment fuer genau diesen Kurs voraus -> kein Fremdzugriff moeglich.
     * Greift, wenn der DS24-Redirect schneller war als der IPN (order_id noch
     * nicht geschrieben), der User-Account/Enrollment aber bereits existiert.
     */
    private function findUserByEmail(string $email, int $courseId): ?object
    {
        $email = strtolower(trim($email));
        if ($email === '' || $courseId <= 0 || !filter_var($email, FILTER_VALIDATE_EMAIL)) return null;
        return $this->db->queryOne(
            "SELECT u.id, u.email, u.first_name, u.last_name, u.name, u.tenant_id, u.role, u.tos_accepted_at
             FROM course_enrollments e
             JOIN users u ON u.id = e.user_id
             WHERE LOWER(u.email) = ? AND e.course_id = ? AND e.status = 'active'
             ORDER BY e.id DESC LIMIT 1",
            [$email, $courseId]
        );
    }

    private function loadEntity(string $slug): ?array
    {
        if ($slug === '') return null;

        // v2.9: audience mitladen -> buildPlayerUrl unterscheidet Mitglieder-Kurs
        // (tenant-loser /mitglied-Bereich) von Community-Kurs (Subdomain-SPA).
        $course = $this->db->queryOne(
            "SELECT id, title, slug, thumbnail_url, webapp_id, audience, 'course' AS kind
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
                'webapp_id' => (int)$course->webapp_id,
                'audience'  => (string)($course->audience ?? 'community'),
                'subdomain' => $this->getSubdomain((int)$course->webapp_id),
            ];
        }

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
                'webapp_id' => (int)$bundle->webapp_id,
                'audience'  => 'community',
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

    private function makeJwt(object $user): ?string
    {
        try {
            return (new Auth())->createAccessToken($user);
        } catch (\Throwable $e) {
            error_log('[CourseThankYou] JWT-Erzeugung fehlgeschlagen: ' . $e->getMessage());
        }
        return null;
    }

    /**
     * v2.7: Rechts-Footer des Community-Admins. Laedt die published legal_pages
     * des Tenants (webapp_id), faellt fuer fehlende Typen auf die Plattform-Pages
     * (webapp_id IS NULL) zurueck. Zeigt nur vorhandene Typen in fester Reihen-
     * folge. Links zeigen auf https://{subdomain}.glulando.de/legal/{type}.
     * Gibt leeren String zurueck, wenn gar keine Page existiert.
     */
    private function renderLegalFooter(int $webappId, string $subdomain): string
    {
        $order = [
            'impressum'          => 'Impressum',
            'datenschutz'        => 'Datenschutz',
            'agb'                => 'AGB',
            'widerrufsbelehrung' => 'Widerruf',
        ];

        $available = [];
        try {
            $rows = $this->db->query(
                "SELECT page_type FROM legal_pages
                 WHERE published = 1 AND (webapp_id = ? OR webapp_id IS NULL)
                   AND page_type IN ('impressum','datenschutz','agb','widerrufsbelehrung')
                 GROUP BY page_type",
                [$webappId]
            );
            foreach (($rows ?: []) as $r) {
                $pt = is_object($r) ? ($r->page_type ?? '') : ($r['page_type'] ?? '');
                if ($pt !== '') $available[$pt] = true;
            }
        } catch (\Throwable $e) {
            error_log('[CourseThankYou] renderLegalFooter Fehler: ' . $e->getMessage());
            return '';
        }

        $base = 'https://' . $subdomain . '.glulando.de/legal/';
        $links = [];
        foreach ($order as $type => $label) {
            if (!empty($available[$type])) {
                $links[] = "<a href='" . htmlspecialchars($base . $type) . "' target='_blank' rel='noopener'>" . $label . '</a>';
            }
        }
        if (!$links) return '';

        $sep = " <span class='gl-fsep'>&middot;</span> ";
        return "<div class='gl-legal-foot'>" . implode($sep, $links) . "</div>";
    }

    /** v2.7: Footer-CSS (einmal pro Seite, inline). */
    private function legalFooterCss(): string
    {
        return ".gl-legal-foot{margin:20px auto 0;text-align:center;font-size:12px;line-height:1.8;color:#94a3b8}"
             . ".gl-legal-foot a{color:#64748b;text-decoration:none}"
             . ".gl-legal-foot a:hover{text-decoration:underline}"
             . ".gl-legal-foot .gl-fsep{color:#cbd5e1;margin:0 2px}";
    }

    /**
     * v2.6: Ziel nach Consent/Login.
     *  - KURS  -> /courses/{slug}/learn (Player, Vollbild-Overlay, kein Shell noetig).
     *  - BUNDLE-> /courses?tab=mine (kein einzelner Slug -> Kursliste "Meine Kurse").
     * v2.9: MITGLIEDER-KURS (audience='mitglied') -> tenant-loser Mitgliederbereich
     *  auf der Hauptdomain: https://glulando.de/mitglied/kurs/{slug}/lernen. Der
     *  ?token= wird vom Mitglied-Cookie-Login (PlatformMemberAreaController)
     *  aufgenommen. Die Community-Subdomain-Route /courses/{slug}/learn existiert
     *  im /mitglied-Kontext NICHT -> wuerde sonst ins Leere fuehren.
     * ECHTER Pfad (History-Routing), kein Hash.
     */
    private function buildPlayerUrl(array $entity, ?string $jwt): string
    {
        // v2.9: Mitglieder-Kurs -> Hauptdomain /mitglied/kurs/{slug}/lernen
        if (($entity['kind'] ?? '') === 'course'
            && ($entity['audience'] ?? 'community') === 'mitglied'
            && !empty($entity['slug'])) {
            $url = 'https://glulando.de/mitglied/kurs/' . rawurlencode((string)$entity['slug']) . '/lernen';
            if ($jwt) $url .= '?token=' . urlencode($jwt);
            return $url;
        }

        $base = "https://{$entity['subdomain']}.glulando.de";
        if (($entity['kind'] ?? '') === 'course' && !empty($entity['slug'])) {
            $url = $base . '/courses/' . rawurlencode((string)$entity['slug']) . '/learn';
            $sep = '?';
        } else {
            $url = $base . '/courses?tab=mine';
            $sep = '&';
        }
        if ($jwt) $url .= $sep . 'token=' . urlencode($jwt);
        return $url;
    }

    /**
     * v2.2/v2.3/v2.4: IPN-Race-Warteseite. Wird gezeigt, wenn ein Kauf-
     * Identifikator vorlag, der Account/das Enrollment aber noch nicht
     * geschrieben ist (DS24-Redirect schneller als IPN-Webhook). Reloadt
     * ZEITBASIERT alle 2,5s, solange < 30s seit dem ersten Aufruf vergangen
     * sind. Sobald der IPN durch ist, greift in show() der order_id-/email-
     * Fallback und das Consent-Formular erscheint. Mobile-first.
     * v2.4: Zeitstempel statt Zaehler -> manuelle Reloads blockieren nicht mehr;
     *       nach 30s Support-Hinweis, aber weiterhin leiser Reload alle 5s.
     */
    private function renderWaiting(array $entity, string $waitKey = ''): void
    {
        $title = htmlspecialchars($entity['title']);
        // Schluessel auf sichere Zeichen reduzieren (sessionStorage-Key-Suffix).
        $keyJs = preg_replace('/[^A-Za-z0-9_\-]/', '', $waitKey);
        $keyJs = $keyJs !== '' ? $keyJs : 'default';
        $footer = $this->renderLegalFooter((int)$entity['webapp_id'], (string)$entity['subdomain']);
        $footerCss = $this->legalFooterCss();

        http_response_code(200);
        header('Content-Type: text/html; charset=utf-8');
        header('X-Robots-Tag: noindex, nofollow');

        echo "<!DOCTYPE html>
<html lang='de'>
<head>
<meta charset='UTF-8'>
<meta name='viewport' content='width=device-width,initial-scale=1'>
<meta name='robots' content='noindex,nofollow'>
<title>Zugang wird vorbereitet &mdash; {$title}</title>
<style>
*{box-sizing:border-box}
body{margin:0;padding:0;background:#f4f4f5;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif;color:#1e293b}
.wrap{min-height:100vh;display:flex;align-items:center;justify-content:center;padding:16px}
.card{background:#fff;border-radius:14px;max-width:460px;width:100%;padding:32px 24px;box-shadow:0 10px 40px rgba(0,0,0,.08);text-align:center}
.spin{width:46px;height:46px;margin:0 auto 18px;border:4px solid #e2e8f0;border-top-color:#4f46e5;border-radius:50%;animation:r 1s linear infinite}
@keyframes r{to{transform:rotate(360deg)}}
h1{margin:0 0 8px;font-size:21px;color:#0f172a}
p{margin:0 0 10px;font-size:15px;color:#475569;line-height:1.5}
.title-box{background:#f0fdf4;border:1px solid #86efac;border-radius:10px;padding:12px 16px;margin:18px 0 0;text-align:center}
.title-box small{display:block;font-size:11px;color:#16a34a;font-weight:700;text-transform:uppercase;letter-spacing:.5px;margin-bottom:3px}
.title-box strong{font-size:16px;color:#0f172a}
.hint{margin-top:18px;font-size:13px;color:#94a3b8}
.late{display:none;margin-top:18px;background:#fef9ec;border:1px solid #fcd34d;border-radius:8px;padding:12px 14px;font-size:13px;color:#78350f;line-height:1.5}
.late a{color:#78350f}
{$footerCss}
</style>
</head>
<body>
<div class='wrap'>
  <div class='card'>
    <div class='spin' id='spin'></div>
    <h1>Dein Zugang wird vorbereitet&hellip;</h1>
    <p>Deine Zahlung war erfolgreich. Wir richten gerade deinen Zugang ein &mdash; das dauert nur wenige Sekunden.</p>
    <p><strong>Bitte schliesse diese Seite nicht.</strong> Sie aktualisiert sich automatisch.</p>
    <div class='title-box'><small>Dein Kurs</small><strong>&#127891; {$title}</strong></div>
    <div class='hint'>&#128179; Abbuchung erfolgt durch Digistore24 GmbH</div>
    <div class='late' id='late'>
      Es dauert l&auml;nger als gewohnt. Lass diese Seite einfach noch kurz offen &mdash;
      sobald alles bereit ist, geht es automatisch weiter. Falls nach einer Minute
      nichts passiert, pr&uuml;fe bitte deine E-Mails oder schreibe an
      <a href='mailto:support@glulando.de'>support@glulando.de</a>.
    </div>
    {$footer}
  </div>
</div>
<script>
(function(){
  // v2.4: Zeitbasiert. Startzeit pro Kauf merken; reloaden bis 30s vergangen
  // sind (alle 2,5s), danach Support-Hinweis + leiser Reload alle 5s.
  var KEY='gl_thanks_start_{$keyJs}';
  var now=Date.now();
  var start=parseInt(sessionStorage.getItem(KEY)||'0',10);
  if(!start){ start=now; sessionStorage.setItem(KEY,String(start)); }
  var elapsed=now-start;
  if(elapsed<30000){
    setTimeout(function(){ location.reload(); }, 2500);
  } else {
    document.getElementById('spin').style.display='none';
    document.getElementById('late').style.display='block';
    setTimeout(function(){ location.reload(); }, 5000);
  }
})();
</script>
</body>
</html>";
    }

    /**
     * v1.5/v1.7: Consent-Formular. Mobile-first. Reicht token/order_id/email
     * an den consent-POST durch.
     */
    private function renderConsent(array $entity, object $user, string $token, string $orderId, string $email = ''): void
    {
        $title  = htmlspecialchars($entity['title']);
        $slug   = htmlspecialchars($entity['slug']);
        $tokenJs = htmlspecialchars($token, ENT_QUOTES);
        $orderJs = htmlspecialchars($orderId, ENT_QUOTES);
        $emailJs = htmlspecialchars($email, ENT_QUOTES);
        $sub    = htmlspecialchars($entity['subdomain']);
        $agbUrl = "https://{$sub}.glulando.de/legal/agb";
        $dsUrl  = "https://{$sub}.glulando.de/legal/datenschutz";
        $wrUrl  = "https://{$sub}.glulando.de/legal/widerrufsbelehrung";
        $footer = $this->renderLegalFooter((int)$entity['webapp_id'], (string)$entity['subdomain']);
        $footerCss = $this->legalFooterCss();

        http_response_code(200);
        header('Content-Type: text/html; charset=utf-8');
        header('X-Robots-Tag: noindex, nofollow');

        echo "<!DOCTYPE html>
<html lang='de'>
<head>
<meta charset='UTF-8'>
<meta name='viewport' content='width=device-width,initial-scale=1'>
<meta name='robots' content='noindex,nofollow'>
<title>Fast geschafft &mdash; {$title}</title>
<style>
*{box-sizing:border-box}
body{margin:0;padding:0;background:#f4f4f5;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif;color:#1e293b}
.wrap{min-height:100vh;display:flex;align-items:center;justify-content:center;padding:16px}
.card{background:#fff;border-radius:14px;max-width:520px;width:100%;padding:26px 22px;box-shadow:0 10px 40px rgba(0,0,0,.08)}
h1{margin:0 0 4px;font-size:21px;text-align:center}
.sub{margin:0 0 18px;font-size:14px;color:#475569;text-align:center}
.title-box{background:#f0fdf4;border:1px solid #86efac;border-radius:10px;padding:12px 16px;margin:0 0 18px;text-align:center}
.title-box small{display:block;font-size:11px;color:#16a34a;font-weight:700;text-transform:uppercase;letter-spacing:.5px;margin-bottom:3px}
.title-box strong{font-size:16px;color:#0f172a}
.err{display:none;background:#fef2f2;border:1px solid #fecaca;color:#dc2626;border-radius:8px;padding:8px 12px;font-size:13px;margin-bottom:12px}
label.cs{display:flex;align-items:flex-start;gap:10px;cursor:pointer;font-size:13.5px;line-height:1.5;color:#374151;margin-bottom:12px}
label.cs input{width:18px;height:18px;margin-top:1px;flex-shrink:0;accent-color:#4f46e5}
.ai-box{background:linear-gradient(135deg,#faf5ff,#f5f3ff);border:1px solid #ddd6fe;border-radius:10px;padding:12px;margin-bottom:12px}
.ai-box .h{font-size:12px;font-weight:600;color:#6d28d9;margin-bottom:6px}
.ai-box .d{font-size:11px;color:#6b7280;line-height:1.5;margin-bottom:8px}
a{color:#4f46e5;font-weight:500;text-decoration:underline}
.cta{display:block;width:100%;border:none;background:#4f46e5;color:#fff;font-weight:600;font-size:16px;padding:14px;border-radius:10px;margin-top:8px;cursor:pointer}
.cta:disabled{opacity:.6;cursor:default}
.ds24{background:#fef9ec;border:1px solid #fcd34d;border-radius:8px;padding:10px 12px;margin:14px 0 0;font-size:12px;color:#78350f;text-align:center}
{$footerCss}
</style>
</head>
<body>
<div class='wrap'>
  <div class='card'>
    <h1>Fast geschafft!</h1>
    <p class='sub'>Bitte bestaetige kurz, dann geht es direkt zu deinem Kurs.</p>
    <div class='title-box'><small>Dein Kurs</small><strong>&#127891; {$title}</strong></div>
    <div class='err' id='err'></div>

    <label class='cs'><input type='checkbox' id='c-tos'>
      <span>Ich akzeptiere die <a href='{$agbUrl}' target='_blank'>AGB</a>. *</span></label>
    <label class='cs'><input type='checkbox' id='c-privacy'>
      <span>Ich habe die <a href='{$dsUrl}' target='_blank'>Datenschutzerkl&auml;rung</a> gelesen und stimme zu. *</span></label>

    <div class='ai-box'>
      <div class='h'>&#129302; KI-betriebene Community</div>
      <div class='d'>Posts, Kommentare und Antworten werden &uuml;berwiegend durch KI-Experten und einen KI-Coach erzeugt &mdash; das sind keine echten Personen. Alle KI-Inhalte sind mit &#8222;&#129302; KI&#8220; gekennzeichnet (EU AI Act Art. 50).</div>
      <label class='cs' style='margin-bottom:0'><input type='checkbox' id='c-ai'>
        <span>Ich verstehe, dass diese Community KI-betrieben ist, und willige in die KI-gest&uuml;tzte Interaktion ein. *</span></label>
    </div>

    <label class='cs'><input type='checkbox' id='c-marketing'>
      <span>&#128231; Ja, ich m&ouml;chte News und Angebote per E-Mail erhalten. <span style='color:#94a3b8;font-size:11px'>(optional)</span></span></label>
    <label class='cs'><input type='checkbox' id='c-push'>
      <span>&#128276; Push-Benachrichtigungen aktivieren. <span style='color:#94a3b8;font-size:11px'>(optional)</span></span></label>

    <button class='cta' id='go'>Akzeptieren &amp; zum Kurs &rarr;</button>

    <div class='ds24'>&#128179; Abbuchung erfolgt durch <strong>Digistore24 GmbH</strong> &middot; <a href='{$wrUrl}' target='_blank' style='color:#78350f'>Widerrufsbelehrung</a></div>
    {$footer}
  </div>
</div>
<script>
(function(){
  var btn=document.getElementById('go'), err=document.getElementById('err');
  btn.addEventListener('click', async function(){
    err.style.display='none';
    if(!document.getElementById('c-tos').checked || !document.getElementById('c-privacy').checked || !document.getElementById('c-ai').checked){
      err.textContent='Bitte akzeptiere AGB, Datenschutz und den KI-Hinweis.'; err.style.display='block'; return;
    }
    btn.disabled=true; btn.textContent='Wird gespeichert\u2026';
    try{
      var res=await fetch('/api/v1/kurs/consent',{method:'POST',headers:{'Content-Type':'application/json'},credentials:'include',
        body:JSON.stringify({slug:'{$slug}',token:'{$tokenJs}',order_id:'{$orderJs}',email:'{$emailJs}',
          tos:true,privacy:true,ai:true,
          marketing:document.getElementById('c-marketing').checked,
          push:document.getElementById('c-push').checked})});
      var data=await res.json();
      if(res.ok && data && data.data && data.data.redirect){ location.href=data.data.redirect; return; }
      err.textContent=(data && data.message) ? data.message : 'Fehler. Bitte erneut versuchen.'; err.style.display='block';
      btn.disabled=false; btn.textContent='Akzeptieren & zum Kurs \u2192';
    }catch(e){
      err.textContent='Netzwerkfehler \u2014 bitte erneut versuchen.'; err.style.display='block';
      btn.disabled=false; btn.textContent='Akzeptieren & zum Kurs \u2192';
    }
  });
})();
</script>
</body>
</html>";
    }

    private function renderPage(array $entity, ?object $user, string $playerUrl, bool $autoLogin): void
    {
        $title = htmlspecialchars($entity['title']);
        $emailLine = $user
            ? '<strong>' . htmlspecialchars((string)$user->email) . '</strong>'
            : 'die im Kauf angegebene Email';
        $ctaLabel = $autoLogin ? 'Jetzt zum Kurs &rarr;' : 'Zum Login &rarr;';
        // v2.9: Login-Fallback fuer Mitglieder-Kurse -> Hauptdomain /mitglied,
        // sonst Community-Subdomain /login.
        $loginUrl = (($entity['audience'] ?? 'community') === 'mitglied')
            ? 'https://glulando.de/mitglied'
            : ('https://' . htmlspecialchars($entity['subdomain']) . '.glulando.de/login');
        $ctaUrl = $autoLogin ? $playerUrl : $loginUrl;
        $footer = $this->renderLegalFooter((int)$entity['webapp_id'], (string)$entity['subdomain']);
        $footerCss = $this->legalFooterCss();

        $thumbBlock = '';
        if (!empty($entity['thumbnail'])) {
            $thumb = htmlspecialchars($entity['thumbnail']);
            $thumbBlock = "<div class='thumb-wrap'><img src='{$thumb}' alt='' loading='lazy'></div>";
        }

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
{$footerCss}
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

    <div class='support'>
      Probleme? Schreibe an <a href='mailto:support@glulando.de'>support@glulando.de</a>
    </div>
    {$footer}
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
