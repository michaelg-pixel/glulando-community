<?php
/**
 * ArRaffleStartService v1.0 (25.09.2026)
 *
 * Startelement "Gewinnspiel ausgelost" (start_raffle): nach der Ziehung
 * werden die Teilnehmer eines Gewinnspiels in die Kampagne eingeschrieben —
 * alle oder nur die Nicht-Gewinner (config.who = all|losers).
 *
 * QUELLE IST DIE EINGEFRORENE LISTE (ar_raffles.pool_ids), nicht der Tag.
 * Wer den Tag nach Teilnahmeschluss bekommen hat, hat nicht teilgenommen
 * und bekommt auch keine "Gewinner steht fest"-Mail.
 *
 * IN SCHUBEN: je Kampagne und Lauf hoechstens BATCH Kontakte. 2.000
 * Teilnehmer sind damit nach 7 Minuten durch, ohne dass ein einzelner
 * Cron-Lauf in die Zeitgrenze laeuft. Der Versand selbst verteilt sich
 * ohnehin ueber Runner, Nachtruhe und Drosselung.
 *
 * Eingeschrieben wird ueber ArFlowRunnerService::start() — DOI-Pflicht,
 * Sperrliste und UNIQUE(flow_id, contact_id) gelten unveraendert. Wer
 * inzwischen abgemeldet ist, faellt dort heraus.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class ArRaffleStartService
{
    private const BATCH = 300;

    /** @return int Anzahl neu eingeschriebener Kontakte */
    public static function tick(): int
    {
        $db = Database::getInstance();
        $starts = $db->query(
            "SELECT f.id AS flow_id, f.webapp_id, n.node_key, n.config
               FROM ar_flows f
               JOIN ar_flow_nodes n ON n.flow_id = f.id AND n.type = 'start_raffle'
              WHERE f.status = 'active'"
        );

        $total = 0;
        foreach ($starts ?: [] as $s) {
            $cfg    = json_decode((string)$s->config, true) ?: [];
            $rid    = max(0, (int)($cfg['raffle_id'] ?? 0));
            $losers = ($cfg['who'] ?? 'losers') !== 'all';
            $flowId = (int)$s->flow_id;
            $wid    = (int)$s->webapp_id;
            if ($rid <= 0) continue;

            try {
                // webapp_id im Filter: ein Gewinnspiel eines anderen Kontos
                // bleibt unsichtbar, auch wenn die Id im Knoten steht.
                $r = $db->queryOne(
                    "SELECT pool_ids FROM ar_raffles
                      WHERE id = ? AND webapp_id = ? AND status = 'drawn' LIMIT 1",
                    [$rid, $wid]
                );
                if (!$r || (string)$r->pool_ids === '') continue;

                $pool = array_map('intval', explode(',', (string)$r->pool_ids));

                $skip = [];
                foreach ($db->query("SELECT contact_id FROM ar_flow_runs WHERE flow_id = ?", [$flowId]) as $x) {
                    $skip[(int)$x->contact_id] = true;
                }
                // Nur bestaetigte Kontakte versuchen. Sonst blieben Abgemeldete
                // bei jedem Lauf im Schub stecken und blockierten ihn auf Dauer.
                $ok = [];
                foreach ($db->query(
                    "SELECT id FROM contacts WHERE webapp_id = ? AND status = 'confirmed'", [$wid]
                ) as $c) {
                    $ok[(int)$c->id] = true;
                }
                if ($losers) {
                    foreach ($db->query(
                        "SELECT contact_id FROM ar_raffle_winners WHERE raffle_id = ? AND webapp_id = ?",
                        [$rid, $wid]
                    ) as $w) {
                        $skip[(int)$w->contact_id] = true;
                    }
                }
            } catch (\Throwable $e) {
                error_log('[ArRaffleStart] flow #' . $flowId . ': ' . $e->getMessage());
                continue;
            }

            $n = 0;
            foreach ($pool as $cid) {
                if ($cid <= 0 || isset($skip[$cid]) || !isset($ok[$cid])) continue;
                if ($n >= self::BATCH) break;
                $n++;
                // start() prueft DOI und Sperren trotzdem noch einmal —
                // zwischen Vorfilter und Einschreiben kann sich der Status aendern.
                if (ArFlowRunnerService::start($flowId, $cid, $wid, (string)$s->node_key)) $total++;
            }
        }
        return $total;
    }
}
