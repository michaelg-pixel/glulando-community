<?php
/**
 * ArFlowLiveStats v1.0 (04.09.2026)
 *
 * Ergaenzt die Kennzahlen der Buehne um zwei Dinge, die ArTrackingService
 * nicht kennt: wie viele Kontakte ueberhaupt eingestiegen sind, und ob
 * jemand gekauft hat.
 *
 * WARUM NICHT IN ArTrackingService: der Dienst haengt am Zaehlpixel und an
 * der Klick-Weiterleitung — an ihm haengt also jede versendete Mail. Eine
 * Auswertung, die nur die Buehne braucht, hat dort nichts zu suchen; ein
 * Fehler darin wuerde sonst die Zustellmessung mitreissen.
 *
 * WAS GEZAEHLT WIRD UND WARUM GENAU DAS:
 *   start_*   passed = alle je gestarteten Laeufe. Bei "Kauf ueber
 *             Digistore24" ist das gleichbedeutend mit "so viele sind nach
 *             einem Kauf eingestiegen" — der sichtbare Beweis, dass die
 *             IPN-Verbindung wirklich ankommt.
 *   condition yes = Kontakte dieser Kampagne, fuer die ein Kauf verbucht
 *             ist (nur bei der Pruefung "Gekauft"). Ohne diese Zahl sieht
 *             man einer toten Weiche nie an, dass sie nie ausloest.
 *
 * WARUM KEINE ERFUNDENEN NULLEN: Knoten ohne Zahl bekommen keinen
 * Eintrag. Die Buehne malt dann keine Kennzahlenzeile — eine gemalte Null
 * saehe aus wie ein gemessener Wert.
 *
 * Alle Abfragen sind fehlertolerant: die Buehne muss auch dann aufgehen,
 * wenn eine Auswertung scheitert.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class ArFlowLiveStats
{
    /**
     * @return array{nodes:array,purchases:array}
     *         nodes: node_key => ['passed'=>int] bzw. ['yes'=>int]
     */
    public static function forFlow(int $flowId): array
    {
        $out = [
            'nodes'     => [],
            'purchases' => ['total' => 0, 'today' => 0, 'in_flow' => 0,
                            'last_at' => '', 'last_product' => ''],
        ];
        if ($flowId <= 0) return $out;

        try {
            $db = Database::getInstance();
            $f = $db->queryOne("SELECT webapp_id FROM ar_flows WHERE id = ? LIMIT 1", [$flowId]);
            if (!$f) return $out;
            $wid = (int)$f->webapp_id;

            $started = self::started($db, $flowId);
            $buyers  = self::buyers($db, $flowId, $wid);
            $out['purchases'] = self::purchases($db, $wid) + ['in_flow' => $buyers];

            $nodes = $db->query(
                "SELECT node_key, type, config FROM ar_flow_nodes WHERE flow_id = ?", [$flowId]
            ) ?: [];
            foreach ($nodes as $n) {
                $key  = (string)$n->node_key;
                $type = (string)$n->type;

                if (strncmp($type, 'start_', 6) === 0 && $started > 0) {
                    $out['nodes'][$key] = ['passed' => $started];
                    continue;
                }
                if ($type !== 'condition') continue;
                $c = json_decode((string)($n->config ?? '{}'), true);
                if (!is_array($c) || ($c['check'] ?? '') !== 'purchased') continue;
                if ($buyers > 0) $out['nodes'][$key] = ['yes' => $buyers];
            }
        } catch (\Throwable $e) {
            error_log('[ArFlowLive] forFlow: ' . $e->getMessage());
        }
        return $out;
    }

    // ────────────────────────────────────────────── intern

    /** Alle je gestarteten Laeufe — laufende wie beendete. */
    private static function started($db, int $flowId): int
    {
        try {
            $r = $db->queryOne(
                "SELECT COUNT(*) AS n FROM ar_flow_runs WHERE flow_id = ?", [$flowId]
            );
            return (int)($r->n ?? 0);
        } catch (\Throwable $e) {
            error_log('[ArFlowLive] started: ' . $e->getMessage());
            return 0;
        }
    }

    /**
     * Kontakte dieser Kampagne mit mindestens einem verbuchten Kauf.
     *
     * DISTINCT auf die Kontaktnummer: wer zweimal kauft, ist trotzdem ein
     * Kaeufer. Ohne DISTINCT staende an der Weiche eine Zahl, die groesser
     * sein kann als die Zahl der Kontakte im Ablauf.
     */
    private static function buyers($db, int $flowId, int $wid): int
    {
        try {
            $r = $db->queryOne(
                "SELECT COUNT(DISTINCT r.contact_id) AS n
                   FROM ar_flow_runs r
                   JOIN ar_contact_purchases p
                     ON p.contact_id = r.contact_id AND p.webapp_id = ?
                  WHERE r.flow_id = ?",
                [$wid, $flowId]
            );
            return (int)($r->n ?? 0);
        } catch (\Throwable $e) {
            error_log('[ArFlowLive] buyers: ' . $e->getMessage());
            return 0;
        }
    }

    /**
     * Kaeufe des Mandanten insgesamt, heute, und der letzte.
     *
     * BEWUSST NICHT AUF DIESE KAMPAGNE BESCHRAENKT: die Frage "kommt bei
     * Digistore24 ueberhaupt etwas an" ist eine Frage an die Verbindung,
     * nicht an den einzelnen Ablauf. Wer hier eine Null sieht, obwohl er
     * verkauft hat, weiss sofort: die IPN-Adresse fehlt.
     */
    private static function purchases($db, int $wid): array
    {
        $out = ['total' => 0, 'today' => 0, 'last_at' => '', 'last_product' => ''];
        try {
            $r = $db->queryOne(
                "SELECT COUNT(*) AS total,
                        SUM(created_at >= CURDATE()) AS today
                   FROM ar_contact_purchases WHERE webapp_id = ?", [$wid]
            );
            $out['total'] = (int)($r->total ?? 0);
            $out['today'] = (int)($r->today ?? 0);

            if ($out['total'] > 0) {
                $l = $db->queryOne(
                    "SELECT product_id, created_at FROM ar_contact_purchases
                      WHERE webapp_id = ? ORDER BY id DESC LIMIT 1", [$wid]
                );
                if ($l) {
                    $out['last_at']      = (string)$l->created_at;
                    $out['last_product'] = (string)$l->product_id;
                }
            }
        } catch (\Throwable $e) {
            error_log('[ArFlowLive] purchases: ' . $e->getMessage());
        }
        return $out;
    }
}
