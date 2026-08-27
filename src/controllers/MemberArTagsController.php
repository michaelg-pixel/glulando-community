<?php
/**
 * MemberArTagsController v1.0 (27.08.2026)
 *
 * Verwaltung der Kontakt-Merkmale (Tags) im Autoresponder.
 *
 * ABGRENZUNG zu MemberAutoresponderController::tags(): das ist die
 * schlanke Liste fuer den Filter im Kontaktbereich und bleibt
 * unveraendert. Hier liegt die Verwaltung: anlegen, umbenennen,
 * einfaerben, loeschen — mit Anzahl der Kontakte je Merkmal.
 *
 * TAG_KEY IST UNVERAENDERLICH. Sequenzen, Kampagnen und Formulare
 * verweisen per Schluessel auf ein Merkmal. Wuerde er sich beim
 * Umbenennen aendern, liefen laufende Automationen ins Leere. Sichtbar
 * ist deshalb `label`; der Schluessel wird beim Anlegen einmalig aus
 * dem Namen abgeleitet und danach nur noch angezeigt.
 *
 * SYSTEM-MERKMALE (is_system=1) setzt die Plattform selbst (Workshop,
 * Kauf, No-Show). Sie duerfen umbenannt und eingefaerbt, aber NICHT
 * geloescht werden — sonst reissen laufende Funnel ab.
 *
 * LOESCHEN entfernt zuerst die Zuordnungen, dann das Merkmal. Kein
 * Fremdschluessel-Verlass: die Zuordnungstabelle wird auch von
 * user_id-Eintraegen (Community) mitbenutzt.
 *
 * DELETE hat einen POST-Zwilling (Proxy-Sicherheit), wie bei /flows.
 */
namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AutoresponderAccountService;

class MemberArTagsController
{
    private const LABEL_MAX = 60;

    /** GET /member/autoresponder/tags/manage */
    public function index(array $params = []): void
    {
        $acc = $this->account();
        if (!$acc) return;
        Response::success($this->state((int)$acc->webapp_id));
    }

    /** POST /member/autoresponder/tags — Body: { label, color } */
    public function store(array $params = []): void
    {
        $acc = $this->account();
        if (!$acc) return;
        $wid = (int)$acc->webapp_id;

        $d     = $this->json();
        $label = $this->clean((string)($d['label'] ?? ''));
        $color = $this->color((string)($d['color'] ?? ''));

        if ($label === '') {
            Response::error('Bitte einen Namen eingeben.', 422);
            return;
        }

        $key = $this->slug($label);
        if ($key === '') {
            Response::error('Der Name enthält keine verwendbaren Zeichen.', 422);
            return;
        }

        $db = Database::getInstance();
        $dup = $db->queryOne(
            "SELECT id FROM contact_tags WHERE webapp_id = ? AND tag_key = ? LIMIT 1",
            [$wid, $key]);
        if ($dup) {
            Response::error('Dieses Merkmal gibt es bereits.', 409);
            return;
        }

        try {
            $db->insert(
                "INSERT INTO contact_tags (webapp_id, tag_key, label, color, is_system)
                 VALUES (?, ?, ?, ?, 0)",
                [$wid, $key, $label, $color]);
        } catch (\Throwable $e) {
            error_log('[ArTags] store: ' . $e->getMessage());
            Response::error('Merkmal konnte nicht angelegt werden.', 500);
            return;
        }

        Response::success($this->state($wid), 'Merkmal angelegt.');
    }

    /**
     * PATCH /member/autoresponder/tags/{id} — Body: { label, color }
     * Der Schluessel bleibt unangetastet (siehe Kopfkommentar).
     */
    public function update(array $params = []): void
    {
        $acc = $this->account();
        if (!$acc) return;
        $wid = (int)$acc->webapp_id;

        $row = $this->owned($wid, (int)($params['id'] ?? 0));
        if (!$row) return;

        $d     = $this->json();
        $label = $this->clean((string)($d['label'] ?? ''));
        $color = $this->color((string)($d['color'] ?? ''));

        if ($label === '') {
            Response::error('Bitte einen Namen eingeben.', 422);
            return;
        }

        try {
            Database::getInstance()->execute(
                "UPDATE contact_tags SET label = ?, color = ? WHERE id = ? AND webapp_id = ?",
                [$label, $color, (int)$row->id, $wid]);
        } catch (\Throwable $e) {
            error_log('[ArTags] update: ' . $e->getMessage());
            Response::error('Merkmal konnte nicht gespeichert werden.', 500);
            return;
        }

        Response::success($this->state($wid), 'Merkmal gespeichert.');
    }

    /**
     * DELETE /member/autoresponder/tags/{id}
     * POST   /member/autoresponder/tags/{id}/delete
     */
    public function destroy(array $params = []): void
    {
        $acc = $this->account();
        if (!$acc) return;
        $wid = (int)$acc->webapp_id;

        $row = $this->owned($wid, (int)($params['id'] ?? 0));
        if (!$row) return;

        if ((int)$row->is_system === 1) {
            Response::error('Dieses Merkmal setzt das System — es kann nicht gelöscht werden.', 422);
            return;
        }

        try {
            $db = Database::getInstance();
            $db->execute("DELETE FROM contact_tag_assignments WHERE tag_id = ? AND webapp_id = ?",
                [(int)$row->id, $wid]);
            $db->execute("DELETE FROM contact_tags WHERE id = ? AND webapp_id = ?",
                [(int)$row->id, $wid]);
        } catch (\Throwable $e) {
            error_log('[ArTags] destroy: ' . $e->getMessage());
            Response::error('Merkmal konnte nicht gelöscht werden.', 500);
            return;
        }

        Response::success($this->state($wid), 'Merkmal gelöscht.');
    }

    // ────────────────────────────────────────────── intern

    /** Zaehlung als Unterabfrage: eine Abfrage statt N+1. */
    private function state(int $wid): array
    {
        $rows = Database::getInstance()->query(
            "SELECT t.id, t.tag_key, t.label, t.color, t.is_system, t.created_at,
                    (SELECT COUNT(*) FROM contact_tag_assignments a
                      WHERE a.tag_id = t.id) AS contacts
               FROM contact_tags t
              WHERE t.webapp_id = ?
              ORDER BY t.is_system ASC, COALESCE(t.label, t.tag_key) ASC",
            [$wid]);

        $list = [];
        foreach ($rows as $r) {
            $list[] = [
                'id'        => (int)$r->id,
                'tag_key'   => (string)$r->tag_key,
                'label'     => (string)($r->label ?: $r->tag_key),
                'color'     => (string)($r->color ?: ''),
                'is_system' => (int)$r->is_system === 1,
                'contacts'  => (int)$r->contacts,
                'created_at' => $r->created_at,
            ];
        }

        return ['tags' => $list, 'total' => count($list), 'label_max' => self::LABEL_MAX];
    }

    private function owned(int $wid, int $id): ?object
    {
        if ($id <= 0) { Response::error('Merkmal nicht gefunden.', 404); return null; }
        $row = Database::getInstance()->queryOne(
            "SELECT id, tag_key, is_system FROM contact_tags
              WHERE id = ? AND webapp_id = ? LIMIT 1", [$id, $wid]);
        if (!$row) { Response::error('Merkmal nicht gefunden.', 404); return null; }
        return $row;
    }

    private function clean(string $s): string
    {
        $s = trim(strip_tags($s));
        $s = preg_replace('/\s+/u', ' ', $s) ?? '';
        return mb_substr($s, 0, self::LABEL_MAX);
    }

    /** Nur #rgb / #rrggbb — sonst leer (die Oberflaeche waehlt dann selbst). */
    private function color(string $s): ?string
    {
        $s = trim($s);
        return preg_match('/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', $s) ? strtolower($s) : null;
    }

    /** Umlaute vor der Filterung ersetzen, sonst fallen sie ersatzlos weg. */
    private function slug(string $s): string
    {
        $s = mb_strtolower($s, 'UTF-8');
        $s = strtr($s, ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss', 'é' => 'e',
                        'è' => 'e', 'ê' => 'e', 'á' => 'a', 'à' => 'a', 'í' => 'i',
                        'ó' => 'o', 'ú' => 'u', 'ñ' => 'n', 'ç' => 'c']);
        $s = preg_replace('/[^a-z0-9]+/', '-', $s) ?? '';
        return substr(trim($s, '-'), 0, 60);
    }

    private function account(): ?object
    {
        $acc = AutoresponderAccountService::forUser($this->userId());
        if (!$acc) {
            Response::error('Kein Autoresponder-Zugang vorhanden.', 403);
            return null;
        }
        return $acc;
    }

    private function userId(): int
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert', 401); exit; }
        return (int)$user->sub;
    }

    private function json(): array
    {
        return json_decode(file_get_contents('php://input'), true) ?: [];
    }
}
