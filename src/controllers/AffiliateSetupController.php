<?php
/**
 * AffiliateSetupController v1.0 (LITE) — 30.04.2026
 *
 * Verwaltet die DS24-Affiliate-ID und Community-Nische des Admins.
 * Wird auf /admin/referral als Card oben eingeblendet.
 *
 * Routen:
 *   GET   /admin/affiliate/setup   -> liefert ds24_affiliate_id + niche
 *   PATCH /admin/affiliate/setup   -> speichert beide Werte
 */
namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class AffiliateSetupController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    private function authAdmin(): array
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user || !in_array($user->role ?? '', ['admin', 'superadmin'], true)) {
            Response::error('Nur Admin/SuperAdmin', 403);
            exit;
        }
        $wid = (int)($GLOBALS['webapp_id'] ?? 1);
        $tid = (int)($GLOBALS['tenant_id'] ?? 0);
        if ($tid <= 0) {
            // Fallback: tenant_id ueber webapp_id ermitteln
            $row = $this->db->queryOne('SELECT tenant_id FROM webapps WHERE id = ?', [$wid]);
            $tid = (int)($row->tenant_id ?? 0);
        }
        if ($tid <= 0) {
            Response::error('Tenant nicht gefunden', 404);
            exit;
        }
        return ['user' => $user, 'wid' => $wid, 'tid' => $tid];
    }

    public function get(array $params = []): void
    {
        $ctx = $this->authAdmin();

        $tenant = $this->db->queryOne(
            'SELECT ds24_affiliate_id FROM tenants WHERE id = ?',
            [$ctx['tid']]
        );
        $webapp = $this->db->queryOne(
            'SELECT niche, language FROM webapps WHERE id = ?',
            [$ctx['wid']]
        );

        Response::success([
            'ds24_affiliate_id' => $tenant->ds24_affiliate_id ?? null,
            'niche'             => $webapp->niche ?? null,
            'language'          => $webapp->language ?? 'de',
            'niche_options'     => $this->getNicheOptions(),
        ]);
    }

    public function update(array $params = []): void
    {
        $ctx = $this->authAdmin();
        $d = json_decode(file_get_contents('php://input'), true) ?: [];

        $affId = trim((string)($d['ds24_affiliate_id'] ?? ''));
        $niche = trim((string)($d['niche'] ?? ''));

        // Validierung: Affiliate-ID nur Buchstaben/Zahlen, max 50
        if ($affId !== '' && !preg_match('/^[a-zA-Z0-9_-]{1,50}$/', $affId)) {
            Response::error('Ungueltige DS24-Affiliate-ID (nur Buchstaben/Zahlen, max. 50 Zeichen)', 422);
            return;
        }
        if ($niche !== '' && mb_strlen($niche) > 100) {
            Response::error('Nische zu lang (max. 100 Zeichen)', 422);
            return;
        }

        try {
            // Tenant: ds24_affiliate_id
            $this->db->execute(
                'UPDATE tenants SET ds24_affiliate_id = ? WHERE id = ?',
                [$affId !== '' ? $affId : null, $ctx['tid']]
            );
            // Webapp: niche
            if ($niche !== '') {
                $this->db->execute(
                    'UPDATE webapps SET niche = ? WHERE id = ?',
                    [$niche, $ctx['wid']]
                );
            }

            Response::success([
                'ds24_affiliate_id' => $affId !== '' ? $affId : null,
                'niche'             => $niche !== '' ? $niche : null,
                'message'           => 'Gespeichert',
            ]);
        } catch (\Throwable $e) {
            Response::error('Speichern fehlgeschlagen: ' . $e->getMessage(), 500);
        }
    }

    /**
     * Liefert eine Liste typischer Nischen (Vorschlaege fuer Dropdown).
     * Admin kann auch eigene Nische via Freitext eintragen.
     */
    private function getNicheOptions(): array
    {
        return [
            ['value' => 'fitness',          'label' => 'Fitness & Sport'],
            ['value' => 'ernaehrung',       'label' => 'Ernaehrung & Diaet'],
            ['value' => 'yoga',             'label' => 'Yoga & Meditation'],
            ['value' => 'mindset',          'label' => 'Mindset & Persoenlichkeit'],
            ['value' => 'finanzen',         'label' => 'Finanzen & Investment'],
            ['value' => 'krypto',           'label' => 'Krypto & Trading'],
            ['value' => 'online_business',  'label' => 'Online-Business'],
            ['value' => 'marketing',        'label' => 'Marketing & Werbung'],
            ['value' => 'social_media',     'label' => 'Social Media'],
            ['value' => 'immobilien',       'label' => 'Immobilien'],
            ['value' => 'beziehung',        'label' => 'Beziehung & Dating'],
            ['value' => 'eltern',           'label' => 'Eltern & Familie'],
            ['value' => 'gesundheit',       'label' => 'Gesundheit & Heilung'],
            ['value' => 'beauty',           'label' => 'Beauty & Kosmetik'],
            ['value' => 'reisen',           'label' => 'Reisen & Lifestyle'],
            ['value' => 'kreativ',          'label' => 'Kreativ & Kunst'],
            ['value' => 'musik',            'label' => 'Musik'],
            ['value' => 'sprachen',         'label' => 'Sprachen lernen'],
            ['value' => 'spiritualitaet',   'label' => 'Spiritualitaet'],
            ['value' => 'haustiere',        'label' => 'Haustiere'],
            ['value' => 'garten',           'label' => 'Garten & DIY'],
            ['value' => 'tech',             'label' => 'Tech & Programmierung'],
            ['value' => 'ki',               'label' => 'Kuenstliche Intelligenz'],
            ['value' => 'coaching',         'label' => 'Coaching & Beratung'],
        ];
    }
}
