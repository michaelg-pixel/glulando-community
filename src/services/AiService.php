    public function getChatHistory(int $webappId, int $userId, string $agentKey, int $limit = 20): array
    {
        $rows = $this->db->query(
            "SELECT role, content FROM chat_messages WHERE webapp_id = ? AND user_id = ? AND agent_key = ? ORDER BY created_at ASC LIMIT ?",
            [$webappId, $userId, $agentKey, $limit]
        );
        return array_map(function($r) {
            $content = $r->content;
            // Strip ##ACTIONS## blocks from assistant messages — KI soll keine
            // eigenen Action-Bloecke aus der History erneut generieren.
            if ($r->role === 'assistant') {
                $content = preg_replace('/\s*##ACTIONS##.*?##ACTIONS##/s', '', $content);
                $content = trim($content);
            }
            return ['role' => $r->role, 'content' => $content];
        }, $rows);
    }