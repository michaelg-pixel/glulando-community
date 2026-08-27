<?php
/**
 * MemberArContactsExtController v1.0 (27.08.2026)
 *
 * Ergaenzung zum MemberAutoresponderController: Loeschen, Sammelaktionen
 * und Export. Bewusst eigene Datei — der Bestandscontroller bleibt
 * unveraendert und damit pruefbar.
 *
 * LOESCHEN IST ENDGUELTIG. Es gibt keinen Papierkorb, weil Art. 17 DSGVO
 * eine echte Loeschung verlangt und ein Papierkorb genau das nicht ist.
 * Entfernt werden: der Kontakt, seine Merkmale, laufende Sequenzen und
 * laufende Kampagnen. NICHT entfernt werden Versandprotokolle
 * (ar_mail_sends, ar_sales) — sie sind Buchhaltung und tragen nach dem
 * Loeschen nur noch eine verwaiste Nummer, keinen Personenbezug.
 *
 * SAMMELAKTIONEN sind auf MAX_IDS begrenzt. Ohne Deckel wuerde eine
 * "alles auswaehlen"-Geste im Frontend zu einer Abfrage mit Zehntausenden
 * Platzhaltern — MySQL bricht das ab, der Nutzer sieht nur einen Fehler.
 *
 * EXPORT liefert CSV als Zeichenkette im JSON, nicht als Download-Antwort.
 * Grund: der Zugang haengt am JWT im Kopf der Anfrage, ein einfacher Link
 * traegt den nicht. Das Frontend baut daraus die Datei.
 */
namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AutoresponderAccountService;
use Glulando\Services\ContactQueryService;
use Glulando\Services\ContactService;
use Glulando\Services\TagService;

class MemberArContactsExtController
{
    private const MAX_IDS    = 500;
    private const MAX_EXPORT = 5000;

    /**
     * DELETE /member/autoresponder/contacts/{id}
     * POST   /member/autoresponder/contacts/{id}/delete
     */
    public function destroy(array $params = []): void
    {
        $acc = $this->account();
        if (!$acc) return;
        $wid = (int)$acc->webapp_id;

        $id = (int)($params['id'] ?? 0);
        $c  = $id > 0 ? ContactService::get($id) : null;
        if (!$c || (int)$c->webapp_id !== $wid) {
            Response::error('Kontakt nicht gefunden.', 404);
            return;
        }

        $n = $this->purge($wid, [$id]);
        if ($n < 1) {
            Response::error('Kontakt konnte nicht gelöscht werden.', 500);
            return;
        }

        Response::success(['deleted' => $n], 'Kontakt gelöscht.');
    }

    /**
     * POST /member/autoresponder/contacts/bulk
     * Body: { ids: [1,2,3], action: 'tag'|'untag'|'unsubscribe'|'delete', key?: 'kunde' }
     */
    public function bulk(array $params = []): void
    {
        $acc = $this->account();
        if (!$acc) return;
        $wid = (int)$acc->webapp_id;

        $d      = $this->json();
        $action = (string)($d['action'] ?? '');
        $ids    = $this->ids($d['ids'] ?? []);

        if (!$ids) {
            Response::error('Keine Kontakte ausgewählt.', 422);
            return;
        }
        if (count($ids) > self::MAX_IDS) {
            Response::error('Bitte höchstens ' . self::MAX_IDS . ' Kontakte auf einmal.', 422);
            return;
        }
        if (!in_array($action, ['tag', 'untag', 'unsubscribe', 'delete'], true)) {
            Response::error('Unbekannte Aktion.', 422);
            return;
        }

        // Nur eigene Kontakte — die Ids kommen aus dem Browser.
        $rows = $this->owned($wid, $ids);
        if (!$rows) {
            Response::error('Kontakt nicht gefunden.', 404);
            return;
        }

        if ($action === 'delete') {
            $n = $this->purge($wid, array_map(fn($r) => (int)$r->id, $rows));
            Response::success(['affected' => $n], $n . ' Kontakte gelöscht.');
            return;
        }

        if ($action === 'unsubscribe') {
            $n = 0;
            foreach ($rows as $r) {
                if (ContactService::setStatus($wid, (string)$r->email, 'unsubscribed')) $n++;
            }
            Response::success(['affected' => $n], $n . ' Kontakte abgemeldet.');
            return;
        }

        $key = TagService::normalizeKey((string)($d['key'] ?? ''));
        if ($key === '') {
            Response::error('Bitte ein Merkmal angeben.', 422);
            return;
        }

        $n = 0;
        foreach ($rows as $r) {
            $done = $action === 'tag'
                ? ContactService::tag((int)$r->id, $wid, $key, 'member')
                : ContactService::untag((int)$r->id, $wid, $key);
            if ($done) $n++;
        }

        // Bewusst OHNE AutoresponderSequenceService::onTagAdded(): eine
        // Sammelvergabe wuerde sonst mit einem Klick hunderte Serien
        // starten. Wer das will, vergibt den Tag im Einzelkontakt.
        Response::success(
            ['affected' => $n],
            $action === 'tag'
                ? $n . ' Kontakte erhalten das Merkmal. Sequenzen werden dabei nicht gestartet.'
                : $n . ' Kontakte ohne dieses Merkmal.'
        );
    }

    /**
     * GET /member/autoresponder/contacts/export
     * Nimmt dieselben Filter wie die Liste — exportiert wird, was man sieht.
     */
    public function export(array $params = []): void
    {
        $acc = $this->account();
        if (!$acc) return;
        $wid = (int)$acc->webapp_id;

        $res = ContactQueryService::search($wid, [
            'q'      => $_GET['q']      ?? '',
            'status' => $_GET['status'] ?? '',
            'tag'    => $_GET['tag']    ?? '',
            'days'   => (int)($_GET['days'] ?? 0),
            'limit'  => 200,
            'offset' => 0,
        ]);
        $total = (int)$res['total'];

        // In Bloecken lesen: search() deckelt limit auf 200.
        $rows = [];
        for ($off = 0; $off < min($total, self::MAX_EXPORT); $off += 200) {
            $page = ContactQueryService::search($wid, [
                'q'      => $_GET['q']      ?? '',
                'status' => $_GET['status'] ?? '',
                'tag'    => $_GET['tag']    ?? '',
                'days'   => (int)($_GET['days'] ?? 0),
                'limit'  => 200,
                'offset' => $off,
            ]);
            if (!$page['rows']) break;
            foreach ($page['rows'] as $r) $rows[] = $r;
        }

        $csv = $this->csv($rows);

        Response::success([
            'csv'       => $csv,
            'count'     => count($rows),
            'total'     => $total,
            'truncated' => $total > self::MAX_EXPORT,
            'filename'  => 'kontakte-' . date('Y-m-d') . '.csv',
        ]);
    }

    // ────────────────────────────────────────────── intern

    /**
     * Semikolon als Trennzeichen und BOM voran: so oeffnet deutsches
     * Excel die Datei ohne Importdialog und mit richtigen Umlauten.
     */
    private function csv(array $rows): string
    {
        $head = ['E-Mail', 'Name', 'Status', 'Nachweis', 'Quelle', 'Angelegt'];
        $out  = "\xEF\xBB\xBF" . implode(';', $head) . "\r\n";

        foreach ($rows as $r) {
            $out .= implode(';', [
                $this->cell((string)($r->email ?? '')),
                $this->cell((string)($r->name ?? '')),
                $this->cell((string)($r->status ?? '')),
                $this->cell((string)($r->consent_proof ?? '')),
                $this->cell((string)($r->source ?? '')),
                $this->cell((string)($r->created_at ?? '')),
            ]) . "\r\n";
        }
        return $out;
    }

    /**
     * Fuehrende =, +, - und @ entschaerfen: Excel wuerde solche Zellen
     * sonst als Formel ausfuehren (CSV-Injection).
     */
    private function cell(string $v): string
    {
        $v = str_replace(["\r", "\n"], ' ', $v);
        if ($v !== '' && strpos('=+-@', $v[0]) !== false) $v = "'" . $v;
        return '"' . str_replace('"', '""', $v) . '"';
    }

    /** @return int[] */
    private function ids($raw): array
    {
        if (!is_array($raw)) return [];
        $out = [];
        foreach ($raw as $v) {
            $i = (int)$v;
            if ($i > 0) $out[$i] = $i;
        }
        return array_values($out);
    }

    /** @return object[] Nur Kontakte des eigenen Mandanten. */
    private function owned(int $wid, array $ids): array
    {
        $ph = implode(',', array_fill(0, count($ids), '?'));
        try {
            return Database::getInstance()->query(
                "SELECT id, email FROM contacts WHERE webapp_id = ? AND id IN ({$ph})",
                array_merge([$wid], $ids)
            ) ?: [];
        } catch (\Throwable $e) {
            error_log('[ArContactsExt] owned: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Endgueltiges Loeschen. Reihenfolge: erst die Anhaengsel, dann der
     * Kontakt — anders herum bliebe bei einem Abbruch ein Rest ohne
     * Besitzer stehen.
     */
    private function purge(int $wid, array $ids): int
    {
        if (!$ids) return 0;
        $ph   = implode(',', array_fill(0, count($ids), '?'));
        $args = $ids;

        try {
            $db = Database::getInstance();
            $db->execute("DELETE FROM contact_tag_assignments WHERE contact_id IN ({$ph})", $args);
            $db->execute(
                "DELETE FROM email_sequence_enrollments WHERE webapp_id = ? AND contact_id IN ({$ph})",
                array_merge([$wid], $args));
            $db->execute(
                "DELETE FROM ar_flow_runs WHERE webapp_id = ? AND contact_id IN ({$ph})",
                array_merge([$wid], $args));
            $db->execute(
                "DELETE FROM contacts WHERE webapp_id = ? AND id IN ({$ph})",
                array_merge([$wid], $args));
        } catch (\Throwable $e) {
            error_log('[ArContactsExt] purge: ' . $e->getMessage());
            return 0;
        }
        return count($ids);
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
