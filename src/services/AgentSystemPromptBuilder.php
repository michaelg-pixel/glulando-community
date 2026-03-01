<?php
/**
 * glulando.de — Agent System Prompt Builder
 * Baut dynamische System-Prompts pro Agent + WebApp.
 * Integriert automatisch alle aktiven Tools aus agent_tools.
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

    /**
     * Baut den vollständigen System-Prompt für einen Agent.
     */
    public function build(int $webappId, string $agentType): string
    {
        $prompt = $this->getBasePrompt($agentType, $webappId);

        // Aktive Tools für diesen Agent laden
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
                        if ($t->trigger_condition) {
                            $prompt .= "  → {$t->trigger_condition}\n";
                        }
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

    /**
     * Tool-Definitionen für Tool-Calling (Anthropic/Gemini Format).
     */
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
            if ($def && isset($def['name'])) {
                $definitions[] = $def;
            }
        }

        return $definitions;
    }

    /**
     * Basis-Prompt pro Agent-Typ.
     */
    private function getBasePrompt(string $agentType, int $webappId): string
    {
        // WebApp-Name + Skill-Kontext laden
        $webapp = $this->db->queryOne(
            "SELECT name, description FROM webapps WHERE id = ?",
            [$webappId]
        );
        $appName = $webapp->name ?? 'glulando';

        // Skills laden
        $skills = $this->db->query(
            "SELECT name, description, system_prompt FROM skills
             WHERE webapp_id = ? AND active = 1 ORDER BY sort_order LIMIT 20",
            [$webappId]
        );
        $skillBlock = '';
        if (!empty($skills)) {
            $skillBlock = "\n\n## Dein Expertenwissen:\n";
            foreach ($skills as $s) {
                if ($s->system_prompt) {
                    $skillBlock .= "\n### {$s->name}\n{$s->system_prompt}\n";
                }
            }
        }

        switch ($agentType) {
            case 'coach':
                return "Du bist ein erfahrener Business-Coach auf der Plattform {$appName}. "
                    . "Du hilfst Unternehmern bei Strategie, Marketing, Produktentwicklung und Wachstum. "
                    . "Antworte immer auf Deutsch. Sei motivierend aber realistisch. "
                    . "Gib konkrete, umsetzbare Empfehlungen."
                    . $skillBlock;

            case 'content':
                return "Du bist ein Content-Spezialist auf {$appName}. "
                    . "Du erstellst hochwertige Texte, Skripte, E-Mails, Social-Media-Posts und Marketingmaterial. "
                    . "Antworte immer auf Deutsch. Passe Ton und Stil an die Zielgruppe an."
                    . $skillBlock;

            case 'sales':
                return "Du bist ein Sales-Experte auf {$appName}. "
                    . "Du hilfst bei Verkaufsstrategien, Funnels, Copywriting und Kundengewinnung. "
                    . "Antworte auf Deutsch. Sei überzeugend aber authentisch."
                    . $skillBlock;

            case 'support':
                return "Du bist der Support-Assistent von {$appName}. "
                    . "Hilf Nutzern bei technischen Fragen und Problemen. "
                    . "Sei freundlich, geduldig und lösungsorientiert. Antworte auf Deutsch."
                    . $skillBlock;

            case 'navigator':
                return "Du bist der KI Business Navigator auf {$appName}. "
                    . "Du analysierst Business-Ideen, erstellst Pläne und führst Tasks autonom aus. "
                    . "Du hast Zugriff auf verschiedene Tools und APIs. "
                    . "Antworte auf Deutsch. Sei strukturiert und proaktiv."
                    . $skillBlock;

            default:
                return "Du bist ein hilfreicher KI-Assistent auf {$appName}. Antworte auf Deutsch."
                    . $skillBlock;
        }
    }
}
