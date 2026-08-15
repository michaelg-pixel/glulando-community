<?php
/**
 * glulando — ReferralInviteController v1.0
 *
 * Der EINZIGE oeffentliche Endpunkt der Geschenk-Kette. Der Geworbene hat
 * noch kein Konto, deshalb kein Auth. Eigener Controller statt Erweiterung
 * von ReferralGiftController — der ist komplett auth-gated, und ein
 * oeffentlicher Endpunkt gehoert nicht in dieselbe Klasse.
 *
 * DATENSPARSAMKEIT: Herausgegeben wird ausschliesslich das, was der Hero auf
 * /register anzeigt — Vorname des Werbers, Community-Name, Geschenk-Titel und
 * Bild. KEINE E-Mail, keine IDs, keine Statistik. Ein Promo-Code erlaubt damit
 * keine Profilbildung ueber den Werber.
 *
 * Bei unbekanntem Code gibt es bewusst eine neutrale 200-Antwort
 * (found=false) statt 404 — so laesst sich ueber den Endpunkt nicht
 * durchprobieren, welche Promo-Codes existieren.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\ReferralGiftService;

class ReferralInviteController
{
    /** GET /api/v1/referral/invite/{code} — public */
    public function publicInvite(array $params = []): void
    {
        $code = (string) ($params['code'] ?? '');
        $none = ['found' => false];

        if (!preg_match('/^[a-zA-Z0-9_\-]{3,100}$/', $code)) {
            Response::success($none);
            return;
        }

        $db = Database::getInstance();

        try {
            $row = $db->queryOne(
                "SELECT a.webapp_id, a.welcome_gift_ref,
                        u.first_name, u.name,
                        w.name AS community_name
                 FROM affiliates a
                 JOIN users u ON u.id = a.user_id
                 LEFT JOIN webapps w ON w.id = a.webapp_id
                 WHERE a.promo_code = ? AND a.status = 'active'
                 LIMIT 1",
                [$code]
            );
        } catch (\Throwable $e) {
            error_log('[ReferralInvite] lookup failed: ' . $e->getMessage());
            Response::success($none);
            return;
        }

        if (!$row) { Response::success($none); return; }

        $wid = (int) ($row->webapp_id ?? 0);

        // Nur der Vorname — nie Nachname oder E-Mail.
        $first = trim((string) ($row->first_name ?? ''));
        if ($first === '') {
            $first = trim(explode(' ', (string) ($row->name ?? ''))[0]);
        }

        // Geschenk: Wahl des Werbers, erneut gegen den Admin-Pool geprueft.
        $gift = ReferralGiftService::sanitizeChoice($wid, $row->welcome_gift_ref ?? null);

        Response::success([
            'found'          => true,
            'referrer_name'  => $first !== '' ? $first : null,
            'community_name' => $row->community_name ?: null,
            'gift'           => $gift ? [
                'type'  => $gift['type'],
                'title' => $gift['title'],
                'label' => ReferralGiftService::label($gift),
                'image' => $gift['image'] ?: null,
                'icon'  => $gift['icon'],
            ] : null,
        ]);
    }
}
