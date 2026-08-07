<?php
/**
 * glulando.de — Member DSGVO Audit Controller v1.1 (Lite)
 * Erzeugt eine printbare HTML-Seite mit allen DSGVO-Nachweisen
 * (Registrierung, IP, Consents, Login-Historie). Browser kann "Als PDF speichern".
 *
 * v1.1: Consent-Tabelle vollstaendig. Bisher fehlten im PDF vier im System
 *       protokollierte Consent-Typen (withdrawal_waiver, health_nutrition,
 *       health_diary, course_disclaimer) — sie erschienen nur als roher
 *       ENUM-String ohne Klartext-Label. Ausserdem werden jetzt ref_id/
 *       ref_label geladen und angezeigt, damit bei objektbezogenen Consents
 *       nachweisbar ist, WORAUF sich die Erklaerung bezog (z.B. welcher Kurs).
 *       ref_label ist eine Momentaufnahme des Titels und bleibt auch nach
 *       Umbenennung oder Loeschung des Kurses gueltig.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class MemberAuditController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /** GET /admin/members/{id}/audit-pdf — printbare HTML-Seite */
    public function auditPdf(array $params = []): void
    {
        $tenantId = $GLOBALS['tenant_id'] ?? 0;
        $webappId = $GLOBALS['webapp_id'] ?? 0;
        $id = (int)($params['id'] ?? 0);

        $user = $this->db->queryOne(
            "SELECT id, email, name, first_name, last_name, created_at,
                    registration_ip, tos_accepted_at, email_verified_at, last_login_at, access_level
             FROM users WHERE id = ? AND tenant_id = ? AND role IN ('member','free') LIMIT 1",
            [$id, $tenantId]
        );
        if (!$user) {
            http_response_code(404);
            echo 'Mitglied nicht gefunden.';
            return;
        }

        // v1.1: ref_id + ref_label ergaenzt — ohne sie ist bei kursbezogenen
        // Consents nicht nachweisbar, auf welchen Kurs sie sich bezogen.
        $consents = $this->db->query(
            "SELECT consent_type, ref_id, ref_label, version, action, ip_address, user_agent, created_at
             FROM consent_log WHERE user_id = ? ORDER BY created_at ASC",
            [$id]
        ) ?: [];

        $logins = $this->db->query(
            "SELECT ip_address, user_agent, created_at, last_activity
             FROM sessions WHERE user_id = ? ORDER BY created_at DESC LIMIT 20",
            [$id]
        ) ?: [];

        // Tenant-Branding fuer Header
        $tenant = $this->db->queryOne(
            "SELECT name, subdomain FROM tenants WHERE id = ? LIMIT 1",
            [$tenantId]
        );

        $name = trim(($user->first_name ?? '') . ' ' . ($user->last_name ?? '')) ?: ($user->name ?? $user->email);
        $genAt = date('d.m.Y H:i:s');
        $tenantName = $tenant->name ?? 'Community';

        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: private, no-store');

        $consentLabels = [
            'tos' => 'Allgemeine Geschäftsbedingungen (AGB)',
            'datenschutz' => 'Datenschutzerklärung',
            'avv' => 'Auftragsverarbeitungsvertrag (AVV)',
            'marketing_email' => 'Marketing-E-Mails',
            'cookie_analytics' => 'Cookies: Analytics',
            'cookie_marketing' => 'Cookies: Marketing',
            'ai_disclosure' => 'KI-Hinweis (EU AI Act Art. 50)',
            'ai_profiling' => 'KI-Tracking / Profiling',
            'push' => 'Push-Benachrichtigungen',
            // v1.1: bisher fehlend — erschienen nur als roher ENUM-Wert.
            'withdrawal_waiver' => 'Widerrufsverzicht (§ 356 Abs. 5 BGB)',
            'health_nutrition' => 'Ernährungsdaten (Art. 9 DSGVO)',
            'health_diary' => 'Erfolgs-Tagebuch / Gesundheitsdaten (Art. 9 DSGVO)',
            'course_disclaimer' => 'Gesundheits-Hinweis vor Kursstart (Kenntnisnahme)',
        ];

        echo $this->renderHtml($user, $name, $consents, $logins, $tenantName, $genAt, $consentLabels);
    }

    private function renderHtml(object $u, string $name, array $consents, array $logins, string $tenantName, string $genAt, array $labels): string
    {
        $esc = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
        $fmt = function($d) {
            if (!$d) return '–';
            try { return (new \DateTime($d))->format('d.m.Y H:i:s'); }
            catch (\Exception $e) { return $esc($d); }
        };

        // Consent-Rows
        $consentHtml = '';
        if (empty($consents)) {
            $consentHtml = '<tr><td colspan="5" class="empty">Keine dokumentierten Einwilligungen.</td></tr>';
        } else {
            foreach ($consents as $c) {
                $label = $labels[$c->consent_type] ?? $c->consent_type;
                // v1.1: Bezugsobjekt (z.B. Kurstitel) als Zusatzzeile, damit die
                // Erklaerung eindeutig zuordenbar bleibt.
                $refLine = '';
                $ref = $c->ref_label ?? null;
                if (!$ref && !empty($c->ref_id)) {
                    $ref = '#' . $c->ref_id;
                }
                if ($ref) {
                    $refLine = '<div class="ref">Bezug: ' . $esc($ref) . '</div>';
                }
                // Kenntnisnahmen sind keine widerrufbaren Einwilligungen —
                // im Nachweis darf das nicht vermischt werden.
                $isNotice = $c->consent_type === 'course_disclaimer';
                $actionCls = $c->action === 'accepted' ? 'ok' : 'no';
                if ($c->action === 'accepted') {
                    $actionText = $isNotice ? '✓ Zur Kenntnis genommen' : '✓ Akzeptiert';
                } else {
                    $actionText = '✗ Widerrufen';
                }
                $consentHtml .= '<tr>'
                    . '<td>' . $esc($label) . $refLine . '</td>'
                    . '<td class="' . $actionCls . '">' . $actionText . '</td>'
                    . '<td>' . $fmt($c->created_at) . '</td>'
                    . '<td class="mono">' . $esc($c->ip_address ?: '–') . '</td>'
                    . '<td>' . $esc($c->version) . '</td>'
                    . '</tr>';
            }
        }

        // Login-Rows
        $loginHtml = '';
        if (empty($logins)) {
            $loginHtml = '<tr><td colspan="3" class="empty">Keine Login-Sessions dokumentiert.</td></tr>';
        } else {
            foreach ($logins as $l) {
                $ua = $l->user_agent ? $this->shortUa($l->user_agent) : '–';
                $loginHtml .= '<tr>'
                    . '<td>' . $fmt($l->created_at) . '</td>'
                    . '<td class="mono">' . $esc($l->ip_address ?: '–') . '</td>'
                    . '<td class="ua">' . $esc($ua) . '</td>'
                    . '</tr>';
            }
        }

        $title = 'DSGVO-Nachweis · ' . $esc($name);
        $accessLevel = strtoupper($esc($u->access_level ?: 'free'));

        return <<<HTML
<!DOCTYPE html>
<html lang="de"><head>
<meta charset="utf-8">
<title>{$title}</title>
<style>
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:-apple-system,Segoe UI,Roboto,sans-serif;color:#1e293b;background:#fff;padding:32px;line-height:1.5;font-size:13px}
.no-print{position:fixed;top:16px;right:16px;display:flex;gap:8px;z-index:100}
.no-print button{padding:10px 18px;border:none;border-radius:8px;font-size:13px;font-weight:600;cursor:pointer;font-family:inherit}
.btn-print{background:#6366f1;color:#fff}
.btn-close{background:#e2e8f0;color:#475569}
.head{border-bottom:3px solid #6366f1;padding-bottom:16px;margin-bottom:24px}
.head h1{font-size:20px;color:#6366f1;margin-bottom:6px}
.head .sub{font-size:12px;color:#64748b}
.section{margin-bottom:28px;page-break-inside:avoid}
.section h2{font-size:14px;color:#334155;border-bottom:1px solid #cbd5e1;padding-bottom:6px;margin-bottom:12px;text-transform:uppercase;letter-spacing:.5px}
.kv{display:grid;grid-template-columns:200px 1fr;gap:6px 16px;font-size:13px}
.kv dt{font-weight:600;color:#64748b}
.kv dd{color:#1e293b}
table{width:100%;border-collapse:collapse;font-size:12px}
th{background:#f1f5f9;text-align:left;padding:8px 10px;font-weight:600;color:#475569;border-bottom:2px solid #cbd5e1;font-size:11px;text-transform:uppercase;letter-spacing:.3px}
td{padding:8px 10px;border-bottom:1px solid #e2e8f0;vertical-align:top}
tr:last-child td{border-bottom:none}
.mono{font-family:Menlo,Consolas,monospace;font-size:11px;color:#64748b}
.ok{color:#16a34a;font-weight:600}
.no{color:#dc2626;font-weight:600}
.ref{font-size:11px;color:#64748b;margin-top:2px}
.empty{text-align:center;color:#94a3b8;font-style:italic;padding:14px 0!important}
.ua{font-size:11px;color:#64748b}
.foot{margin-top:32px;padding-top:14px;border-top:1px solid #cbd5e1;font-size:11px;color:#94a3b8;text-align:center}
.foot strong{color:#475569}
.badge{display:inline-block;padding:2px 8px;border-radius:6px;background:#dbeafe;color:#1e40af;font-size:10px;font-weight:600;text-transform:uppercase}
@media print{
  .no-print{display:none}
  body{padding:0;font-size:11px}
  .section{page-break-inside:avoid}
  th{background:#f1f5f9!important;-webkit-print-color-adjust:exact;print-color-adjust:exact}
}
@page{margin:18mm 14mm}
</style>
</head><body>

<div class="no-print">
  <button class="btn-print" onclick="window.print()">📄 Als PDF speichern / Drucken</button>
  <button class="btn-close" onclick="window.close()">Schließen</button>
</div>

<div class="head">
  <h1>🔒 DSGVO-Nachweis · Mitglieder-Dokumentation</h1>
  <div class="sub">Community: <strong>{$tenantName}</strong> · Erstellt am {$genAt}</div>
</div>

<div class="section">
  <h2>👤 Mitglied</h2>
  <dl class="kv">
    <dt>Name</dt><dd>{$esc($name)}</dd>
    <dt>E-Mail</dt><dd>{$esc($u->email)}</dd>
    <dt>Mitglieds-ID</dt><dd class="mono">{$esc($u->id)}</dd>
    <dt>Status</dt><dd><span class="badge">{$accessLevel}</span></dd>
  </dl>
</div>

<div class="section">
  <h2>📝 Registrierung</h2>
  <dl class="kv">
    <dt>Registriert am</dt><dd>{$fmt($u->created_at)}</dd>
    <dt>Registrierungs-IP</dt><dd class="mono">{$esc($u->registration_ip ?: '–')}</dd>
    <dt>E-Mail bestätigt</dt><dd>{$fmt($u->email_verified_at)}</dd>
    <dt>AGB akzeptiert (initial)</dt><dd>{$fmt($u->tos_accepted_at)}</dd>
    <dt>Letzter Login</dt><dd>{$fmt($u->last_login_at)}</dd>
  </dl>
</div>

<div class="section">
  <h2>✅ Einwilligungen & Kenntnisnahmen</h2>
  <table>
    <thead><tr>
      <th>Art der Erklärung</th>
      <th>Status</th>
      <th>Zeitpunkt</th>
      <th>IP-Adresse</th>
      <th>Version</th>
    </tr></thead>
    <tbody>{$consentHtml}</tbody>
  </table>
</div>

<div class="section">
  <h2>🔑 Login-Historie (letzte 20 Sessions)</h2>
  <table>
    <thead><tr>
      <th>Zeitpunkt</th>
      <th>IP-Adresse</th>
      <th>Browser / Gerät</th>
    </tr></thead>
    <tbody>{$loginHtml}</tbody>
  </table>
</div>

<div class="foot">
  <strong>Rechtlicher Hinweis:</strong> Dieses Dokument enthält die im System dokumentierten DSGVO-Nachweise zum oben genannten Mitglied.
  Es dient als Nachweis gemäß Art. 7 Abs. 1 DSGVO (Bedingungen für die Einwilligung), Art. 9 Abs. 2 lit. a DSGVO (ausdrückliche Einwilligung in die Verarbeitung von Gesundheitsdaten)
  sowie Art. 13/14 DSGVO (Informationspflichten). Kenntnisnahmen sind Aufklärungsnachweise und keine widerrufbaren Einwilligungen.<br>
  Erstellt: {$genAt} · {$tenantName}
</div>

<script>
// Auto-open print dialog after 400ms (User sees content first)
setTimeout(function(){ window.print(); }, 400);
</script>

</body></html>
HTML;
    }

    private function shortUa(string $ua): string
    {
        $ua = (string)$ua;
        // Browser
        $browser = '?';
        if (stripos($ua, 'Edg/') !== false) $browser = 'Edge';
        elseif (stripos($ua, 'Chrome/') !== false) $browser = 'Chrome';
        elseif (stripos($ua, 'Firefox/') !== false) $browser = 'Firefox';
        elseif (stripos($ua, 'Safari/') !== false) $browser = 'Safari';
        // OS
        $os = '?';
        if (stripos($ua, 'Windows') !== false) $os = 'Windows';
        elseif (stripos($ua, 'Mac OS X') !== false || stripos($ua, 'Macintosh') !== false) $os = 'macOS';
        elseif (stripos($ua, 'Android') !== false) $os = 'Android';
        elseif (stripos($ua, 'iPhone') !== false || stripos($ua, 'iPad') !== false) $os = 'iOS';
        elseif (stripos($ua, 'Linux') !== false) $os = 'Linux';
        return $browser . ' · ' . $os;
    }
}
