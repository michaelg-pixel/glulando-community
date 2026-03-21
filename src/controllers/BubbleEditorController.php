<?php
/**
 * glulando.de — Bubble Editor Controller v1.0
 * API fuer Co-Editor Funktionen in der Bubble.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\BubbleEditorBridge;
use Glulando\Services\CreditService;

class BubbleEditorController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /** POST /bubble/editor — Content generieren/verbessern */
    public function generate(array $params = []): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        $wid = $GLOBALS['webapp_id'] ?? null;
        if (!$user || !$wid) { Response::error('Nicht autorisiert.', 401); return; }

        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $type = $input['type'] ?? '';
        $text = trim($input['text'] ?? '');

        $allowed = ['improve_post','intro_text','comment_draft','summarize_notes','formulate_question','expand_idea'];
        if (!in_array($type, $allowed)) { Response::error('Ungueltiger Typ.', 422); return; }
        if (empty($text) || mb_strlen($text) < 5) { Response::error('Text zu kurz.', 422); return; }

        $credits = new CreditService();
        $cost = $credits->getCost('editor_assist') ?: 1;
        $balance = $credits->getBalance($user->sub, $wid);
        if ($cost > 0 && $balance < $cost) { Response::error('Nicht genug Credits.', 402); return; }

        $w = $this->db->queryOne("SELECT bubble_coach_name, name FROM webapps WHERE id = ?", [$wid]);
        $coachName = $w->bubble_coach_name ?: $w->name ?: 'Coach';

        $bridge = new BubbleEditorBridge();
        $result = $bridge->generate($wid, $user->sub, $type, $text, $coachName);

        if (!$result) { Response::error('Generierung fehlgeschlagen.', 502); return; }

        $credits->deduct($user->sub, $wid, 'editor_assist', "Editor: {$type}");

        Response::success([
            'result' => $result['result'],
            'type' => $type,
            'credits_used' => $cost,
        ]);
    }
}
