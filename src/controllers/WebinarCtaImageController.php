<?php
/**
 * glulando.de — WebinarCtaImageController v1.0 (28.08.2026)
 *
 * Speichert das CTA-Bild (Produktbox) eines Webinars: webinars.cta_image_url.
 *
 * Bewusst ein eigener, winziger Endpoint statt eines Eingriffs in
 * SuperAdminWebinarController: dort haengen INSERT und UPDATE mit je ~25
 * Platzhaltern aneinander — jede zusaetzliche Spalte ist dort ein echtes
 * Risiko fuer eine Parameter-Verschiebung. Hier kann nichts anderes kaputt
 * gehen als das Bild selbst.
 *
 * Route: POST /api/v1/superadmin/webinars/{id}/cta-image
 * Body:  { "cta_image_url": "https://…" }  (leer = Bild entfernen)
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class WebinarCtaImageController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /** webapp_id des aktuellen SuperAdmins (Tenant). */
    private function webappId(): int
    {
        $wid = (int)($GLOBALS['webapp_id'] ?? 0);
        if ($wid > 0) return $wid;
        $wa = $this->db->queryOne("SELECT id FROM webapps WHERE status = 'active' ORDER BY id ASC LIMIT 1");
        return (int)($wa->id ?? 1);
    }

    public function save(array $params = []): void
    {
        $wid = $this->webappId();
        $id  = (int)($params['id'] ?? 0);

        $w = $this->db->queryOne(
            "SELECT id FROM webinars WHERE id = ? AND webapp_id = ? LIMIT 1",
            [$id, $wid]
        );
        if (!$w) { Response::error('Webinar nicht gefunden.', 404); return; }

        $b = json_decode(file_get_contents('php://input'), true);
        if (!is_array($b)) $b = [];
        $url = trim((string)($b['cta_image_url'] ?? ''));

        if ($url !== '') {
            // Nur absolute https/http-URLs oder eigene Pfade (/uploads/…).
            if (!preg_match('#^(https?://|/)#i', $url)) {
                Response::error('Ungültige Bild-URL.', 422); return;
            }
            if (mb_strlen($url) > 500) {
                Response::error('Bild-URL zu lang (max. 500 Zeichen).', 422); return;
            }
        }

        $this->db->execute(
            "UPDATE webinars SET cta_image_url = ? WHERE id = ? AND webapp_id = ?",
            [$url !== '' ? $url : null, $id, $wid]
        );

        Response::success(['cta_image_url' => $url], $url === '' ? 'Bild entfernt.' : 'Bild gespeichert.');
    }
}
