<?php
/**
 * ArEngagementService v1.0 (27.08.2026)
 *
 * Teilt die Kontakte eines Mandanten nach ihrer Reaktion auf gesendete
 * Mails ein und bietet zwei Umgangsweisen mit den kalten.
 *
 * WARUM DAS BEIM EIGENEN MAILSERVER WICHTIGER IST ALS BEI EINEM ANBIETER:
 * Google und Microsoft bewerten laengst nicht mehr nur Bounces und
 * Beschwerden, sondern die Beteiligung. Wer monatelang an Adressen
 * sendet, die nie oeffnen, sinkt langsam in den Werbe- und dann in den
 * Spam-Ordner — ohne eine einzige Fehlermeldung. Bei Postal haengt dieser
 * Ruf allein an unserer IP; es gibt niemanden, der ihn mittraegt.
 *
 * ZWEI WEGE, BEWUSST GETRENNT:
 *   merken (tag)   Kalte Kontakte bekommen ein Merkmal. Der Kunde kann
 *                  ihnen damit eine Rueckhol-Kampagne schicken. Das ist
 *                  der Weg, der zuerst versucht werden sollte.
 *   ausmustern     Endgueltig aus dem Versand nehmen. Erst danach, und
 *                  nur bewusst.
 *
 * KEINE GLOBALE SPERRE BEIM AUSMUSTERN: die Sperrliste wirkt ueber alle
 * Mandanten hinweg, weil Bounces und Beschwerden am gemeinsamen
 * Versandweg haengen. Untaetigkeit ist dagegen die Beziehung EINES Kunden
 * zu EINEM Kontakt — dieselbe Adresse kann bei einem anderen Mandanten
 * jede Mail oeffnen. Ausgemustert wird deshalb nur der Kontakt.
 *
 * MESSGRUNDLAGE ist ar_mail_sends (opened_at, clicked_at). Oeffnungen
 * sind kein exakter Wert — Apple laedt Bilder vorab, Outlook blockt sie.
 * Deshalb gilt jemand erst nach MIN_SENDS Mails OHNE jede Reaktion als
 * kalt, und die Grenze liegt bei einem halben Jahr, nicht bei Wochen.
 *
 * Fail-silent: jede Methode liefert im Fehlerfall neutrale Werte.
 */
namespace Glulando\Services;

use Glulando\Core\Database;

class ArEngagementService
{
    /** Ab so vielen Tagen ohne Reaktion gilt ein Kontakt als kalt. */
    public const COLD_DAYS = 180;

    /** Darunter beginnt der lauwarme Bereich. */
    public const WARM_DAYS = 90;

    /** So viele Mails muss jemand bekommen haben, bevor er kalt sein kann. */
    public const MIN_SENDS = 5;

    /** Hoechstzahl je Sammelaktion. Schuetzt vor Fehlgriffen. */
    public const MAX_BULK = 500;

    /** Merkmal, unter dem kalte Kontakte gesammelt werden. */
    public const TAG_KEY = 'inaktiv';

    /** Platzhalter fuer "nie reagiert" — MySQL kennt kein NULL in GREATEST. */
    private const NEVER = '1000-01-01 00:00:00';

    /**
     * Unterabfrage: je Kontakt Anzahl Sendungen und letzte Reaktion.
     * Nur bestaetigte Kontakte — abgemeldete und gesperrte sind bereits
     * aus dem Versand und wuerden die Zahlen verfaelschen.
     */
    private static function base(): string
    {
        return "SELECT c.id, c.email, c.name,
                       COUNT(s.id) AS sends,
                       NULLIF(MAX(GREATEST(IFNULL(s.opened_at, '" . self::NEVER . "'),
                                           IFNULL(s.clicked_at, '" . self::NEVER . "'))),
                              '" . self::NEVER . "') AS last_act
                  FROM contacts c
                  JOIN ar_mail_sends s ON s.contact_id = c.id
                 WHERE c.webapp_id = ? AND c.status = 'confirmed'
                 GROUP BY c.id, c.email, c.name";
    }

    /** Bedingung "kalt" auf der Unterabfrage. */
    private static function coldWhere(): string
    {
        return "t.sends >= " . self::MIN_SENDS . "
                AND (t.last_act IS NULL
                     OR t.last_act < (UTC_TIMESTAMP() - INTERVAL " . self::COLD_DAYS . " DAY))";
    }

    /**
     * Zahlen fuer die Uebersicht.
     *
     * `untouched` sind Kontakte, an die noch nie etwas gesendet wurde —
     * sie sind nicht kalt, sondern unbenutzt. Die beiden zu vermischen
     * waere der haeufigste Denkfehler in solchen Auswertungen.
     */
    public static function summary(int $webappId): array
    {
        $out = ['active' => 0, 'warm' => 0, 'cold' => 0, 'untouched' => 0,
                'total' => 0, 'cold_pct' => 0,
                'cold_days' => self::COLD_DAYS, 'warm_days' => self::WARM_DAYS,
                'min_sends' => self::MIN_SENDS, 'max_bulk' => self::MAX_BULK];
        if ($webappId <= 0) return $out;

        try {
            $db = Database::getInstance();

            $r = $db->queryOne(
                "SELECT COUNT(*) AS total,
                        SUM(t.last_act >= (UTC_TIMESTAMP() - INTERVAL " . self::WARM_DAYS . " DAY)) AS act,
                        SUM(t.last_act < (UTC_TIMESTAMP() - INTERVAL " . self::WARM_DAYS . " DAY)
                            AND t.last_act >= (UTC_TIMESTAMP() - INTERVAL " . self::COLD_DAYS . " DAY)) AS warm,
                        SUM(" . self::coldWhere() . ") AS cold
                   FROM (" . self::base() . ") t",
                [$webappId]
            );

            if ($r) {
                $out['total']  = (int)$r->total;
                $out['active'] = (int)($r->act ?? 0);
                $out['warm']   = (int)($r->warm ?? 0);
                $out['cold']   = (int)($r->cold ?? 0);
            }

            $u = $db->queryOne(
                "SELECT COUNT(*) AS c FROM contacts c
                  WHERE c.webapp_id = ? AND c.status = 'confirmed'
                    AND NOT EXISTS (SELECT 1 FROM ar_mail_sends s WHERE s.contact_id = c.id)",
                [$webappId]
            );
            $out['untouched'] = $u ? (int)$u->c : 0;

            if ($out['total'] > 0) {
                $out['cold_pct'] = (int)round($out['cold'] / $out['total'] * 100);
            }
        } catch (\Throwable $e) {
            error_log('[ArEngagement] summary: ' . $e->getMessage());
        }
        return $out;
    }

    /**
     * Kalte Kontakte, die am laengsten still sind zuerst.
     *
     * @return list<array{id:int,email:string,name:string,sends:int,last_act:?string}>
     */
    public static function cold(int $webappId, int $limit = 25, int $offset = 0): array
    {
        if ($webappId <= 0) return [];
        $limit  = max(1, min(200, $limit));
        $offset = max(0, $offset);

        try {
            $rows = Database::getInstance()->query(
                "SELECT t.id, t.email, t.name, t.sends, t.last_act
                   FROM (" . self::base() . ") t
                  WHERE " . self::coldWhere() . "
                  ORDER BY t.last_act IS NULL DESC, t.last_act ASC
                  LIMIT {$limit} OFFSET {$offset}",
                [$webappId]
            ) ?: [];

            $out = [];
            foreach ($rows as $r) {
                $out[] = [
                    'id'       => (int)$r->id,
                    'email'    => (string)$r->email,
                    'name'     => $r->name !== null ? (string)$r->name : '',
                    'sends'    => (int)$r->sends,
                    'last_act' => $r->last_act !== null ? (string)$r->last_act : null,
                ];
            }
            return $out;
        } catch (\Throwable $e) {
            error_log('[ArEngagement] cold: ' . $e->getMessage());
            return [];
        }
    }

    /** Ids der kalten Kontakte, gedeckelt. Blaettert in Schritten zu 200. */
    private static function coldIds(int $webappId, int $limit): array
    {
        $ids    = [];
        $offset = 0;
        while (count($ids) < $limit) {
            $rows = self::cold($webappId, 200, $offset);
            if (!$rows) break;
            foreach ($rows as $r) $ids[] = (int)$r['id'];
            $offset += 200;
        }
        return array_slice($ids, 0, $limit);
    }

    /**
     * Kalte Kontakte mit dem Merkmal versehen. Bestehende Zuordnungen
     * bleiben unberuehrt (uq_tag_contact faengt Doppelte ab).
     *
     * @return array{ok:bool,count:int,tag:string}
     */
    public static function tagCold(int $webappId, int $limit = self::MAX_BULK): array
    {
        $limit = max(1, min(self::MAX_BULK, $limit));
        $ids   = self::coldIds($webappId, $limit);
        if (!$ids) return ['ok' => true, 'count' => 0, 'tag' => self::TAG_KEY];

        try {
            $db = Database::getInstance();

            $db->execute(
                "INSERT INTO contact_tags (webapp_id, tag_key, label, color, is_system, created_at)
                 VALUES (?, ?, 'Inaktiv', '#94A3B8', 0, NOW())
                 ON DUPLICATE KEY UPDATE label = label",
                [$webappId, self::TAG_KEY]
            );

            $tag = $db->queryOne(
                'SELECT id FROM contact_tags WHERE webapp_id = ? AND tag_key = ? LIMIT 1',
                [$webappId, self::TAG_KEY]
            );
            if (!$tag) return ['ok' => false, 'count' => 0, 'tag' => self::TAG_KEY];

            $tagId = (int)$tag->id;
            $n = 0;
            foreach ($ids as $cid) {
                $db->execute(
                    "INSERT INTO contact_tag_assignments (tag_id, contact_id, webapp_id, source, created_at)
                     VALUES (?, ?, ?, 'engagement', NOW())
                     ON DUPLICATE KEY UPDATE source = source",
                    [$tagId, $cid, $webappId]
                );
                $n++;
            }
            return ['ok' => true, 'count' => $n, 'tag' => self::TAG_KEY];
        } catch (\Throwable $e) {
            error_log('[ArEngagement] tagCold: ' . $e->getMessage());
            return ['ok' => false, 'count' => 0, 'tag' => self::TAG_KEY];
        }
    }

    /**
     * Kalte Kontakte aus dem Versand nehmen.
     *
     * Der Status wird auf 'unsubscribed' gesetzt, weil das der einzige
     * Wert ist, den der Versand als "nicht anschreiben" liest. Damit sich
     * das spaeter von einer echten Abmeldung unterscheiden laesst, kommt
     * ein Vermerk in `meta` — sonst waere die Zahl der Abmeldungen in
     * jeder Auswertung dauerhaft verfaelscht.
     *
     * @return array{ok:bool,count:int}
     */
    public static function retireCold(int $webappId, int $limit = self::MAX_BULK): array
    {
        $limit = max(1, min(self::MAX_BULK, $limit));
        $ids   = self::coldIds($webappId, $limit);
        if (!$ids) return ['ok' => true, 'count' => 0];

        try {
            $db = Database::getInstance();
            $in = implode(',', array_map('intval', $ids));

            $db->execute(
                "UPDATE contacts
                    SET status = 'unsubscribed',
                        meta = JSON_SET(COALESCE(meta, JSON_OBJECT()),
                                        '$.retired_at', CAST(UTC_TIMESTAMP() AS CHAR),
                                        '$.retired_reason', 'inaktiv'),
                        updated_at = UTC_TIMESTAMP()
                  WHERE webapp_id = ? AND id IN ({$in}) AND status = 'confirmed'",
                [$webappId]
            );
            return ['ok' => true, 'count' => count($ids)];
        } catch (\Throwable $e) {
            error_log('[ArEngagement] retireCold: ' . $e->getMessage());
            return ['ok' => false, 'count' => 0];
        }
    }
}
