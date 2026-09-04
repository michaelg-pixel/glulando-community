<?php
/**
 * ArPurchaseStopService v1.2 (04.09.2026)
 *
 * v1.2: DIE BEDINGUNG "GEKAUFT" HAT NIE ZUGETROFFEN. Im grafischen Ablauf
 *       gibt es eine Weiche "Pruefen ob: Gekauft". Der Runner
 *       (ArFlowRunnerService::condition) beantwortet sie ueber
 *       contacts.meta -> $.purchased. Geschrieben hat diesen Merker
 *       niemand — der Kauf landete ausschliesslich in
 *       ar_contact_purchases. Die Weiche schickte also JEDEN Kontakt in
 *       den Nein-Weg, auch den Kaeufer. Wer damit einen Ablauf gebaut hat
 *       ("gekauft? dann Auslieferung, sonst weiter bewerben"), hat seine
 *       Kunden weiter beworben.
 *
 *       mark() setzt den Merker jetzt mit. Bewusst hier und nicht an den
 *       Aufrufstellen: mark() ist die eine Stelle, durch die beide
 *       Kaufwege laufen (Affiliate ueber onSale, eigenes Produkt ueber
 *       onOwnSale). Ein zweiter Schreibort waere ein zweiter Ort, der
 *       vergessen werden kann.
 *
 *       WARUM ZUSAETZLICH UND NICHT STATTDESSEN: ar_contact_purchases
 *       haelt Produkt und Bestellung fest und wird fuer die Produktsperre
 *       gebraucht. Der Merker in meta ist nur eine Ja/Nein-Antwort fuer
 *       die Weiche. Beides hat seine Aufgabe.
 *
 *       Bei Ruecklauf faellt der Merker weg — aber nur, wenn der Kontakt
 *       gar nichts mehr gekauft hat. Wer zwei Produkte gekauft und eines
 *       zurueckgegeben hat, bleibt Kunde.
 *
 * v1.1: KAUFSTOPP FUER EIGENE PRODUKTE. Bisher stoppte nur der
 *       Affiliate-Weg (ArSalesService, Postback mit `cid`). Kauft jemand
 *       ein EIGENES Digistore24-Produkt, kommt der Kauf ueber den
 *       Verkaeufer-IPN (ArDigistoreController) — dort wurden zwar Tags
 *       vergeben und Folgekampagnen gestartet, die laufende Verkaufs-
 *       kampagne lief aber weiter. Der Kaeufer bekam also nach dem Kauf
 *       noch "letzte Chance". Genau das schliesst onOwnSale().
 *
 *       ZUORDNUNG OHNE KLICK: der Verkaeufer-IPN liefert die Kaeufer-Mail,
 *       also ist der Kontakt bekannt — eine Klick-Kennung braucht es hier
 *       nicht. Welche Kampagne das Produkt bewirbt, wird am Inhalt der
 *       Knoten erkannt: ein Digistore24-Link mit dieser Produkt-Id.
 *
 * Wer gekauft hat, bekommt das Angebot nicht weiter geschickt.
 *
 * WARUM DAS WICHTIGER IST ALS ES KLINGT: die Verkaufsmails nach dem Kauf
 * sind der haeufigste Grund fuer Abmeldungen und Beschwerden. Der Kunde
 * hat gerade Geld gelassen und liest dann "letzte Chance". Das kostet
 * Vertrauen, Zustellbarkeit und den Folgeumsatz.
 *
 * ZWEI FAELLE, ZWEI ANTWORTEN
 *   Verkaufskampagne (grafischer Ablauf) — bewirbt ein Produkt vom
 *     Anfang bis zum Ende. Hier wird der Lauf des Kontakts gestoppt.
 *   Dauer-Kampagne (Angebotsmotor) — bewirbt viele Produkte ueber
 *     Monate. Sie darf NICHT stoppen, sonst verliert der Kunde alle
 *     kuenftigen Angebote. Stattdessen wird nur dieses eine Produkt
 *     fuer diesen Kontakt gesperrt (ar_contact_purchases), und
 *     ArOfferPicker uebergeht es ab sofort.
 *
 * GRENZE (nur Affiliate-Weg): die Zuordnung braucht die Klick-Kennung
 * `cid`. Kauft jemand ohne vorher in der Mail geklickt zu haben, kennt
 * Digistore24 keinen Kontakt — dann wird der Verkauf verbucht, aber
 * nichts gestoppt. Das laesst sich nicht umgehen: als Affiliate bekommt
 * man keine Kaeuferadresse.
 *
 * RUECKGABE UND RUECKBUCHUNG: die Produktsperre wird aufgehoben — wer
 * zurueckgibt, darf wieder beworben werden. Ein gestoppter Kampagnenlauf
 * wird NICHT wieder gestartet: er stuende mitten in einer Abfolge, deren
 * Zeitbezug ("nur noch heute") laengst nicht mehr stimmt.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class ArPurchaseStopService
{
    /**
     * Nach einem verbuchten Kauf aufrufen (Affiliate-Weg).
     *
     * Bewusst fehlertolerant: der Verkauf ist zu diesem Zeitpunkt bereits
     * gespeichert. Ein Problem hier darf ihn nicht nachtraeglich entwerten.
     */
    public static function onSale(int $wid, ?int $contactId, ?int $flowId,
                                  string $productId, string $orderId): void
    {
        if ($wid <= 0 || !$contactId) return;

        self::mark($wid, $contactId, $productId, $orderId);

        // Dauer-Kampagnen laufen weiter — dort genuegt die Produktsperre.
        if ($flowId && !self::isYearFlow($flowId)) {
            self::stopRun($wid, $flowId, $contactId);
        }
    }

    /**
     * Nach dem Kauf eines EIGENEN Digistore24-Produkts aufrufen.
     *
     * Gestoppt wird jeder aktive Lauf des Kontakts, dessen Kampagne genau
     * dieses Produkt bewirbt. Ausgenommen bleiben:
     *
     *   • Kampagnen mit dem Startelement "Kauf ueber Digistore24" — das
     *     sind die FOLGEkampagnen. Wuerden sie mitgestoppt, haette der
     *     Kauf den Kunden zwar aus der Verkaufsstrecke geholt, ihn aber
     *     gleichzeitig aus der Auslieferung geworfen.
     *   • Dauer-Kampagnen mit Angebotsbibliothek — dort genuegt die
     *     Produktsperre, sonst verliert der Kontakt alle kuenftigen
     *     Angebote.
     *
     * NUR BEI DER ERSTZAHLUNG AUFRUFEN. Bei einer Abo-Folgezahlung wuerde
     * sonst Monat fuer Monat erneut gestoppt — und dabei irgendwann eine
     * Folgekampagne erwischen, die den Produktlink im Auslieferungstext
     * traegt.
     *
     * @return int Anzahl gestoppter Laeufe
     */
    public static function onOwnSale(int $wid, int $contactId, string $productId, string $orderId): int
    {
        if ($wid <= 0 || $contactId <= 0) return 0;

        self::mark($wid, $contactId, $productId, $orderId);

        $p = mb_substr(trim($productId), 0, 60);
        if ($p === '' || !preg_match('~^[A-Za-z0-9_-]+$~', $p)) return 0;

        try {
            // Zwei Bedingungen statt einer: die Produkt-Id allein ist eine
            // blosse Zahl und stuende sonst auch in einer Kursnummer oder
            // einem Datum. Erst zusammen mit "digistore24" im selben Knoten
            // ist es ein Werbelink auf genau dieses Produkt.
            Database::getInstance()->execute(
                "UPDATE ar_flow_runs r
                    SET r.status = 'stopped', r.updated_at = NOW()
                  WHERE r.webapp_id = ? AND r.contact_id = ? AND r.status = 'active'
                    AND EXISTS (SELECT 1 FROM ar_flow_nodes n
                                 WHERE n.flow_id = r.flow_id
                                   AND n.config LIKE '%digistore24%'
                                   AND n.config LIKE ?)
                    AND NOT EXISTS (SELECT 1 FROM ar_flow_nodes s
                                     WHERE s.flow_id = r.flow_id AND s.type = 'start_purchase')
                    AND NOT EXISTS (SELECT 1 FROM ar_year_offers o
                                     WHERE o.flow_id = r.flow_id)",
                [$wid, $contactId, '%/' . $p . '%']
            );
        } catch (\Throwable $e) {
            error_log('[ArPurchaseStop] onOwnSale: ' . $e->getMessage());
            return 0;
        }

        try {
            $r = Database::getInstance()->queryOne(
                "SELECT COUNT(*) AS n FROM ar_flow_runs
                  WHERE webapp_id = ? AND contact_id = ? AND status = 'stopped'
                    AND updated_at >= DATE_SUB(NOW(), INTERVAL 1 MINUTE)",
                [$wid, $contactId]
            );
            return $r ? (int)$r->n : 0;
        } catch (\Throwable $e) {
            return 0;
        }
    }

    /** Nach Ruecklauf (Rueckgabe, Ruecklastschrift) aufrufen. */
    public static function onRefund(int $wid, ?int $contactId, string $productId): void
    {
        if ($wid <= 0 || !$contactId || $productId === '') return;
        try {
            Database::getInstance()->execute(
                "DELETE FROM ar_contact_purchases
                  WHERE webapp_id = ? AND contact_id = ? AND product_id = ?",
                [$wid, $contactId, $productId]
            );
        } catch (\Throwable $e) {
            error_log('[ArPurchaseStop] onRefund: ' . $e->getMessage());
        }
        self::syncFlag($wid, (int)$contactId);
    }

    /**
     * Hat dieser Kontakt das Produkt gekauft?
     * Wird von ArOfferPicker nicht einzeln gefragt — der filtert in einer
     * Abfrage. Diese Methode ist fuer Bedingungen im Ablauf gedacht.
     *
     * Leere Produkt-Id = irgendein Kauf. Ohne diesen Fall liesse sich
     * "hat ueberhaupt gekauft" nicht beantworten, und genau das fragt die
     * Weiche im Ablauf.
     */
    public static function hasBought(int $wid, int $contactId, string $productId = ''): bool
    {
        if ($wid <= 0 || $contactId <= 0) return false;
        $p = mb_substr(trim($productId), 0, 60);
        try {
            if ($p === '') {
                $r = Database::getInstance()->queryOne(
                    "SELECT id FROM ar_contact_purchases
                      WHERE webapp_id = ? AND contact_id = ? LIMIT 1",
                    [$wid, $contactId]
                );
            } else {
                $r = Database::getInstance()->queryOne(
                    "SELECT id FROM ar_contact_purchases
                      WHERE webapp_id = ? AND contact_id = ? AND product_id = ? LIMIT 1",
                    [$wid, $contactId, $p]
                );
            }
            return (bool)$r;
        } catch (\Throwable $e) {
            return false;
        }
    }

    // ────────────────────────────────────────────── intern

    /** Produktsperre setzen. Ohne Produkt-Id gibt es nichts zu sperren. */
    private static function mark(int $wid, int $contactId, string $productId, string $orderId): void
    {
        $p = mb_substr(trim($productId), 0, 60);
        if ($p === '') return;
        try {
            Database::getInstance()->execute(
                "INSERT IGNORE INTO ar_contact_purchases
                   (webapp_id, contact_id, product_id, ds_order_id, created_at)
                 VALUES (?, ?, ?, ?, NOW())",
                [$wid, $contactId, $p, mb_substr($orderId, 0, 100) ?: null]
            );
        } catch (\Throwable $e) {
            error_log('[ArPurchaseStop] mark: ' . $e->getMessage());
        }
        self::setFlag($wid, $contactId);
    }

    /**
     * Kaufmerker am Kontakt setzen — die Antwort auf die Weiche "Gekauft".
     *
     * COALESCE, weil meta bei den meisten Kontakten NULL ist: JSON_SET auf
     * NULL ergibt wieder NULL, der Merker waere lautlos verschwunden.
     * Das Datum als Text, nicht als DATETIME: MySQL legt einen DATETIME in
     * JSON als eigenen Typ ab, den ein PHP-json_decode nicht zurueckliest.
     */
    private static function setFlag(int $wid, int $contactId): void
    {
        try {
            Database::getInstance()->execute(
                "UPDATE contacts
                    SET meta = JSON_SET(COALESCE(meta, JSON_OBJECT()),
                                        '$.purchased', 1,
                                        '$.purchased_at', DATE_FORMAT(NOW(), '%Y-%m-%d %H:%i:%s'))
                  WHERE id = ? AND webapp_id = ?",
                [$contactId, $wid]
            );
        } catch (\Throwable $e) {
            error_log('[ArPurchaseStop] setFlag: ' . $e->getMessage());
        }
    }

    /**
     * Nach einem Ruecklauf: Merker nur entfernen, wenn nichts mehr da ist.
     * Wer zwei Produkte gekauft und eines zurueckgegeben hat, ist weiterhin
     * Kunde und darf nicht wieder in die Verkaufsstrecke rutschen.
     */
    private static function syncFlag(int $wid, int $contactId): void
    {
        if ($wid <= 0 || $contactId <= 0) return;
        try {
            if (self::hasBought($wid, $contactId)) return;
            Database::getInstance()->execute(
                "UPDATE contacts
                    SET meta = JSON_REMOVE(meta, '$.purchased', '$.purchased_at')
                  WHERE id = ? AND webapp_id = ? AND meta IS NOT NULL",
                [$contactId, $wid]
            );
        } catch (\Throwable $e) {
            error_log('[ArPurchaseStop] syncFlag: ' . $e->getMessage());
        }
    }

    /**
     * Gehoert die Kampagne zum Angebotsmotor? Erkennbar daran, dass sie
     * eine Angebotsbibliothek hat. Eine gewoehnliche Verkaufskampagne hat
     * keine.
     */
    private static function isYearFlow(int $flowId): bool
    {
        try {
            $r = Database::getInstance()->queryOne(
                "SELECT id FROM ar_year_offers WHERE flow_id = ? LIMIT 1", [$flowId]
            );
            return (bool)$r;
        } catch (\Throwable $e) {
            // Im Zweifel NICHT stoppen: eine faelschlich gestoppte
            // Dauer-Kampagne verliert dem Kunden dauerhaft Umsatz,
            // eine Mail zu viel kostet ihn deutlich weniger.
            return true;
        }
    }

    /** Laufenden Kampagnenlauf beenden. */
    private static function stopRun(int $wid, int $flowId, int $contactId): void
    {
        try {
            Database::getInstance()->execute(
                "UPDATE ar_flow_runs
                    SET status = 'stopped', updated_at = NOW()
                  WHERE webapp_id = ? AND flow_id = ? AND contact_id = ?
                    AND status = 'active'",
                [$wid, $flowId, $contactId]
            );
        } catch (\Throwable $e) {
            error_log('[ArPurchaseStop] stopRun: ' . $e->getMessage());
        }
    }
}
