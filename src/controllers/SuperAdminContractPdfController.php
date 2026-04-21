<?php
/**
 * glulando.de — SuperAdmin Contract PDF Export v1.0
 *
 * Liefert einen druckbaren HTML-Nachweis fuer einen signierten Vertrag
 * (AGB/AVV/Service Agreement) mit allen DSGVO-relevanten Feldern:
 * Tenant, Signierer, IP, Timestamp (UTC+lokal), Version, User-Agent.
 *
 * Rendering: Server generiert deterministisches HTML mit Print-CSS.
 * Auto-Print im Browser -> Nutzer speichert als PDF via Systemdialog.
 * Vorteil: keine PHP-PDF-Library noetig, UTF-8 nativ, Umlaute OK.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class SuperAdminContractPdfController
{
    private Database $db;

    private const TYPE_LABELS = [
        'tos'               => 'Allgemeine Geschaeftsbedingungen (AGB)',
        'data_processing'   => 'Auftragsverarbeitungsvertrag (AVV) nach Art. 28 DSGVO',
        'service_agreement' => 'Dienstleistungsvertrag',
    ];

    public function __construct() { $this->db = Database::getInstance(); }

    public function export(array $params = []): void
    {
        $id = (int)($params['id'] ?? 0);
        if ($id <= 0) { Response::error('Ungueltige ID.', 422); return; }

        $rows = $this->db->query(
            "SELECT c.*, t.name AS tenant_name, t.subdomain, u.email AS signed_by_email,
                    u.first_name, u.last_name
             FROM contracts c
             JOIN tenants t ON t.id = c.tenant_id
             LEFT JOIN users u ON u.id = c.signed_by_user_id
             WHERE c.id = ? LIMIT 1",
            [$id]
        );
        if (empty($rows)) { Response::error('Vertrag nicht gefunden.', 404); return; }

        $c = $rows[0];
        $typeLabel = self::TYPE_LABELS[$c->type] ?? $c->type;
        $signer = trim(($c->first_name ?? '') . ' ' . ($c->last_name ?? '')) ?: ($c->signed_by_email ?? '-');

        $signedAtLocal = $c->signed_at
            ? (new \DateTime($c->signed_at, new \DateTimeZone('UTC')))
                ->setTimezone(new \DateTimeZone('Europe/Berlin'))
                ->format('d.m.Y H:i:s')
            : '-';
        $signedAtUtc = $c->signed_at
            ? (new \DateTime($c->signed_at, new \DateTimeZone('UTC')))->format('Y-m-d\TH:i:s\Z')
            : '-';
        $generatedAt = (new \DateTime('now', new \DateTimeZone('Europe/Berlin')))
            ->format('d.m.Y H:i:s');

        // Dokument-Hash (Integritaetsnachweis ueber Kerndaten)
        $hashInput = "{$c->id}|{$c->tenant_id}|{$c->type}|{$c->version}|{$c->signed_at}|{$c->signed_by_user_id}|{$c->ip_address}";
        $docHash = strtoupper(substr(hash('sha256', $hashInput), 0, 32));

        // Vertragstext nach Typ
        $bodyHtml = $this->contractBody($c->type, $c->tenant_name);

        header('Content-Type: text/html; charset=utf-8');
        header('X-Content-Type-Options: nosniff');

        $esc = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
        $ua = $esc($c->user_agent ?? '-');
        $ip = $esc($c->ip_address ?? '-');

        echo <<<HTML
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="utf-8">
<title>Vertrag #{$c->id} — {$esc($c->tenant_name)}</title>
<style>
* { box-sizing: border-box; }
html, body { margin: 0; padding: 0; font-family: -apple-system, 'Segoe UI', Roboto, Arial, sans-serif; color: #1e293b; background: #f4f4f5; }
.page { max-width: 800px; margin: 24px auto; background: #fff; padding: 48px 56px; box-shadow: 0 2px 8px rgba(0,0,0,.06); border-radius: 8px; }
.brand { display: flex; align-items: baseline; gap: 4px; font-weight: 700; font-size: 22px; margin-bottom: 4px; letter-spacing: -0.3px; }
.brand .orange { color: #F97316; }
.brand .dark { color: #0f172a; }
.doc-title { font-size: 12px; color: #64748b; margin-bottom: 28px; text-transform: uppercase; letter-spacing: 1px; font-weight: 600; }
h1 { font-size: 22px; margin: 0 0 8px; color: #0f172a; line-height: 1.3; }
.subtitle { color: #64748b; font-size: 14px; margin-bottom: 28px; }
.meta { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 6px; padding: 18px 22px; margin-bottom: 28px; }
.meta table { width: 100%; border-collapse: collapse; font-size: 13.5px; }
.meta td { padding: 6px 0; vertical-align: top; }
.meta td.lbl { color: #64748b; width: 38%; padding-right: 12px; }
.meta td.val { color: #0f172a; font-weight: 500; word-break: break-word; }
.meta .mono { font-family: ui-monospace, 'SF Mono', Consolas, monospace; font-size: 12.5px; color: #334155; }
h2 { font-size: 15px; color: #0f172a; margin: 32px 0 10px; border-bottom: 1px solid #e2e8f0; padding-bottom: 8px; font-weight: 600; }
.body { font-size: 13.5px; line-height: 1.65; color: #334155; }
.body p { margin: 0 0 12px; }
.body ul { margin: 0 0 12px; padding-left: 20px; }
.body li { margin-bottom: 4px; }
.signature { margin-top: 40px; padding: 20px 24px; background: #f0fdf4; border: 1px solid #86efac; border-radius: 6px; }
.signature .check { color: #16a34a; font-weight: 700; font-size: 14px; margin-bottom: 4px; }
.signature .info { font-size: 12.5px; color: #166534; line-height: 1.6; }
.footer { margin-top: 40px; padding-top: 20px; border-top: 1px solid #e2e8f0; font-size: 11px; color: #94a3b8; text-align: center; line-height: 1.6; }
.footer .hash { font-family: ui-monospace, monospace; font-size: 10.5px; margin-top: 6px; letter-spacing: 0.5px; }
.actions { max-width: 800px; margin: 0 auto 16px; padding: 12px 16px; background: #fff; border-radius: 8px; box-shadow: 0 2px 6px rgba(0,0,0,.05); display: flex; justify-content: flex-end; gap: 8px; }
.btn { padding: 8px 16px; border-radius: 6px; border: 1px solid #cbd5e1; background: #fff; color: #0f172a; font-size: 13px; cursor: pointer; font-weight: 500; }
.btn-primary { background: #F97316; border-color: #F97316; color: #fff; }
.btn-primary:hover { background: #ea6a0c; }
@media print {
    body { background: #fff; }
    .actions { display: none !important; }
    .page { box-shadow: none; border-radius: 0; margin: 0; padding: 0; max-width: 100%; }
    @page { size: A4; margin: 18mm 16mm; }
}
</style>
</head>
<body>

<div class="actions">
    <button class="btn" onclick="window.close()">Schliessen</button>
    <button class="btn btn-primary" onclick="window.print()">Als PDF drucken</button>
</div>

<div class="page">
    <div class="brand"><span class="orange">glu</span><span class="dark">lando</span></div>
    <div class="doc-title">Vertragsnachweis &middot; DSGVO-Dokumentation</div>

    <h1>{$esc($typeLabel)}</h1>
    <div class="subtitle">Vertrags-ID #{$c->id} &middot; Version {$esc($c->version ?? '—')}</div>

    <div class="meta">
        <table>
            <tr><td class="lbl">Vertragspartner (Kunde)</td><td class="val">{$esc($c->tenant_name)}<br><span class="mono">{$esc($c->subdomain ?? '')}.glulando.de</span></td></tr>
            <tr><td class="lbl">Auftragsverarbeiter</td><td class="val">Michael Gluska &middot; glulando.de</td></tr>
            <tr><td class="lbl">Unterzeichnet von</td><td class="val">{$esc($signer)}<br><span class="mono">{$esc($c->signed_by_email ?? '-')}</span></td></tr>
            <tr><td class="lbl">Zeitstempel (Europa/Berlin)</td><td class="val">{$esc($signedAtLocal)}</td></tr>
            <tr><td class="lbl">Zeitstempel (UTC, ISO 8601)</td><td class="val mono">{$esc($signedAtUtc)}</td></tr>
            <tr><td class="lbl">IP-Adresse des Signierenden</td><td class="val mono">{$ip}</td></tr>
            <tr><td class="lbl">Browser / User-Agent</td><td class="val mono" style="font-size:11px;">{$ua}</td></tr>
            <tr><td class="lbl">Vertragsversion</td><td class="val">{$esc($c->version ?? '—')}</td></tr>
        </table>
    </div>

    <h2>Vertragsinhalt</h2>
    <div class="body">{$bodyHtml}</div>

    <div class="signature">
        <div class="check">&#10003; Elektronisch akzeptiert</div>
        <div class="info">
            Dieser Vertrag wurde am <strong>{$esc($signedAtLocal)}</strong> von <strong>{$esc($signer)}</strong>
            durch aktive Zustimmung (Checkbox &amp; Formular-Submit) akzeptiert.
            Die Zustimmung wurde unveraenderbar in der Datenbank von glulando.de protokolliert
            (inkl. IP-Adresse, UTC-Zeitstempel und Vertragsversion).
        </div>
    </div>

    <div class="footer">
        Erzeugt am {$esc($generatedAt)} durch SuperAdmin von glulando.de<br>
        Dokument-Integritaetshash (SHA-256, 128 bit):
        <div class="hash">{$docHash}</div>
    </div>
</div>

<script>
// Auto-Print nach kurzer Verzoegerung (Styles laden lassen)
window.addEventListener('load', function() { setTimeout(function(){ window.print(); }, 400); });
</script>
</body>
</html>
HTML;
        exit;
    }

    private function contractBody(string $type, string $tenant): string
    {
        $tenantEsc = htmlspecialchars($tenant, ENT_QUOTES, 'UTF-8');

        if ($type === 'data_processing') {
            return <<<HTML
<p><strong>Vertragsgegenstand:</strong> Dieser Auftragsverarbeitungsvertrag (AVV) regelt die Verarbeitung personenbezogener Daten durch glulando.de (Auftragsverarbeiter) im Auftrag von <strong>{$tenantEsc}</strong> (Verantwortlicher) nach Art. 28 DSGVO.</p>
<p><strong>Gegenstand und Dauer der Verarbeitung:</strong> Bereitstellung einer White-Label-SaaS-Plattform fuer KI-gestuetzte Community-Loesungen. Die Verarbeitung erfolgt fuer die Laufzeit des Hauptvertrags.</p>
<p><strong>Art der Daten:</strong> Stammdaten (Name, E-Mail), Nutzungsdaten (Logins, Chats, Inhalte), technische Daten (IP, User-Agent), Zahlungsdaten (ueber Stripe/Digistore24, kein Speicherung der Kartendaten bei glulando).</p>
<p><strong>Kategorien Betroffener:</strong> Community-Mitglieder, Admin-Nutzer, Interessenten, Partner.</p>
<p><strong>Technisch-organisatorische Massnahmen (TOMs):</strong></p>
<ul>
<li>TLS 1.2+ fuer alle Verbindungen, Wildcard-SSL via acme.sh</li>
<li>Passwoerter mit Argon2id gehasht, Sessions via JWT</li>
<li>Serverstandort Deutschland (Hetzner/CloudPanel), keine Daten-Uebermittlung in Drittlaender ohne Schutzmassnahmen</li>
<li>Zugriffsschutz auf Betriebssystem- und Datenbank-Ebene</li>
<li>Audit-Log aller SuperAdmin-Aktionen</li>
<li>Regelmaessige Backups</li>
</ul>
<p><strong>Unterauftragsverarbeiter:</strong> Mailjet (Transaktionsmails), Bunny.net (Video-CDN), Stripe/Digistore24 (Zahlungen), OpenAI/Anthropic/ElevenLabs (KI-Services) — jeweils auf Basis eigener AVVs mit DSGVO-konformen Standardvertragsklauseln.</p>
<p><strong>Rechte Betroffener:</strong> Der Auftragsverarbeiter unterstuetzt den Verantwortlichen bei der Erfuellung der Betroffenenrechte (Auskunft, Berichtigung, Loeschung, Einschraenkung, Datenuebertragbarkeit, Widerspruch) gemaess Art. 15–22 DSGVO.</p>
<p><strong>Datenloeschung:</strong> Nach Vertragsende werden alle personenbezogenen Daten innerhalb von 30 Tagen geloescht oder zurueckgegeben, sofern keine gesetzlichen Aufbewahrungspflichten entgegenstehen.</p>
HTML;
        }
        if ($type === 'tos') {
            return <<<HTML
<p>Mit der Annahme dieser Allgemeinen Geschaeftsbedingungen hat der Kunde (<strong>{$tenantEsc}</strong>) die Nutzung der glulando.de-Plattform verbindlich bestaetigt.</p>
<p>Die AGB regeln: Leistungsumfang, Verfuegbarkeit (SLA), Preismodell, Zahlungsbedingungen, Kuendigungsfristen, Haftung, Gewaehrleistung und Gerichtsstand. Der vollstaendige, zum Signierzeitpunkt gueltige Text ist in der Plattform unter der Vertragsversion abrufbar und wird im Datenbank-Snapshot archiviert.</p>
<p>Die Zustimmung erfolgte elektronisch durch aktive Checkbox-Aktivierung und Formular-Submit im Admin-Signup-Flow auf <strong>glulando.de/signup</strong>.</p>
HTML;
        }
        return <<<HTML
<p>Dienstleistungsvertrag zwischen glulando.de und <strong>{$tenantEsc}</strong> ueber die Bereitstellung einer White-Label-SaaS-Plattform fuer Online-Coaching und Community-Management.</p>
<p>Details zu Leistungen, Vertragslaufzeit, Preisen und Kuendigung sind in den begleitenden Dokumenten (AGB, AVV) sowie in der Plattform-internen Abo-Uebersicht geregelt.</p>
HTML;
    }
}
