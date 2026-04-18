<?php
/**
 * AdminAiModelController v1.0
 * Listet verfuegbare KI-Models basierend auf konfigurierten Provider-Keys.
 * GET /api/v1/admin/ai-models
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiService;

class AdminAiModelController
{
    public function list(array $params = []): void
    {
        $wid = $GLOBALS['webapp_id'] ?? null;
        if (!$wid) { Response::error('Keine WebApp.', 404); return; }

        $ai = new AiService();
        $models = $ai->getAvailableModels($wid);

        $settings = Database::getInstance()->queryOne(
            "SELECT model_coaching, model_content FROM webapp_ai_settings WHERE webapp_id = ?",
            [$wid]
        );

        // Provider-Gruppierung fuer UI
        $grouped = [];
        foreach ($models as $m) {
            $p = $m['provider'];
            if (!isset($grouped[$p])) $grouped[$p] = [];
            $grouped[$p][] = $m;
        }

        // Provider-Labels + Emojis
        $providerLabels = [
            'gemini'    => ['name' => 'Google Gemini',    'emoji' => '🟢'],
            'openai'    => ['name' => 'OpenAI',           'emoji' => '🟣'],
            'anthropic' => ['name' => 'Anthropic Claude', 'emoji' => '🟠'],
            'deepseek'  => ['name' => 'DeepSeek',         'emoji' => '🔮'],
            'mistral'   => ['name' => 'Mistral AI',       'emoji' => '🔵'],
            'groq'      => ['name' => 'Groq',             'emoji' => '⚡'],
        ];

        Response::success([
            'models'          => $models,
            'grouped'         => $grouped,
            'provider_labels' => $providerLabels,
            'current_coaching' => AiService::migrateModelString($settings->model_coaching ?? 'gemini-2.5-flash-lite'),
            'current_content'  => AiService::migrateModelString($settings->model_content ?? 'gemini-2.5-flash-lite'),
            'has_any_key'     => !empty($models),
        ]);
    }
}
