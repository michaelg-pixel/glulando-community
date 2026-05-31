<?php
/**
 * Leadtabo — Signup-Handler
 * Path: public/leadtabo/register.php
 *
 * Verarbeitet POST von /leadtabo/index.php. Wird vom Webserver DIREKT
 * ausgeliefert (.htaccess: existierende Files umgehen index.php), daher
 * lädt lib/db.php fallback-weise Autoload + .env selbst.
 *
 * Flow:
 *   1) Nur POST + Turnstile (graceful)
 *   2) Validierung (E-Mail, URL, Nische, Firmenname)
 *   3) Rate-Limit pro IP-Hash
 *   4) Lead upsert (idempotent via uniq_email)
 *   5) Consent (DOI) protokollieren
 *   6) Frühvogel-Slot atomar reservieren (best effort)
 *   7) DOI-Mail (verify_token) via Glulando MailService
 *   8) Redirect → /leadtabo/?status=ok  (PRG-Pattern)
 *
 * Version: 1.0
 */

require_once __DIR__ . '/lib/config.php';
require_once __DIR__ . '/lib/db.php';

use Leadtabo\Config;
use Leadtabo\Db;

// ── Helper: zurück zur Landingpage mit Status (PRG) ─────────────────
function lt_redirect(string $status, array $extra = []): void
{
    $q = array_merge(['status' => $status], $extra);
    header('Location: /leadtabo/?' . http_build_query($q), true, 303);
    exit;
}

// ── 1) Nur POST ─────────────────────────────────────────────────────
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    lt_redirect('method');
}

// ── Setup-Guard ─────────────────────────────────────────────────────
if (!Db::isInstalled()) {
    error_log('[Leadtabo register] Tabellen fehlen — setup.sql ausführen!');
    lt_redirect('error');
}

// ── 2) Turnstile (graceful: deaktiviert wenn kein Secret) ───────────
$ts = \Glulando\Services\TurnstileVerifier::verify(
    $_POST['cf-turnstile-response'] ?? null,
    $_SERVER['REMOTE_ADDR'] ?? null
);
if (!$ts['ok']) {
    Db::audit('lead.bot_blocked', ['reason' => $ts['reason'] ?? '?'], null, null, 'warn');
    lt_redirect('bot');
}

// ── 3) Eingaben säubern ─────────────────────────────────────────────
$email      = strtolower(trim((string)($_POST['email'] ?? '')));
$company    = trim((string)($_POST['company_name'] ?? ''));
$website    = trim((string)($_POST['website_url'] ?? ''));
$niche      = trim((string)($_POST['niche'] ?? ''));
$nicheOther = trim((string)($_POST['niche_other'] ?? ''));

$utmSource   = substr(trim((string)($_POST['utm_source'] ?? '')), 0, 64) ?: null;
$utmMedium   = substr(trim((string)($_POST['utm_medium'] ?? '')), 0, 64) ?: null;
$utmCampaign = substr(trim((string)($_POST['utm_campaign'] ?? '')), 0, 128) ?: null;
$adVariant   = substr(trim((string)($_POST['ad_variant'] ?? '')), 0, 64) ?: null;
$referrer    = substr((string)($_SERVER['HTTP_REFERER'] ?? ''), 0, 500) ?: null;
$userAgent   = substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 500) ?: null;

// ── 4) Validierung ──────────────────────────────────────────────────
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
    lt_redirect('email');
}
if ($company === '' || mb_strlen($company) > 190) {
    lt_redirect('company');
}
// URL normalisieren (https:// ergänzen wenn fehlt)
if ($website !== '' && !preg_match('#^https?://#i', $website)) {
    $website = 'https://' . $website;
}
if (!filter_var($website, FILTER_VALIDATE_URL) || strlen($website) > 255) {
    lt_redirect('website');
}
if (!Config::isValidNiche($niche)) {
    lt_redirect('niche');
}
if ($niche === '__other') {
    if ($nicheOther === '' || mb_strlen($nicheOther) > 190) {
        lt_redirect('niche');
    }
} else {
    $nicheOther = '';
}

$ipHash = Db::ipHash();

// ── 5) Rate-Limit pro IP (Signups/Stunde) ───────────────────────────
if ($ipHash) {
    try {
        $row = Db::queryOne(
            'SELECT COUNT(*) AS c FROM leadtabo_leads
             WHERE ip_hash = ? AND created_at > (NOW() - INTERVAL 1 HOUR)',
            [$ipHash]
        );
        if ((int)($row->c ?? 0) >= Config::RATELIMIT_SIGNUPS_PER_IP_PER_HOUR) {
            Db::audit('lead.ratelimited', [], null, null, 'warn');
            lt_redirect('ratelimit');
        }
    } catch (\Throwable $e) {
        error_log('[Leadtabo register] ratelimit check: ' . $e->getMessage());
    }
}

// ── 6) Lead upsert (idempotent: gleiche E-Mail aktualisiert) ────────
$verifyToken = bin2hex(random_bytes(32)); // 64 Hex-Zeichen

try {
    Db::execute(
        'INSERT INTO leadtabo_leads
            (email, company_name, website_url, niche, niche_other,
             verify_token, status, utm_source, utm_medium, utm_campaign,
             ad_variant, referrer, ip_hash, user_agent)
         VALUES (?, ?, ?, ?, ?, ?, "new", ?, ?, ?, ?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE
            company_name = VALUES(company_name),
            website_url  = VALUES(website_url),
            niche        = VALUES(niche),
            niche_other  = VALUES(niche_other),
            verify_token = VALUES(verify_token),
            utm_source   = VALUES(utm_source),
            utm_medium   = VALUES(utm_medium),
            utm_campaign = VALUES(utm_campaign),
            ad_variant   = VALUES(ad_variant),
            updated_at   = NOW()',
        [
            $email, $company, $website, $niche, ($nicheOther ?: null),
            $verifyToken, $utmSource, $utmMedium, $utmCampaign,
            $adVariant, $referrer, $ipHash, $userAgent,
        ]
    );
} catch (\Throwable $e) {
    error_log('[Leadtabo register] insert lead: ' . $e->getMessage());
    lt_redirect('error');
}

// Lead-ID holen (bei UPDATE liefert lastInsertId 0 → per SELECT nachziehen)
$leadRow = Db::queryOne('SELECT id, founder_slot FROM leadtabo_leads WHERE email = ?', [$email]);
$leadId  = (int)($leadRow->id ?? 0);

if ($leadId <= 0) {
    error_log('[Leadtabo register] leadId nicht ermittelbar für ' . $email);
    lt_redirect('error');
}

// ── 7) Consent protokollieren (DOI-Einwilligung) ────────────────────
try {
    Db::execute(
        'INSERT INTO leadtabo_consents (lead_id, consent_type, granted, ip_hash, evidence)
         VALUES (?, "doi_email", 1, ?, ?)',
        [
            $leadId,
            $ipHash,
            json_encode([
                'form'       => 'leadtabo_signup',
                'user_agent' => $userAgent,
                'ts'         => date('c'),
            ], JSON_UNESCAPED_UNICODE),
        ]
    );
} catch (\Throwable $e) {
    error_log('[Leadtabo register] consent: ' . $e->getMessage());
}

// ── 8) Frühvogel-Slot reservieren (best effort, nur wenn noch keiner) ─
$founderSlot = $leadRow->founder_slot ?? null;
if ($founderSlot === null) {
    $slot = Db::claimFounderSlot($leadId, null);
    if ($slot !== null) {
        $founderSlot = $slot;
        try {
            Db::execute(
                'UPDATE leadtabo_leads SET is_founder = 1, founder_slot = ? WHERE id = ?',
                [$slot, $leadId]
            );
        } catch (\Throwable $e) {
            error_log('[Leadtabo register] founder update: ' . $e->getMessage());
        }
    }
}

// ── 9) DOI-Mail senden (Glulando MailService) ───────────────────────
$verifyUrl = Config::APP_URL . '/verify.php?t=' . urlencode($verifyToken);
try {
    $mail = new \Glulando\Services\MailService();
    if ($mail->isConfigured()) {
        $mail->sendDoubleOptin($email, $company, $verifyUrl);
    } else {
        error_log('[Leadtabo register] Mailjet nicht konfiguriert — DOI übersprungen');
    }
} catch (\Throwable $e) {
    error_log('[Leadtabo register] mail: ' . $e->getMessage());
}

// ── 10) Audit + Erfolg ──────────────────────────────────────────────
Db::audit('lead.created', [
    'niche'        => $niche,
    'is_founder'   => $founderSlot !== null,
    'founder_slot' => $founderSlot,
    'utm_campaign' => $utmCampaign,
], null, $leadId);

lt_redirect('ok', $founderSlot !== null ? ['founder' => 1] : []);
