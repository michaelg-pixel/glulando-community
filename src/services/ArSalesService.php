<?php
/**
 * ArSalesService v1.4 (04.09.2026)
 *
 * v1.4: KAUF-TAGS AUCH BEIM AFFILIATE-VERKAUF. Bisher wurde beim
 *       Fremdprodukt zwar gestoppt und `meta.purchased` gesetzt, aber
 *       kein Tag vergeben — mit der Begruendung, ein Tag wuerde jede
 *       Kampagne mit dem Startelement "Tag wird vergeben" ausloesen.
 *       Genau das ist inzwischen der gewollte Weg: Verkaufskampagne endet
 *       beim Kauf, Tag uebergibt an die Folgekampagne. Ohne Tag war der
 *       Affiliate-Weg die einzige Stelle, an der die Uebergabe fehlte —
 *       der Kaeufer fiel am Ende der Strecke ins Leere.
 *
 *       ZWEI TAGS, wie beim eigenen Produkt (ArDigistoreController):
 *       `kaeufer` allgemein und `gekauft-{produktID}` produktgenau. Gleiche
 *       Schluessel auf beiden Wegen, damit EINE Folgekampagne fuer beide
 *       Faelle reicht.
 *
 *       BEI RUECKGABE wird `kaeufer` wieder entzogen und
 *       `rueckerstattung` gesetzt. Der Merker `meta.purchased` bleibt
 *       unangetastet (siehe v1.3) — der Tag ist die Steuergroesse, der
 *       Merker die Historie.
 *
 * v1.3: Ein zugeordneter Affiliate-Kauf setzt jetzt zusaetzlich
 *       `contacts.meta.purchased`. Ohne das lief die Verzweigung
 *       "Gekauft?" im Ablauf immer auf "Nein": sie liest meta.purchased,
 *       und das schrieb bisher nur der Verkaeufer-IPN (eigene Produkte).
 *       Der Kaufstopp funktionierte davon unabhaengig — hier geht es
 *       allein darum, dass die Kampagne den Kauf auch SEHEN kann.
 *       Bei Ruecker­stattung wird der Merker NICHT entfernt — der eigene
 *       IPN tut das ebenfalls nicht, und ein zurueckgegebenes Fremd-
 *       produkt darf einen echten Kauf nicht ueberschreiben.
 * v1.2: Nach der Verbuchung wird ArPurchaseStopService angestossen —
 *       ein Kaeufer soll die Verkaufsmails zu diesem Produkt nicht
 *       weiter bekommen. Bewusst NACH dem Speichern und in einem
 *       eigenen try/catch: der Verkauf ist dann schon sicher abgelegt,
 *       ein Problem beim Stoppen darf ihn nicht entwerten.
 * v1.1: Host-Pruefung als Endungsvergleich statt fester Liste — sonst
 *       faellt jede Landes- oder Unterdomain durchs Raster und der Kauf
 *       waere nicht mehr zuzuordnen.
 *
 * Affiliate-Verkaeufe aus Kampagnen-Mails messbar machen.
 *
 * WARUM: bisher endet die Messung beim Klick. Ob aus dem Klick ein Kauf
 * wurde, weiss nur Digistore24 — der Checkout laeuft dort, nicht hier.
 * Digistore24 meldet den Kauf per S2S-Postback zurueck, sofern der
 * Werbelink eine Klick-Kennung (Parameter `cid`) mitfuehrt.
 *
 * ABLAUF
 *   1. Klick auf einen Digistore24-Link in der Mail laeuft ohnehin ueber
 *      /api/v1/t/c/{token}. Dort wird `cid=g{send_id}` angehaengt.
 *   2. Digistore24 merkt sich die Kennung bis zum Kauf.
 *   3. Beim Kauf ruft Digistore24 die Postback-Adresse des Mandanten auf.
 *   4. Hier wird der Kauf auf Sendung, Kampagne und Kontakt zurueckgefuehrt.
 *   5. Der Kontakt bekommt dieses Angebot nicht mehr (v1.2), gilt im
 *      Ablauf als Kaeufer (v1.3) und wird getaggt (v1.4).
 *
 * KEINE SIGNATUR: anders als der Verkaeufer-IPN traegt das Affiliate-
 * Postback kein `sha_sign`. Abgesichert wird ueber einen Schluessel in der
 * Adresse, der aus JWT_SECRET je Mandant abgeleitet wird.
 *
 * KEINE KAEUFERDATEN: als Affiliate liefert Digistore24 weder Name noch
 * E-Mail des Kaeufers. Die Zuordnung laeuft ausschliesslich ueber `cid`.
 * Ohne `cid` wird der Verkauf trotzdem verbucht, nur ohne Kontaktbezug —
 * verloren gehen darf er nie.
 *
 * IDEMPOTENZ: UNIQUE (webapp_id, ds_order_id, ds_event, pay_seq). Eine
 * doppelte Zustellung laeuft in den Schluesselkonflikt und wird verworfen.
 * Ratenzahlungen unterscheiden sich ueber `pay_seq`.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class ArSalesService
{
    /** Domain-Endungen, an die eine Klick-Kennung angehaengt wird. */
    private const HOST_SUFFIXES = ['digistore24.com', 'digistore24.de', 'digistore24.eu'];

    // ─────────────────────────────────────────── Adresse + Schluessel

    /** Schluessel je Mandant. Deterministisch, nicht gespeichert. */
    public static function key(int $wid): string
    {
        $secret = (string)($_ENV['JWT_SECRET'] ?? (getenv('JWT_SECRET') ?: ''));
        return substr(hash_hmac('sha256', 'ds24pb:' . $wid, $secret), 0, 24);
    }

    public static function checkKey(int $wid, string $given): bool
    {
        return $given !== '' && hash_equals(self::key($wid), $given);
    }

    /** Die Adresse, die der Kunde bei Digistore24 hinterlegt. */
    public static function postbackUrl(int $wid): string
    {
        $host = $_ENV['APP_HOST'] ?? ($_SERVER['HTTP_HOST'] ?? 'glulando.de');
        return 'https://' . $host . '/api/v1/webhooks/ds24-postback/' . $wid
            . '?k=' . self::key($wid)
            . '&cid={cid}&order={order_id}&event={order_type}'
            . '&amount={amount_affiliate}&gross={amount_gross}&currency={currency}'
            . '&product={product_id}&pname={product_name}&seq={pay_sequence_no}';
    }

    // ─────────────────────────────────────────── Klick-Kennung

    /**
     * Endungsvergleich statt fester Liste: www., checkout., go. und
     * kuenftige Unterdomains sollen ohne Nachpflege mitzaehlen. Der Punkt
     * vor der Endung verhindert, dass "meindigistore24.com" mitgeht.
     */
    public static function isDs24(string $url): bool
    {
        $host = strtolower((string)parse_url($url, PHP_URL_HOST));
        if ($host === '') return false;
        foreach (self::HOST_SUFFIXES as $s) {
            if ($host === $s || str_ends_with($host, '.' . $s)) return true;
        }
        return false;
    }

    /**
     * Haengt `cid` an einen Digistore24-Link an.
     *
     * Bewusst erst nach der Host-Pruefung wird die Datenbank befragt —
     * die grosse Mehrheit der Klicks geht nicht zu Digistore24 und soll
     * keine zusaetzliche Abfrage ausloesen.
     *
     * Ein bereits vorhandenes `cid` bleibt unangetastet: wer es selbst
     * setzt, hat einen Grund dafuer.
     */
    public static function withCid(string $url, string $token): string
    {
        try {
            if ($url === '' || !self::isDs24($url)) return $url;
            if (preg_match('~[?&]cid=~i', $url)) return $url;
            if (!preg_match('~^[a-f0-9]{32}$~', $token)) return $url;

            $s = Database::getInstance()->queryOne(
                "SELECT id FROM ar_mail_sends WHERE token = ? LIMIT 1", [$token]
            );
            if (!$s) return $url;

            return $url . (strpos($url, '?') === false ? '?' : '&') . 'cid=g' . (int)$s->id;
        } catch (\Throwable $e) {
            error_log('[ArSales] withCid: ' . $e->getMessage());
            return $url;   // Weiterleitung geht immer vor
        }
    }

    // ─────────────────────────────────────────── Verbuchung

    /** Ereignisname von Digistore24 auf einen Status abbilden. */
    private static function status(string $event): string
    {
        $e = strtolower(trim($event));
        if ($e === '') return 'sale';
        if (strpos($e, 'test') !== false)       return 'test';
        if (strpos($e, 'refund') !== false)     return 'refund';
        if (strpos($e, 'chargeback') !== false) return 'chargeback';
        if (strpos($e, 'missed') !== false)     return 'missed';
        return 'sale';
    }

    /**
     * Verbucht ein Postback.
     *
     * @param array $in cid, order, event, amount, gross, currency,
     *                  product, pname, seq
     * @return bool true = gespeichert oder bereits bekannt
     */
    public static function record(int $wid, array $in): bool
    {
        $order = trim((string)($in['order'] ?? ''));
        if ($wid <= 0 || $order === '') return false;

        $event  = trim((string)($in['event'] ?? 'payment'));
        $status = self::status($event);
        if ($status === 'test') return true;   // Verbindungstest nie verbuchen

        $cid = trim((string)($in['cid'] ?? ''));
        [$sendId, $flowId, $contactId] = self::resolve($wid, $cid);

        $commission = self::money($in['amount'] ?? null);
        $amount     = self::money($in['gross'] ?? null);
        if ($status === 'refund' || $status === 'chargeback') {
            if ($commission !== null) $commission = -abs($commission);
            if ($amount !== null)     $amount     = -abs($amount);
        }

        $currency = strtoupper(substr(trim((string)($in['currency'] ?? '')), 0, 3));
        if ($currency === '') $currency = 'EUR';

        $product = mb_substr(trim((string)($in['product'] ?? '')), 0, 60);
        $pname   = mb_substr(trim((string)($in['pname'] ?? '')), 0, 190);
        $seq     = max(0, (int)($in['seq'] ?? 0));

        try {
            Database::getInstance()->execute(
                "INSERT IGNORE INTO ar_sales
                   (webapp_id, send_id, flow_id, contact_id, cid, ds_order_id, ds_event,
                    pay_seq, product_id, product_name, amount, commission, currency,
                    status, raw, created_at)
                 VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,NOW())",
                [
                    $wid, $sendId, $flowId, $contactId,
                    $cid !== '' ? mb_substr($cid, 0, 64) : null,
                    mb_substr($order, 0, 100),
                    mb_substr($event !== '' ? $event : 'payment', 0, 40),
                    $seq,
                    $product !== '' ? $product : null,
                    $pname !== '' ? $pname : null,
                    $amount, $commission, $currency, $status,
                    json_encode($in, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                ]
            );
        } catch (\Throwable $e) {
            error_log('[ArSales] record: ' . $e->getMessage());
            return false;
        }

        // v1.2: Werbung fuer ein gekauftes Produkt beenden.
        // Beide Wege sind in sich wiederholbar — eine doppelte Zustellung
        // richtet hier nichts an.
        try {
            if ($status === 'sale') {
                ArPurchaseStopService::onSale($wid, $contactId, $flowId, $product, $order);
            } elseif ($status === 'refund' || $status === 'chargeback') {
                ArPurchaseStopService::onRefund($wid, $contactId, $product);
            }
        } catch (\Throwable $e) {
            error_log('[ArSales] stop: ' . $e->getMessage());
        }

        // v1.3: Kauf am Kontakt vermerken, damit die Verzweigung "Gekauft?"
        // ihn sieht. Eigener try/catch und ganz am Ende: der Verkauf ist
        // bereits sicher abgelegt und darf daran nicht mehr scheitern.
        try {
            if ($status === 'sale' && $contactId) {
                self::markPurchased($wid, (int)$contactId, $product, $order);
            }
        } catch (\Throwable $e) {
            error_log('[ArSales] mark: ' . $e->getMessage());
        }

        // v1.4: Uebergabe an die Folgekampagne. Nur bei der Erstzahlung —
        // bei einer Rate oder Abo-Zahlung ist der Tag laengst gesetzt, und
        // ein erneutes Setzen brauchte niemand.
        try {
            if ($contactId && $status === 'sale' && $seq <= 1) {
                self::tagBuyer($wid, (int)$contactId, $product);
            } elseif ($contactId && ($status === 'refund' || $status === 'chargeback')) {
                self::untagBuyer($wid, (int)$contactId, $product);
            }
        } catch (\Throwable $e) {
            error_log('[ArSales] tag: ' . $e->getMessage());
        }

        return true;
    }

    /**
     * Kauf-Tags setzen. Gleiche Schluessel wie beim eigenen Produkt, damit
     * eine einzige Folgekampagne beide Wege bedient.
     *
     * Die Kampagne startet nicht sofort, sondern beim naechsten Cron-Lauf:
     * ArFlowRunnerService::enrollDue() sucht Kontakte mit dem Tag, die noch
     * keinen Lauf in dieser Kampagne haben. Das ist Absicht — so greift der
     * Tag auch dann, wenn die Folgekampagne erst spaeter aktiviert wird.
     */
    private static function tagBuyer(int $wid, int $contactId, string $product): void
    {
        ContactService::tag($contactId, $wid, 'kaeufer', 'ds24-affiliate', "K\u{00E4}ufer");
        if ($product !== '') {
            ContactService::tag($contactId, $wid, 'gekauft-' . $product, 'ds24-affiliate',
                'Gekauft: ' . $product);
        }
    }

    /** Nach Ruecklauf: Kaeufer-Tag weg, Ruecklauf-Tag drauf. */
    private static function untagBuyer(int $wid, int $contactId, string $product): void
    {
        ContactService::untag($contactId, $wid, 'kaeufer');
        if ($product !== '') ContactService::untag($contactId, $wid, 'gekauft-' . $product);
        ContactService::tag($contactId, $wid, 'rueckerstattung', 'ds24-affiliate',
            "R\u{00FC}ckerstattung");
    }

    /**
     * Setzt den Kauf-Merker am Kontakt.
     *
     * JSON_SET statt Auslesen und Zurueckschreiben: so bleiben andere
     * Felder in meta erhalten, auch wenn zwei Postbacks gleichzeitig
     * eintreffen. COALESCE faengt einen leeren Kontakt ab (meta ist NULL,
     * bis zum ersten Mal etwas hineingeschrieben wird).
     */
    private static function markPurchased(int $wid, int $contactId, string $product, string $order): void
    {
        if ($wid <= 0 || $contactId <= 0) return;
        Database::getInstance()->execute(
            "UPDATE contacts
                SET meta = JSON_SET(COALESCE(meta, JSON_OBJECT()),
                                    '$.purchased', TRUE,
                                    '$.purchased_at', ?,
                                    '$.purchased_product', ?,
                                    '$.purchased_order', ?),
                    updated_at = NOW()
              WHERE id = ? AND webapp_id = ? LIMIT 1",
            [
                gmdate('Y-m-d H:i:s'),
                $product !== '' ? $product : null,
                mb_substr($order, 0, 100),
                $contactId,
                $wid,
            ]
        );
    }

    /**
     * `cid` aufloesen. Format `g{send_id}`.
     *
     * Die Sendung muss demselben Mandanten gehoeren — sonst koennte eine
     * fremde Kennung einen Verkauf im falschen Mandanten verankern.
     *
     * @return array{0:?int,1:?int,2:?int}
     */
    private static function resolve(int $wid, string $cid): array
    {
        if ($cid === '' || !preg_match('~^g(\d+)$~', $cid, $m)) return [null, null, null];
        try {
            $s = Database::getInstance()->queryOne(
                "SELECT id, flow_id, contact_id FROM ar_mail_sends
                  WHERE id = ? AND webapp_id = ? LIMIT 1",
                [(int)$m[1], $wid]
            );
            if (!$s) return [null, null, null];
            return [(int)$s->id, (int)$s->flow_id, (int)$s->contact_id];
        } catch (\Throwable $e) {
            return [null, null, null];
        }
    }

    /** Betraege kommen mal mit Punkt, mal mit Komma. */
    private static function money($v): ?float
    {
        if ($v === null || $v === '') return null;
        $s = str_replace([' ', "\xc2\xa0"], '', (string)$v);
        if (strpos($s, ',') !== false && strpos($s, '.') !== false) {
            $s = str_replace('.', '', $s);
        }
        $s = str_replace(',', '.', $s);
        return is_numeric($s) ? round((float)$s, 2) : null;
    }
}
