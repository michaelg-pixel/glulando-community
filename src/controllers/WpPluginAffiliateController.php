<?php
/**
 * glulando.de — WpPluginAffiliateController v1.0 (20.05.2026)
 *
 * Public-Endpoints (kein Auth, Sicherheit via share_token):
 *   GET  /api/v1/public/wp-plugin-affiliate?t={token}     - Profil + Status
 *   POST /api/v1/public/wp-plugin-affiliate/activate      - DS24-ID setzen
 *   GET  /api/v1/public/wp-plugin-affiliate/links?t={token} - Share-Links
 */

namespace Glulando\Controllers;

use Glulando\Core\Response;
use Glulando\Services\WpPluginAffiliateService;

class WpPluginAffiliateController
{
    private WpPluginAffiliateService $svc;

    public function __construct() { $this->svc = new WpPluginAffiliateService(); }

    public function show(): void
    {
        $token = (string)($_GET['t'] ?? '');
        $profile = $this->svc->getByToken($token);
        if (!$profile) { Response::error('Token ungueltig oder abgelaufen', 404); return; }

        Response::success([
            'email'             => $profile->customer_email,
            'has_ds24_id'       => !empty($profile->ds24_affiliate_id),
            'ds24_affiliate_id' => $profile->ds24_affiliate_id,
            'activated_at'      => $profile->activated_at,
            'total_clicks'      => (int)$profile->total_clicks,
            'total_sales'       => (int)$profile->total_sales,
        ]);
    }

    public function activate(): void
    {
        $data = json_decode(file_get_contents('php://input') ?: '', true) ?: [];
        $token  = (string)($data['token'] ?? '');
        $ds24Id = (string)($data['ds24_affiliate_id'] ?? '');

        if ($token === '' || $ds24Id === '') {
            Response::error('Token und DS24-ID erforderlich', 400);
            return;
        }

        $result = $this->svc->activate($token, $ds24Id);
        if (!$result['success']) {
            Response::error($result['error'] ?? 'Aktivierung fehlgeschlagen', 400);
            return;
        }
        Response::success(['message' => $result['message']]);
    }

    public function links(): void
    {
        $token = (string)($_GET['t'] ?? '');
        $profile = $this->svc->getByToken($token);
        if (!$profile) { Response::error('Token ungueltig', 404); return; }
        if (empty($profile->ds24_affiliate_id)) {
            Response::error('Bitte erst DS24-ID hinterlegen', 400);
            return;
        }
        Response::success([
            'ds24_affiliate_id' => $profile->ds24_affiliate_id,
            'plugins' => $this->svc->buildShareLinks((string)$profile->ds24_affiliate_id),
        ]);
    }
}
