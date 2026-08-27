<?php
/**
 * ArFlowRunnerService v1.6 (27.08.2026)
 * v1.6: BEDINGUNG AUF EINEN BESTIMMTEN LINK. Die Pruefung `clicked_url`
 *       fragt nicht mehr nur, OB geklickt wurde, sondern ob die geklickte
 *       Adresse ein bestimmtes Textstueck enthaelt. Damit lassen sich zwei
 *       Angebote in einer Strecke auseinanderhalten. Die Arbeit macht
 *       ArTrackingService::didUrl; hier steht nur die Weiche, weil sonst
 *       eine SQL-Abfrage in der Ablaufsteuerung landen wuerde.
 * v1.5: ANGEBOTSMOTOR. Der Knoten `offer_engine` sendet nicht einen festen
 *       Text, sondern fragt bei jedem Termin ArOfferPicker, welches Angebot
 *       zu diesem Kontakt passt. Der Kontakt BLEIBT dabei im Knoten stehen
 *       und wird nur mit einem neuen Wartezeitpunkt versehen — anders als
 *       alle uebrigen Knoten, die nach der Arbeit weiterschalten. Ueber den
 *       Ausgang geht es erst, wenn der Motor fertig ist: kein Kontakt mehr
 *       erreichbar (Drosselung auf Stopp) oder nichts Sendbares uebrig.
 * v1.4: SAISON UND JAHRESLAUF.
 *       • Knoten `season` — haengt einen Monatsblock an einen Kalendermonat.
 *         Ja = senden, Nein = ueberspringen. Die Rechnung steht in
 *         ArSeasonNode; hier bleibt nur das Warten und Weiterschalten.
 *       • `end` kann die Kette neu starten (`config.restart`). Ohne das
 *         endet eine Jahres-Kampagne im Dezember endgueltig, und ein
 *         Kontakt, der im Juni eingestiegen ist, saehe nie einen
 *         Januar-Block.
 *       • Der Laufzustand reicht `sn` (gesendete Monatsbloecke) und
 *         `rounds` (Jahresdurchlaeufe) jetzt von Knoten zu Knoten weiter.
 * v1.3: FORMULAR-BINDUNG fuer start_doi (`config.form_id`).
 * v1.2: TRACKING — Zaehlpixel und Zaehl-Weiterleitung, Bedingungen warten
 *       bis zum Ende ihres Zeitfensters.
 * v1.1: Tags ueber contact_id statt TagService(user_id).
 *
 * Fuehrt die grafischen Kampagnen aus. Zwei Aufgaben je Lauf:
 *   1. EINSCHREIBEN — Kontakte, auf die das Startelement passt
 *   2. WEITERSCHALTEN — faellige Laeufe einen Knoten weiterbewegen
 *
 * WARUM EIN KNOTEN PRO LAUF: jeder Schritt schreibt seinen Zustand nach
 * ar_flow_runs. Bricht der Cron mitten im Ablauf ab, steht der Kontakt auf
 * dem letzten erledigten Knoten — nichts wird doppelt gesendet.
 *
 * ATOMARER CLAIM: vor der Verarbeitung wird wait_until um 5 Minuten
 * vorgeschoben. Zwei parallele Laeufe koennen denselben Kontakt damit nicht
 * gleichzeitig anfassen; ein Absturz laesst ihn spaetestens nach 5 Minuten
 * wieder frei.
 *
 * ZUSTAND: ar_flow_runs.ctx (JSON) haelt den Zeiger in einer Sequenz (`seq`)
 * und den Eintritt in den aktuellen Knoten (`since`). `sn` und `rounds`
 * ueberdauern den Knotenwechsel — siehe carry().
 *
 * VERSAND laeuft ueber MailService (Mailjet). Der SES-Zweig kommt spaeter
 * additiv dazu — siehe AUTORESPONDER_SES_KONZEPT.md.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class ArFlowRunnerService
{
    /** Hoechstens so viele Laeufe je Aufruf — der Cron laeuft minuetlich. */
    private const BATCH = 150;

    /** Diese Kontaktzustaende werden nie angeschrieben. */
    private const BLOCKED = ['unsubscribed', 'bounced', 'complained'];

    /** Frueheste und spaeteste Versandstunde (Europe/Berlin). */
    private const SEND_FROM = 6;
    private const SEND_TO   = 21;

    private static array $graphCache = [];

    // ────────────────────────────────────────────── Cron-Einstieg

    public static function tick(): array
    {
        $stats = ['enrolled' => 0, 'steps' => 0, 'mails' => 0, 'done' => 0];
        try {
            $stats['enrolled'] = self::enrollDue();
        } catch (\Throwable $e) {
            error_log('[ArRun] enroll: ' . $e->getMessage());
        }
        try {
            $r = self::advanceDue();
            $stats['steps'] = $r['steps'];
            $stats['mails'] = $r['mails'];
            $stats['done']  = $r['done'];
        } catch (\Throwable $e) {
            error_log('[ArRun] advance: ' . $e->getMessage());
        }
        return $stats;
    }

    // ────────────────────────────────────────────── Einschreiben

    /**
     * Sucht zu jedem aktiven Startelement passende Kontakte.
     *
     * WARUM SUCHEN STATT NUR HOOKS: ein Tag kann vergeben worden sein, bevor
     * die Kampagne aktiv war. Die Suche holt diese Kontakte nach; die Hooks
     * bleiben fuer den sofortigen Start.
     */
    private static function enrollDue(): int
    {
        $db = Database::getInstance();
        $starts = $db->query(
            "SELECT f.id AS flow_id, f.webapp_id, f.created_at, n.node_key, n.type, n.config
               FROM ar_flows f
               JOIN ar_flow_nodes n ON n.flow_id = f.id AND n.type LIKE 'start\\_%'
              WHERE f.status = 'active'"
        );
        $n = 0;
        foreach ($starts ?: [] as $s) {
            $cfg = json_decode((string)$s->config, true) ?: [];
            $wid = (int)$s->webapp_id;
            $rows = [];

            if ($s->type === 'start_tag') {
                $tag = TagService::normalizeKey((string)($cfg['tag'] ?? ''));
                if ($tag === '') continue;
                $rows = $db->query(
                    "SELECT c.id FROM contacts c
                       JOIN contact_tag_assignments a ON a.contact_id = c.id
                       JOIN contact_tags t ON t.id = a.tag_id AND t.tag_key = ?
                      WHERE c.webapp_id = ? AND c.status = 'confirmed'
                        AND NOT EXISTS (SELECT 1 FROM ar_flow_runs r
                                         WHERE r.flow_id = ? AND r.contact_id = c.id)
                      LIMIT 200",
                    [$tag, $wid, (int)$s->flow_id]
                );
            } elseif ($s->type === 'start_doi') {
                // Nur Bestaetigungen ab Anlage der Kampagne — sonst wuerde eine
                // neue Kampagne die gesamte Altliste anschreiben.
                //
                // Ist ein Formular hinterlegt, zaehlen nur Anmeldungen von
                // genau dort. Die Herkunft steht in source_detail.
                $fid  = max(0, (int)($cfg['form_id'] ?? 0));
                $par  = [$wid, (string)$s->created_at];
                $only = '';
                if ($fid > 0) {
                    $only = ' AND c.source_detail = ?';
                    $par[] = 'form:' . $fid;
                }
                $par[] = (int)$s->flow_id;

                $rows = $db->query(
                    "SELECT c.id FROM contacts c
                      WHERE c.webapp_id = ? AND c.status = 'confirmed'
                        AND c.consent_at >= ?" . $only . "
                        AND NOT EXISTS (SELECT 1 FROM ar_flow_runs r
                                         WHERE r.flow_id = ? AND r.contact_id = c.id)
                      LIMIT 200",
                    $par
                );
            } else {
                continue; // start_purchase und start_manual kommen ueber Hooks
            }

            foreach ($rows ?: [] as $c) {
                if (self::start((int)$s->flow_id, (int)$c->id, $wid, (string)$s->node_key)) $n++;
            }
        }
        return $n;
    }

    /** Hook: Tag vergeben. Startet jede aktive Kampagne mit diesem Tag. */
    public static function onTagAdded(int $contactId, int $wid, string $tagKey): int
    {
        $key = TagService::normalizeKey($tagKey);
        if ($contactId <= 0 || $wid <= 0 || $key === '') return 0;
        return self::byStart($contactId, $wid, 'start_tag', $key);
    }

    /** Hook: DOI bestaetigt. */
    public static function onConfirmed(int $contactId, int $wid): int
    {
        return self::byStart($contactId, $wid, 'start_doi', null);
    }

    /** Hook: Digistore24-Kauf verbucht. Leere Produkt-Id = jeder Kauf zaehlt. */
    public static function onPurchase(int $contactId, int $wid, string $productId = ''): int
    {
        return self::byStart($contactId, $wid, 'start_purchase', null, $productId);
    }

    private static function byStart(int $cid, int $wid, string $type, ?string $tag, string $product = ''): int
    {
        try {
            $db = Database::getInstance();
            $rows = $db->query(
                "SELECT f.id AS flow_id, n.node_key, n.config
                   FROM ar_flows f
                   JOIN ar_flow_nodes n ON n.flow_id = f.id AND n.type = ?
                  WHERE f.status = 'active' AND f.webapp_id = ?",
                [$type, $wid]
            );
            if (!$rows) return 0;

            // Herkunft nur EINMAL holen, und nur wenn sie gebraucht wird.
            $origin = null;
            if ($type === 'start_doi') {
                $r = $db->queryOne("SELECT source_detail FROM contacts WHERE id = ? LIMIT 1", [$cid]);
                $origin = $r ? (string)($r->source_detail ?? '') : '';
            }

            $n = 0;
            foreach ($rows as $r) {
                $cfg = json_decode((string)$r->config, true) ?: [];
                if ($tag !== null && TagService::normalizeKey((string)($cfg['tag'] ?? '')) !== $tag) continue;
                $want = trim((string)($cfg['product_id'] ?? ''));
                if ($type === 'start_purchase' && $want !== '' && $want !== $product) continue;
                if ($type === 'start_doi') {
                    $fid = max(0, (int)($cfg['form_id'] ?? 0));
                    if ($fid > 0 && $origin !== 'form:' . $fid) continue;
                }
                if (self::start((int)$r->flow_id, $cid, $wid, (string)$r->node_key)) $n++;
            }
            return $n;
        } catch (\Throwable $e) {
            error_log('[ArRun] byStart: ' . $e->getMessage());
            return 0;
        }
    }

    /** Legt den Lauf an. Ein Kontakt laeuft je Kampagne nur einmal. */
    public static function start(int $flowId, int $contactId, int $wid, string $startKey = ''): bool
    {
        if ($flowId <= 0 || $contactId <= 0 || $wid <= 0) return false;
        try {
            $db = Database::getInstance();
            $c = $db->queryOne(
                "SELECT status FROM contacts WHERE id = ? AND webapp_id = ? LIMIT 1", [$contactId, $wid]
            );
            if (!$c || in_array((string)$c->status, self::BLOCKED, true)) return false;

            if ($startKey === '') {
                $s = $db->queryOne(
                    "SELECT node_key FROM ar_flow_nodes WHERE flow_id = ? AND type LIKE 'start\\_%' LIMIT 1",
                    [$flowId]
                );
                if (!$s) return false;
                $startKey = (string)$s->node_key;
            }
            $exists = $db->queryOne(
                "SELECT id FROM ar_flow_runs WHERE flow_id = ? AND contact_id = ? LIMIT 1",
                [$flowId, $contactId]
            );
            if ($exists) return false;

            $db->execute(
                "INSERT INTO ar_flow_runs (flow_id, webapp_id, contact_id, current_key, wait_until, status, ctx)
                 VALUES (?, ?, ?, ?, NOW(), 'active', ?)",
                [$flowId, $wid, $contactId, $startKey, json_encode(['since' => time()])]
            );
            return true;
        } catch (\Throwable $e) {
            error_log('[ArRun] start: ' . $e->getMessage());
            return false;
        }
    }

    // ────────────────────────────────────────────── Weiterschalten

    private static function advanceDue(): array
    {
        $db = Database::getInstance();
        $out = ['steps' => 0, 'mails' => 0, 'done' => 0];

        $runs = $db->query(
            "SELECT r.* FROM ar_flow_runs r
               JOIN ar_flows f ON f.id = r.flow_id AND f.status = 'active'
              WHERE r.status = 'active' AND (r.wait_until IS NULL OR r.wait_until <= NOW())
              ORDER BY r.wait_until ASC LIMIT " . self::BATCH
        );

        foreach ($runs ?: [] as $r) {
            // Atomarer Claim: wer die Zeile bekommt, verarbeitet sie allein.
            $claim = $db->execute(
                "UPDATE ar_flow_runs SET wait_until = DATE_ADD(NOW(), INTERVAL 5 MINUTE)
                  WHERE id = ? AND status = 'active'
                    AND (wait_until IS NULL OR wait_until <= NOW())",
                [(int)$r->id]
            );
            if ($claim !== 1) continue;

            try {
                $res = self::step($r);
                $out['steps']++;
                if (!empty($res['mail'])) $out['mails']++;
                if (!empty($res['done'])) $out['done']++;
            } catch (\Throwable $e) {
                error_log('[ArRun] step #' . $r->id . ': ' . $e->getMessage());
                // Ein kaputter Knoten darf den Kontakt nicht in Dauerschleife
                // schicken — Lauf anhalten statt endlos wiederholen.
                $db->execute("UPDATE ar_flow_runs SET status = 'stopped' WHERE id = ?", [(int)$r->id]);
            }
        }
        return $out;
    }

    /** Verarbeitet genau einen Knoten und setzt den Lauf weiter. */
    private static function step(object $run): array
    {
        $db = Database::getInstance();
        $g  = self::graph((int)$run->flow_id);
        $n  = $g['nodes'][(string)$run->current_key] ?? null;
        if (!$n) { self::finish($run, 'done'); return ['done' => 1]; }

        $c = $db->queryOne(
            "SELECT id, email, name, status FROM contacts WHERE id = ? LIMIT 1", [(int)$run->contact_id]
        );
        if (!$c || in_array((string)$c->status, self::BLOCKED, true)) {
            self::finish($run, 'stopped');
            return ['done' => 1];
        }

        $cfg   = $n['config'];
        $type  = $n['type'];
        $ctx   = json_decode((string)($run->ctx ?? '{}'), true) ?: [];
        $wid   = (int)$run->webapp_id;
        $mail  = 0;
        $force = '';   // von einer Verzweigung erzwungener Ausgang

        switch ($type) {
            case 'mail':
                $mail = self::sendMail($run, $c, $cfg, 0) ? 1 : 0;
                break;

            case 'sequence':
                $steps = is_array($cfg['steps'] ?? null) ? $cfg['steps'] : [];
                $i = (int)($ctx['seq'] ?? 0);
                if ($i < count($steps)) {
                    $s = $steps[$i];
                    // Der Abstand gehoert zu der Mail, VOR der gewartet wird.
                    $due   = self::delaySeconds((int)($s['delay_amount'] ?? 0), (string)($s['delay_unit'] ?? 'days'));
                    $since = (int)($ctx['since'] ?? time());
                    if (time() < $since + $due) { self::wait($run, $since + $due, $ctx); return []; }

                    $mail = self::sendMail($run, $c, $s, $i) ? 1 : 0;
                    $ctx['seq']   = $i + 1;
                    $ctx['since'] = time();
                    if ($ctx['seq'] < count($steps)) {
                        $nx = $steps[$ctx['seq']];
                        $d  = self::delaySeconds((int)($nx['delay_amount'] ?? 0), (string)($nx['delay_unit'] ?? 'days'));
                        self::wait($run, time() + $d, $ctx);
                        return ['mail' => $mail];
                    }
                }
                break;

            /**
             * Angebotsmotor. Einziger Knoten, in dem ein Kontakt stehen
             * bleibt — er sendet ueber Monate hinweg immer wieder aus
             * derselben Stelle. Weitergeschaltet wird erst, wenn er nichts
             * mehr zu tun hat.
             */
            case 'offer_engine':
                $o = self::offerStep($run, $c, $cfg, $ctx);
                if ($o['stay']) return ['mail' => $o['mail']];
                $mail = $o['mail'];
                break;

            case 'wait':
                $due   = self::delaySeconds((int)($cfg['amount'] ?? 1), (string)($cfg['unit'] ?? 'days'));
                $since = (int)($ctx['since'] ?? time());
                if (time() < $since + $due) { self::wait($run, $since + $due, $ctx); return []; }
                break;

            case 'wait_until':
                $ts = self::nextSlot((int)($cfg['weekday'] ?? 0), (int)($cfg['hour'] ?? 9));
                if (empty($ctx['slotted']) && time() < $ts) {
                    $ctx['slotted'] = 1;
                    self::wait($run, $ts, $ctx);
                    return [];
                }
                unset($ctx['slotted']);
                break;

            /**
             * Saison: gehoert dieser Monatsblock ueberhaupt in die Gegenwart?
             *
             * Kein Merker noetig — ArSeasonNode rechnet den Zielzeitpunkt bei
             * jedem Aufruf neu. Wacht der Lauf zur Zielzeit auf, liegt der
             * Termin in der Vergangenheit und der laufende Monat stimmt, also
             * wird gesendet.
             */
            case 'season':
                $s = ArSeasonNode::decide($cfg, $ctx);
                if ($s['port'] === 'yes' && $s['ts'] > time()) {
                    self::wait($run, $s['ts'], $ctx);
                    return [];
                }
                if ($s['port'] === 'yes') {
                    $ctx['sn'] = (int)($ctx['sn'] ?? 0) + 1;
                }
                $force = $s['port'];
                break;

            case 'tag_add':
                self::tagAdd($wid, (int)$c->id, (string)($cfg['tag'] ?? ''));
                break;

            case 'tag_remove':
                self::tagDrop($wid, (int)$c->id, (string)($cfg['tag'] ?? ''));
                break;

            case 'condition':
                $r = self::condition($run, (int)$c->id, $cfg, $ctx);
                if ($r === null) return [];   // Fenster laeuft noch, spaeter erneut
                $force = $r;
                break;

            case 'end':
                return self::atEnd($run, $g, $cfg, $ctx);
        }

        $port = $force !== '' ? $force : 'out';
        if ($type === 'split') {
            $p = max(1, min(99, (int)($cfg['percent'] ?? 50)));
            $port = (random_int(1, 100) <= $p) ? 'yes' : 'no';
        }

        $next = $g['edges'][(string)$run->current_key . '|' . $port] ?? null;
        if (!$next) { self::finish($run, 'done'); return ['mail' => $mail, 'done' => 1]; }

        $db->execute(
            "UPDATE ar_flow_runs SET current_key = ?, wait_until = NOW(), ctx = ?, updated_at = NOW()
              WHERE id = ?",
            [$next, json_encode(self::carry($ctx)), (int)$run->id]
        );
        return ['mail' => $mail];
    }

    // ────────────────────────────────────────────── Angebotsmotor

    /**
     * Ein Versandtermin des Motors.
     *
     * @return array{stay:bool,mail:int} stay = Kontakt bleibt im Knoten
     */
    private static function offerStep(object $run, object $c, array $cfg, array $ctx): array
    {
        $flowId = (int)$run->flow_id;
        $cid    = (int)$c->id;
        $days   = (is_array($cfg['days'] ?? null) && $cfg['days']) ? $cfg['days'] : [1, 2, 4, 5];
        $hour   = max(0, min(23, (int)($cfg['hour'] ?? 9)));

        // Nachtruhe. Betrifft in der Praxis nur den Eintritt in den Knoten —
        // danach liegt jeder Termin ohnehin auf der eingestellten Stunde.
        $now = (int)(new \DateTime('now', new \DateTimeZone('Europe/Berlin')))->format('G');
        if ($now < self::SEND_FROM || $now > self::SEND_TO) {
            self::wait($run, self::nextOfferSlot($days, $hour, 0), $ctx);
            return ['stay' => true, 'mail' => 0];
        }

        $cad = ArOfferPicker::cadence($flowId, $cid);
        if ($cad['mode'] === 'stop') return ['stay' => false, 'mail' => 0];

        $pick = ArOfferPicker::pick($flowId, $cid);
        if (!$pick) {
            // Bibliothek noch im Aufbau, oder alles kuerzlich gesendet.
            // Halber Tag Pause und erneut versuchen; irgendwann ist gut.
            $miss = (int)($ctx['miss'] ?? 0) + 1;
            if ($miss > 30) return ['stay' => false, 'mail' => 0];
            $ctx['miss'] = $miss;
            self::wait($run, time() + 43200, $ctx);
            return ['stay' => true, 'mail' => 0];
        }
        unset($ctx['miss']);

        $offer = $pick['offer'];
        $tpl   = $pick['mail'];
        // Fortlaufende Nummer je Kontakt: sie geht als Sequenznummer in die
        // Zaehlung und haelt die Tracking-Schluessel auseinander.
        $seq  = (int)($ctx['n'] ?? 0);
        $sent = self::sendMail($run, $c, [
            'subject'   => (string)$tpl->subject,
            'body_html' => (string)$tpl->body_html,
            'cta_url'   => (string)$offer->url,
            'cta_text'  => 'Hier ansehen',
        ], $seq);

        if ($sent) {
            ArOfferPicker::record($flowId, $cid, (int)$offer->id, (int)$tpl->id);
            $ctx['n'] = $seq + 1;
        }
        self::wait($run, self::nextOfferSlot($days, $hour, (int)$cad['every_days']), $ctx);
        return ['stay' => true, 'mail' => $sent ? 1 : 0];
    }

    /**
     * Naechster Versandtermin des Motors.
     *
     * Mindestens ein Tag Abstand, bei gedrosselten Kontakten entsprechend
     * mehr. Danach wird auf den naechsten erlaubten Wochentag vorgerueckt.
     */
    private static function nextOfferSlot(array $days, int $hour, int $everyDays): int
    {
        $allow = [];
        foreach ($days as $d) {
            $v = (int)$d;
            if ($v >= 1 && $v <= 7) $allow[$v] = true;
        }

        $d = new \DateTime('now', new \DateTimeZone('Europe/Berlin'));
        $d->modify('+' . max(1, min(30, $everyDays)) . ' day');
        $d->setTime(max(0, min(23, $hour)), 0);
        if (!$allow) return $d->getTimestamp();

        for ($i = 0; $i < 7 && !isset($allow[(int)$d->format('N')]); $i++) {
            $d->modify('+1 day');
        }
        return $d->getTimestamp();
    }

    /**
     * Was einen Knotenwechsel ueberdauert.
     *
     * `seq`, `n` und `miss` bleiben bewusst draussen: sie gehoeren zu genau
     * einem Knoten und muessten im naechsten wieder bei null stehen.
     * `sn` und `rounds` beschreiben dagegen den Lauf als Ganzes.
     */
    private static function carry(array $ctx): array
    {
        $out = ['since' => time()];
        foreach (['sn', 'rounds'] as $k) {
            if (!empty($ctx[$k])) $out[$k] = (int)$ctx[$k];
        }
        return $out;
    }

    /**
     * Ende der Kette. Bei einer Jahres-Kampagne darf sie von vorn beginnen,
     * damit ein im Juni eingestiegener Kontakt die Monate Januar bis Mai
     * im Folgejahr noch erhaelt.
     *
     * WARUM `sn` DEN NEUSTART UEBERLEBT: ohne den Merker wuerde der
     * Saison-Knoten jeden bereits verstrichenen Monat als "Einstieg
     * verpasst" werten und ueberspringen. Am 31. Dezember waeren das alle
     * zwoelf — die Kette liefe in Sekunden erneut ans Ende. Mit dem Merker
     * wartet sie stattdessen auf das naechste Vorkommen.
     */
    private static function atEnd(object $run, array $g, array $cfg, array $ctx): array
    {
        $max    = max(0, min(5, (int)($cfg['restart'] ?? 0)));
        $rounds = (int)($ctx['rounds'] ?? 0);
        if ($max > 0 && $rounds < $max) {
            $startKey = '';
            foreach ($g['nodes'] as $key => $node) {
                if (strncmp((string)$node['type'], 'start_', 6) === 0) { $startKey = (string)$key; break; }
            }
            if ($startKey !== '') {
                Database::getInstance()->execute(
                    "UPDATE ar_flow_runs SET current_key = ?, wait_until = NOW(), ctx = ?, updated_at = NOW()
                      WHERE id = ?",
                    [$startKey, json_encode(['since' => time(), 'rounds' => $rounds + 1, 'sn' => 1]),
                     (int)$run->id]
                );
                return [];
            }
        }
        self::finish($run, 'done');
        return ['done' => 1];
    }

    /**
     * Bedingung pruefen.
     *
     * WARTEN STATT SOFORT NEIN: trifft die Bedingung noch nicht zu, das
     * Zeitfenster laeuft aber noch, bleibt der Kontakt stehen und wird
     * spaeter erneut geprueft. Sonst landete jeder im Nein-Weg, nur weil er
     * die Mail nicht in derselben Minute geoeffnet hat.
     *
     * @return string|null 'yes' | 'no' | null (= weiter warten)
     */
    private static function condition(object $run, int $cid, array $cfg, array $ctx): ?string
    {
        $check = (string)($cfg['check'] ?? 'opened');
        $hours = max(1, min(720, (int)($cfg['within_hours'] ?? 48)));
        $since = (int)($ctx['since'] ?? time());
        $hit   = false;

        if ($check === 'has_tag') {
            $hit = self::tagHas((int)$run->webapp_id, $cid, (string)($cfg['tag'] ?? ''));
        } elseif ($check === 'purchased') {
            try {
                $r = Database::getInstance()->queryOne(
                    "SELECT id FROM contacts WHERE id = ?
                       AND JSON_EXTRACT(meta, '$.purchased') IS NOT NULL LIMIT 1",
                    [$cid]
                );
                $hit = (bool)$r;
            } catch (\Throwable $e) {
                $hit = false;
            }
        } elseif ($check === 'clicked_url') {
            // Nicht nur OB geklickt wurde, sondern WORAUF. Die Abfrage steht
            // in ArTrackingService — hier gehoert nur die Weiche hin.
            $hit = ArTrackingService::didUrl(
                (int)$run->flow_id, $cid, (string)($cfg['url_contains'] ?? ''), $hours
            );
        } else {
            $hit = ArTrackingService::did($check, (int)$run->flow_id, $cid, $hours);
        }

        if ($hit) return 'yes';
        if (time() < $since + $hours * 3600) {
            // Stuendlich nachsehen reicht — die Entscheidung ist nicht eilig.
            self::wait($run, min($since + $hours * 3600, time() + 3600), $ctx);
            return null;
        }
        return 'no';
    }

    // ────────────────────────────────────────────── Tags am Kontakt

    private static function tagAdd(int $wid, int $cid, string $key): void
    {
        $k = TagService::normalizeKey($key);
        if ($k === '' || $cid <= 0) return;
        $tid = TagService::ensureTag($wid, $k);
        if (!$tid) return;
        try {
            Database::getInstance()->execute(
                "INSERT IGNORE INTO contact_tag_assignments (tag_id, contact_id, webapp_id, source, created_at)
                 VALUES (?, ?, ?, 'flow', NOW())",
                [$tid, $cid, $wid]
            );
        } catch (\Throwable $e) {
            error_log('[ArRun] tagAdd: ' . $e->getMessage());
        }
    }

    private static function tagDrop(int $wid, int $cid, string $key): void
    {
        $k = TagService::normalizeKey($key);
        if ($k === '' || $cid <= 0) return;
        try {
            Database::getInstance()->execute(
                "DELETE a FROM contact_tag_assignments a
                   JOIN contact_tags t ON t.id = a.tag_id
                  WHERE a.contact_id = ? AND t.webapp_id = ? AND t.tag_key = ?",
                [$cid, $wid, $k]
            );
        } catch (\Throwable $e) {
            error_log('[ArRun] tagDrop: ' . $e->getMessage());
        }
    }

    private static function tagHas(int $wid, int $cid, string $key): bool
    {
        $k = TagService::normalizeKey($key);
        if ($k === '' || $cid <= 0) return false;
        try {
            $r = Database::getInstance()->queryOne(
                "SELECT a.id FROM contact_tag_assignments a
                   JOIN contact_tags t ON t.id = a.tag_id
                  WHERE a.contact_id = ? AND t.webapp_id = ? AND t.tag_key = ? LIMIT 1",
                [$cid, $wid, $k]
            );
            return (bool)$r;
        } catch (\Throwable $e) {
            return false;
        }
    }

    // ────────────────────────────────────────────── Bausteine

    /**
     * Mail senden — mit Zaehlung. Die Registrierung passiert VOR dem Versand,
     * damit das Pixel bereits einen gueltigen Schluessel hat. Faellt die
     * Zaehlung aus, geht die Mail trotzdem raus, nur ungetrackt.
     */
    private static function sendMail(object $run, object $c, array $s, int $seq): bool
    {
        $subject = trim((string)($s['subject'] ?? ''));
        $body    = trim((string)($s['body_html'] ?? ''));
        if ($subject === '' || $body === '' || empty($c->email)) return false;

        $name = (string)($c->name ?? '');
        $html = str_replace(['{name}', '{email}'], [$name !== '' ? $name : 'du', (string)$c->email], $body);
        $cta  = trim((string)($s['cta_url'] ?? ''));
        if ($cta !== '') {
            $txt = trim((string)($s['cta_text'] ?? '')) ?: 'Jetzt ansehen';
            $html .= "<p style='margin:22px 0'><a href='" . htmlspecialchars($cta, ENT_QUOTES) .
                "' style='background:#0891B2;color:#fff;padding:12px 22px;border-radius:8px;" .
                "text-decoration:none;font-weight:600'>" . htmlspecialchars($txt, ENT_QUOTES) . "</a></p>";
        }

        try {
            $token = ArTrackingService::register(
                (int)$run->webapp_id, (int)$run->flow_id, (string)$run->current_key,
                (int)$run->id, (int)$c->id, $seq
            );
            if ($token !== '') $html = ArTrackingService::decorate($html, $token);
        } catch (\Throwable $e) {
            error_log('[ArRun] track: ' . $e->getMessage());
        }

        try {
            (new MailService())->send((string)$c->email, $name, $subject, $html);
            return true;
        } catch (\Throwable $e) {
            error_log('[ArRun] mail: ' . $e->getMessage());
            return false;
        }
    }

    private static function delaySeconds(int $amount, string $unit): int
    {
        $amount = max(0, min(365, $amount));
        return $amount * (['minutes' => 60, 'hours' => 3600, 'days' => 86400][$unit] ?? 86400);
    }

    /** Naechster Zeitpunkt fuer Wochentag (0 = jeder Tag) und Stunde. */
    private static function nextSlot(int $weekday, int $hour): int
    {
        $tz = new \DateTimeZone('Europe/Berlin');
        $d  = new \DateTime('now', $tz);
        $d->setTime(max(0, min(23, $hour)), 0);
        if ($d->getTimestamp() <= time()) $d->modify('+1 day');
        if ($weekday >= 1 && $weekday <= 7) {
            for ($i = 0; $i < 7 && (int)$d->format('N') !== $weekday; $i++) $d->modify('+1 day');
        }
        return $d->getTimestamp();
    }

    private static function wait(object $run, int $ts, array $ctx): void
    {
        Database::getInstance()->execute(
            "UPDATE ar_flow_runs SET wait_until = ?, ctx = ?, updated_at = NOW() WHERE id = ?",
            [date('Y-m-d H:i:s', $ts), json_encode($ctx), (int)$run->id]
        );
    }

    private static function finish(object $run, string $status): void
    {
        Database::getInstance()->execute(
            "UPDATE ar_flow_runs SET status = ?, updated_at = NOW() WHERE id = ?",
            [$status, (int)$run->id]
        );
    }

    /** Graph einmal je Lauf laden — sonst eine Abfrage je Kontakt. */
    private static function graph(int $flowId): array
    {
        if (isset(self::$graphCache[$flowId])) return self::$graphCache[$flowId];
        $db = Database::getInstance();
        $nodes = [];
        foreach ($db->query("SELECT node_key, type, config FROM ar_flow_nodes WHERE flow_id = ?", [$flowId]) ?: [] as $n) {
            $cfg = json_decode((string)$n->config, true);
            $nodes[(string)$n->node_key] = ['type' => (string)$n->type, 'config' => is_array($cfg) ? $cfg : []];
        }
        $edges = [];
        foreach ($db->query("SELECT from_key, from_port, to_key FROM ar_flow_edges WHERE flow_id = ?", [$flowId]) ?: [] as $e) {
            $edges[$e->from_key . '|' . $e->from_port] = (string)$e->to_key;
        }
        return self::$graphCache[$flowId] = ['nodes' => $nodes, 'edges' => $edges];
    }
}
