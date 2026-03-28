<?php
/**
 * glulando.de — Agent System Prompt Builder
 * Baut dynamische System-Prompts pro Agent + WebApp.
 * Integriert automatisch alle aktiven Tools aus agent_tools.
 *
 * FIX 07.03.2026: Skills aus custom_skills laden
 * UPD 08.03.2026: NichePromptService als zweite Schicht
 * UPD 14.03.2026: SkillPromptHelper fuer zentrale Skill-Logik
 * UPD 19.03.2026: Referral-Programm Kontext fuer KI-Agent
 * UPD 20.03.2026: Funnel-Kontext fuer KI-Agent (FunnelAgentContext)
 * UPD 28.03.2026: Content-Performance Kontext (ContentPerformanceAgentContext)
 *
 * Prompt-Schichten:
 *   1. Base-Prompt        — Rolle, App-Name, Grundverhalten
 *   2. Nischen-Prompt     — Zielgruppe, Kommunikationsstil, Grenzen
 *   3. Custom Skills      — via SkillPromptHelper::forAgent()
 *   4. Agent-Tools        — aktive Integrationen dieser WebApp
 *   5. Referral-Kontext   — Empfehlungsprogramm wenn aktiv
 *   6. Funnel-Kontext     — aktive Funnels mit Metriken + Analyse
 *   7. Performance-Kontext — Content-Performance, Benchmarks, Empfehlungen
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

    public function build(int $webappId, string $agentType, ?int $userId = null): string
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

        // Referral-Programm Kontext (Coach + Support Agents)
        if (in_array($agentType, ['coach', 'support', 'navigator'])) {
            $prompt .= $this->buildReferralContext($webappId, $userId);
        }

        // Funnel-Kontext (Coach, Sales, Navigator, Content)
        $prompt .= FunnelAgentContext::forAgent($webappId, $agentType);

        // Content-Performance Kontext (Coach, Navigator, Content, Sales)
        $prompt .= ContentPerformanceAgentContext::forAgent($webappId, $agentType);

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

    /**
     * Referral-Kontext: Gibt dem KI-Agent Wissen über das Empfehlungsprogramm.
     */
    private function buildReferralContext(int $webappId, ?int $userId): string
    {
        $rs = $this->db->query(
            "SELECT * FROM referral_settings WHERE webapp_id = ? AND enabled = 1", [$webappId]
        );
        if (empty($rs)) return '';

        $s = $rs[0];
        $block = "\n\n## Empfehlungsprogramm\n"
            . "Diese Plattform hat ein aktives Empfehlungsprogramm. "
            . "Members verdienen **{$s->reward_credits} Credits** und **{$s->reward_xp} XP** für jede erfolgreiche Empfehlung.\n"
            . "Der Empfehlungslink ist unter 'Empfehlungen' im Menü zu finden.\n\n"
            . "**Dein Verhalten zum Referral-Programm:**\n"
            . "- Erwähne das Programm NICHT sofort oder bei jedem Gespräch\n"
            . "- Empfehle es wenn der Member zufrieden ist, Erfolge teilt, oder danach fragt\n"
            . "- Erkläre es natürlich und enthusiastisch, nicht wie Werbung\n"
            . "- Wenn du es empfiehlst, verweise auf 'Empfehlungen' im Menü\n"
            . "- Wenn der Member bereits teilnimmt, motiviere ihn gelegentlich und feiere seine Erfolge\n";

        if ($userId) {
            $aff = $this->db->query(
                "SELECT promo_code, total_clicks, total_sales, credits_earned
                 FROM affiliates WHERE user_id = ? AND webapp_id = ?", [$userId, $webappId]
            );
            if (!empty($aff)) {
                $a = $aff[0];
                $webapp = $this->db->query("SELECT subdomain FROM webapps WHERE id = ?", [$webappId]);
                $sub = $webapp[0]->subdomain ?? 'app';
                $link = "https://{$sub}.glulando.de/ref/{$a->promo_code}";
                $block .= "\n**Dieser Member nimmt bereits teil:**\n"
                    . "- Link: {$link}\n"
                    . "- Klicks: {$a->total_clicks}, Empfehlungen: {$a->total_sales}, Credits verdient: {$a->credits_earned}\n"
                    . "- Motiviere bei Erfolgen, biete Tipps zum Teilen an\n";
            } else {
                $block .= "\n**Dieser Member nimmt noch NICHT teil.** "
                    . "Empfehle das Programm bei passender Gelegenheit.\n";
            }
        }

        return $block;
    }

    private function getBasePrompt(string $agentType, int $webappId): string
    {
        $webapp = $this->db->queryOne(
            "SELECT name, description, niche FROM webapps WHERE id = ?", [$webappId]
        );
        $appName = $webapp->name ?? 'glulando';

        $nichePrompt = NichePromptService::get($webapp->niche ?? '');

        // Skills via zentralem Helper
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
