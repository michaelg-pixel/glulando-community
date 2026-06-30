<?php
/**
 * glulando.de — SuperAdmin Mailjet Campaign Controller v1.1
 *
 * v1.1 (Stufe 3): + Glulando-Filter. Der contacts-Endpoint akzeptiert nun
 *      ?filter=... und gleicht die Mailjet-Kontakte gegen die Glulando-DB ab:
 *        - not_in_community : Kontakte OHNE users-Account (heisseste Leads)
 *        - in_community     : Kontakte MIT users-Account
 *        - plugin_buyers    : Kontakte, die ein WP-Plugin gekauft haben
 *      Mailjet kann das nicht — das ist der eigentliche USP des Tools.
 * v1.0 (Stufe 2): Listen + Kontakte aus Mailjet anzeigen.
 *
 * Endpoints (alle superadmin-gated):
 *   GET /mailjet-campaigns/lists
 *   GET /mailjet-campaigns/contacts?list_id=X&offset=0&filter=none|not_in_community|in_community|plugin_buyers
 *
 * Lesend. Veraendert nichts in Mailjet. Fail-safe: bei API-Fehler leere
 * Liste + aussagekraeftige Meldung statt 500.
 */

namespace Glulando\Controllers;

use Glulando\Core\Response;
use Glulando\Core\Database;
use Glulando\Services\MailjetContactService;

class SuperAdminMailjetCampaignController
{
    private MailjetContactService $mailjet;
    private Database $db;

    private const VALID_FILTERS = ['none', 'not_in_community', 'in_community', 'plugin_buyers'];

    public function __construct()
    {
        $this->mailjet = new MailjetContactService();
        $this->db = Database::getInstance();
    }

    /**
     * GET /mailjet-campaigns/lists
     */
    public function lists(array $params = []): void
    {
        if (!$this->mailjet->isConfigured()) {
            Response::error('Mailjet ist nicht konfiguriert. Bitte API-Keys unter Integrationen hinterlegen.', 400);
            return;
        }

        $lists = $this->mailjet->getLists(100);
        Response::success([
            'lists' => $lists,
            'count' => count($lists),
        ]);
    }

    /**
     * GET /mailjet-campaigns/contacts?list_id=X&offset=0&filter=...
     */
    public function contacts(array $params = []): void
    {
        if (!$this->mailjet->isConfigured()) {
            Response::error('Mailjet ist nicht konfiguriert.', 400);
            return;
        }

        $listId = (int)($_GET['list_id'] ?? 0);
        if ($listId <= 0) {
            Response::error('list_id fehlt oder ungueltig.', 422);
            return;
        }

        $offset = max(0, (int)($_GET['offset'] ?? 0));
        $limit  = 1000;
        $filter = (string)($_GET['filter'] ?? 'none');
        if (!in_array($filter, self::VALID_FILTERS, true)) {
            $filter = 'none';
        }

        $res = $this->mailjet->getContactsInList($listId, $limit, $offset);
        if (!$res['ok']) {
            Response::error('Kontakte konnten nicht geladen werden (Mailjet-API-Fehler).', 502);
            return;
        }

        $rawCount = count($res['contacts']);
        $contacts = $res['contacts'];

        // v1.1: Glulando-Filter anwenden (DB-Abgleich per E-Mail).
        if ($filter !== 'none' && $rawCount > 0) {
            $contacts = $this->applyGlulandoFilter($contacts, $filter);
        }

        $hasMore = ($offset + $rawCount) < $res['total'];

        Response::success([
            'contacts'      => array_values($contacts),
            'total'         => $res['total'],
            'offset'        => $offset,
            'returned_raw'  => $rawCount,
            'returned'      => count($contacts),
            'filter'        => $filter,
            'has_more'      => $hasMore,
            'next_offset'   => $hasMore ? $offset + $limit : null,
        ]);
    }

    /**
     * Gleicht Mailjet-Kontakte gegen die Glulando-DB ab und gibt nur die
     * passenden zurueck. Abgleich case-insensitiv per E-Mail.
     *
     * @param array<int,array{email:string,name:string,contact_id:int}> $contacts
     * @return array<int,array{email:string,name:string,contact_id:int}>
     */
    private function applyGlulandoFilter(array $contacts, string $filter): array
    {
        // E-Mails der aktuellen Seite einsammeln (lowercase).
        $emails = [];
        foreach ($contacts as $c) {
            $e = strtolower(trim((string)($c['email'] ?? '')));
            if ($e !== '') $emails[$e] = true;
        }
        if (empty($emails)) return [];

        $emailList = array_keys($emails);
        $placeholders = implode(',', array_fill(0, count($emailList), '?'));

        // Je nach Filter die Menge der "Treffer"-E-Mails aus der DB holen.
        $matchSet = [];
        try {
            if ($filter === 'not_in_community' || $filter === 'in_community') {
                $rows = $this->db->query(
                    "SELECT LOWER(email) AS e FROM users
                      WHERE email IS NOT NULL AND email <> ''
                        AND LOWER(email) IN ($placeholders)",
                    $emailList
                );
                foreach (($rows ?: []) as $r) $matchSet[$r->e] = true;

                // not_in_community = NICHT im Treffer-Set; in_community = im Set.
                $wantInSet = ($filter === 'in_community');
                return array_filter($contacts, function ($c) use ($matchSet, $wantInSet) {
                    $e = strtolower(trim((string)($c['email'] ?? '')));
                    $isMember = isset($matchSet[$e]);
                    return $wantInSet ? $isMember : !$isMember;
                });
            }

            if ($filter === 'plugin_buyers') {
                // customer_email aus Lizenzen (Plugin-Kaeufer).
                $rows = $this->db->query(
                    "SELECT LOWER(customer_email) AS e FROM wp_plugin_licenses
                      WHERE customer_email IS NOT NULL AND customer_email <> ''
                        AND LOWER(customer_email) IN ($placeholders)",
                    $emailList
                );
                foreach (($rows ?: []) as $r) $matchSet[$r->e] = true;

                return array_filter($contacts, function ($c) use ($matchSet) {
                    $e = strtolower(trim((string)($c['email'] ?? '')));
                    return isset($matchSet[$e]);
                });
            }
        } catch (\Throwable $ex) {
            error_log('[MailjetCampaign] Filter-Fehler: ' . $ex->getMessage());
            // Im Fehlerfall ungefiltert zurueck (sicherer als leere Liste).
            return $contacts;
        }

        return $contacts;
    }
}
