<?php
/**
 * glulando.de — WsfCustomStopService v1.0 (19.08.2026)
 *
 * Kauf-Stopp ueber die DS24-Kennung `custom`, die WsfStepExecutor v1.7 an
 * jeden Checkout-Link haengt (Format: wsf{run_id}). Digistore24 spiegelt
 * diesen Wert unveraendert im IPN zurueck.
 *
 * WARUM ZUSAETZLICH ZU WsfRunnerService: Dort gibt es bereits zwei Wege,
 * einen Kauf zu erkennen — ueber die Kurs-Einschreibung
 * (cancelPurchasedRuns) und ueber Produkt-ID + Kaeufer-E-Mail
 * (cancelDs24ProductRuns). Beide setzen voraus, dass sich der Kaeufer
 * zuordnen laesst:
 *   - Weg 1 braucht einen Kurs mit DS24-Produkt (wsf_sequences.course_id);
 *     bei Plan-, Abo- oder extern ausgelieferten Produkten entsteht nie eine
 *     course_enrollments-Zeile.
 *   - Weg 2 braucht IDENTISCHE E-Mail-Adressen. Wer mit seiner PayPal-, Firmen-
 *     oder Zweitadresse bezahlt, wird nicht erkannt.
 * In beiden Luecken bekam der Kunde weiter Einwand-Post, Last-Call und Push
 * mit laufendem Countdown — fuer ein Produkt, das er bezahlt hat. Das ist der
 * teuerste Fehler, den dieser Funnel machen kann.
 *
 * Die custom-Kennung haengt am LAUF, nicht an einer Person, und ist damit
 * unabhaengig von Adresse, Produktart und Kurs-Verknuepfung.
 *
 * EIGENE KLASSE statt Erweiterung von WsfRunnerService: additiv, damit der
 * bestehende Kauf-Stopp beim Deploy unangetastet bleibt. Die drei Wege sind
 * bewusst redundant — ein doppelt erkannter Kauf ist folgenlos
 * (cancelForPurchase ist idempotent), ein uebersehener nicht.
 *
 * ZEITBASIS: audit_log.created_at wird per MySQL-NOW() geschrieben und ist
 * UTC — wie wsf_runs.start_at. Kein PHP-date().
 *
 * Ein Zeitvergleich gegen start_at ist hier NICHT noetig: die Kennung
 * entsteht erst mit dem Lauf, ein aelterer Kauf kann sie gar nicht tragen.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class WsfCustomStopService
{
    /** Muss zu WsfStepExecutor::CUSTOM_PREFIX passen. */
    private const PREFIX = 'wsf';
    private const LOOKBACK_DAYS = 30;
    private const SCAN_LIMIT = 2000;

    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    /** @return int Anzahl beendeter Laeufe */
    public function processDue(): int
    {
        $runIds = $this->purchasedRunIds();
        if (empty($runIds)) return 0;

        $ids = implode(',', $runIds);
        try {
            $rows = $this->db->query(
                "SELECT id FROM wsf_runs WHERE status = 'active' AND id IN ({$ids})"
            );
        } catch (\Throwable $e) {
            error_log('[WsfCustomStop] aktive Laeufe: ' . $e->getMessage());
            return 0;
        }
        if (empty($rows)) return 0;

        $svc = new WsfRunService();
        $n = 0;
        foreach ($rows as $r) {
            if ($svc->cancelForPurchase((int)$r->id)) {
                $n++;
                error_log('[WsfCustomStop] Kauf-Stopp (custom): Lauf ' . (int)$r->id . ' beendet');
            }
        }
        return $n;
    }

    /**
     * Lauf-IDs aus den custom-Kennungen der IPNs.
     * @return int[]
     */
    private function purchasedRunIds(): array
    {
        try {
            $rows = $this->db->query(
                "SELECT DISTINCT JSON_UNQUOTE(JSON_EXTRACT(al.new_value, '$.custom')) AS tag
                 FROM audit_log al
                 WHERE al.action = 'digistore24_ipn'
                   AND al.created_at >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL " . self::LOOKBACK_DAYS . " DAY)
                   AND JSON_UNQUOTE(JSON_EXTRACT(al.old_value, '$.event')) IN ('payment', 'subscription_payment')
                   AND JSON_UNQUOTE(JSON_EXTRACT(al.new_value, '$.custom')) LIKE '" . self::PREFIX . "%'
                 ORDER BY al.created_at DESC
                 LIMIT " . self::SCAN_LIMIT
            );
        } catch (\Throwable $e) {
            error_log('[WsfCustomStop] IPN-Scan: ' . $e->getMessage());
            return [];
        }
        if (empty($rows)) return [];

        $out = [];
        foreach ($rows as $row) {
            $tag = trim((string)($row->tag ?? ''));
            // Strikt: nur exakt "wsf<Ziffern>". Alles andere stammt aus einer
            // anderen Quelle und darf keinen Lauf beenden.
            if (!preg_match('/^' . self::PREFIX . '([0-9]{1,12})$/', $tag, $m)) continue;
            $id = (int)$m[1];
            if ($id > 0) $out[$id] = $id;
        }
        return array_values($out);
    }
}
