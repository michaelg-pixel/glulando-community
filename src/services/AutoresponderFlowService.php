<?php
/**
 * AutoresponderFlowService v1.0 (25.08.2026)
 *
 * Grafische Kampagnen ("Buehne") des Autoresponders — Quentn-Aequivalent.
 *
 * WARUM NEUE TABELLEN: `email_sequences`/`_steps` sind streng linear
 * (step_number + delay_hours). Verzweigungen, Bedingungen und mehrere
 * Ausgaenge lassen sich darin nicht abbilden, ohne die produktiv laufende
 * Versandlogik (WLC, WSF) zu gefaehrden. Deshalb ein eigener Graph:
 * ar_flows / ar_flow_nodes / ar_flow_edges / ar_flow_runs.
 *
 * Die lineare Sequenz bleibt unangetastet und laeuft parallel weiter.
 *
 * Alle Zugriffe sind gegen webapp_id abgesichert und fail-silent.
 * Ausfuehrung: FlowRunnerService (Phase 3) — hier nur Struktur + Pflege.
 */

namespace Glulando\Services;

use Glulando\Core\Database;
use Glulando\Services\AutoresponderFlowSchema as Schema;

class AutoresponderFlowService
{
    /** Katalog, Reinigung und Pruefung liegen in AutoresponderFlowSchema. */
    public static function catalog(): array { return Schema::catalog(); }

    // ────────────────────────────────────────────── Lesen

    public static function listFor(int $wid): array
    {
        if ($wid <= 0) return [];
        try {
            $rows = Database::getInstance()->query(
                "SELECT f.id, f.name, f.status, f.ai_generated, f.created_at,
                        (SELECT COUNT(*) FROM ar_flow_nodes n WHERE n.flow_id = f.id) AS nodes,
                        (SELECT COUNT(*) FROM ar_flow_runs r
                          WHERE r.flow_id = f.id AND r.status = 'active') AS running,
                        (SELECT COUNT(*) FROM ar_flow_runs r2 WHERE r2.flow_id = f.id) AS total
                   FROM ar_flows f
                  WHERE f.webapp_id = ?
                  ORDER BY f.id DESC",
                [$wid]
            );
            return array_map([self::class, 'shape'], $rows ?: []);
        } catch (\Throwable $e) {
            error_log('[ArFlow] listFor: ' . $e->getMessage());
            return [];
        }
    }

    /** Kampagne inklusive Graph. Null, wenn sie dem Mandanten nicht gehoert. */
    public static function get(int $id, int $wid): ?array
    {
        $flow = self::own($id, $wid);
        if (!$flow) return null;
        try {
            $db = Database::getInstance();
            $nodes = $db->query(
                "SELECT node_key, type, config, pos_x, pos_y FROM ar_flow_nodes
                  WHERE flow_id = ? ORDER BY id ASC", [$id]
            );
            $edges = $db->query(
                "SELECT from_key, from_port, to_key FROM ar_flow_edges
                  WHERE flow_id = ? ORDER BY id ASC", [$id]
            );

            $out = self::shape($flow);
            $out['viewport'] = json_decode((string)($flow->viewport ?? '{}'), true) ?: [];
            $out['nodes'] = array_map(static function ($n) {
                $cfg = json_decode((string)($n->config ?? '{}'), true);
                return [
                    'key'    => (string)$n->node_key,
                    'type'   => (string)$n->type,
                    'config' => is_array($cfg) ? $cfg : [],
                    'x'      => (int)$n->pos_x,
                    'y'      => (int)$n->pos_y,
                ];
            }, $nodes ?: []);
            $out['edges'] = array_map(static fn($e) => [
                'from' => (string)$e->from_key,
                'port' => (string)$e->from_port,
                'to'   => (string)$e->to_key,
            ], $edges ?: []);
            return $out;
        } catch (\Throwable $e) {
            error_log('[ArFlow] get: ' . $e->getMessage());
            return null;
        }
    }

    // ────────────────────────────────────────────── Schreiben

    /** Legt die Kampagne mit einem Start-Knoten an — eine leere Buehne hilft niemandem. */
    public static function create(int $wid, int $ownerId, array $d): int
    {
        $name = mb_substr(trim((string)($d['name'] ?? '')), 0, 120);
        if ($wid <= 0 || $name === '') return 0;

        $start = (string)($d['start'] ?? 'start_manual');
        if (Schema::ports($start) === null || strncmp($start, 'start_', 6) !== 0) $start = 'start_manual';

        try {
            $db = Database::getInstance();
            $id = (int)$db->insert(
                "INSERT INTO ar_flows (webapp_id, owner_user_id, name, status, ai_generated)
                 VALUES (?, ?, ?, 'draft', ?)",
                [$wid, $ownerId ?: null, $name, !empty($d['ai_generated']) ? 1 : 0]
            );
            if ($id <= 0) return 0;
            $db->execute(
                "INSERT INTO ar_flow_nodes (flow_id, node_key, type, config, pos_x, pos_y)
                 VALUES (?, 'n1', ?, '{}', 80, 80)",
                [$id, $start]
            );
            return $id;
        } catch (\Throwable $e) {
            error_log('[ArFlow] create: ' . $e->getMessage());
            return 0;
        }
    }

    /** Name, Status und Bildausschnitt. Aktivieren nur mit gueltigem Graph. */
    public static function update(int $id, int $wid, array $d): array
    {
        if (!self::own($id, $wid)) return ['ok' => false, 'msg' => 'Kampagne nicht gefunden.'];

        $set = [];
        $par = [];

        if (isset($d['name'])) {
            $name = mb_substr(trim((string)$d['name']), 0, 120);
            if ($name === '') return ['ok' => false, 'msg' => 'Name fehlt.'];
            $set[] = 'name = ?'; $par[] = $name;
        }
        if (isset($d['status'])) {
            $st = (string)$d['status'];
            if (!in_array($st, ['draft', 'active', 'paused'], true)) {
                return ['ok' => false, 'msg' => 'Unbekannter Status.'];
            }
            if ($st === 'active') {
                $flow = self::get($id, $wid);
                $chk  = Schema::validate($flow['nodes'] ?? [], $flow['edges'] ?? []);
                if (!$chk['ok']) return $chk;
            }
            $set[] = 'status = ?'; $par[] = $st;
        }
        if (isset($d['viewport']) && is_array($d['viewport'])) {
            $vp = [
                'x' => (float)($d['viewport']['x'] ?? 0),
                'y' => (float)($d['viewport']['y'] ?? 0),
                'z' => max(0.4, min(1.6, (float)($d['viewport']['z'] ?? 1))),
            ];
            $set[] = 'viewport = ?'; $par[] = json_encode($vp);
        }
        if (!$set) return ['ok' => true, 'msg' => "Nichts zu \u{00E4}ndern."];

        try {
            $par[] = $id; $par[] = $wid;
            Database::getInstance()->execute(
                "UPDATE ar_flows SET " . implode(', ', $set) . " WHERE id = ? AND webapp_id = ?",
                $par
            );
            return ['ok' => true, 'msg' => 'Gespeichert.'];
        } catch (\Throwable $e) {
            error_log('[ArFlow] update: ' . $e->getMessage());
            return ['ok' => false, 'msg' => 'Speichern fehlgeschlagen.'];
        }
    }

    /**
     * Graph komplett ersetzen. Bewusst kein Einzel-Knoten-Endpunkt: die Buehne
     * kennt immer den Gesamtstand, und Teilschreibungen wuerden bei parallelen
     * Fenstern inkonsistente Kanten hinterlassen.
     */
    public static function saveGraph(int $id, int $wid, array $nodes, array $edges): array
    {
        if (!self::own($id, $wid)) return ['ok' => false, 'msg' => 'Kampagne nicht gefunden.'];

        $clean = Schema::sanitize($nodes, $edges);
        if (!$clean['ok']) return $clean;

        $db = Database::getInstance();
        try {
            $db->beginTransaction();
            $db->execute("DELETE FROM ar_flow_edges WHERE flow_id = ?", [$id]);
            $db->execute("DELETE FROM ar_flow_nodes WHERE flow_id = ?", [$id]);

            foreach ($clean['nodes'] as $n) {
                $db->execute(
                    "INSERT INTO ar_flow_nodes (flow_id, node_key, type, config, pos_x, pos_y)
                     VALUES (?, ?, ?, ?, ?, ?)",
                    [$id, $n['key'], $n['type'], json_encode($n['config'], JSON_UNESCAPED_UNICODE), $n['x'], $n['y']]
                );
            }
            foreach ($clean['edges'] as $e) {
                $db->execute(
                    "INSERT IGNORE INTO ar_flow_edges (flow_id, from_key, from_port, to_key)
                     VALUES (?, ?, ?, ?)",
                    [$id, $e['from'], $e['port'], $e['to']]
                );
            }
            // Ein unvollstaendiger Graph darf nicht aktiv bleiben.
            $chk = Schema::validate($clean['nodes'], $clean['edges']);
            if (!$chk['ok']) {
                $db->execute("UPDATE ar_flows SET status = 'draft' WHERE id = ? AND status = 'active'", [$id]);
            }
            $db->commit();
            return ['ok' => true, 'msg' => 'Gespeichert.', 'warn' => $chk['ok'] ? '' : $chk['msg']];
        } catch (\Throwable $e) {
            if ($db->getPdo()->inTransaction()) $db->rollBack();
            error_log('[ArFlow] saveGraph: ' . $e->getMessage());
            return ['ok' => false, 'msg' => 'Speichern fehlgeschlagen.'];
        }
    }

    public static function delete(int $id, int $wid): bool
    {
        if (!self::own($id, $wid)) return false;
        try {
            $db = Database::getInstance();
            $db->execute("DELETE FROM ar_flow_runs WHERE flow_id = ?", [$id]);
            $db->execute("DELETE FROM ar_flow_edges WHERE flow_id = ?", [$id]);
            $db->execute("DELETE FROM ar_flow_nodes WHERE flow_id = ?", [$id]);
            $db->execute("DELETE FROM ar_flows WHERE id = ? AND webapp_id = ?", [$id, $wid]);
            return true;
        } catch (\Throwable $e) {
            error_log('[ArFlow] delete: ' . $e->getMessage());
            return false;
        }
    }

    // ────────────────────────────────────────────── intern

    private static function own(int $id, int $wid): ?object
    {
        if ($id <= 0 || $wid <= 0) return null;
        try {
            return Database::getInstance()->queryOne(
                "SELECT * FROM ar_flows WHERE id = ? AND webapp_id = ? LIMIT 1", [$id, $wid]
            ) ?: null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    private static function shape(object $r): array
    {
        return [
            'id'           => (int)$r->id,
            'name'         => (string)$r->name,
            'status'       => (string)$r->status,
            'ai_generated' => (int)($r->ai_generated ?? 0) === 1,
            'node_count'   => (int)($r->nodes ?? 0),
            'running'      => (int)($r->running ?? 0),
            'total'        => (int)($r->total ?? 0),
            'created_at'   => $r->created_at ?? null,
        ];
    }
}
