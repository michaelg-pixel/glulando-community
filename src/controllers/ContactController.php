<?php
/**
 * ContactController v1.0 (25.08.2026)
 *
 * Admin-Verwaltung der Kontakte (Autoresponder Stufe 1).
 * Liest ueber ContactQueryService, schreibt ueber ContactService.
 *
 * Mandantengrenze: jede Methode arbeitet ausschliesslich mit der webapp_id
 * aus der Session. Eine contact_id aus dem Request wird immer gegen diese
 * geprueft, bevor irgendetwas passiert — sonst waere jede ID aus einer
 * fremden Community erreichbar.
 */
namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\ContactService;
use Glulando\Services\ContactQueryService;
use Glulando\Services\TagService;

class ContactController
{
    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    /** GET /admin/contacts?q=&status=&tag=&limit=&offset= */
    public function index(array $params): void
    {
        $wid = $this->webappId();
        $res = ContactQueryService::search($wid, [
            'q'      => $_GET['q']      ?? '',
            'status' => $_GET['status'] ?? '',
            'tag'    => $_GET['tag']    ?? '',
            'limit'  => (int)($_GET['limit']  ?? 50),
            'offset' => (int)($_GET['offset'] ?? 0),
        ]);

        Response::success([
            'contacts' => $res['rows'],
            'total'    => $res['total'],
            'counts'   => ContactQueryService::counts($wid),
        ]);
    }

    /** GET /admin/contacts/tags — Tag-Liste fuer den Filter. */
    public function tags(array $params): void
    {
        Response::success(['tags' => TagService::listTags($this->webappId())]);
    }

    /** GET /admin/contacts/{id} */
    public function show(array $params): void
    {
        $wid = $this->webappId();
        $c = $this->owned((int)($params['id'] ?? 0), $wid);
        if (!$c) return;

        Response::success([
            'contact' => $c,
            'tags'    => ContactService::tagsOf((int)$c->id, $wid),
        ]);
    }

    /** POST /admin/contacts — manuell anlegen. */
    public function store(array $params): void
    {
        $wid = $this->webappId();
        $d = $this->json();
        $email = trim((string)($d['email'] ?? ''));

        if (!ContactService::isValidEmail(ContactService::normalizeEmail($email))) {
            Response::error("Ung\u{00FC}ltige E-Mail-Adresse.", 422);
            return;
        }

        $id = ContactService::upsert($wid, $email, [
            'name'   => $d['name'] ?? null,
            // Manuell angelegt heisst: kein Nachweis. Der Status bleibt
            // 'pending', bis eine echte Bestaetigung vorliegt.
            'status' => 'pending',
            'source' => 'manual',
        ]);

        if (!$id) { Response::error('Kontakt konnte nicht angelegt werden.', 422); return; }
        Response::success(['id' => $id], 'Kontakt angelegt.', 201);
    }

    /** PATCH /admin/contacts/{id} — Status aendern. */
    public function update(array $params): void
    {
        $wid = $this->webappId();
        $c = $this->owned((int)($params['id'] ?? 0), $wid);
        if (!$c) return;

        $d = $this->json();
        $status = (string)($d['status'] ?? '');
        if (!in_array($status, ['pending','confirmed','unsubscribed','bounced','complained'], true)) {
            Response::error("Unbekannter Status.", 422);
            return;
        }

        // 'confirmed' per Hand ist keine Einwilligung. Der Nachweis bleibt,
        // was er war — hier wird nur die Versandfaehigkeit gesetzt.
        if (!ContactService::setStatus($wid, (string)$c->email, $status)) {
            Response::error('Aktualisierung fehlgeschlagen.', 422);
            return;
        }
        Response::success(null, 'Status aktualisiert.');
    }

    /** POST /admin/contacts/{id}/tag  body: {key, label?} */
    public function addTag(array $params): void
    {
        $wid = $this->webappId();
        $c = $this->owned((int)($params['id'] ?? 0), $wid);
        if (!$c) return;

        $d = $this->json();
        $key = TagService::normalizeKey((string)($d['key'] ?? ''));
        if ($key === '') { Response::error('Tag fehlt.', 422); return; }

        $ok = ContactService::tag((int)$c->id, $wid, $key, 'admin', $d['label'] ?? null);
        if (!$ok) { Response::error('Tag konnte nicht gesetzt werden.', 422); return; }

        Response::success(['tags' => ContactService::tagsOf((int)$c->id, $wid)], 'Tag gesetzt.');
    }

    /** DELETE /admin/contacts/{id}/tag/{key} */
    public function removeTag(array $params): void
    {
        $wid = $this->webappId();
        $c = $this->owned((int)($params['id'] ?? 0), $wid);
        if (!$c) return;

        $key = TagService::normalizeKey((string)($params['key'] ?? ''));
        if ($key === '') { Response::error('Tag fehlt.', 422); return; }

        ContactService::untag((int)$c->id, $wid, $key);
        Response::success(['tags' => ContactService::tagsOf((int)$c->id, $wid)], 'Tag entfernt.');
    }

    /**
     * GET /admin/contacts/export — CSV.
     *
     * DSGVO-Datenportabilitaet (Art. 20). Bewusst ohne Filter: ein
     * Export, der nur die gerade gefilterte Ansicht enthaelt, wird
     * frueher oder spaeter fuer vollstaendig gehalten.
     */
    public function export(array $params): void
    {
        $wid = $this->webappId();
        $rows = $this->db->query(
            "SELECT email, name, status, consent_proof, consent_at, consent_ip,
                    source, source_detail, created_at
             FROM contacts WHERE webapp_id = ? ORDER BY id ASC",
            [$wid]
        ) ?: [];

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="kontakte-' . date('Y-m-d') . '.csv"');

        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF"); // BOM, sonst zerlegt Excel die Umlaute
        fputcsv($out, ['email','name','status','nachweis','einwilligung_am','ip','quelle','quelle_detail','angelegt_am'], ';');
        foreach ($rows as $r) {
            fputcsv($out, [
                $r->email, $r->name, $r->status, $r->consent_proof, $r->consent_at,
                $r->consent_ip, $r->source, $r->source_detail, $r->created_at,
            ], ';');
        }
        fclose($out);
        exit;
    }

    // ────────────────────────────────────────────── intern

    /** Kontakt laden und Mandantenzugehoerigkeit pruefen. */
    private function owned(int $id, int $wid): ?object
    {
        if ($id <= 0) { Response::error('Kontakt nicht gefunden.', 404); return null; }
        $c = ContactService::get($id);
        if (!$c || (int)$c->webapp_id !== $wid) {
            Response::error('Kontakt nicht gefunden.', 404);
            return null;
        }
        return $c;
    }

    private function webappId(): int
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert', 401); exit; }

        $wid = (int)($GLOBALS['webapp_id'] ?? 0);
        if ($wid > 0) return $wid;

        $w = $this->db->queryOne(
            "SELECT w.id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id
             WHERE u.id = ? AND w.status = 'active' LIMIT 1",
            [(int)$user->sub]
        );
        if (!$w) { Response::error('Keine WebApp.', 404); exit; }
        return (int)$w->id;
    }

    private function json(): array { return json_decode(file_get_contents('php://input'), true) ?: []; }
}
