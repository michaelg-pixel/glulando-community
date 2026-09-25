<?php
/**
 * glulando.de — Application Entry Point v3.56
 * v3.56 25.09.2026: + Public Dispatch fuer Quiz-Landingpages /q/{slug} und
 *         /q/{slug}/teilnahme (ArFormRenderController::quizPage/quizTerms).
 *         Host-agnostisch (Slug ist ueber alle Konten eindeutig, Spalte
 *         ar_forms.quiz_slug) und VOR dem Wartungsmodus: Anzeigen-Zielseiten
 *         duerfen bei einer Wartung der Marketing-Seite nicht wegbrechen —
 *         Meta lehnt Anzeigen mit nicht erreichbarer Zielseite ab.
 *         Gleiche Bug-Klasse wie v3.25/v3.43/v3.45: ohne diesen Block fiele
 *         /q/… in den SPA-Fallback (app.php).
 * v3.55 18.08.2026: + Public Dispatch fuer /wlc/go (Klick-Weiterleitung der
 *         Lead-Mail-Kampagnen, WlcGoController::go, routes-wsf.php v1.2).
 *         Die Route war im Router registriert, wurde aber fuer Nicht-/api/-
 *         Pfade nie dispatcht -> jeder Klick aus einer Werbemail fiel in den
 *         SPA-Fallback (app.php): HTTP 200 App-Shell statt 302 auf die
 *         Anmeldeseite. Folge: Empfaenger landeten nie auf
 *         glulando.de/optinpilot/partner/ und `wlc_recipients.clicks` blieb
 *         plattformweit auf 0 (431 versendete Mails, 228 Oeffnungen,
 *         0 Klicks — Stand 18.08.2026). Gleiche Bug-Klasse wie v3.25
 *         (/resources/), v3.45 (/tool/) und v3.50 (/zugang).
 *         Statischer Pfad -> exakter Vergleich, keine Kollision.
 *         Liegt NACH der Tenant-Resolution (Mail-Links zeigen auf
 *         community.glulando.de), der Controller loest Kampagne, Ziel und
 *         Empfaenger aber selbst ueber den Token auf.
 * v3.54 13.08.2026: (1) /partner und /magnodesign leiten 301 auf
 *         /partnerprogramm/. Die alte Seite (views/affiliate-partner.php)
 *         war inhaltlich abgelaufen: Launch-Countdown auf 31.05.2026,
 *         30 % Provision, "477 € pro Käufer", Lifetime-Verknappung — alles
 *         überholt durch /partnerprogramm (45 %, drei Produkte, Anmeldung
 *         mit Einwilligung). Die View bleibt im Repo, wird aber nicht mehr
 *         ausgeliefert.
 *         (2) Der /r/{dsid}-Block leitete fest auf community.glulando.de/
 *         register. /partnerprogramm verspricht dem Partner aber den
 *         kostenlosen Workshop als Einstieg — der Traffic landete im
 *         falschen Funnel. Ziel kommt jetzt aus
 *         platform_settings.partner_ref_target (Fallback
 *         https://glulando.de/optinpilot/) und bekommt die Kennung als
 *         ?aff= mit, damit der Workshop sie bei der Anmeldung dauerhaft
 *         verankern kann. Alte Ziele bleiben erreichbar:
 *         ?a=1 → app.glulando.de/signup, ?c=1 → community/register.
 *         Dieser Block liegt vor dem Router — routes-partner-ref.php greift
 *         auf glulando.de daher nie; beide Stellen sind jetzt identisch.
 * v3.53 13.08.2026: STARTSEITE = WORKSHOP-ANMELDESEITE. "/" rendert jetzt
 *         public/workshop/index.php (Glulando KI-Community, Dark Mode).
 *         Bewusst require statt Redirect: die Seite wird unter der Root-URL
 *         selbst ausgeliefert, canonical/og:url stehen dort auf
 *         https://glulando.de/. Die Plattform-Startseite (home.php) bleibt
 *         unter /plattform, /workshop/ bleibt als Zweit-URL erreichbar
 *         (Verzeichnis, wird vor index.php ausgeliefert).
 *         /founders leitet wieder auf /plattform.
 * v3.52 13.08.2026: Root-Redirect aus v3.51 auf /optinpilot entfernt, "/"
 *         rendert home.php, /plattform als Alias. (Durch v3.53 abgeloest,
 *         /plattform bleibt bestehen.) + Leerer $path wird auf '/'
 *         normalisiert.
 * v3.51 13.08.2026: (rueckgaengig durch v3.52) "/" leitete 302 auf
 *         /optinpilot, home.php lag nur unter /plattform.
 * v3.50 06.08.2026: + Public Dispatch fuer /zugang (Magic-Link-Login der
 *         Workshop-Teilnehmer, WsfJoinController::start, routes-wsf.php).
 *         Route war im Router registriert, wurde aber fuer Nicht-/api/-Pfade
 *         nie dispatcht -> fiel in den SPA-Fallback (app.php), Antwort war
 *         HTTP 200 App-Shell statt Redirect. Gleiche Bug-Klasse wie
 *         v3.25/v3.43/v3.45. Statischer Pfad -> exakter Vergleich.
 *         Liegt NACH der Tenant-Resolution (Subdomain-Kontext), der
 *         Controller loest die Webapp aber selbst ueber die Registrierung auf.
 * v3.49 02.08.2026: + /setup Marketing-Route (Done-For-You Sales Page:
 *         Komplett-Einrichtung 2.500EUR einmalig inkl. 1. Jahr Lizenz,
 *         danach 99EUR/Monat Betreuung. Ziel: Terminbuchung auf
 *         community.glulando.de/termin/d4y-gespraech). Ergaenzt in
 *         $marketingMap. View: views/marketing/setup.php (standalone,
 *         ohne Nav/Mega-Menue — reine Ad-Landingpage).
 * v3.48 23.07.2026: + Public Dispatch fuer /danke/kuehlschrank-check (DS24
 *         Thank-You-URL nach Kauf des Kuehlschrank-Checks,
 *         FridgeScanThankYouController::show, routes-fridge-thanks.php).
 *         Analog zu /danke/feature/ etc. — ohne diesen Block fiele die
 *         Danke-Seite in den SPA-Fallback (app.php) -> Redirect /login.
 * v3.47 21.07.2026: + Consent-Gate Dispatch fuer /mitglied/consent
 *         (GET consentPage / POST doConsent, PlatformMemberAreaController
 *         v1.15). Eingefuegt im Mitglied-Block VOR POST /login + GET
 *         /mitglied. Holt AGB/Datenschutz/KI-Einwilligung einmalig beim
 *         ersten Login der /mitglied-DS24-Kaeufer (audience='mitglied')
 *         ein — diese durchlaufen kein /join-Consent-Gate.
 * v3.46 18.07.2026: + Public Dispatch fuer /danke/tool/{id} (DS24 Thank-
 *         You-URL nach Tool-Kauf, ToolSalesController::thankYou,
 *         routes-tools.php v1.5). Analog zu /danke/space/ etc.
 * v3.45 18.07.2026: + Public Dispatch fuer /tool/{id} (KI-generierte Mini-
 *         Tools, ToolGeneratorController::renderPublic, routes-public.php
 *         v6.2). Vorher fiel /tool/{id} in den SPA-Fallback (app.php) ->
 *         rote "Seite nicht gefunden" im Space-Tool-Overlay-iframe
 *         (member-space-tools.js). Gleiche Bug-Klasse wie v3.25/v3.43.
 * v3.44 09.07.2026: + /optinpilot Marketing-Route (Optin Pilot Sales-Page:
 *         Leadgen + Empfehlungsmarketing, 14-Tage-Test -> 299EUR/Jahr zzgl.
 *         MwSt., Community-Zugang). Ergaenzt in $marketingMap. View:
 *         views/marketing/optinpilot.php (Sale-Design, Nav/Footer aus).
 * v3.43 08.07.2026: + Public Dispatch fuer /termin/{slug} (Terminbuchung /
 *         Calendly-Clone, routes-booking.php). Vorher fiel /termin/... in
 *         den SPA-Fallback (app.php) -> Fehlerseite. Storno-Link laeuft
 *         bereits ueber /api/v1/booking/cancel/{token} (API-Dispatch).
 * v3.42 02.07.2026: /p/{slug} rendert jetzt auch builder_pages (KI Page-
 *         Builder). Fallback-Reihenfolge im bestehenden /p/-Block:
 *         1) landing_pages (legacy) 2) builder_pages via
 *         BuilderRenderService. Vorher fiel /p/{slug} ohne landing_pages-
 *         Treffer in den SPA-Fallback -> "Seite nicht gefunden".
 * v3.41 02.07.2026: + /affiliate Marketing-Route (MemberPilot Affiliate-Promo-
 *         Seite: DS24-ID -> Promolink /memberpilot#aff=ID&cam=KEY + fertige
 *         Promo-Mails). Ergaenzt in $marketingMap. View:
 *         views/marketing/affiliate.php.
 * v3.40 29.06.2026: FIX /uploads/ Passthrough — Voice-Dateien unter
 *         /uploads/voice/ werden jetzt als audio/* MIME ausgeliefert
 *         (vorher pauschal video/webm). Ein <audio>-Element konnte .webm
 *         mit Content-Type video/webm auf Mobile (Android/iOS) nicht
 *         abspielen -> Support-Sprachnachrichten "nicht anhoerbar".
 *         Pfad /uploads/voice/ + ext webm|ogg|mp4|m4a -> audio/...
 * v3.39 28.06.2026: + /webinar Marketing-Route (Webinar-Optin-Landingpage,
 *         Lead-Funnel -> Webinarraum). Ergaenzt in $marketingMap.
 *         View: views/marketing/webinar.php (Nav/Footer ausgeblendet,
 *         webinar-embed.js Optin-Slot).
 * v3.38 25.06.2026: + Mitglied Gratis-Kurs-Freischaltung: POST
 *         /mitglied/kurs/{slug}/freischalten (enrollFreeCourse) — eingefuegt
 *         im Mitglied-Block NACH /info und VOR /lernen/{id} bzw. der
 *         Uebersicht /kurs/{slug} (spezifisch vor allgemein). Legt fuer
 *         kostenlose Kurse (price 0, kein DS24, keine Punkte) ein aktives
 *         course_enrollment an und leitet in die Kurs-Uebersicht.
 * v3.37 25.06.2026: + Mitglied-To-Do-Board: GET /mitglied/todos (Kanban-View),
 *         POST /mitglied/todos (anlegen), PATCH|DELETE /mitglied/todos/{id}
 *         (Status/Titel/Sortierung bzw. loeschen). JSON-CRUD via
 *         PlatformMemberAreaController (todoBoard/Create/Update/Delete).
 *         Eingefuegt im Mitglied-Block VOR /kurs/{slug}. Tabelle member_todos.
 * v3.36 25.06.2026: Mitglied-Kurs-Routing umgestellt: /mitglied/kurs/{slug}
 *         ist jetzt die KURS-UEBERSICHT (courseOverview, Module/Lektionen mit
 *         Fortschrittsringen + Coach-Sidebar). Der Player liegt unter
 *         /mitglied/kurs/{slug}/lernen (coursePlayer) bzw. /lernen/{lessonId}
 *         (Player ab bestimmter Lektion). Reihenfolge: /info -> /lernen/{id}
 *         -> /lernen -> {slug} (spezifisch vor allgemein).
 * v3.35 12.06.2026: SSR-Webinar-Dispatch matcht jetzt /webinarraum/{slug}/...
 *         ALS HAUPT-URL zusaetzlich zum bestehenden /w/{slug}/... (Alias).
 *         Regex erweitert: ^/(?:w|webinarraum)/. Controller-Logik unveraendert
 *         (WebinarLandingController::page + WebinarFunnelController::live/
 *         replay/danke). Wiederherstellung nach Lite-Cleanup der Controller.
 * v3.34 12.06.2026: + /memberpilot Marketing-Route (MemberPilot Verschenk-
 *         Sales-Page, WP-Plugin 0€ Lead-Magnet, DS24 700807). Ergänzt in
 *         $marketingMap. View: views/marketing/memberpilot.php.
 * v3.33 30.05.2026: + Mitglied-Passwort-Reset (SSR): GET/POST
 *         /mitglied/passwort-vergessen (forgotPage/doForgot) + GET/POST
 *         /mitglied/reset (resetPage/doReset). Eingefuegt im Mitglied-Block
 *         VOR der allgemeinen GET /mitglied-Route. Exakte Pfade, keine
 *         Kollision mit /mitglied/kurs/{slug}-Regex. Nutzt bestehende
 *         password_resets-Tabelle + MailService. Reset-Link -> /mitglied/reset.
 * v3.32 30.05.2026: + Route /mitglied/kurs/{slug}/info (courseInfo,
 *         Mini-Verkaufsseite fuer noch nicht gekaufte Kurse) — eingefuegt
 *         VOR der Player-Route /kurs/{slug}, damit der Player-Regex den
 *         /info-Pfad nicht schluckt (spezifisch vor allgemein).
 * v3.31 30.05.2026: + Mitglied-Fortschritt POST /mitglied/lektion/{id}/complete
 *         (markLesson, JSON) ergaenzt — vor Player-Route. Cookie-JWT-Auth.
 * v3.30 30.05.2026: + Mitgliederbereich Dispatch fuer /mitglied/* via
 *         PlatformMemberAreaController (SSR, nur glulando.de-Host). Tenant-
 *         loser Login + Kursliste + Player fuer DS24-Marktplatz-Kaeufer ohne
 *         Community. Liegt im Marketing-Host-Block, daher vor Tenant-
 *         Resolution — analog Ratgeber/Community-Layer. Routen-Reihenfolge:
 *         Player (/kurs/{slug}) vor /kurse vor /logout vor POST /login vor
 *         GET /mitglied. Eigener Cookie-JWT (gl_member), noindex.
 * v3.29 26.05.2026: + Public Community Layer Dispatch fuer /c/{tenant} und
 *         /c/{tenant}/{id}-{slug} via CommunityPublicController (SSR, nur
 *         glulando.de-Host, oeffentliches read-only Schaufenster der Tenant-
 *         Communities). Liegt im Marketing-Host-Block, daher vor Tenant-
 *         Resolution — analog zum Ratgeber-Block. Post-
 *         Regex (mit /{id}) zuerst, dann Hub. Indexierung pro Community via
 *         webapps.public_indexable (robots) gesteuert.
 * v3.28 23.05.2026: + /sitemap.xml und /robots.txt Dispatch via
 *         SitemapController (dynamisch aus seo_pages status='live'). Liegt im
 *         Marketing-Host-Block (glulando.de), direkt vor dem Ratgeber-Block.
 *         Sitemap enthaelt Kern-Seiten + Silo-Hubs + alle live Ratgeber-Seiten.
 * v3.27 23.05.2026: + SEO-Ratgeber Dispatch fuer /ratgeber/ , /ratgeber/{silo}/
 *         und /ratgeber/{silo}/{slug} via RatgeberController (SSR, nur
 *         glulando.de-Host, status='live'). Delegiert komplett an den
 *         Controller — keine Logik in index.php. Liegt im Marketing-Host-
 *         Block, daher vor Tenant-Resolution. Programmatic-SEO-Leadgen.
 * v3.26 22.05.2026: + Tenant-Subdomain Dispatch fuer /legal/{type}
 *         (impressum|datenschutz|agb|widerrufsbelehrung) via
 *         LegalPageController (SSR, tenant-eigene legal_pages + globaler
 *         Fallback). Plattform-Hosts werden weiterhin oben ueber $legalMap
 *         (statische Views) bedient. Fix: Footer-Links der Join-/Public-Pages
 *         zeigten auf /legal/{type}; auf Subdomains fiel das in den
 *         SPA-Fallback (app.php) -> Redirect /login. Betrifft alle Boxen.
 * v3.25 22.05.2026: + Public Dispatch fuer /resources/{id} (PDF/HTML-Vorschau,
 *         is_public=1). Route war im Router registriert, wurde aber fuer
 *         Nicht-/api/-Pfade nie dispatcht -> fiel in SPA-Fallback (app.php)
 *         -> rote "Seite nicht gefunden". Analog zu /danke/-Bloecken.
 * v3.24 20.05.2026: + Public Dispatch fuer /plugin/danke/{slug} (DS24
 *         Thank-You-URL fuer WordPress-Plugin-Kaeufe).
 * v3.23 18.05.2026: + Public Dispatch fuer /danke/slots/{pack} (DS24
 *         Thank-You-URL fuer Community-Slot-Pakete — Produkte
 *         690165/690166/690168). Analog zu /danke/space/, /danke/feature/
 *         und /kurs/danke/. Vorher fiel /danke/slots/5 in den SPA-Fallback
 *         (app.php), der ohne Auth zur /login weiterleitete.
 * v3.22 17.05.2026: + /sale Marketing-Route (KI-Verkaufsmaschine Sales-Page,
 *         post-launch, einmal 599€). Ergänzt in $marketingMap.
 * v3.21 13.05.2026: + Public Danke-Seite nach DS24-Kurs- oder Bundle-Kauf
 *         (/kurs/danke/{slug}, analog zu /danke/space/ und /danke/feature/).
 * v3.20 12.05.2026: + /legal/widerrufsbelehrung im legalMap.
 * v3.19 12.05.2026: + Public Dispatch fuer /danke/feature/{feature_key}.
 * v3.18 10.05.2026: + /testimonials Public Page (Marketing-Domain only).
 * v3.17 10.05.2026: + /ref/{code} host-agnostischer Affiliate-Klick-Redirect.
 * v3.16 09.05.2026: + Public Dispatch fuer /danke/space/{slug}.
 * v3.15 05.05.2026: + /unsubscribe Standalone-Endpoint.
 * v3.14: FIX Legal-Pages Tenant-Routing.
 * v3.13: Lite Cleanup — /signup ist nur auf app.glulando.de gültig.
 */

// GLOBALER ERROR HANDLER
set_error_handler(function($errno, $errstr, $errfile, $errline) {
    $msg = date('Y-m-d H:i:s') . " ERROR [{$errno}]: {$errstr} in {$errfile}:{$errline}\n";
    file_put_contents(__DIR__ . '/../storage/logs/php-error.log', $msg, FILE_APPEND);
});

set_exception_handler(function($e) {
    $msg = date('Y-m-d H:i:s') . " EXCEPTION: " . $e->getMessage() . " in " . $e->getFile() . ":" . $e->getLine() . "\n" . $e->getTraceAsString() . "\n";
    file_put_contents(__DIR__ . '/../storage/logs/php-error.log', $msg, FILE_APPEND);
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: application/json');
    }
    echo json_encode(['success' => false, 'message' => 'Serverfehler: ' . $e->getMessage()]);
});

require_once __DIR__ . '/../vendor/autoload.php';

// ══════════════════════════════════════════════════════════════════
// LAZY-CRON HOOK
// ══════════════════════════════════════════════════════════════════
register_shutdown_function(function() {
    try {
        if (function_exists('fastcgi_finish_request')) {
            @fastcgi_finish_request();
        }
        \Glulando\Services\LazyCronService::tickIfDue();
    } catch (\Throwable $e) {
        error_log('[LazyCron Hook] ' . $e->getMessage());
    }
});

if (file_exists(__DIR__ . '/../.env')) {
    $envLines = file(__DIR__ . '/../.env', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($envLines as $line) {
        if (str_starts_with(trim($line), '#')) continue;
        if (str_contains($line, '=')) putenv(trim($line));
    }
}

date_default_timezone_set('Europe/Berlin');

if (getenv('APP_DEBUG') === 'true') {
    error_reporting(E_ALL); ini_set('display_errors', '1');
} else {
    error_reporting(E_ALL); ini_set('display_errors', '0'); ini_set('log_errors', '1');
    ini_set('error_log', __DIR__ . '/../storage/logs/php-error.log');
}

$params = [];
$cors = new \Glulando\Middleware\CorsMiddleware();
$cors->handle($params);

$uri = $_SERVER['REQUEST_URI'] ?? '/';
$requestPath = parse_url($uri, PHP_URL_PATH);

// ── /uploads/ Passthrough ─────────────────────────────────────────
if (str_starts_with($requestPath, '/uploads/')) {
    $filePath = __DIR__ . $requestPath;
    $realBase = realpath(__DIR__) . DIRECTORY_SEPARATOR . 'uploads';
    $realFile = realpath($filePath);
    if ($realFile && str_starts_with($realFile, $realBase) && is_file($realFile)) {
        $ext = strtolower(pathinfo($realFile, PATHINFO_EXTENSION));
        $mimes = ['jpg'=>'image/jpeg','jpeg'=>'image/jpeg','png'=>'image/png','gif'=>'image/gif','webp'=>'image/webp','mp3'=>'audio/mpeg','ogg'=>'audio/ogg','wav'=>'audio/wav','mp4'=>'video/mp4','mov'=>'video/quicktime','webm'=>'video/webm','m4v'=>'video/x-m4v','m4a'=>'audio/mp4','pdf'=>'application/pdf'];
        $mime = $mimes[$ext] ?? 'application/octet-stream';
        // v3.40: Sprachnachrichten liegen unter /uploads/voice/ und sind reine
        // Audio-Container. Als audio/* ausliefern, sonst spielt <audio> sie auf
        // Mobile (Android/iOS) nicht ab (video/webm -> kein Audio-Decoder).
        if (str_starts_with($requestPath, '/uploads/voice/')) {
            $audioMimes = ['webm'=>'audio/webm','ogg'=>'audio/ogg','mp4'=>'audio/mp4','m4a'=>'audio/mp4','wav'=>'audio/wav','mp3'=>'audio/mpeg'];
            if (isset($audioMimes[$ext])) $mime = $audioMimes[$ext];
        }
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . filesize($realFile));
        header('Accept-Ranges: bytes');
        header('Cache-Control: public, max-age=2592000');
        header('X-Content-Type-Options: nosniff');
        readfile($realFile);
        exit;
    }
    http_response_code(404); exit;
}

// ══════════════════════════════════════════════════════════════════
// UNSUBSCRIBE Standalone
// ══════════════════════════════════════════════════════════════════
if ($requestPath === '/unsubscribe') {
    (new \Glulando\Controllers\UnsubscribeController())->show([]);
    exit;
}

// LEGAL PAGES — Plattform-Default-HTMLs NUR auf Plattform-Hosts.
$_legalHost = strtolower($_SERVER['HTTP_HOST'] ?? '');
if (str_contains($_legalHost, ':')) { $_legalHost = explode(':', $_legalHost)[0]; }
$_platformHosts = ['glulando.de', 'www.glulando.de', 'app.glulando.de', 'community.glulando.de'];
$legalMap = [
    '/legal/impressum'         => 'legal-impressum.php',
    '/legal/datenschutz'       => 'legal-datenschutz.php',
    '/legal/agb'               => 'legal-agb.php',
    '/legal/widerrufsbelehrung'=> 'legal-widerrufsbelehrung.php',
];
if (in_array($_legalHost, $_platformHosts, true) && isset($legalMap[$requestPath])) {
    require __DIR__ . '/views/' . $legalMap[$requestPath]; exit;
}

// SUBDOMAIN-ROUTING
$host = strtolower($_SERVER['HTTP_HOST'] ?? '');
$path = $requestPath;
if (str_contains($host, ':')) { $host = explode(':', $host)[0]; }

// ══════════════════════════════════════════════════════════════════
// REFERRAL CLICK (host-agnostisch)
// ══════════════════════════════════════════════════════════════════
if (preg_match('#^/ref/([a-zA-Z0-9_\-]{3,100})$#', $path, $refMatch)) {
    try {
        (new \Glulando\Controllers\AffiliateController())->trackClick($refMatch[1]);
    } catch (\Throwable $e) {
        error_log('[Referral] trackClick failed for "' . $refMatch[1] . '": ' . $e->getMessage());
        header('Location: https://' . $host . '/register?ref=' . urlencode($refMatch[1]), true, 302);
    }
    exit;
}

// ══════════════════════════════════════════════════════════════════
// v3.56 — QUIZ-LANDINGPAGES (host-agnostisch, vor dem Wartungsmodus)
// /q/{slug}            → Quiz-Seite mit Footer (Meta-Hinweis, Rechtliches)
// /q/{slug}/teilnahme  → erzeugte Teilnahmebedingungen
// Der Slug ist ueber alle Konten eindeutig (ar_forms.quiz_slug).
// ══════════════════════════════════════════════════════════════════
if (preg_match('#^/q/([a-z0-9][a-z0-9\-]{1,62}[a-z0-9])(/teilnahme)?/?$#', $path, $qMatch)) {
    try {
        $qc = new \Glulando\Controllers\ArFormRenderController();
        if (!empty($qMatch[2])) { $qc->quizTerms($qMatch[1]); } else { $qc->quizPage($qMatch[1]); }
        exit;
    } catch (\Throwable $e) {
        error_log('[QuizPage] ' . $e->getMessage());
    }
}

// ══════════════════════════════════════════════════════════════════
// HTML-WARTUNGSMODUS — NUR für Marketing-Domain (glulando.de)
// ══════════════════════════════════════════════════════════════════
if (($host === 'glulando.de' || $host === 'www.glulando.de')
    && !str_starts_with($path, '/api/')
    && !str_starts_with($path, '/uploads/')) {
    try {
        $db = \Glulando\Core\Database::getInstance();
        $m = $db->queryOne("SELECT `value` FROM platform_settings WHERE `key` = 'maintenance_mode'");
        if ($m && $m->value === 'true') {
            require __DIR__ . '/views/maintenance.php';
            exit;
        }
    } catch (\Throwable $e) {
        error_log('[Maintenance Check] ' . $e->getMessage());
    }
}

if (($host === 'glulando.de' || $host === 'www.glulando.de') && str_starts_with($path, '/admin')) {
    header('Location: https://app.glulando.de' . $uri, true, 301); exit;
}
if (($host === 'glulando.de' || $host === 'www.glulando.de') && str_starts_with($path, '/superadmin')) {
    header('Location: https://app.glulando.de' . $uri, true, 301); exit;
}
if (($host === 'glulando.de' || $host === 'www.glulando.de') && str_starts_with($path, '/dashboard')) {
    header('Location: https://community.glulando.de' . $uri, true, 301); exit;
}
if (($host === 'glulando.de' || $host === 'www.glulando.de') && $path === '/login') {
    header('Location: https://app.glulando.de/login', true, 301); exit;
}
if ($host === 'app.glulando.de' && ($path === '/' || $path === '')) {
    header('Location: /login', true, 302); exit;
}
if ($host === 'app.glulando.de' && $path === '/admin/login') {
    header('Location: /login', true, 301); exit;
}
if ($host === 'app.glulando.de' && in_array($path, ['/admin/signup', '/signup'])) {
    require __DIR__ . '/views/admin-signup.php'; exit;
}

// ══════════════════════════════════════════════════════════════════
// LITE: /signup ist nur auf app.glulando.de gültig.
// ══════════════════════════════════════════════════════════════════
if ($host !== 'app.glulando.de' && in_array($path, ['/signup', '/admin/signup'])) {
    header('Location: https://app.glulando.de/signup', true, 301); exit;
}

// ══════════════════════════════════════════════════════════════════
// v3.54 — PARTNER PAGE: alte Seite abgeloest.
// views/affiliate-partner.php ist inhaltlich abgelaufen (Launch 05/2026,
// 30 % Provision, 477-EUR-Claim). /partnerprogramm ist die aktuelle Seite
// mit 45 %, drei Produkten und Anmeldung inkl. Einwilligung.
// ══════════════════════════════════════════════════════════════════
if (($host === 'glulando.de' || $host === 'www.glulando.de')
    && in_array($path, ['/partner', '/partner/', '/magnodesign', '/magnodesign/'], true)) {
    header('Location: https://glulando.de/partnerprogramm/', true, 301); exit;
}

// ══════════════════════════════════════════════════════════════════
// v3.18 — TESTIMONIALS Public Page (nur Marketing-Domain glulando.de)
// ══════════════════════════════════════════════════════════════════
if (($host === 'glulando.de' || $host === 'www.glulando.de') && $path === '/testimonials') {
    require __DIR__ . '/views/testimonials.php'; exit;
}

// ══════════════════════════════════════════════════════════════════
// PARTNER REFERRAL — /r/{dsid}
// v3.54: Standard-Ziel ist der Workshop-Funnel (pflegbar ueber
// platform_settings.partner_ref_target). Die Kennung geht als ?aff= mit,
// damit die Workshop-Anmeldung sie dauerhaft am Kontakt verankert.
// ?a=1 -> Coach-Signup, ?c=1 -> Community-Registrierung.
// ══════════════════════════════════════════════════════════════════
if (($host === 'glulando.de' || $host === 'www.glulando.de')
    && preg_match('#^/r/([a-zA-Z0-9_\-]{3,100})$#', $path, $rMatch)) {
    $dsid = (new \Glulando\Services\PartnerReferralService())->validateAndTrackClick($rMatch[1]);
    if (!$dsid) { header('Location: https://glulando.de/', true, 302); exit; }

    $isAdminFlow     = !empty($_GET['a']) || !empty($_GET['admin']);
    $isCommunityFlow = !empty($_GET['c']) || !empty($_GET['community']);

    if ($isAdminFlow) {
        $target = 'https://app.glulando.de/signup?ref=' . urlencode($dsid);
    } elseif ($isCommunityFlow) {
        $target = 'https://community.glulando.de/register?ref=' . urlencode($dsid);
    } else {
        $refBase = 'https://glulando.de/optinpilot/';
        try {
            $rt = \Glulando\Core\Database::getInstance()->queryOne(
                "SELECT `value` FROM platform_settings WHERE `key` = 'partner_ref_target' LIMIT 1"
            );
            $rtVal = trim((string)($rt->value ?? ''));
            if ($rtVal !== '' && preg_match('#^https://#i', $rtVal)) { $refBase = $rtVal; }
        } catch (\Throwable $e) {
            error_log('[PartnerRef] Ziel-Lookup: ' . $e->getMessage());
        }
        $target = $refBase . (str_contains($refBase, '?') ? '&' : '?') . 'aff=' . urlencode($dsid);
    }

    foreach (['utm_source','utm_medium','utm_campaign'] as $utm) {
        if (!empty($_GET[$utm])) {
            $target .= (str_contains($target, '?') ? '&' : '?') . $utm . '=' . urlencode((string)$_GET[$utm]);
        }
    }
    header('Location: ' . $target, true, 302); exit;
}

// ══════════════════════════════════════════════════════════════════
// v3.27/v3.28 — SEO-RATGEBER + SITEMAP (nur Marketing-Domain glulando.de)
// /sitemap.xml , /robots.txt , /ratgeber/ , /ratgeber/{silo}/ ,
// /ratgeber/{silo}/{slug}. Delegiert komplett an Controller (SSR).
// Liegt im Marketing-Host-Block (host-fest), daher vor Tenant-Resolution.
// ══════════════════════════════════════════════════════════════════
if ($host === 'glulando.de' || $host === 'www.glulando.de') {
    if ($path === '/sitemap.xml') {
        try { (new \Glulando\Controllers\SitemapController())->xml(); exit; }
        catch (\Throwable $e) { error_log('[Sitemap] ' . $e->getMessage()); }
    }
    if ($path === '/robots.txt') {
        try { (new \Glulando\Controllers\SitemapController())->robots(); exit; }
        catch (\Throwable $e) { error_log('[Robots] ' . $e->getMessage()); }
    }
    if ($path === '/ratgeber' || $path === '/ratgeber/') {
        try { (new \Glulando\Controllers\RatgeberController())->index(); exit; }
        catch (\Throwable $e) { error_log('[Ratgeber index] ' . $e->getMessage()); }
    }
    if (preg_match('#^/ratgeber/([a-z0-9][a-z0-9\-]{1,80})/([a-z0-9][a-z0-9\-]{1,180})$#i', $path, $rgM)) {
        try { (new \Glulando\Controllers\RatgeberController())->page(strtolower($rgM[1]), strtolower($rgM[2])); exit; }
        catch (\Throwable $e) { error_log('[Ratgeber page] ' . $e->getMessage()); }
    }
    if (preg_match('#^/ratgeber/([a-z0-9][a-z0-9\-]{1,80})/?$#i', $path, $rgS)) {
        try { (new \Glulando\Controllers\RatgeberController())->silo(strtolower($rgS[1])); exit; }
        catch (\Throwable $e) { error_log('[Ratgeber silo] ' . $e->getMessage()); }
    }
}

// ══════════════════════════════════════════════════════════════════
// v3.29 — PUBLIC COMMUNITY LAYER (nur Marketing-Domain glulando.de)
// /c/{tenant}              → Community-Hub (SSR, read-only)
// /c/{tenant}/{id}-{slug}  → einzelner oeffentlicher Post (SSR, Soft-Wall)
// Delegiert komplett an CommunityPublicController. Liegt im Marketing-Host-
// Block (host-fest), daher vor Tenant-Resolution — analog Ratgeber. Post-
// Regex (mit /{id}) zuerst, dann Hub. Indexierung pro Community via
// webapps.public_indexable (robots) gesteuert.
// ══════════════════════════════════════════════════════════════════
if ($host === 'glulando.de' || $host === 'www.glulando.de') {
    if (preg_match('#^/c/([a-z0-9][a-z0-9\-]{1,100})/([0-9]+)(?:-[a-z0-9\-]*)?$#i', $path, $cM)) {
        try { (new \Glulando\Controllers\CommunityPublicController())->post(strtolower($cM[1]), (int)$cM[2]); exit; }
        catch (\Throwable $e) { error_log('[CommunityPublic post] ' . $e->getMessage()); }
    }
    if (preg_match('#^/c/([a-z0-9][a-z0-9\-]{1,100})/?$#i', $path, $cS)) {
        try { (new \Glulando\Controllers\CommunityPublicController())->hub(strtolower($cS[1])); exit; }
        catch (\Throwable $e) { error_log('[CommunityPublic hub] ' . $e->getMessage()); }
    }
}

// ══════════════════════════════════════════════════════════════════
// v3.30–v3.38 — MITGLIEDERBEREICH (nur Marketing-Domain glulando.de)
// Tenant-loser Login + Kursbereich fuer DS24-Marktplatz-Kaeufer ohne
// Community. Delegiert komplett an PlatformMemberAreaController (SSR).
// Liegt im Marketing-Host-Block (host-fest), daher vor Tenant-Resolution.
// Reihenfolge: lektion/{id}/complete (POST) -> todos/{id} -> todos ->
// /info -> /freischalten (POST) -> /lernen/{id} -> /lernen ->
// Uebersicht ({slug}) -> /kurse -> /logout -> Passwort-Reset (exakt) ->
// Consent (exakt) -> POST /login -> GET /mitglied.
// ══════════════════════════════════════════════════════════════════
if ($host === 'glulando.de' || $host === 'www.glulando.de') {
    if (preg_match('#^/mitglied/lektion/([0-9]+)/complete$#', $path, $mL)
        && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        try { (new \Glulando\Controllers\PlatformMemberAreaController())->markLesson((int)$mL[1]); exit; }
        catch (\Throwable $e) { error_log('[Mitglied markLesson] ' . $e->getMessage()); }
    }
    // v3.37: To-Do-Board — /todos/{id} (PATCH/DELETE) zuerst, dann /todos (GET/POST)
    if (preg_match('#^/mitglied/todos/([0-9]+)$#', $path, $mTd)) {
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        try {
            $ctrl = new \Glulando\Controllers\PlatformMemberAreaController();
            if ($method === 'DELETE') { $ctrl->todoDelete((int)$mTd[1]); }
            else { $ctrl->todoUpdate((int)$mTd[1]); } // PATCH/POST
            exit;
        } catch (\Throwable $e) { error_log('[Mitglied todoUpdate] ' . $e->getMessage()); }
    }
    if ($path === '/mitglied/todos') {
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        try {
            $ctrl = new \Glulando\Controllers\PlatformMemberAreaController();
            if ($method === 'POST') { $ctrl->todoCreate(); }
            else { $ctrl->todoBoard(); }
            exit;
        } catch (\Throwable $e) { error_log('[Mitglied todos] ' . $e->getMessage()); }
    }
    if (preg_match('#^/mitglied/kurs/([a-z0-9][a-z0-9\-]{0,200})/info$#i', $path, $mI)) {
        try { (new \Glulando\Controllers\PlatformMemberAreaController())->courseInfo(strtolower($mI[1])); exit; }
        catch (\Throwable $e) { error_log('[Mitglied courseInfo] ' . $e->getMessage()); }
    }
    // v3.38: Gratis-Kurs freischalten (POST) — spezifisch, vor /lernen + Uebersicht
    if (preg_match('#^/mitglied/kurs/([a-z0-9][a-z0-9\-]{0,200})/freischalten$#i', $path, $mFr)
        && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        try { (new \Glulando\Controllers\PlatformMemberAreaController())->enrollFreeCourse(strtolower($mFr[1])); exit; }
        catch (\Throwable $e) { error_log('[Mitglied enrollFree] ' . $e->getMessage()); }
    }
    // v3.36: Player ab bestimmter Lektion — /lernen/{lessonId} (spezifisch zuerst)
    if (preg_match('#^/mitglied/kurs/([a-z0-9][a-z0-9\-]{0,200})/lernen/([0-9]+)$#i', $path, $mLn)) {
        try { (new \Glulando\Controllers\PlatformMemberAreaController())->coursePlayer(strtolower($mLn[1]), (int)$mLn[2]); exit; }
        catch (\Throwable $e) { error_log('[Mitglied player lesson] ' . $e->getMessage()); }
    }
    // v3.36: Player — /lernen
    if (preg_match('#^/mitglied/kurs/([a-z0-9][a-z0-9\-]{0,200})/lernen$#i', $path, $mLp)) {
        try { (new \Glulando\Controllers\PlatformMemberAreaController())->coursePlayer(strtolower($mLp[1])); exit; }
        catch (\Throwable $e) { error_log('[Mitglied player] ' . $e->getMessage()); }
    }
    // v3.36: Kurs-Uebersicht (Default fuer /kurs/{slug}) — Module/Lektionen
    if (preg_match('#^/mitglied/kurs/([a-z0-9][a-z0-9\-]{0,200})$#i', $path, $mK)) {
        try { (new \Glulando\Controllers\PlatformMemberAreaController())->courseOverview(strtolower($mK[1])); exit; }
        catch (\Throwable $e) { error_log('[Mitglied overview] ' . $e->getMessage()); }
    }
    if ($path === '/mitglied/kurse') {
        try { (new \Glulando\Controllers\PlatformMemberAreaController())->courseList(); exit; }
        catch (\Throwable $e) { error_log('[Mitglied kurse] ' . $e->getMessage()); }
    }
    if ($path === '/mitglied/logout') {
        try { (new \Glulando\Controllers\PlatformMemberAreaController())->logout(); exit; }
        catch (\Throwable $e) { error_log('[Mitglied logout] ' . $e->getMessage()); }
    }
    // v3.33: Passwort vergessen (exakte Pfade, vor POST /login + GET /mitglied)
    if ($path === '/mitglied/passwort-vergessen') {
        try {
            $ctrl = new \Glulando\Controllers\PlatformMemberAreaController();
            if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') { $ctrl->doForgot(); }
            else { $ctrl->forgotPage(); }
            exit;
        } catch (\Throwable $e) { error_log('[Mitglied forgot] ' . $e->getMessage()); }
    }
    if ($path === '/mitglied/reset') {
        try {
            $ctrl = new \Glulando\Controllers\PlatformMemberAreaController();
            if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') { $ctrl->doReset(); }
            else { $ctrl->resetPage(); }
            exit;
        } catch (\Throwable $e) { error_log('[Mitglied reset] ' . $e->getMessage()); }
    }
    // v3.47: Consent-Gate (exakte Pfade, vor POST /login + GET /mitglied)
    if ($path === '/mitglied/consent') {
        try {
            $ctrl = new \Glulando\Controllers\PlatformMemberAreaController();
            if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') { $ctrl->doConsent(); }
            else { $ctrl->consentPage(); }
            exit;
        } catch (\Throwable $e) { error_log('[Mitglied consent] ' . $e->getMessage()); }
    }
    if ($path === '/mitglied/login' && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        try { (new \Glulando\Controllers\PlatformMemberAreaController())->doLogin(); exit; }
        catch (\Throwable $e) { error_log('[Mitglied login] ' . $e->getMessage()); }
    }
    if ($path === '/mitglied' || $path === '/mitglied/' || $path === '/mitglied/login') {
        try { (new \Glulando\Controllers\PlatformMemberAreaController())->loginPage(); exit; }
        catch (\Throwable $e) { error_log('[Mitglied login-page] ' . $e->getMessage()); }
    }
}

// MARKETING-PAGES auf glulando.de
if ($host === 'glulando.de' || $host === 'www.glulando.de') {
    // v3.52: Leerer Pfad auf '/' normalisieren.
    if ($path === '') { $path = '/'; }

    // v3.53: STARTSEITE = Workshop-Anmeldeseite (public/workshop/index.php).
    // Bewusst require statt Redirect — die Seite wird unter der Root-URL
    // selbst ausgeliefert (canonical/og:url dort auf https://glulando.de/).
    // /workshop/ bleibt als Zweit-URL erreichbar (Verzeichnis, greift schon
    // vor index.php). Muss VOR $marketingMap stehen.
    if ($path === '/') {
        header('Cache-Control: public, max-age=300, s-maxage=600');
        header('Vary: Accept-Encoding');
        require __DIR__ . '/workshop/index.php';
        exit;
    }

    $marketingMap = [
        '/plattform'   => 'home.php',   // Plattform-Startseite (ehem. "/")
        '/features'    => 'features.php',
        '/preise'      => 'pricing.php',
        '/ki-coach'    => 'ki-coach.php',
        '/demo'        => 'demo.php',
        '/setup'       => 'setup.php',
        '/sale'        => 'sale.php',
        '/optinpilot'  => 'optinpilot.php',
        '/webinar'     => 'webinar.php',
        '/memberpilot' => 'memberpilot.php',
        '/affiliate'   => 'affiliate.php',
    ];
    if (isset($marketingMap[$path])) {
        header('Cache-Control: public, max-age=300, s-maxage=600');
        header('Vary: Accept-Encoding');
        require __DIR__ . '/views/marketing/' . $marketingMap[$path];
        exit;
    }
    if ($path === '/founders') {
        header('Location: https://glulando.de/plattform', true, 301); exit;
    }
    if (preg_match('#^/features/([a-z0-9][a-z0-9\-]{1,80})$#i', $path, $fMatch)) {
        header('Cache-Control: public, max-age=300, s-maxage=600');
        header('Vary: Accept-Encoding');
        $GLOBALS['feature_slug'] = strtolower($fMatch[1]);
        require __DIR__ . '/views/marketing/feature.php';
        exit;
    }
}

// Tenant Resolution
$tenant = new \Glulando\Middleware\TenantMiddleware();
$tenant->handle($params);

if ($requestPath === '/verify-email') {
    require __DIR__ . '/views/verify-email.php'; exit;
}

// ══════════════════════════════════════════════════════════════════
// v3.26: LEGAL PAGES auf TENANT-SUBDOMAINS (SSR)
// Plattform-Hosts wurden oben via $legalMap (statische Views) bedient und
// haben bereits exit gemacht. Hier greifen nur Tenant-Subdomains: tenant-
// eigene Rechtstexte aus legal_pages (Fallback: globale Plattform-Texte).
// webapp_id ist nach Tenant-Resolution gesetzt. Ohne diesen Block fiel
// /legal/{type} in den SPA-Fallback (app.php) -> Redirect /login.
// ══════════════════════════════════════════════════════════════════
if (preg_match('#^/legal/(impressum|datenschutz|agb|widerrufsbelehrung)$#', $requestPath, $lMatch)) {
    try { (new \Glulando\Controllers\LegalPageController())->show(['type' => $lMatch[1]]); exit; }
    catch (\Throwable $e) { error_log('[Legal SSR] ' . $e->getMessage()); }
}

// SEO Public Landing Pages
if (preg_match('#^/p/([a-z0-9][a-z0-9\-]*)$#i', $requestPath, $slugMatch)) {
    try {
        $db = \Glulando\Core\Database::getInstance();
        $wid = $GLOBALS['webapp_id'] ?? 0;
        $page = $db->queryOne("SELECT * FROM landing_pages WHERE slug = ? AND webapp_id = ? AND status = 'published'", [$slugMatch[1], $wid]);
        if ($page && !empty($page->body_html)) {
            $db->execute("UPDATE landing_pages SET view_count = view_count + 1 WHERE id = ?", [$page->id]);
            $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
            $baseUrl = $protocol . '://' . ($_SERVER['HTTP_HOST'] ?? 'glulando.de');
            $seoMeta = \Glulando\Services\SeoService::landingPageMeta($page, $baseUrl);
            header('Content-Type: text/html; charset=UTF-8');
            header('Cache-Control: public, max-age=300, s-maxage=600');
            header('Vary: Accept-Encoding');
            require __DIR__ . '/views/seo-page.php'; exit;
        }
    } catch (\Throwable $e) { error_log("SEO page error: " . $e->getMessage()); }

    // v3.42: Builder-Pages (KI Page-Builder) — Fallback nach landing_pages.
    // Vorher fiel /p/{slug} ohne landing_pages-Treffer in den SPA-Fallback
    // -> "Seite nicht gefunden". Rendert Block-JSON serverseitig.
    try {
        $db  = \Glulando\Core\Database::getInstance();
        $wid = (int)($GLOBALS['webapp_id'] ?? 0);
        $bp  = $db->queryOne(
            "SELECT p.id, p.title, p.blocks_json, p.meta_title, p.meta_description,
                    w.primary_color
               FROM builder_pages p
               JOIN webapps w ON w.id = p.webapp_id
              WHERE p.slug = ? AND p.webapp_id = ? AND p.status = 'published'
              LIMIT 1",
            [strtolower($slugMatch[1]), $wid]
        );
        if ($bp) {
            $db->execute("UPDATE builder_pages SET views = views + 1 WHERE id = ?", [(int)$bp->id]);
            $blocks = json_decode((string)($bp->blocks_json ?: '[]'), true);
            if (!is_array($blocks)) $blocks = [];
            $svc = new \Glulando\Services\BuilderRenderService(
                (string)($bp->primary_color ?: '#10B981'), (int)$bp->id
            );
            header('Content-Type: text/html; charset=utf-8');
            echo $svc->render([
                'title'            => (string)$bp->title,
                'meta_title'       => (string)($bp->meta_title ?? ''),
                'meta_description' => (string)($bp->meta_description ?? ''),
            ], $blocks);
            exit;
        }
    } catch (\Throwable $e) { error_log('[BuilderPage SSR] ' . $e->getMessage()); }
}

// ══════════════════════════════════════════════════════════════════
// SSR WEBINAR — Haupt-URL /webinarraum/{slug}/... + Alias /w/{slug}/...
// v3.35: Regex matcht beide Praefixe. Sub: live|replay|danke, sonst Landing.
// webapp_id ist nach Tenant-Resolution gesetzt → Query filtert pro Tenant.
// ══════════════════════════════════════════════════════════════════
if (preg_match('#^/(?:w|webinarraum)/([a-z0-9][a-z0-9\-]*)(/.*)?$#i', $requestPath, $wMatch)) {
    try {
        $slug = $wMatch[1]; $sub = trim($wMatch[2] ?? '', '/');
        $db = \Glulando\Core\Database::getInstance();
        $wid = $GLOBALS['webapp_id'] ?? 0;
        $webinar = $db->queryOne("SELECT w.id FROM webinars w WHERE w.slug = ? AND w.webapp_id = ? AND w.status != 'ended' LIMIT 1", [$slug, $wid]);
        if ($webinar) {
            if ($sub === 'live') (new \Glulando\Controllers\WebinarFunnelController())->live($slug);
            elseif ($sub === 'replay') (new \Glulando\Controllers\WebinarFunnelController())->replay($slug);
            elseif ($sub === 'danke') (new \Glulando\Controllers\WebinarFunnelController())->danke($slug);
            else (new \Glulando\Controllers\WebinarLandingController())->page($slug);
            exit;
        }
    } catch (\Throwable $e) { error_log("Webinar SSR error: " . $e->getMessage()); }
}

if ($requestPath === '/join') {
    try { (new \Glulando\Controllers\JoinController())->show([]); exit; }
    catch (\Throwable $e) { error_log("Join page error: " . $e->getMessage()); }
}

// Router (API only)
$router = new \Glulando\Core\Router();
$registerRoutes = require __DIR__ . '/../src/routes/api.php';
$registerRoutes($router);

$method = $_SERVER['REQUEST_METHOD'];

// Public Danke-Seite nach DS24-Space-Kauf
if (preg_match('#^/danke/space/[a-z0-9][a-z0-9\-_]*$#i', $requestPath)) {
    $router->dispatch($method, $uri); exit;
}

// v3.19: Public Danke-Seite nach DS24-Feature-Kauf
if (preg_match('#^/danke/feature/[a-z0-9][a-z0-9\-_]*$#i', $requestPath)) {
    $router->dispatch($method, $uri); exit;
}

// v3.48: Public Danke-Seite nach DS24-Kauf des Kuehlschrank-Checks.
// Route in routes-fridge-thanks.php (FridgeScanThankYouController::show).
// Statischer Pfad -> exakter Vergleich, keine Kollision mit /danke/{typ}/.
if ($requestPath === '/danke/kuehlschrank-check') {
    $router->dispatch($method, $uri); exit;
}

// v3.21: Public Danke-Seite nach DS24-Kurs- oder Bundle-Kauf
if (preg_match('#^/kurs/danke/[a-z0-9][a-z0-9\-_]*$#i', $requestPath)) {
    $router->dispatch($method, $uri); exit;
}

// v3.23: Public Danke-Seite nach DS24-Community-Slot-Paket-Kauf
if (preg_match('#^/danke/slots/[0-9]+$#i', $requestPath)) {
    $router->dispatch($method, $uri); exit;
}

// v3.24: Public Danke-Seite nach DS24-WP-Plugin-Kauf
if (preg_match('#^/plugin/danke/[a-z0-9][a-z0-9\-_]*$#i', $requestPath)) {
    $router->dispatch($method, $uri); exit;
}

// v3.25: Public Resource-Vorschau (PDF/HTML, is_public=1).
// Ohne diesen Block faellt /resources/{id} in den SPA-Fallback (rote 404).
if (preg_match('#^/resources/[0-9]+$#', $requestPath)) {
    $router->dispatch($method, $uri); exit;
}

// v3.43: Public Buchungsseite /termin/{slug} (Terminbuchung / Calendly-Clone).
// Route ist in routes-booking.php registriert; ohne diesen Block fiel
// /termin/... in den SPA-Fallback (app.php) -> Fehlerseite. webapp_id ist
// nach Tenant-Resolution gesetzt (Subdomain-basiert).
if (preg_match('#^/termin/[a-z0-9][a-z0-9\-]*$#i', $requestPath)) {
    $router->dispatch($method, $uri); exit;
}

// v3.45: Public Tool-Viewer /tool/{id} (KI-generierte Mini-Tools).
// Route ist in routes-public.php registriert (ToolGeneratorController::
// renderPublic); ohne diesen Block fiel /tool/{id} in den SPA-Fallback
// (app.php) -> rote "Seite nicht gefunden" im Space-Tool-Overlay-iframe
// (member-space-tools.js).
if (preg_match('#^/tool/[0-9]+$#', $requestPath)) {
    $router->dispatch($method, $uri); exit;
}

// v3.46: Public Danke-Seite nach DS24-Tool-Kauf (routes-tools.php v1.5,
// ToolSalesController::thankYou). Analog zu /danke/space/ etc.
if (preg_match('#^/danke/tool/[0-9]+$#', $requestPath)) {
    $router->dispatch($method, $uri); exit;
}

// v3.50: Magic-Link-Login der Workshop-Teilnehmer (/zugang?t=…&to=…).
// Route in routes-wsf.php (WsfJoinController::start). Ohne diesen Block
// fiel /zugang in den SPA-Fallback -> HTTP 200 App-Shell statt Redirect,
// der Teilnehmer waere nie eingeloggt worden. Statischer Pfad.
if ($requestPath === '/zugang') {
    $router->dispatch($method, $uri); exit;
}

// v3.55: Klick-Weiterleitung der Lead-Mail-Kampagnen (/wlc/go?t=…).
// Route in routes-wsf.php (WlcGoController::go). Ohne diesen Block fiel
// jeder Klick aus einer Werbemail in den SPA-Fallback -> App-Shell statt
// 302 auf die Anmeldeseite, und wlc_recipients.clicks blieb auf 0.
// Statischer Pfad -> exakter Vergleich.
if ($requestPath === '/wlc/go') {
    $router->dispatch($method, $uri); exit;
}

if (str_starts_with($uri, '/api/')) {
    $router->dispatch($method, $uri); exit;
}

// Static Assets
$ext = pathinfo($requestPath, PATHINFO_EXTENSION);
if (in_array($ext, ['css','js','png','jpg','jpeg','svg','ico','woff2','woff','ttf','map'])) {
    return false;
}

// SPA Fallback
require __DIR__ . '/views/app.php';
