<?php
/**
 * ArDs24PostbackController v1.2 (04.09.2026)
 *
 * v1.2: MENUEPFAD KORRIGIERT. Die Anleitung nannte "Konto → S2S-Postback".
 *       So hiess es in der alten Digistore24-Oberflaeche; in der aktuellen
 *       liegt der Punkt unter "Verkaeufe & Partner → Integrationen". Wer
 *       nach dem alten Pfad sucht, findet nichts und haelt die Funktion
 *       fuer kaputt.
 *       Dazu der Hinweis auf "Verbindung testen": als Affiliate kann man
 *       keinen Testkauf fuer ein fremdes Produkt ausloesen — der Knopf in
 *       der Anbindung ist die einzige Moeglichkeit zu pruefen, ob die
 *       Adresse ueberhaupt erreichbar ist.
 *
 * v1.1: `INTERVAL ? DAY` durch einen direkt eingesetzten, vorher
 *       begrenzten Zahlenwert ersetzt. Als Platzhalter ist das Intervall
 *       nicht zuverlaessig — der Wert kommt gebunden als Zeichenkette an.
 *       Die Zahl ist durch min/max festgelegt, also keine Einfallsstelle.
 *
 * Zwei Seiten derselben Sache:
 *   receive()  oeffentlich  — Digistore24 meldet einen Kauf
 *   info()     Kunde        — zeigt die Adresse, die er dort eintraegt
 *   sales()    Kunde        — die verbuchten Verkaeufe
 *
 * ANTWORT IMMER "OK" MIT 200. Digistore24 wiederholt sonst stundenlang.
 * Auch ein unbrauchbares Postback wird quittiert — wiederholen wuerde das
 * gleiche unbrauchbare Postback erzeugen. Was fehlt, steht im Log.
 *
 * AUSNAHME: ein falscher Schluessel bekommt 403. Er ist kein Fehler in der
 * Uebertragung, sondern eine fremde Anfrage.
 *
 * GET UND POST: Digistore24 ruft je nach Einstellung anders auf. Es wird
 * aus beiden Quellen gelesen, GET hat Vorrang (dort stehen die
 * Platzhalter aus der hinterlegten Adresse).
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\ArSalesService;
use Glulando\Services\AutoresponderAccountService;

class ArDs24PostbackController
{
    /** GET|POST /api/v1/webhooks/ds24-postback/{webappId} */
    public function receive(array $params = []): void
    {
        $wid = (int)($params['webappId'] ?? 0);
        $k   = (string)($_GET['k'] ?? $_POST['k'] ?? '');

        if ($wid <= 0 || !ArSalesService::checkKey($wid, $k)) {
            http_response_code(403);
            header('Content-Type: text/plain');
            echo 'FORBIDDEN';
            exit;
        }

        $in = array_merge(is_array($_POST) ? $_POST : [], is_array($_GET) ? $_GET : []);
        unset($in['k']);

        // Platzhalter, die Digistore24 nicht ersetzt hat, sind wertlos.
        foreach ($in as $key => $val) {
            if (is_string($val) && preg_match('~^\{.*\}$~', trim($val))) $in[$key] = '';
        }

        try {
            ArSalesService::record($wid, $in);
        } catch (\Throwable $e) {
            error_log('[Ds24Postback] ' . $e->getMessage());
        }

        header('Content-Type: text/plain');
        header('Cache-Control: no-store');
        echo 'OK';
        exit;
    }

    // ────────────────────────────────────────────── Kundenansicht

    /** GET /api/v1/member/autoresponder/ds24 */
    public function info(array $params = []): void
    {
        $acc = $this->account();
        if (!$acc) return;
        $wid = (int)$acc->webapp_id;

        Response::success([
            'postback_url' => ArSalesService::postbackUrl($wid),
            'totals'       => $this->totals($wid),
            'steps'        => [
                'Bei Digistore24 oben links auf die Ansicht „Affiliate" wechseln.',
                'Links im Menü: Verkäufe & Partner → Integrationen.',
                'Oben links „Neue S2S-Postback-Anbindung hinzufügen".',
                'Name frei wählen, alle Affiliate-Partnerschaften und alle '
                    . 'Bestell-Ereignisse auswählen.',
                'Adresse unten einfügen, Währung EUR, Anbindung auf aktiv, speichern.',
                'Zum Prüfen: in der Zeile der Anbindung auf den Stift, ganz unten '
                    . '„Verbindung testen". Das Protokoll steht im Tab „Protokoll".',
            ],
            'hint' => 'Die Klick-Kennung setzt der Autoresponder selbst — '
                    . 'Digistore24-Links in deinen Mails brauchst du nicht anzupassen. '
                    . 'Die Adresse unverändert übernehmen: Digistore24 lehnt Platzhalter '
                    . 'ab, die es im Affiliate-Postback nicht gibt.',
        ]);
    }

    /** GET /api/v1/member/autoresponder/ds24/sales */
    public function sales(array $params = []): void
    {
        $acc = $this->account();
        if (!$acc) return;
        $wid = (int)$acc->webapp_id;

        $days  = isset($_GET['days'])  ? max(1, min(365, (int)$_GET['days']))  : 90;
        $limit = isset($_GET['limit']) ? max(1, min(200, (int)$_GET['limit'])) : 50;

        $rows = [];
        try {
            $rows = Database::getInstance()->query(
                "SELECT s.id, s.ds_order_id, s.ds_event, s.status, s.product_id,
                        s.product_name, s.amount, s.commission, s.currency,
                        s.flow_id, s.contact_id, s.created_at,
                        f.name AS flow_name
                   FROM ar_sales s
                   LEFT JOIN ar_flows f ON f.id = s.flow_id
                  WHERE s.webapp_id = ?
                    AND s.created_at >= DATE_SUB(NOW(), INTERVAL {$days} DAY)
                  ORDER BY s.created_at DESC
                  LIMIT {$limit}",
                [$wid]
            ) ?: [];
        } catch (\Throwable $e) {
            error_log('[Ds24Postback] sales: ' . $e->getMessage());
        }

        Response::success([
            'sales'  => $rows,
            'totals' => $this->totals($wid, $days),
            'days'   => $days,
        ]);
    }

    // ────────────────────────────────────────────── intern

    private function totals(int $wid, int $days = 90): array
    {
        $days  = max(1, min(365, $days));
        $empty = ['count' => 0, 'attributed' => 0, 'commission' => 0.0, 'revenue' => 0.0];
        try {
            $r = Database::getInstance()->queryOne(
                "SELECT COUNT(*) AS c,
                        COALESCE(SUM(send_id IS NOT NULL), 0) AS att,
                        COALESCE(SUM(commission), 0) AS com,
                        COALESCE(SUM(amount), 0) AS rev
                   FROM ar_sales
                  WHERE webapp_id = ?
                    AND created_at >= DATE_SUB(NOW(), INTERVAL {$days} DAY)",
                [$wid]
            );
            if (!$r) return $empty;
            return [
                'count'      => (int)$r->c,
                'attributed' => (int)$r->att,
                'commission' => round((float)$r->com, 2),
                // Bleibt bei Affiliate-Verkaeufen leer: den Bruttoumsatz des
                // Verkaeufers meldet Digistore24 einem Affiliate nicht.
                'revenue'    => round((float)$r->rev, 2),
            ];
        } catch (\Throwable $e) {
            return $empty;
        }
    }

    private function account(): ?object
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert', 401); return null; }

        $acc = AutoresponderAccountService::forUser((int)$user->sub);
        if (!$acc) { Response::error('Kein Autoresponder-Zugang vorhanden.', 403); return null; }
        return $acc;
    }
}
