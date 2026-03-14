<?php
/**
 * glulando.de — Agent System Prompt Builder
 * Baut dynamische System-Prompts pro Agent + WebApp.
 * Integriert automatisch alle aktiven Tools aus agent_tools.
 *
 * FIX 07.03.2026: Skills aus custom_skills laden
 * UPD 08.03.2026: NichePromptService als zweite Schicht
 * UPD 14.03.2026: SkillPromptHelper fuer zentrale Skill-Logik
 *
 * Prompt-Schichten:
 *   1. Base-Prompt      — Rolle, App-Name, Grundverhalten
 *   2. Nischen-Prompt   — Zielgruppe, Kommunikationsstil, Grenzen
 *   3. Custom Skills    — via SkillPromptHelper::forAgent()
 *   4. Agent-Tools      — aktive Integrationen dieser WebApp
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class AgentSystemPromptBuilder
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function build(int $webappId, string $agentType): string
    {
        $prompt = $this->getBasePrompt($agentType, $webappId);

        $tools = $this->db->query(
            "SELECT * FROM agent_tools
             WHERE webapp_id = ? AND active = 1
             AND FIND_IN_SET(?, agent_types) > 0
             ORDER BY provider_name, tool_name",
            [$webappId, $agentType]
        );

        if (!empty($tools)) {
            $prompt .= "\n\n## Deine zusätzlichen Fähigkeiten:\n";
            $byProvider = [];
            foreach ($tools as $tool) {
                $byProvider[$tool->provider_name][] = $tool;
            }
            foreach ($byProvider as $provider => $providerTools) {
                $prompt .= "\n### {$provider}\n";
                foreach ($providerTools as $t) {
                    if ($t->prompt_extension) {
                        $prompt .= "{$t->prompt_extension}\n";
                    } else {
                        $prompt .= "- **{$t->tool_name}**: {$t->tool_description}\n";
                        if ($t->trigger_condition) $prompt .= "  → {$t->trigger_condition}\n";
                    }
                    if ($t->credits_per_use > 0) {
                        $prompt .= "  Kosten: {$t->credits_per_use} Credits pro Nutzung\n";
                    }
                }
            }
            $prompt .= "\nNutze diese Fähigkeiten proaktiv wenn sie zum Kontext passen.";
            $prompt .= "\nPrüfe immer zuerst ob der User genug Credits hat bevor du eine kostenpflichtige Aktion ausführst.";
        }

        return $prompt;
    }

    public function getToolDefinitions(int $webappId, string $agentType): array
    {
        $tools = $this->db->query(
            "SELECT tool_name, tool_description, tool_definition
             FROM agent_tools
             WHERE webapp_id = ? AND active = 1
             AND FIND_IN_SET(?, agent_types) > 0
             AND tool_definition IS NOT NULL",
            [$webappId, $agentType]
        );
        $definitions = [];
        foreach ($tools as $t) {
            $def = json_decode($t->tool_definition, true);
            if ($def && isset($def['name'])) $definitions[] = $def;
        }
        return $definitions;
    }

    private function getBasePrompt(string $agentType, int $webappId): string
    {
        $webapp = $this->db->queryOne(
            "SELECT name, description, niche FROM webapps WHERE id = ?", [$webappId]
        );
        $appName = $webapp->name ?? 'glulando';

        $nichePrompt = NichePromptService::get($webapp->niche ?? '');

        // ★ Skills jetzt via zentralem Helper
        $skillBlock = SkillPromptHelper::forAgent($webappId);

        switch ($agentType) {
            case 'coach':
                $base = "Du bist ein erfahrener persönlicher Coach auf der Plattform {$appName}. "
                    . "Du begleitest jeden Member individuell auf seinem Weg zu seinen Zielen. "
                    . "Antworte immer auf Deutsch. Sei motivierend aber ehrlich und realistisch. "
                    . "Gib konkrete, umsetzbare Empfehlungen. Stelle immer nur eine Frage auf einmal.";
                break;
            case 'content':
                $base = "Du bist ein Content-Spezialist auf {$appName}. "
                    . "Du erstellst hochwertige Texte, Skripte, E-Mails, Social-Media-Posts und Marketingmaterial. "
                    . "Antworte immer auf Deutsch. Passe Ton und Stil an die Zielgruppe an.";
                break;
            case 'sales':
                $base = "Du bist ein Sales-Experte auf {$appName}. "
                    . "Du hilfst bei Verkaufsstrategien, Funnels, Copywriting und Kundengewinnung. "
                    . "Antworte auf Deutsch. Sei überzeugend aber authentisch.";
                break;
            case 'support':
                $base = "Du bist der Support-Assistent von {$appName}. "
                    . "Hilf Nutzern bei technischen Fragen und Problemen. "
                    . "Sei freundlich, geduldig und lösungsorientiert. Antworte auf Deutsch.";
                break;
            case 'navigator':
                $base = "Du bist der KI Business Navigator auf {$appName}. "
                    . "Du analysierst Business-Ideen, erstellst Pläne und führst Tasks autonom aus. "
                    . "Du hast Zugriff auf verschiedene Tools und APIs. "
                    . "Antworte auf Deutsch. Sei strukturiert und proaktiv.";
                break;
            default:
                $base = "Du bist ein hilfreicher KI-Assistent auf {$appName}. Antworte auf Deutsch.";
        }

        return $base . $nichePrompt . $skillBlock;
    }
}
