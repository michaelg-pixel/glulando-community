<?php
/**
 * ArPurchaseStopService v1.0 (27.08.2026)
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
 * GRENZE: die Zuordnung braucht die Klick-Kennung `cid`. Kauft jemand
 * ohne vorher in der Mail geklickt zu haben, kennt Digistore24 keinen
 * Kontakt — dann wird der Verkauf verbucht, aber nichts gestoppt. Das
 * laesst sich nicht umgehen: als Affiliate bekommt man keine
 * Kaeuferadresse, ueber die man nachtraeglich zuordnen koennte.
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
     * Nach einem verbuchten Kauf aufrufen.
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
    }

    /**
     * Hat dieser Kontakt das Produkt gekauft?
     * Wird von ArOfferPicker nicht einzeln gefragt — der filtert in einer
     * Abfrage. Diese Methode ist fuer Bedingungen im Ablauf gedacht.
     */
    public static function hasBought(int $wid, int $contactId, string $productId): bool
    {
        if ($wid <= 0 || $contactId <= 0 || $productId === '') return false;
        try {
            $r = Database::getInstance()->queryOne(
                "SELECT id FROM ar_contact_purchases
                  WHERE webapp_id = ? AND contact_id = ? AND product_id = ? LIMIT 1",
                [$wid, $contactId, $productId]
            );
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
