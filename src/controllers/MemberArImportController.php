<?php
/**
 * MemberArImportController v1.0 (27.08.2026)
 *
 * Listenimport in vier getrennten Schritten. Jeder Schritt ist ein eigener
 * Aufruf, weil eine Liste mit 25.000 Adressen in einem einzigen Aufruf
 * weder hochgeladen noch geprueft noch geschrieben werden kann, ohne in
 * einen Zeitablauf oder ein Speicherlimit zu laufen.
 *
 *   1. POST /imports              Auftrag anlegen
 *   2. POST /imports/{id}/rows    Zeilen in Bloecken anhaengen
 *   3. POST /imports/{id}/check   Bloecke pruefen, bis "done"
 *   4. POST /imports/{id}/commit  Bloecke uebernehmen, bis "done"
 *
 * DIE ENTSCHEIDUNG LIEGT BEIM KUNDEN: `mode` bestimmt, ob importierte
 * Adressen erst eine Bestaetigungsmail bekommen (doi) oder sofort als
 * einwilligend gelten (direct). Es ist sein Versand ueber seine eigene
 * Domain — also auch seine Entscheidung und seine Verantwortung. Das
 * System protokolliert dafuer Herkunftsangabe, Nutzer, Zeit und IP.
 *
 * MANDANTENGRENZE: jeder Auftrag traegt die webapp_id aus dem
 * autoresponder_accounts-Eintrag. Jeder Folgeaufruf prueft sie erneut —
 * eine Auftragsnummer allein reicht nie als Zugangsberechtigung.
 */
namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\ArImportService;
use Glulando\Services\AutoresponderAccountService;

class MemberArImportController
{
    /** Hoechstzahl Zeilen je Anhaenge-Aufruf. */
    private const CHUNK_MAX = 5000;

    /** GET /member/autoresponder/imports */
    public function index(array $params): void
    {
        $acc = $this->account();
        if (!$acc) return;

        $rows = [];
        try {
            $rows = Database::getInstance()->query(
                "SELECT id, filename, origin, mode, status, rows_total, rows_valid, rows_risky,
                        rows_invalid, rows_duplicate, rows_suppressed, imported, created_at
                   FROM ar_imports WHERE webapp_id = ? ORDER BY id DESC LIMIT 20",
                [(int)$acc->webapp_id]
            );
        } catch (\Throwable $e) {
            error_log('[ARImport] index: ' . $e->getMessage());
        }

        Response::success(['imports' => array_map([$this, 'shape'], $rows)]);
    }

    /**
     * POST /member/autoresponder/imports
     * Body: { filename, origin, mode: doi|direct, include_risky: bool }
     */
    public function store(array $params): void
    {
        $acc = $this->account();
        if (!$acc) return;

        $b      = $this->json();
        $mode   = ((string)($b['mode'] ?? 'doi') === 'direct') ? 'direct' : 'doi';
        $origin = mb_substr(trim((string)($b['origin'] ?? '')), 0, 190);
        $file   = mb_substr(trim((string)($b['filename'] ?? '')), 0, 190);

        if ($mode === 'direct' && $origin === '') {
            Response::error('Bitte gib an, woher die Liste stammt. Das ist dein Einwilligungsnachweis.', 422);
            return;
        }

        try {
            $id = Database::getInstance()->insert(
                'INSERT INTO ar_imports (webapp_id, user_id, filename, origin, mode, include_risky, consent_ip, status)
                 VALUES (?,?,?,?,?,?,?,\'draft\')',
                [
                    (int)$acc->webapp_id, (int)$acc->user_id,
                    $file !== '' ? $file : null,
                    $origin !== '' ? $origin : null,
                    $mode,
                    !empty($b['include_risky']) ? 1 : 0,
                    mb_substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45) ?: null,
                ]
            );
        } catch (\Throwable $e) {
            error_log('[ARImport] store: ' . $e->getMessage());
            Response::error('Import konnte nicht angelegt werden.', 500);
            return;
        }

        Response::success(['id' => $id, 'chunk_max' => self::CHUNK_MAX]);
    }

    /**
     * POST /member/autoresponder/imports/{id}/rows
     * Body: { rows: [ { email, name } ] }
     */
    public function rows(array $params): void
    {
        $job = $this->job($params);
        if (!$job) return;

        if (!in_array((string)$job->status, ['draft', 'checking'], true)) {
            Response::error('Für diesen Import werden keine Zeilen mehr angenommen.', 409);
            return;
        }

        $b    = $this->json();
        $rows = is_array($b['rows'] ?? null) ? $b['rows'] : [];
        if (count($rows) > self::CHUNK_MAX) $rows = array_slice($rows, 0, self::CHUNK_MAX);
        if (!$rows) { Response::error('Keine Zeilen übergeben.', 422); return; }

        $n = ArImportService::addRows((int)$job->id, $rows);
        Response::success(['added' => $n]);
    }

    /** POST /member/autoresponder/imports/{id}/check */
    public function check(array $params): void
    {
        $job = $this->job($params);
        if (!$job) return;

        $r = ArImportService::check((int)$job->id, (int)$job->webapp_id);
        if (!empty($r['done'])) $this->setStatus((int)$job->id, 'checked');

        Response::success(array_merge($r, ['job' => $this->shape($this->reload((int)$job->id))]));
    }

    /** POST /member/autoresponder/imports/{id}/commit */
    public function commit(array $params): void
    {
        $job = $this->job($params);
        if (!$job) return;

        if (in_array((string)$job->status, ['cancelled', 'failed'], true)) {
            Response::error('Dieser Import wurde beendet.', 409);
            return;
        }
        if ((int)$job->rows_checked < (int)$job->rows_total) {
            Response::error('Die Prüfung ist noch nicht abgeschlossen.', 409);
            return;
        }

        $b = $this->json();
        if (array_key_exists('include_risky', $b)) {
            $this->setRisky((int)$job->id, !empty($b['include_risky']));
            $job = $this->reload((int)$job->id) ?: $job;
        }

        $r = ArImportService::commit((int)$job->id, (int)$job->webapp_id, $job);
        if (!empty($r['done']) && empty($r['error'])) $this->setStatus((int)$job->id, 'done');

        Response::success(array_merge($r, ['job' => $this->shape($this->reload((int)$job->id))]));
    }

    /** POST /member/autoresponder/imports/{id}/cancel */
    public function cancel(array $params): void
    {
        $job = $this->job($params);
        if (!$job) return;

        if ((string)$job->status === 'done') {
            Response::error('Ein abgeschlossener Import lässt sich nicht abbrechen.', 409);
            return;
        }
        $this->setStatus((int)$job->id, 'cancelled');
        Response::success(['ok' => true], 'Import abgebrochen.');
    }

    /** GET /member/autoresponder/imports/{id} — Zahlen plus Beispiele je Kategorie. */
    public function show(array $params): void
    {
        $job = $this->job($params);
        if (!$job) return;

        $samples = [];
        try {
            $rows = Database::getInstance()->query(
                "SELECT verdict, reason, email FROM ar_import_rows
                  WHERE import_id = ? AND verdict IN ('risky','invalid','duplicate','suppressed')
                  ORDER BY id LIMIT 60",
                [(int)$job->id]
            );
            foreach ($rows as $r) {
                $v = (string)$r->verdict;
                if (!isset($samples[$v])) $samples[$v] = [];
                if (count($samples[$v]) < 10) {
                    $samples[$v][] = ['email' => (string)$r->email, 'reason' => (string)($r->reason ?? '')];
                }
            }
        } catch (\Throwable $e) {
            error_log('[ARImport] show: ' . $e->getMessage());
        }

        Response::success(['job' => $this->shape($job), 'samples' => $samples]);
    }

    // ────────────────────────────────────────────── intern

    private function shape(?object $r): array
    {
        if (!$r) return [];
        return [
            'id'         => (int)$r->id,
            'filename'   => (string)($r->filename ?? ''),
            'origin'     => (string)($r->origin ?? ''),
            'mode'       => (string)$r->mode,
            'status'     => (string)$r->status,
            'total'      => (int)$r->rows_total,
            'checked'    => (int)($r->rows_checked ?? 0),
            'valid'      => (int)$r->rows_valid,
            'risky'      => (int)$r->rows_risky,
            'invalid'    => (int)$r->rows_invalid,
            'duplicate'  => (int)$r->rows_duplicate,
            'suppressed' => (int)$r->rows_suppressed,
            'imported'   => (int)$r->imported,
            'created_at' => (string)($r->created_at ?? ''),
        ];
    }

    private function setStatus(int $id, string $status): void
    {
        try {
            Database::getInstance()->execute('UPDATE ar_imports SET status = ? WHERE id = ?', [$status, $id]);
        } catch (\Throwable $e) {
            error_log('[ARImport] status: ' . $e->getMessage());
        }
    }

    private function setRisky(int $id, bool $on): void
    {
        try {
            Database::getInstance()->execute(
                'UPDATE ar_imports SET include_risky = ? WHERE id = ?', [$on ? 1 : 0, $id]
            );
        } catch (\Throwable $e) {
            error_log('[ARImport] risky: ' . $e->getMessage());
        }
    }

    private function reload(int $id): ?object
    {
        try {
            return Database::getInstance()->queryOne('SELECT * FROM ar_imports WHERE id = ?', [$id]);
        } catch (\Throwable $e) {
            return null;
        }
    }

    /** Laedt den Auftrag und prueft die Mandantengrenze. */
    private function job(array $params): ?object
    {
        $acc = $this->account();
        if (!$acc) return null;

        $id = (int)($params['id'] ?? 0);
        if ($id < 1) { Response::error('Import nicht gefunden.', 404); return null; }

        $row = null;
        try {
            $row = Database::getInstance()->queryOne(
                'SELECT * FROM ar_imports WHERE id = ? AND webapp_id = ?',
                [$id, (int)$acc->webapp_id]
            );
        } catch (\Throwable $e) {
            error_log('[ARImport] job: ' . $e->getMessage());
        }
        if (!$row) { Response::error('Import nicht gefunden.', 404); return null; }
        return $row;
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
