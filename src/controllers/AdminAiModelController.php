<?php
/**
 * AdminAiModelController v1.1
 * v1.1: Default-Fallback auf claude-haiku-4-5-20251001 (DSGVO-konform)
 *       statt gemini-2.5-flash-lite (Free-Tier nicht DSGVO-konform).
 *       Provider-Reihenfolge: Anthropic vor Gemini.
 *       DeepSeek/Mistral/Groq aus Labels entfernt (Provider deaktiviert).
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

        // v1.1: Provider-Labels — Anthropic zuerst (Default), dann OpenAI, dann Gemini
        $providerLabels = [
            'anthropic' => ['name' => 'Anthropic Claude', 'emoji' => '🟠'],
            'openai'    => ['name' => 'OpenAI',           'emoji' => '🟣'],
            'gemini'    => ['name' => 'Google Gemini',    'emoji' => '🟢'],
        ];

        $defaultModel = 'claude-haiku-4-5-20251001';

        Response::success([
            'models'           => $models,
            'grouped'          => $grouped,
            'provider_labels'  => $providerLabels,
            'current_coaching' => AiService::migrateModelString($settings->model_coaching ?? $defaultModel),
            'current_content'  => AiService::migrateModelString($settings->model_content ?? $defaultModel),
            'has_any_key'      => !empty($models),
        ]);
    }
}
