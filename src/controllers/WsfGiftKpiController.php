<?php
/**
 * glulando.de — WsfGiftKpiController v1.0 (18.08.2026)
 *
 * GET /api/v1/superadmin/webinars/{id}/gift-kpi
 *
 * Beantwortet die Frage "wird das Workshop-Geschenk ueberhaupt abgeholt?".
 * Die Ressourcen-IDs werden nicht gepflegt, sondern aus den Funnel-Schritten
 * gelesen (jede /resources/{id} im payload) — so bleibt die Auswertung auch
 * dann richtig, wenn das Geschenk in der Sequenz ausgetauscht wird.
 *
 * Drei Kennzahlen tragen die Entscheidung:
 *   1. Abhol-Quote  = zuordenbare Abholer / Teilnehmer mit >= 40 % Sehquote
 *   2. Kanal-Split  = gift_post vs. mail_gift -> wo das Geschenk hingehoert
 *   3. Kauf-Quote   = Kaeufer unter den Abholern (Tag workshop-gekauft)
 *
 * Anonyme Abrufe (ohne reg-Token) zaehlen bei "gesamt" mit, nicht bei der
 * Abhol-Quote — sonst waere die Quote durch geteilte Links verfaelscht.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class WsfGiftKpiController
{
    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    public function show(array $params = []): void
    {
        $webinarId = (int)($params['id'] ?? 0);
        if ($webinarId <= 0) Response::error('Webinar-ID fehlt.', 422);

        $w = $this->db->queryOne(
            "SELECT id, webapp_id, title FROM webinars WHERE id = ? LIMIT 1",
            [$webinarId]
        );
        if (!$w) Response::error('Webinar nicht gefunden.', 404);

        $resIds = $this->resourceIds($webinarId);
        if (!$resIds) {
            Response::success([
                'has_gift'  => false,
                'resources' => [],
                'totals'    => ['downloads' => 0, 'unique' => 0, 'identified' => 0],
                'eligible'  => $this->eligible($webinarId),
                'by_source' => [],
                'buyers'    => 0,
                'days'      => [],
            ]);
            return;
        }

        $in = implode(',', array_map('intval', $resIds));

        $titles = $this->db->query(
            "SELECT id, title, download_count FROM pdf_resources WHERE id IN ({$in})"
        ) ?: [];

        // Zaehlungen. ip_hash faellt auf die Zeilen-ID zurueck, damit ein
        // fehlender Hash nicht alle anonymen Abrufe zu einem verschmilzt.
        $t = $this->db->queryOne(
            "SELECT COUNT(*) AS downloads,
                    COUNT(DISTINCT COALESCE(CONCAT('u:', user_id), CONCAT('h:', ip_hash), CONCAT('r:', id))) AS uniq,
                    COUNT(DISTINCT registration_id) AS identified
             FROM resource_downloads WHERE resource_id IN ({$in})"
        );

        $bySource = $this->db->query(
            "SELECT source, COUNT(*) AS hits,
                    COUNT(DISTINCT registration_id) AS people
             FROM resource_downloads WHERE resource_id IN ({$in})
             GROUP BY source ORDER BY hits DESC"
        ) ?: [];

        // Kaeufer unter den Abholern — Tag wird vom Kauf-Stopp gesetzt.
        $b = $this->db->queryOne(
            "SELECT COUNT(DISTINCT d.user_id) AS buyers
             FROM resource_downloads d
             JOIN contact_tag_assignments a ON a.user_id = d.user_id AND a.webapp_id = d.webapp_id
             JOIN contact_tags t ON t.id = a.tag_id AND t.tag_key = 'workshop-gekauft'
             WHERE d.resource_id IN ({$in}) AND d.user_id IS NOT NULL"
        );

        $days = $this->db->query(
            "SELECT DATE(created_at) AS d, COUNT(*) AS hits
             FROM resource_downloads
             WHERE resource_id IN ({$in}) AND created_at >= (NOW() - INTERVAL 14 DAY)
             GROUP BY DATE(created_at) ORDER BY d ASC"
        ) ?: [];

        Response::success([
            'has_gift'  => true,
            'webinar'   => ['id' => (int)$w->id, 'title' => (string)$w->title],
            'resources' => $titles,
            'totals'    => [
                'downloads'  => (int)($t->downloads ?? 0),
                'unique'     => (int)($t->uniq ?? 0),
                'identified' => (int)($t->identified ?? 0),
            ],
            'eligible'  => $this->eligible($webinarId),
            'by_source' => $bySource,
            'buyers'    => (int)($b->buyers ?? 0),
            'days'      => $days,
        ]);
    }

    /**
     * Ressourcen-IDs aus allen Schritten der Sequenz des Webinars.
     * Bewusst ueber den Rohtext des payload statt ueber ein festes Feld:
     * der Link steht mal in cta_url, mal mitten im Mail-HTML.
     */
    private function resourceIds(int $webinarId): array
    {
        $rows = $this->db->query(
            "SELECT CAST(st.payload AS CHAR) AS p
             FROM wsf_steps st
             JOIN wsf_sequences s ON s.id = st.sequence_id
             WHERE s.webinar_id = ?",
            [$webinarId]
        ) ?: [];

        $ids = [];
        foreach ($rows as $r) {
            if (preg_match_all('#/resources/(\d+)#', (string)($r->p ?? ''), $m)) {
                foreach ($m[1] as $id) {
                    $id = (int)$id;
                    if ($id > 0) $ids[$id] = true;
                }
            }
        }
        return array_keys($ids);
    }

    /**
     * Teilnehmer, die das Geschenk ueberhaupt bekommen konnten: Sehquote
     * >= 40 % — genau das Fenster, in dem gift_post und mail_gift ausloesen.
     */
    private function eligible(int $webinarId): int
    {
        $r = $this->db->queryOne(
            "SELECT COUNT(*) AS c FROM webinar_registrations
             WHERE webinar_id = ? AND watch_pct >= 40",
            [$webinarId]
        );
        return (int)($r->c ?? 0);
    }
}
