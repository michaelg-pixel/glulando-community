<?php
/**
 * AutoresponderFlowSchema v1.0 (25.08.2026)
 *
 * Bauplan der grafischen Kampagnen: Knotenkatalog, Reinigung und Pruefung.
 *
 * WARUM GETRENNT VOM SERVICE: der Katalog steuert Palette, erlaubte Ports und
 * Validierung gleichzeitig. Er wird auch vom Hermes-Generator (Phase 4) und
 * vom Runner (Phase 3) gebraucht — dort ohne jeden Datenbankzugriff.
 * Diese Klasse ist deshalb bewusst zustandslos.
 */

namespace Glulando\Services;

class AutoresponderFlowSchema
{
    public const MAX_NODES = 60;

    /** Start-Knoten: genau einer je Kampagne. */
    private const EVENTS = ['start_doi', 'start_tag', 'start_purchase', 'start_manual'];

    /**
     * Katalog der Knoten. Steuert Palette, Ports und Pruefung gleichzeitig —
     * damit Oberflaeche und Backend nicht auseinanderlaufen koennen.
     */
    public static function catalog(): array
    {
        return [
            ['type' => 'start_doi',      'group' => 'event',  'label' => "Anmeldung best\u{00E4}tigt",
             'hint' => "Startet nach Klick im Best\u{00E4}tigungslink.", 'ports' => ['out']],
            ['type' => 'start_tag',      'group' => 'event',  'label' => 'Tag wird vergeben',
             'hint' => 'Startet, sobald der Kontakt diesen Tag bekommt.', 'ports' => ['out']],
            ['type' => 'start_purchase', 'group' => 'event',  'label' => "Kauf \u{00FC}ber Digistore24",
             'hint' => 'Startet bei verbuchtem Kauf.', 'ports' => ['out']],
            ['type' => 'start_manual',   'group' => 'event',  'label' => 'Nur manuell',
             'hint' => 'Du buchst Kontakte selbst ein.', 'ports' => ['out']],

            ['type' => 'mail',       'group' => 'action', 'label' => 'E-Mail senden',
             'hint' => '{name} wird durch den Vornamen ersetzt.', 'ports' => ['out']],
            ['type' => 'wait',       'group' => 'action', 'label' => 'Warten',
             'hint' => 'Pause vor dem naechsten Schritt.', 'ports' => ['out']],
            ['type' => 'tag_add',    'group' => 'action', 'label' => 'Tag setzen',
             'hint' => 'Markiert den Kontakt.', 'ports' => ['out']],
            ['type' => 'tag_remove', 'group' => 'action', 'label' => 'Tag entfernen',
             'hint' => 'Nimmt eine Markierung zurueck.', 'ports' => ['out']],
            ['type' => 'condition',  'group' => 'action', 'label' => 'Bedingung',
             'hint' => 'Teilt den Weg in Ja und Nein.', 'ports' => ['yes', 'no']],
            ['type' => 'end',        'group' => 'action', 'label' => 'Ende',
             'hint' => 'Kontakt verlaesst die Kampagne.', 'ports' => []],
        ];
    }

    public static function ports(string $type): ?array
    {
        foreach (self::catalog() as $c) {
            if ($c['type'] === $type) return $c['ports'];
        }
        return null;
    }

    /** Formale Reinigung: unbekannte Typen, Ports und Kanten ins Nichts fliegen raus. */
    public static function sanitize(array $nodes, array $edges): array
    {
        if (count($nodes) > self::MAX_NODES) {
            return ['ok' => false, 'msg' => 'Zu viele Elemente (max. ' . self::MAX_NODES . ').'];
        }

        $outNodes = [];
        $keys = [];
        foreach ($nodes as $n) {
            $key  = preg_replace('/[^a-z0-9_-]/i', '', (string)($n['key'] ?? ''));
            $type = (string)($n['type'] ?? '');
            if ($key === '' || isset($keys[$key]) || self::ports($type) === null) continue;
            $keys[$key] = true;
            $outNodes[] = [
                'key'    => mb_substr($key, 0, 24),
                'type'   => $type,
                'config' => self::cleanConfig($type, $n['config'] ?? []),
                'x'      => max(0, min(20000, (int)($n['x'] ?? 0))),
                'y'      => max(0, min(20000, (int)($n['y'] ?? 0))),
            ];
        }
        if (!$outNodes) return ['ok' => false, 'msg' => 'Kein Element vorhanden.'];

        $types = array_column($outNodes, 'type', 'key');
        $outEdges = [];
        $seen = [];
        foreach ($edges as $e) {
            $from = (string)($e['from'] ?? '');
            $to   = (string)($e['to'] ?? '');
            $port = (string)($e['port'] ?? 'out');
            if (!isset($types[$from], $types[$to]) || $from === $to) continue;
            $allowed = self::ports($types[$from]) ?: [];
            if (!in_array($port, $allowed, true)) continue;
            $sig = $from . '|' . $port;
            if (isset($seen[$sig])) continue; // je Ausgang genau ein Weg
            $seen[$sig] = true;
            $outEdges[] = ['from' => $from, 'port' => $port, 'to' => $to];
        }

        return ['ok' => true, 'nodes' => $outNodes, 'edges' => $outEdges];
    }

    /** Inhaltliche Pruefung — entscheidet, ob aktiviert werden darf. */
    public static function validate(array $nodes, array $edges): array
    {
        $starts = array_filter($nodes, static fn($n) => in_array($n['type'], self::EVENTS, true));
        if (count($starts) === 0) return ['ok' => false, 'msg' => 'Es fehlt ein Startelement.'];
        if (count($starts) > 1)   return ['ok' => false, 'msg' => 'Es darf nur ein Startelement geben.'];

        $mails = array_filter($nodes, static fn($n) => $n['type'] === 'mail');
        if (!$mails) return ['ok' => false, 'msg' => 'Ohne E-Mail sendet die Kampagne nichts.'];

        foreach ($mails as $m) {
            if (trim((string)($m['config']['subject'] ?? '')) === ''
                || trim((string)($m['config']['body_html'] ?? '')) === '') {
                return ['ok' => false, 'msg' => 'Eine E-Mail hat noch keinen Betreff oder Text.'];
            }
        }
        foreach ($nodes as $n) {
            if ($n['type'] === 'start_tag' && ($n['config']['tag'] ?? '') === '') {
                return ['ok' => false, 'msg' => 'Dem Startelement fehlt der Tag.'];
            }
        }

        $start = array_values($starts)[0]['key'];
        $next = [];
        foreach ($edges as $e) $next[$e['from']][] = $e['to'];

        // Erreichbarkeit: Breitensuche vom Start.
        $seen  = [$start => true];
        $queue = [$start];
        while ($queue) {
            $cur = array_shift($queue);
            foreach ($next[$cur] ?? [] as $to) {
                if (isset($seen[$to])) continue;
                $seen[$to] = true;
                $queue[] = $to;
            }
        }
        if (count($seen) < count($nodes)) {
            return ['ok' => false, 'msg' => 'Nicht alle Elemente sind mit dem Start verbunden.'];
        }

        // Kreise: Kahn-Verfahren. Bleibt etwas uebrig, laeuft der Ablauf im Kreis.
        $indeg = [];
        foreach ($seen as $k => $_) $indeg[$k] = 0;
        foreach ($edges as $e) {
            if (isset($indeg[$e['to']])) $indeg[$e['to']]++;
        }
        $queue = [];
        foreach ($indeg as $k => $d) if ($d === 0) $queue[] = $k;
        $done = 0;
        while ($queue) {
            $cur = array_shift($queue);
            $done++;
            foreach ($next[$cur] ?? [] as $to) {
                if (--$indeg[$to] === 0) $queue[] = $to;
            }
        }
        if ($done < count($seen)) {
            return ['ok' => false, 'msg' => "Der Ablauf l\u{00E4}uft im Kreis."];
        }
        return ['ok' => true, 'msg' => 'Bereit.'];
    }

    // ────────────────────────────────────────────── intern

    private static function cleanConfig(string $type, $cfg): array
    {
        $c = is_array($cfg) ? $cfg : [];
        switch ($type) {
            case 'start_tag':
            case 'tag_add':
            case 'tag_remove':
                $tag = TagService::normalizeKey((string)($c['tag'] ?? ''));
                return $tag !== '' ? ['tag' => $tag] : [];

            case 'start_purchase':
                return ['product_id' => mb_substr(trim((string)($c['product_id'] ?? '')), 0, 40)];

            case 'mail':
                return [
                    'subject'   => mb_substr(trim((string)($c['subject'] ?? '')), 0, 200),
                    'body_html' => mb_substr(trim((string)($c['body_html'] ?? '')), 0, 20000),
                    'cta_url'   => mb_substr(trim((string)($c['cta_url'] ?? '')), 0, 500),
                    'cta_text'  => mb_substr(trim((string)($c['cta_text'] ?? '')), 0, 100),
                ];

            case 'wait':
                $unit = in_array(($c['unit'] ?? 'days'), ['minutes', 'hours', 'days'], true)
                    ? (string)$c['unit'] : 'days';
                $amt  = max(1, min(365, (int)($c['amount'] ?? 1)));
                return ['amount' => $amt, 'unit' => $unit];

            case 'condition':
                $check = in_array(($c['check'] ?? 'opened'), ['opened', 'clicked', 'has_tag', 'purchased'], true)
                    ? (string)$c['check'] : 'opened';
                $out = ['check' => $check, 'within_hours' => max(1, min(720, (int)($c['within_hours'] ?? 48)))];
                if ($check === 'has_tag') $out['tag'] = TagService::normalizeKey((string)($c['tag'] ?? ''));
                return $out;
        }
        return [];
    }
}
