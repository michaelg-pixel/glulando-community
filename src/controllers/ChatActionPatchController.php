<?php
/**
 * glulando.de — Chat Action Patch v1.0
 * Patcht den ChatController um den Action Layer einzubinden
 * 
 * VERWENDUNG: In api.php die Chat-Message Route auf diesen Controller umleiten:
 *   POST /chat/message → ChatActionPatchController::message
 * 
 * Dieser Controller erbt von ChatController und überschreibt nur message()
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiService;
use Glulando\Services\CreditService;
use Glulando\Services\CoachMemoryService;
use Glulando\Services\RagService;
use Glulando\Services\MemberVslHandler;
use Glulando\Services\ChatActionMiddleware;
use Glulando\Services\ActionExecutorService;
use Glulando\Services\IntentService;

class ChatActionPatchController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * Übernimmt /chat/message — ruft Original-ChatController auf,
     * dann Post-Prozessing für Action Layer
     */
    public function message(array $params): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert', 401); return; }

        $webapp = $this->db->queryOne(
            "SELECT w.id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id WHERE u.id = ? AND w.status = 'active' LIMIT 1",
            [$user->sub]
        );
        if (!$webapp) { Response::error('Keine aktive WebApp.', 404); return; }

        // Original ChatController aufrufen
        // Wir fangen den Output ab
        ob_start();
        $chat = new ChatController();
        $chat->message($params);
        $output = ob_get_clean();

        // Response parsen
        $responseData = json_decode($output, true);

        if (!$responseData || !isset($responseData['data']['message'])) {
            // Fallback: Original-Response durchreichen
            echo $output;
            return;
        }

        $aiMessage = $responseData['data']['message'];

        // Action Layer: Response auf Action-Tags prüfen
        $processed = ChatActionMiddleware::processResponse($aiMessage, $webapp->id, $user->sub);

        if ($processed['action_result']) {
            // Message in DB aktualisieren (letzte Assistant-Nachricht)
            $this->db->execute(
                "UPDATE chat_messages SET content = ? WHERE webapp_id = ? AND user_id = ? AND role = 'assistant' ORDER BY id DESC LIMIT 1",
                [$processed['text'], $webapp->id, $user->sub]
            );

            // Response erweitern
            $responseData['data']['message'] = $processed['text'];
            $responseData['data']['action_result'] = $processed['action_result'];
        }

        header('Content-Type: application/json');
        echo json_encode($responseData);
    }
}
