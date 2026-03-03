    public function contentAiCaption(): void
    {
        $webappId = $GLOBALS['webapp_id']; $data = json_decode(file_get_contents('php://input'), true);
        $title = $data['title'] ?? ''; if (empty($title)) { Response::error('Titel erforderlich.', 422); return; }
        $platform = $data['platform'] ?? 'instagram';
        $tone = $data['tone'] ?? 'professionell';
        $prompt = "Schreibe eine {$platform}-Caption für \"{$title}\". Ton: {$tone}. JSON: {\"caption\",\"hashtags\":[]}";
        Response::success(['result' => $this->callAi($webappId, $prompt), 'credits_used' => 1]);
    }