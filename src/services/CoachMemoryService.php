<?php
/**
 * glulando.de — Coach Memory Service
 * Block 3: Persistentes Gedächtnis für den KI-Coach.
 *
 * Der Coach merkt sich wichtige Fakten über den User:
 * - Aus dem Onboarding (niche, goals, level)
 * - Aus dem Chat (KI erkennt neue Fakten automatisch)
 * - Vom User direkt mitgeteilt
 *
 * Memories werden in den System Prompt injiziert,
 * damit der Coach sich bei jedem Gespräch "erinnert".
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class CoachMemoryService
{
    private Database $db;

    private const MAX_MEMORIES = 50;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * Alle Memories eines Users laden.
     */
    public function getMemories(int $userId, int $webappId): array
    {
        $rows = $this->db->query(
            "SELECT memory_key, memory_value, source, confidence
             FROM coach_memory
             WHERE user_id = ? AND webapp_id = ?
             ORDER BY updated_at DESC
             LIMIT ?",
            [$userId, $webappId, self::MAX_MEMORIES]
        );

        return array_map(fn($r) => [
            'key'        => $r->memory_key,
            'value'      => $r->memory_value,
            'source'     => $r->source,
            'confidence' => (float) $r->confidence,
        ], $rows);
    }

    /**
     * Memories als lesbaren Text für System Prompt formatieren.
     */
    public function getMemoryPromptBlock(int $userId, int $webappId): string
    {
        $memories = $this->getMemories($userId, $webappId);

        if (empty($memories)) {
            return '';
        }

        $lines = [];
        foreach ($memories as $m) {
            $lines[] = "- {$m['key']}: {$m['value']}";
        }

        return "WAS DU ÜBER DIESEN USER WEISST (dein Gedächtnis):\n" . implode("\n", $lines);
    }

    /**
     * Eine einzelne Memory speichern oder aktualisieren.
     */
    public function saveMemory(int $userId, int $webappId, string $key, string $value, string $source = 'ai_detected', float $confidence = 0.80): void
    {
        $key = mb_substr(trim($key), 0, 100);
        $value = mb_substr(trim($value), 0, 1000);

        if (empty($key) || empty($value)) return;

        // Upsert — wenn Key existiert, aktualisieren
        $existing = $this->db->queryOne(
            "SELECT id FROM coach_memory WHERE user_id = ? AND webapp_id = ? AND memory_key = ?",
            [$userId, $webappId, $key]
        );

        if ($existing) {
            $this->db->execute(
                "UPDATE coach_memory SET memory_value = ?, source = ?, confidence = ?, updated_at = NOW()
                 WHERE user_id = ? AND webapp_id = ? AND memory_key = ?",
                [$value, $source, $confidence, $userId, $webappId, $key]
            );
        } else {
            // Limit prüfen
            $count = $this->db->queryOne(
                "SELECT COUNT(*) as cnt FROM coach_memory WHERE user_id = ? AND webapp_id = ?",
                [$userId, $webappId]
            );

            if ((int) $count->cnt >= self::MAX_MEMORIES) {
                // Älteste Memory mit niedrigster Confidence löschen
                $this->db->execute(
                    "DELETE FROM coach_memory WHERE user_id = ? AND webapp_id = ?
                     ORDER BY confidence ASC, updated_at ASC LIMIT 1",
                    [$userId, $webappId]
                );
            }

            $this->db->insert(
                "INSERT INTO coach_memory (user_id, webapp_id, memory_key, memory_value, source, confidence, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, NOW(), NOW())",
                [$userId, $webappId, $key, $value, $source, $confidence]
            );
        }
    }

    /**
     * Memories aus Onboarding-Profil importieren.
     * Wird aufgerufen wenn der Coach zum ersten Mal benutzt wird.
     */
    public function importFromOnboarding(int $userId, int $webappId): void
    {
        $intent = $this->db->queryOne(
            "SELECT intent, niche, experience_level, monthly_goal_eur, onboarding_answers
             FROM user_intent_profiles WHERE user_id = ?",
            [$userId]
        );

        if (!$intent) return;

        // Nur importieren wenn noch keine Onboarding-Memories existieren
        $existing = $this->db->queryOne(
            "SELECT COUNT(*) as cnt FROM coach_memory WHERE user_id = ? AND webapp_id = ? AND source = 'onboarding'",
            [$userId, $webappId]
        );

        if ((int) $existing->cnt > 0) return;

        if ($intent->niche) {
            $this->saveMemory($userId, $webappId, 'Ziel/Nische', $intent->niche, 'onboarding', 0.95);
        }
        if ($intent->experience_level) {
            $labels = ['beginner' => 'Anfänger', 'intermediate' => 'Etwas Erfahrung', 'advanced' => 'Fortgeschritten'];
            $this->saveMemory($userId, $webappId, 'Erfahrungslevel', $labels[$intent->experience_level] ?? $intent->experience_level, 'onboarding', 0.95);
        }
        if ($intent->intent) {
            $labels = ['explorer' => 'Schaut sich um', 'business_builder' => 'Will Business aufbauen', 'buyer' => 'Kaufinteressent'];
            $this->saveMemory($userId, $webappId, 'Intention', $labels[$intent->intent] ?? $intent->intent, 'onboarding', 0.90);
        }
        if ($intent->monthly_goal_eur) {
            $this->saveMemory($userId, $webappId, 'Monatliches Ziel', "{$intent->monthly_goal_eur}€/Monat", 'onboarding', 0.90);
        }

        // Einzelne Onboarding-Antworten
        if ($intent->onboarding_answers) {
            $answers = json_decode($intent->onboarding_answers, true);
            if (!empty($answers['step_2'])) {
                $this->saveMemory($userId, $webappId, 'Verfügbare Zeit', $answers['step_2'], 'onboarding', 0.90);
            }
        }
    }

    /**
     * Memories aus KI-Antwort extrahieren.
     * Die KI markiert neue Fakten mit [MEMORY:key:value] Tags.
     */
    public function extractAndSaveFromResponse(int $userId, int $webappId, string $aiResponse): string
    {
        // Pattern: [MEMORY:Schlüssel:Wert]
        $pattern = '/\[MEMORY:([^:]+):([^\]]+)\]/';
        $matches = [];

        if (preg_match_all($pattern, $aiResponse, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $match) {
                $key = trim($match[1]);
                $value = trim($match[2]);
                $this->saveMemory($userId, $webappId, $key, $value, 'ai_detected', 0.75);
            }
        }

        // Tags aus der sichtbaren Antwort entfernen
        return preg_replace($pattern, '', $aiResponse);
    }

    /**
     * Einzelne Memory löschen.
     */
    public function deleteMemory(int $userId, int $webappId, string $key): bool
    {
        $this->db->execute(
            "DELETE FROM coach_memory WHERE user_id = ? AND webapp_id = ? AND memory_key = ?",
            [$userId, $webappId, $key]
        );
        return true;
    }

    /**
     * Alle Memories eines Users löschen.
     */
    public function clearAll(int $userId, int $webappId): int
    {
        return $this->db->execute(
            "DELETE FROM coach_memory WHERE user_id = ? AND webapp_id = ?",
            [$userId, $webappId]
        );
    }
}
