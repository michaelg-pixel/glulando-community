<?php
/**
 * glulando.de — AiLabelController v1.2
 * v1.2 (2026-05-11): Defense-Layer — Comments mit fake_member_id IS NOT NULL
 *      ODER display_name_override IS NOT NULL werden IMMER als KI gelabelt,
 *      auch wenn is_ai_reply versehentlich nicht gesetzt wurde. Schuetzt vor
 *      Code-Bugs in zukuenftigen Services (EU AI Act Art. 50 Fallback).
 * v1.1: + aiPostIds + aiCommentIds (KI-Inhalte unter Admin-UID erkennen)
 *       Vorher: nur Fake-Members (UID >= 900000) wurden gelabelt.
 *       Jetzt: auch Posts/Comments mit is_ai_generated=1 / is_ai_reply=1.
 * v1.0: Lightweight endpoint for member-facing AI agent labels.
 */
namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class AiLabelController
{
    public function labels(): void
    {
        $wid = (int)($GLOBALS['webapp_id'] ?? 0);
        if (!$wid) {
            $u = $GLOBALS['auth_user'] ?? null;
            if ($u) {
                $db = Database::getInstance();
                $w = $db->queryOne("SELECT w.id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id WHERE u.id = ? AND w.status='active' LIMIT 1", [$u->sub]);
                $wid = $w ? (int)$w->id : 0;
            }
        }
        if (!$wid) {
            Response::success(['labels' => [], 'aiPostIds' => [], 'aiCommentIds' => []]);
            return;
        }

        $db = Database::getInstance();

        // (1) Fake-Member Labels (UID >= 900000)
        $agents = $db->query(
            "SELECT id, ai_disclosure_label, specialty FROM fake_community_members
             WHERE webapp_id = ? AND is_active = 1 AND specialty IS NOT NULL AND ai_disclosure_label IS NOT NULL",
            [$wid]
        );
        $labels = [];
        foreach ($agents as $a) {
            $vuid = 900000 + (int)$a->id;
            $labels[(string)$vuid] = $a->ai_disclosure_label;
        }

        // (2) KI-Posts unter Admin-/Member-UID — is_ai_generated=1 ODER fake_member_id ODER display_override
        // v1.2: Defense-Layer falls Service is_ai_generated vergisst zu setzen
        $aiPosts = $db->query(
            "SELECT id FROM posts
             WHERE webapp_id = ?
               AND (is_ai_generated = 1
                    OR fake_member_id IS NOT NULL
                    OR display_name_override IS NOT NULL)
             ORDER BY id DESC LIMIT 5000",
            [$wid]
        );
        $aiPostIds = [];
        foreach ($aiPosts as $p) { $aiPostIds[] = (int)$p->id; }

        // (3) KI-Kommentare — is_ai_reply=1 ODER fake_member_id ODER display_override
        // v1.2: Defense-Layer — Backend faengt fehlendes Flag ab
        $aiComments = $db->query(
            "SELECT c.id FROM comments c JOIN posts p ON p.id = c.post_id
             WHERE p.webapp_id = ?
               AND (c.is_ai_reply = 1
                    OR c.fake_member_id IS NOT NULL
                    OR c.display_name_override IS NOT NULL)
             ORDER BY c.id DESC LIMIT 5000",
            [$wid]
        );
        $aiCommentIds = [];
        foreach ($aiComments as $c) { $aiCommentIds[] = (int)$c->id; }

        Response::success([
            'labels'        => $labels,
            'aiPostIds'     => $aiPostIds,
            'aiCommentIds'  => $aiCommentIds,
        ]);
    }
}
