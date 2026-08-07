<?php
/**
 * glulando.de — SegmentAdminController v1.0 (07.08.2026)
 *
 * Tag-Segmente ansehen und bespielen.
 *
 * Endpunkte (unter /api/v1/superadmin/webinars, Auth + Superadmin —
 * angehaengt an die bestehende Route-Gruppe, damit der zentrale
 * Route-Loader unangetastet bleibt):
 *   GET  /segments/{wid}          Tags + letzte Auftraege
 *   POST /segments/{wid}/preview  Groesse eines Segments
 *   POST /segments/{wid}/send     Versand einreihen
 *   POST /segments/cancel/{id}    Auftrag abbrechen
 *
 * VORSCHAU IST PFLICHT IM ABLAUF, nicht technisch erzwungen: Wer an ein
 * Segment sendet, soll vorher sehen, wie viele Menschen das sind. Eine
 * Rundmail an "alle" statt an 40 Leute ist der Fehler, den man genau einmal
 * macht — und der bei Push nicht zurueckholbar ist.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\SegmentBroadcastService;
use Glulando\Services\TagService;

class SegmentAdminController
{
    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    /** GET /segments/{wid} */
    public function index(array $params): void
    {
        $wid = (int)($params['wid'] ?? 0);
        if (!$this->webappExists($wid)) { Response::error('Community nicht gefunden.', 404); return; }

        Response::success([
            'tags'       => TagService::listTags($wid),
            'broadcasts' => (new SegmentBroadcastService())->recent($wid, 10),
            'members'    => $this->memberCount($wid),
        ]);
    }

    /** POST /segments/{wid}/preview */
    public function preview(array $params): void
    {
        $wid = (int)($params['wid'] ?? 0);
        if (!$this->webappExists($wid)) { Response::error('Community nicht gefunden.', 404); return; }

        $in = $this->input();
        $inc = $this->tagList($in['include'] ?? []);
        $exc = $this->tagList($in['exclude'] ?? []);

        $size = TagService::segmentSize($wid, $inc, $exc);
        Response::success([
            'size'    => $size,
            'members' => $this->memberCount($wid),
            'include' => $inc,
            'exclude' => $exc,
        ]);
    }

    /** POST /segments/{wid}/send */
    public function send(array $params): void
    {
        $wid = (int)($params['wid'] ?? 0);
        if (!$this->webappExists($wid)) { Response::error('Community nicht gefunden.', 404); return; }

        $user = $GLOBALS['auth_user'] ?? null;
        $in = $this->input();

        $channel = ($in['channel'] ?? 'push') === 'email' ? 'email' : 'push';
        $title = trim((string)($in['title'] ?? ''));
        $body  = trim((string)($in['body'] ?? ''));
        $url   = trim((string)($in['url'] ?? ''));

        if ($title === '' || $body === '') {
            Response::error('Titel und Text sind Pflicht.', 422); return;
        }
        if ($url !== '' && !preg_match('#^(https?://|/)#i', $url)) {
            Response::error('Link muss mit http(s):// oder / beginnen.', 422); return;
        }

        $inc = $this->tagList($in['include'] ?? []);
        $exc = $this->tagList($in['exclude'] ?? []);

        // Ohne include-Tag ginge es an ALLE Member. Das ist selten gewollt und
        // hier bewusst nur mit ausdruecklicher Bestaetigung moeglich.
        if (empty($inc) && empty($in['confirm_all'])) {
            Response::error('Ohne Segment ginge das an alle Mitglieder. Bitte ausdruecklich bestaetigen.', 422);
            return;
        }

        $res = (new SegmentBroadcastService())->queue(
            $wid, $channel, $inc, $exc, $title, $body, $url,
            $user ? (int)$user->sub : null
        );
        if (!$res) { Response::error('Segment ist leer oder Auftrag konnte nicht angelegt werden.', 422); return; }

        Response::success($res, 'Versand eingereiht — laeuft im Minutentakt.', 201);
    }

    /** POST /segments/cancel/{id} */
    public function cancel(array $params): void
    {
        $id = (int)($params['id'] ?? 0);
        if ($id <= 0) { Response::error('Ungueltig.', 422); return; }
        (new SegmentBroadcastService())->cancel($id);
        Response::success(null, 'Abgebrochen.');
    }

    // ───────────────────────────────────────────── Helpers

    private function tagList($raw): array
    {
        if (!is_array($raw)) return [];
        $out = [];
        foreach ($raw as $t) {
            $k = TagService::normalizeKey((string)$t);
            if ($k !== '' && !in_array($k, $out, true)) $out[] = $k;
            if (count($out) >= 10) break;
        }
        return $out;
    }

    private function webappExists(int $wid): bool
    {
        if ($wid <= 0) return false;
        $r = $this->db->queryOne("SELECT id FROM webapps WHERE id = ? AND status = 'active'", [$wid]);
        return (bool)$r;
    }

    private function memberCount(int $wid): int
    {
        $r = $this->db->queryOne(
            "SELECT COUNT(*) AS c FROM user_community_memberships WHERE webapp_id = ?", [$wid]
        );
        return $r ? (int)$r->c : 0;
    }

    private function input(): array
    {
        return json_decode((string)file_get_contents('php://input'), true) ?: [];
    }
}
