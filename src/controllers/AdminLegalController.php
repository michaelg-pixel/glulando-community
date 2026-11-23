<?php
/**
 * glulando — Admin Legal Download Controller v2.2
 *
 * v2.2: accept() schreibt user_agent direkt in contracts (DSGVO-Nachweis)
 * v2.1: + accept() — Admin akzeptiert AVV explizit (contracts + consent_log, idempotent)
 * v2.0: + avvView() — dynamisches AVV-HTML mit Admin-Daten (druckbar via Browser)
 * v1.0: Signatur-Nachweis + PDF-Download
 *
 * Routes:
 *   GET  /api/v1/admin/legal/status       Signierungs-Status
 *   POST /api/v1/admin/legal/accept       AVV explizit akzeptieren
 *   GET  /api/v1/admin/legal/avv-view     Dynamisches AVV-HTML (print-optimiert)
 *   GET  /api/v1/admin/legal/avv-pdf      Redirect auf statisches PDF (Fallback)
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class AdminLegalController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function status(array $params = []): void
    {
        $auth = $GLOBALS['auth_user'] ?? null;
        if (!$auth) { Response::error('Nicht autorisiert.', 401); return; }
        $user = $this->db->queryOne("SELECT tenant_id FROM users WHERE id = ?", [$auth->sub]);
        if (!$user) { Response::error('User nicht gefunden.', 404); return; }
        $tenantId = (int) $user->tenant_id;

        $tenant = $this->db->queryOne("SELECT id, name, tos_accepted_at, tos_version, contract_signed_at FROM tenants WHERE id = ?", [$tenantId]);
        $contracts = $this->db->query("SELECT id, type, version, signed_at, ip_address, user_agent, pdf_url, created_at FROM contracts WHERE tenant_id = ? ORDER BY created_at DESC", [$tenantId]);
        $avvConsent = $this->db->queryOne("SELECT created_at, ip_address, version FROM consent_log WHERE tenant_id = ? AND consent_type = 'avv' ORDER BY id DESC LIMIT 1", [$tenantId]);

        Response::success([
            'tenant' => [
                'id' => $tenant->id ?? null,
                'name' => $tenant->name ?? null,
                'tos_accepted_at' => $tenant->tos_accepted_at ?? null,
                'tos_version' => $tenant->tos_version ?? null,
                'contract_signed_at' => $tenant->contract_signed_at ?? null,
            ],
            'contracts' => $contracts,
            'avv_consent' => $avvConsent,
            'downloads' => [
                'avv_view' => '/api/v1/admin/legal/avv-view',
                'avv_text' => '/api/v1/legal/avv',
            ],
        ]);
    }

    /**
     * v2.2: Admin akzeptiert AVV (und AGB falls noch offen) explizit.
     * Idempotent — mehrfaches Aufrufen erzeugt keine Duplikate.
     * Schreibt in:
     *   - contracts (type='data_processing' + type='tos', INKL. user_agent)
     *   - consent_log (consent_type='avv')
     *   - tenants.contract_signed_at
     * Route: POST /api/v1/admin/legal/accept
     * Body:  { version?: '1.0' }
     */
    public function accept(array $params = []): void
    {
        $auth = $GLOBALS['auth_user'] ?? null;
        if (!$auth) { Response::error('Nicht autorisiert.', 401); return; }
        $userId = (int) $auth->sub;
        $user = $this->db->queryOne("SELECT tenant_id FROM users WHERE id = ?", [$userId]);
        if (!$user) { Response::error('User nicht gefunden.', 404); return; }
        $tenantId = (int) $user->tenant_id;

        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $version = trim((string)($input['version'] ?? '1.0'));
        if ($version === '') $version = '1.0';

        $ip = $_SERVER['REMOTE_ADDR'] ?? null;
        $ua = mb_substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 500);
        $now = date('Y-m-d H:i:s');

        // 1) AVV (data_processing) — nur anlegen wenn noch nicht vorhanden
        $existingAvv = $this->db->queryOne(
            "SELECT id FROM contracts WHERE tenant_id = ? AND type = 'data_processing' LIMIT 1",
            [$tenantId]
        );
        if (!$existingAvv) {
            $this->db->insert(
                "INSERT INTO contracts (tenant_id, type, version, signed_at, signed_by_user_id, ip_address, user_agent, created_at)
                 VALUES (?, 'data_processing', ?, ?, ?, ?, ?, ?)",
                [$tenantId, $version, $now, $userId, $ip, $ua, $now]
            );
        }

        // 2) AGB (tos) mit-signieren falls noch nicht vorhanden
        $existingTos = $this->db->queryOne(
            "SELECT id FROM contracts WHERE tenant_id = ? AND type = 'tos' LIMIT 1",
            [$tenantId]
        );
        if (!$existingTos) {
            $this->db->insert(
                "INSERT INTO contracts (tenant_id, type, version, signed_at, signed_by_user_id, ip_address, user_agent, created_at)
                 VALUES (?, 'tos', ?, ?, ?, ?, ?, ?)",
                [$tenantId, $version, $now, $userId, $ip, $ua, $now]
            );
        }

        // 3) consent_log — IMMER einen Eintrag schreiben (DSGVO-Audit-Trail)
        $this->db->insert(
            "INSERT INTO consent_log (user_id, tenant_id, consent_type, version, action, ip_address, user_agent)
             VALUES (?, ?, 'avv', ?, 'accepted', ?, ?)",
            [$userId, $tenantId, $version, $ip, $ua]
        );

        // 4) tenants.contract_signed_at setzen falls noch leer
        $this->db->execute(
            "UPDATE tenants SET contract_signed_at = COALESCE(contract_signed_at, ?) WHERE id = ?",
            [$now, $tenantId]
        );

        // 5) Audit-Log
        try {
            $this->db->insert(
                "INSERT INTO audit_log (admin_user_id, action, entity_type, entity_id, new_value, ip_address, created_at)
                 VALUES (?, 'avv_accepted', 'tenant', ?, ?, ?, NOW())",
                [$userId, $tenantId, json_encode(['version' => $version]), $ip]
            );
        } catch (\Throwable $e) { /* audit optional */ }

        Response::success([
            'accepted_at' => $now,
            'version' => $version,
            'tenant_id' => $tenantId,
            'already_signed' => (bool)$existingAvv,
        ], $existingAvv ? 'AVV war bereits signiert — Einwilligung neu protokolliert.' : 'AVV erfolgreich akzeptiert.');
    }

    /**
     * Dynamisches AVV-HTML — print-optimiert, Admin-Daten aus DB eingefüllt.
     * Admin öffnet in neuem Tab und speichert als PDF via Browser (Ctrl+P).
     */
    public function avvView(array $params = []): void
    {
        $auth = $GLOBALS['auth_user'] ?? null;
        if (!$auth) { Response::error('Nicht autorisiert.', 401); return; }
        $user = $this->db->queryOne("SELECT tenant_id FROM users WHERE id = ?", [$auth->sub]);
        if (!$user) { Response::error('User nicht gefunden.', 404); return; }

        $tenant = $this->db->queryOne(
            "SELECT t.id, t.name, t.subdomain, t.tos_accepted_at, t.tos_version, u.email as owner_email, u.first_name, u.last_name 
             FROM tenants t LEFT JOIN users u ON u.id = t.owner_user_id WHERE t.id = ?",
            [(int)$user->tenant_id]
        );

        $adminName = trim(($tenant->first_name ?? '') . ' ' . ($tenant->last_name ?? ''));
        $company = htmlspecialchars($tenant->name ?? '—', ENT_QUOTES, 'UTF-8');
        $subdomain = htmlspecialchars($tenant->subdomain ?? '—', ENT_QUOTES, 'UTF-8');
        $ownerEmail = htmlspecialchars($tenant->owner_email ?? '—', ENT_QUOTES, 'UTF-8');
        $adminName = htmlspecialchars($adminName ?: '—', ENT_QUOTES, 'UTF-8');
        $signedAt = $tenant->tos_accepted_at ? date('d.m.Y', strtotime($tenant->tos_accepted_at)) : 'offen';
        $version = htmlspecialchars($tenant->tos_version ?? '1.0', ENT_QUOTES, 'UTF-8');
        $today = date('d.m.Y');

        header('Content-Type: text/html; charset=utf-8');
        echo $this->renderAvvHtml($company, $subdomain, $adminName, $ownerEmail, $signedAt, $version, $today);
        exit;
    }

    private function renderAvvHtml(string $company, string $subdomain, string $admin, string $email, string $signedAt, string $version, string $today): string
    {
        // Mail-Dienstleister laut Betriebsart: eigener Server (Hetzner) oder Mailjet.
        $mailProcessor = \Glulando\Services\MailSmtpBridge::processorName();
        $mailProcessorSeat = \Glulando\Services\MailSmtpBridge::enabled() ? 'Deutschland (EU)' : 'Frankreich (EU)';
        return <<<HTML
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="utf-8">
<title>AVV — {$company} · glulando.de</title>
<style>
 @page { size: A4; margin: 20mm; }
 body { font-family: -apple-system, Arial, sans-serif; font-size: 11pt; line-height: 1.5; color: #1e293b; max-width: 800px; margin: 0 auto; padding: 24px; }
 h1 { font-size: 22pt; color: #1E40AF; margin: 0 0 8px; }
 h2 { font-size: 14pt; color: #1E40AF; margin-top: 24px; page-break-after: avoid; }
 h3 { font-size: 12pt; color: #374151; margin-top: 16px; }
 .subtitle { color: #64748b; font-style: italic; margin-bottom: 24px; }
 .parties { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; background: #f8fafc; border-radius: 6px; padding: 16px; margin: 16px 0; }
 .party { padding: 8px; }
 .party strong { display: block; margin-bottom: 6px; color: #1E40AF; }
 .meta { background: #eff6ff; border-left: 4px solid #1E40AF; padding: 12px 16px; margin: 16px 0; font-size: 10pt; }
 table { width: 100%; border-collapse: collapse; margin: 12px 0; font-size: 10pt; }
 th, td { border: 1px solid #cbd5e1; padding: 6px 10px; text-align: left; vertical-align: top; }
 th { background: #f1f5f9; font-weight: 600; }
 ul { margin: 8px 0; padding-left: 20px; }
 li { margin-bottom: 4px; }
 .sig { margin-top: 32px; display: grid; grid-template-columns: 1fr 1fr; gap: 24px; page-break-inside: avoid; }
 .sig-line { border-bottom: 1px solid #64748b; height: 40px; margin-bottom: 4px; }
 .sig small { color: #64748b; }
 .noprint { background: #fef3c7; border: 1px solid #f59e0b; border-radius: 8px; padding: 12px 16px; margin-bottom: 24px; font-size: 10pt; }
 .noprint button { background: #1E40AF; color: white; border: none; padding: 8px 16px; border-radius: 4px; cursor: pointer; margin-left: 8px; font-size: 10pt; }
 @media print { .noprint { display: none; } body { padding: 0; } }
 .page-break { page-break-before: always; }
</style>
</head>
<body>

<div class="noprint">
  📄 <strong>AVV-Vertrag</strong> — Zum Speichern als PDF: <kbd>Strg</kbd>+<kbd>P</kbd> → „Als PDF speichern"
  <button onclick="window.print()">🖨️ Drucken / PDF</button>
</div>

<h1>Vertrag zur Auftragsverarbeitung</h1>
<div class="subtitle">gemäß Art. 28 DSGVO · Version {$version}</div>

<h2>Vertragsparteien</h2>
<div class="parties">
  <div class="party">
    <strong>1. Verantwortlicher („Auftraggeber")</strong>
    Firma/Name: {$admin}<br>
    Community: {$company}<br>
    Plattform: {$subdomain}.glulando.de<br>
    E-Mail: {$email}
  </div>
  <div class="party">
    <strong>2. Auftragsverarbeiter („Glulando")</strong>
    Michael Gluska<br>
    Märkische Allee 198, 12679 Berlin<br>
    USt-IdNr.: DE255388694<br>
    E-Mail: datenschutz@glulando.de
  </div>
</div>

<div class="meta">
  <strong>Digitale Signatur-Nachweis:</strong> Dieser Vertrag wurde vom Auftraggeber am <strong>{$signedAt}</strong> mit Akzeptanz der Nutzungsbedingungen auf glulando.de digital angenommen (Version {$version}). Die Annahme ist im Glulando-System protokolliert (contracts + consent_log mit IP, User-Agent, Zeitstempel).
</div>

<h2>Präambel</h2>
<p>Der Auftraggeber betreibt über die SaaS-Plattform „Glulando" (glulando.de) eine White-Label-Community mit KI-Coaching, Kursen, Webinaren, Push-Nachrichten, SmartCRM und weiteren Diensten. Im Rahmen dieser Nutzung verarbeitet Glulando personenbezogene Daten der Endnutzer des Auftraggebers (Community-Mitglieder, Kunden, Interessenten). Dieser Vertrag regelt die Pflichten der Parteien nach Art. 28 DSGVO.</p>

<h2>§ 1 Gegenstand und Dauer der Verarbeitung</h2>
<p><strong>(1) Gegenstand:</strong> Bereitstellung der Glulando-Plattform inkl. Hosting, Speicherung und Verarbeitung der vom Auftraggeber oder seinen Endnutzern eingegebenen personenbezogenen Daten.</p>
<p><strong>(2) Art der Verarbeitung:</strong> Erheben, Erfassen, Organisieren, Speichern, Auslesen, Abfragen, Verwenden, Offenlegen, Verknüpfen, Einschränken, Löschen und Vernichten im Rahmen der Plattform-Funktionen.</p>
<p><strong>(3) Zweck:</strong> Betrieb der Community inkl. KI-Coaching, Kurs-Auslieferung, Push-Nachrichten, E-Mail-Kommunikation, Analytics, Support.</p>
<p><strong>(4) Dauer:</strong> Laufzeit des Hauptvertrags (Abo/Lifetime). Automatisches Ende bei Beendigung.</p>

<h2>§ 2 Art der Daten und Kategorien Betroffener</h2>
<p><strong>Betroffene Personen:</strong> Community-Mitglieder, Kunden/Interessenten/Leads, vom Auftraggeber angelegte Moderatoren, Teilnehmer an Webinaren/Kursen/Coachings.</p>
<p><strong>Verarbeitete Daten:</strong></p>
<ul>
  <li>Stammdaten: Name, E-Mail, Telefon (optional), Avatar</li>
  <li>Konto-Daten: Passwort-Hash (Argon2id), JWT-Tokens</li>
  <li>Nutzungsdaten: Logins, Klicks, Kurs-Fortschritt</li>
  <li>Kommunikationsdaten: Posts, Kommentare, Chat, Support-Tickets</li>
  <li>KI-Chat-Verläufe, Coach-Memory</li>
  <li>Push-Subscription (VAPID-Endpunkt, User-Agent)</li>
  <li>Zahlungsmetadaten (Stripe-ID, Digistore-Order — keine Kartendaten)</li>
  <li>IP-Adressen, Consent-Logs, Audit-Protokolle</li>
  <li>Vom Auftraggeber hochgeladene Dokumente (RAG-Wissensdatenbank)</li>
</ul>
<p><strong>Besondere Kategorien (Art. 9 DSGVO):</strong> Grundsätzlich nicht verarbeitet. Falls Endnutzer solche Daten freiwillig offenlegen (z.B. Gesundheits-Coaching), holt der Auftraggeber hierfür eigene Einwilligungen ein.</p>

<h2>§ 3 Pflichten des Auftraggebers</h2>
<p>Der Auftraggeber ist datenschutzrechtlich Verantwortlicher (Art. 4 Nr. 7 DSGVO) und verpflichtet sich insbesondere:</p>
<ul>
  <li>DSGVO-konforme Datenschutzerklärung auf seiner (Sub-)Domain bereitzustellen</li>
  <li>Rechtsgrundlagen für jede Verarbeitung sicherzustellen</li>
  <li>Für Push-Nachrichten ausdrückliche Einwilligungen einzuholen (Art. 6 Abs. 1 lit. a DSGVO)</li>
  <li>Mitglieder über KI-Systeme zu informieren (EU AI Act Art. 50)</li>
  <li>Sub-Auftragsverarbeiter von Glulando in eigener Datenschutzerklärung zu benennen</li>
  <li>Betroffenenrechte (Auskunft, Berichtigung, Löschung, Widerspruch, Datenübertragbarkeit) zu erfüllen</li>
</ul>

<h2>§ 4 Pflichten von Glulando</h2>
<p><strong>(1) Weisungsgebundenheit:</strong> Verarbeitung ausschließlich auf dokumentierte Weisung des Auftraggebers. Nutzung der Plattform-Funktionen und Admin-Konfigurationen gelten als Weisung.</p>
<p><strong>(2) Vertraulichkeit:</strong> Alle zur Verarbeitung befugten Personen unterliegen Vertraulichkeitsverpflichtung.</p>
<p><strong>(3) Sicherheit:</strong> Technische und organisatorische Maßnahmen gemäß Anlage 1.</p>
<p><strong>(4) Sub-AV:</strong> Einsatz gemäß § 6 und Anlage 2.</p>
<p><strong>(5) Unterstützung:</strong> Bei Wahrnehmung von Betroffenenrechten und Pflichten aus Art. 32–36 DSGVO.</p>
<p><strong>(6) Meldepflicht:</strong> Datenschutzverletzungen unverzüglich, spätestens binnen 48 Stunden nach Kenntnis.</p>
<p><strong>(7) Löschung/Rückgabe:</strong> Nach Vertragsende Rückgabe oder Löschung aller Daten, sofern nicht §§ 147 AO / 257 HGB entgegenstehen.</p>
<p><strong>(8) Nachweise:</strong> Bereitstellung aller erforderlichen Informationen für Art. 28-Nachweis.</p>

<h2>§ 5 Weisungsrecht</h2>
<p>Weisungen in Textform an datenschutz@glulando.de. Glulando informiert unverzüglich bei Verstoß gegen Datenschutzrecht und darf die Ausführung aussetzen.</p>

<h2>§ 6 Sub-Auftragsverarbeiter</h2>
<p><strong>(1)</strong> Der Auftraggeber stimmt dem Einsatz der in Anlage 2 aufgeführten Sub-AVs zu.</p>
<p><strong>(2) Änderungen:</strong> Vorlaufzeit mind. 14 Tage. Widerspruchsrecht aus wichtigem Grund.</p>
<p><strong>(3)</strong> Jeder Sub-AV wird vertraglich auf gleichwertige DSGVO-Pflichten verpflichtet.</p>
<p><strong>(4) Drittlandtransfers:</strong> Einhaltung Kapitel-V-DSGVO (SCCs, Zusatzmaßnahmen).</p>

<h2>§ 7 Kontrollrechte</h2>
<p>(1) Überprüfungsrecht des Auftraggebers. (2) Einsicht in Testate/Zertifizierungen (ISO 27001 Hostinger, Cloudflare). (3) Vor-Ort-Kontrollen mit 30 Tagen Vorankündigung, Kosten beim Auftraggeber (außer bei wesentlichen Mängeln).</p>

<h2>§ 8 Haftung</h2>
<p>(1) Haftung gemäß Art. 82 DSGVO. (2) Innenverhältnis nach Verantwortungsanteil. (3) Glulandos Haftung für einfache Fahrlässigkeit begrenzt auf Nutzungsentgelt der letzten 12 Monate; unbeschränkt bei Vorsatz, grober Fahrlässigkeit, Kardinalpflichten.</p>

<h2>§ 9 Schlussbestimmungen</h2>
<p>(1) Änderungen in Textform. (2) Salvatorische Klausel. (3) Deutsches Recht, UN-Kaufrecht ausgeschlossen. (4) Gerichtsstand Berlin (bei Kaufmann).</p>

<div class="sig">
  <div>
    <div class="sig-line"></div>
    <small>Ort, Datum</small><br><br>
    <div class="sig-line"></div>
    <small>Unterschrift Auftraggeber ({$admin})</small>
  </div>
  <div>
    <div class="sig-line"></div>
    <small>Berlin, {$today}</small><br><br>
    <div class="sig-line"></div>
    <small>Michael Gluska (Glulando)</small>
  </div>
</div>

<div class="page-break"></div>
<h2>Anlage 1 — Technische und organisatorische Maßnahmen (Art. 32 DSGVO)</h2>

<h3>1. Vertraulichkeit</h3>
<p><strong>Zutritt:</strong> ISO-27001-Rechenzentrum (Hostinger, EU). <strong>Zugang:</strong> SSH-Key-Only, Argon2id-Passwörter, JWT-Auth, Cloudflare WAF, Rate-Limiting. <strong>Zugriff:</strong> Multi-Tenant-Trennung pro tenant_id, rollenbasiertes Rechtesystem (SuperAdmin/Admin/Member), Audit-Log für Impersonierung. <strong>Trennungsgebot:</strong> Logische Isolation via tenant_id, wildcard SSL. <strong>Verschlüsselung:</strong> BYOK-API-Keys encrypted (api_key_enc), TLS 1.2+, DSGVO-Löschung via Anonymisierung.</p>

<h3>2. Integrität</h3>
<p><strong>Weitergabe:</strong> HTTPS via HSTS, Webhook-Signaturen (Stripe/Digistore). <strong>Eingabe:</strong> Audit-Log für alle privilegierten Aktionen (INSERT-only), Consent-Log mit IP/UA/Timestamp/Version.</p>

<h3>3. Verfügbarkeit</h3>
<p>Tägliche DB-Backups (14–30 Tage Retention), Bunny.net-CDN (EU-Edge, Georedundanz), Cloudflare DDoS-Schutz, UptimeRobot, interne Health-Checks. RTO &lt; 4h, RPO &lt; 24h.</p>

<h3>4. Verfahren zur Überprüfung</h3>
<p>Jährliche TOM-Überprüfung, Audit-Log-Monitoring, Sub-AV-Prüfung bei jeder Integration, Feature-Launch-Checkliste, Dependency-Scans.</p>

<div class="page-break"></div>
<h2>Anlage 2 — Sub-Auftragsverarbeiter</h2>
<p>Stand: {$today} · Der Auftraggeber stimmt dem Einsatz der folgenden Sub-AVs zu:</p>
<table>
  <thead><tr><th>Dienstleister</th><th>Zweck</th><th>Sitz</th><th>Rechtsgrundlage</th></tr></thead>
  <tbody>
    <tr><td>Hostinger Operations UAB</td><td>Hosting, VPS, DB, Backups</td><td>Litauen (EU)</td><td>EU-Transfer</td></tr>
    <tr><td>Cloudflare, Inc.</td><td>CDN, DNS, WAF, DDoS</td><td>USA / EU-Edges</td><td>SCCs + DPA, EU-DC</td></tr>
    <tr><td>BunnyWay d.o.o.</td><td>Video-Streaming, CDN</td><td>Slowenien (EU)</td><td>EU-Transfer</td></tr>
    <tr><td>{$mailProcessor}</td><td>E-Mails, Double Opt-in</td><td>{$mailProcessorSeat}</td><td>EU-Transfer</td></tr>
    <tr><td>Qdrant Solutions GmbH</td><td>Vektorsuche (RAG)</td><td>Deutschland (EU)</td><td>EU-Transfer</td></tr>
    <tr><td>Stripe Payments Europe Ltd.</td><td>Zahlungsabwicklung</td><td>Irland (EU) / USA</td><td>SCCs + DPA</td></tr>
    <tr><td>Digistore24 GmbH</td><td>Zahlung, Affiliate</td><td>Deutschland (EU)</td><td>EU-Transfer</td></tr>
    <tr><td>fal.ai, Inc.</td><td>KI-Bildgenerierung</td><td>USA</td><td>SCCs, Daten-Min.</td></tr>
    <tr><td>OpenAI Ireland Ltd. / LLC</td><td>LLM, TTS, Whisper (BYOK)</td><td>Irland / USA</td><td>SCCs + Kunden-API</td></tr>
    <tr><td>Anthropic PBC</td><td>LLM (BYOK)</td><td>USA</td><td>SCCs + Kunden-API</td></tr>
    <tr><td>ElevenLabs / Cartesia / Google</td><td>TTS (optional)</td><td>USA / EU</td><td>SCCs + Kunden-API</td></tr>
    <tr><td>Retell / Vapi / Bland</td><td>KI-Telefonie (optional)</td><td>USA</td><td>SCCs + Kunden-API</td></tr>
  </tbody>
</table>

<p><strong>BYOK-Modell:</strong> Für KI-, TTS- und Telefonie-Dienste hinterlegt der Auftraggeber eigene API-Keys. Glulando verschlüsselt die Keys und übermittelt Daten im Namen des Auftraggebers. Vertragsbeziehung zum KI-Anbieter besteht direkt zwischen Auftraggeber und Anbieter.</p>

<p><strong>Web-Push / VAPID:</strong> Auslieferung über Browser-Push-Server (Mozilla autopush, Google FCM, Apple APNs). Übermittelt werden nur: verschlüsselter Nachrichteninhalt, pseudonymer Endpunkt, Zustell-Metadaten.</p>

</body>
</html>
HTML;
    }

    public function avvPdf(array $params = []): void
    {
        $path = __DIR__ . '/../../public/assets/legal/avv-v1.0.pdf';
        if (!file_exists($path)) {
            header('Location: /api/v1/admin/legal/avv-view');
            exit;
        }
        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="AVV-Glulando-Art28-DSGVO.pdf"');
        header('Content-Length: ' . filesize($path));
        header('Cache-Control: private, max-age=3600');
        readfile($path);
        exit;
    }
}
