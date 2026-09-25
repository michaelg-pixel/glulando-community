<?php
/**
 * ArClickStartService v1.0 (25.09.2026)
 *
 * Startelement "Link geklickt" (start_click): ein Klick auf einen
 * bestimmten Link in IRGENDEINER Kampagnen-Mail des Kontos schreibt den
 * Kontakt in diese Kampagne ein. Typischer Einsatz: Interesse an Angebot B
 * in einer Mail zu Angebot A -> eigene Strecke fuer B, optional mit
 * "Warten" als erstem Schritt.
 *
 * WARUM SUCHE STATT HOOK IM KLICK: Scanner klicken mehrere Links in
 * Sekunden. Ob ein Klick echt war, steht erst fest, wenn das Burst-Fenster
 * (ArTrackingService::BURST_SECONDS) vorbei ist — ein sofortiger Hook
 * haette den ersten Scanner-Klick schon eingeschrieben. Deshalb zaehlen nur
 * Klicks, die mindestens SETTLE_SECONDS alt und nicht als Bot markiert sind.
 * Bei minuetlichem Cron heisst das: Start nach 2–3 Minuten.
 *
 * WARUM EIGENE KLASSE: ArFlowRunnerService bleibt unangetastet. Eingeschrieben
 * wird ueber dessen oeffentliches start() — Sperren, Blockliste und
 * UNIQUE(flow_id, contact_id) gelten damit unveraendert.
 *
 * KEIN WIEDEREINSTIEG ueber die Suche (wie enrollDue im Runner): sonst
 * startete jeder alte Klick die Strecke nach Ablauf der Sperrfrist erneut.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class ArClickStartService
{
    /** Mindestalter eines Klicks, bevor er zaehlt. Muss > BURST_SECONDS sein. */
    private const SETTLE_SECONDS = 120;

    /** Klicks aelter als das werden nie mehr eingeschrieben — begrenzt die Suche. */
    private const LOOKBACK_DAYS = 30;

    /** Hoechstens so viele Kontakte je Kampagne und Lauf. */
    private const BATCH = 200;

    /** @return int Anzahl neu eingeschriebener Kontakte */
    public static function tick(): int
    {
        $db = Database::getInstance();
        $starts = $db->query(
            "SELECT f.id AS flow_id, f.webapp_id, f.created_at, n.node_key, n.config
               FROM ar_flows f
               JOIN ar_flow_nodes n ON n.flow_id = f.id AND n.type = 'start_click'
              WHERE f.status = 'active'"
        );

        $total = 0;
        foreach ($starts ?: [] as $s) {
            $cfg    = json_decode((string)$s->config, true) ?: [];
            $needle = trim((string)($cfg['url_contains'] ?? ''));
            // Dieselbe Regel wie beim Veroeffentlichen — ein Altbestand mit
            // zu kurzem Textstueck darf nicht die halbe Liste einschreiben.
            if (!AutoresponderFlowSchema::usableNeedle($needle)) continue;

            $flowId = (int)$s->flow_id;
            $wid    = (int)$s->webapp_id;

            try {
                // Nur Klicks ab Anlage der Kampagne — sonst schriebe eine neue
                // Klick-Kampagne alle Klicker der Vergangenheit ein.
                // Klicks aus Mails DIESER Kampagne zaehlen nicht: sonst
                // koennte sie sich ueber die eigenen Mails selbst anwerfen.
                $rows = $db->query(
                    "SELECT DISTINCT s.contact_id AS id
                       FROM ar_mail_events e
                       JOIN ar_mail_sends s ON s.id = e.send_id
                       JOIN contacts c ON c.id = s.contact_id AND c.webapp_id = s.webapp_id
                      WHERE s.webapp_id = ? AND s.flow_id <> ?
                        AND e.type = 'click' AND e.bot = 0
                        AND e.url LIKE ?
                        AND e.created_at >= GREATEST(?, DATE_SUB(NOW(), INTERVAL " . self::LOOKBACK_DAYS . " DAY))
                        AND e.created_at <= DATE_SUB(NOW(), INTERVAL " . self::SETTLE_SECONDS . " SECOND)
                        AND c.status = 'confirmed'
                        AND NOT EXISTS (SELECT 1 FROM ar_flow_runs r
                                         WHERE r.flow_id = ? AND r.contact_id = s.contact_id)
                      LIMIT " . self::BATCH,
                    [$wid, $flowId, ArTrackingService::like($needle), (string)$s->created_at, $flowId]
                );
            } catch (\Throwable $e) {
                error_log('[ArClickStart] flow #' . $flowId . ': ' . $e->getMessage());
                continue;
            }

            foreach ($rows ?: [] as $r) {
                if (ArFlowRunnerService::start($flowId, (int)$r->id, $wid, (string)$s->node_key)) $total++;
            }
        }
        return $total;
    }
}
