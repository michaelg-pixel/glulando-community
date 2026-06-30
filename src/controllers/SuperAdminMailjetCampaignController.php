<?php
/**
 * glulando.de — SuperAdmin Mailjet Campaign Controller v1.0
 *
 * Stufe 2 des Mailjet-Kampagnen-Features: Listen + Kontakte aus Mailjet im
 * SuperAdmin anzeigen. Versand (Stufe 4) und Glulando-Filter (Stufe 3) folgen.
 *
 * Endpoints (alle superadmin-gated):
 *   GET /api/v1/superadmin/mailjet-campaigns/lists
 *       -> alle Mailjet-Kontaktlisten (id, name, subscriber_count)
 *   GET /api/v1/superadmin/mailjet-campaigns/contacts?list_id=X&offset=0
 *       -> Kontakte einer Liste (paginiert, max 1000/Call)
 *
 * Lesend. Veraendert nichts in Mailjet. Fail-safe: bei API-Fehler leere
 * Liste + aussagekraeftige Meldung statt 500.
 */

namespace Glulando\Controllers;

use Glulando\Core\Response;
use Glulando\Services\MailjetContactService;

class SuperAdminMailjetCampaignController
{
    private MailjetContactService $mailjet;

    public function __construct()
    {
        $this->mailjet = new MailjetContactService();
    }

    /**
     * GET /mailjet-campaigns/lists
     * Liefert alle Mailjet-Kontaktlisten des Accounts.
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
     * GET /mailjet-campaigns/contacts?list_id=X&offset=0
     * Liefert Kontakte einer Liste, paginiert (1000/Seite).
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

        $res = $this->mailjet->getContactsInList($listId, $limit, $offset);
        if (!$res['ok']) {
            Response::error('Kontakte konnten nicht geladen werden (Mailjet-API-Fehler).', 502);
            return;
        }

        $hasMore = ($offset + count($res['contacts'])) < $res['total'];

        Response::success([
            'contacts'    => $res['contacts'],
            'total'       => $res['total'],
            'offset'      => $offset,
            'returned'    => count($res['contacts']),
            'has_more'    => $hasMore,
            'next_offset' => $hasMore ? $offset + $limit : null,
        ]);
    }
}
