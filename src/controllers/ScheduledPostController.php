    public static function sendPublishPush(int $webappId, int $postId, string $content): void
    {
        $db = Database::getInstance();
        $members = $db->query("SELECT DISTINCT user_id FROM user_community_memberships WHERE webapp_id = ? AND (muted = 0 OR muted IS NULL)", [$webappId]);
        $preview = mb_substr(trim(strip_tags($content)), 0, 100);
        $title = 'Neuer Beitrag in deiner Community';
        // v3.6: FIX — /posts/{id} ist keine SPA-Route -> "Seite nicht gefunden".
        // Korrekter Deep-Link in die WA-Shell: /dashboard?openPost={id}
        $link = '/dashboard?openPost=' . $postId;