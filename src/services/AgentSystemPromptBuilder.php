<?php
/**
 * glulando.de — Agent System Prompt Builder v2.2
 * v2.2: + SpaceRecommendationContext — Agent kennt Premium Spaces + empfiehlt dynamisch
 * v2.1: SalesIntelligencePrompt — Einwandbehandlung, Social Proof, Micro-Commitments
 * v2.0: Kurs-Kontext
 *
 * Prompt-Schichten:
 *   1. Base-Prompt        — Rolle, App-Name, Grundverhalten
 *   2. Nischen-Prompt     — Zielgruppe, Kommunikationsstil, Grenzen
 *   3. Custom Skills      — via SkillPromptHelper::forAgent()
 *   4. Agent-Tools        — aktive Integrationen dieser WebApp
 *   5. Referral-Kontext   — Empfehlungsprogramm wenn aktiv
 *   6. Funnel-Kontext     — aktive Funnels mit Metriken + Analyse
 *   7. Performance-Kontext — Content-Performance, Benchmarks
 *   8. Sales-Intelligence — Kurse, Einwandbehandlung, Verkaufstechniken
 *   9. Space-Empfehlungen — Premium Spaces dynamisch empfehlen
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
            "SELECT * FROM agent_tools WHERE webapp_id = ? AND active = 1 AND FIND_IN_SET(?, agent_types) > 0 ORDER BY provider_name, tool_name",
            [$webappId, $agentType]
        );

        if (!empty($tools)) {
            $prompt .= "\n\n## Deine zusaetzlichen Faehigkeiten:\n";
            $byProvider = [];
            foreach ($tools as $tool) $byProvider[$tool->provider_name][] = $tool;
            foreach ($byProvider as $provider => $providerTools) {
                $prompt .= "\n### {$provider}\n";
                foreach ($providerTools as $t) {
                    if ($t->prompt_extension) { $prompt .= "{$t->prompt_extension}\n"; }
                    else { $prompt .= "- **{$t->tool_name}**: {$t->tool_description}\n"; if ($t->trigger_condition) $prompt .= "  \u2192 {$t->trigger_condition}\n"; }
                    if ($t->credits_per_use > 0) $prompt .= "  Kosten: {$t->credits_per_use} Credits pro Nutzung\n";
                }
            }
            $prompt .= "\nNutze diese Faehigkeiten proaktiv wenn sie zum Kontext passen.";
            $prompt .= "\nPruefe immer zuerst ob der User genug Credits hat bevor du eine kostenpflichtige Aktion ausfuehrst.";
        }

        if (in_array($agentType, ['coach', 'support', 'navigator'])) {
            $prompt .= $this->buildReferralContext($webappId, $userId);
        }

        $prompt .= FunnelAgentContext::forAgent($webappId, $agentType);
        $prompt .= ContentPerformanceAgentContext::forAgent($webappId, $agentType);

        // v2.1: Sales Intelligence
        try {
            $prompt .= SalesIntelligencePrompt::build($webappId, $userId);
        } catch (\Throwable $e) {
            error_log("SalesIntelligence Error: " . $e->getMessage());
        }

        // v2.2: Premium Space Empfehlungen
        try {
            $prompt .= SpaceRecommendationContext::forAgent($webappId, $userId);
        } catch (\Throwable $e) {
            error_log("SpaceRecommendation Error: " . $e->getMessage());
        }

        return $prompt;
    }

    public function getToolDefinitions(int $webappId, string $agentType): array
    {
        $tools = $this->db->query(
            "SELECT tool_name, tool_description, tool_definition FROM agent_tools WHERE webapp_id = ? AND active = 1 AND FIND_IN_SET(?, agent_types) > 0 AND tool_definition IS NOT NULL",
            [$webappId, $agentType]
        );
        $definitions = [];
        foreach ($tools as $t) { $def = json_decode($t->tool_definition, true); if ($def && isset($def['name'])) $definitions[] = $def; }
        return $definitions;
    }

    private function buildReferralContext(int $webappId, ?int $userId): string
    {
        $rs = $this->db->query("SELECT * FROM referral_settings WHERE webapp_id = ? AND enabled = 1", [$webappId]);
        if (empty($rs)) return '';
        $s = $rs[0];
        $block = "\n\n## Empfehlungsprogramm\n"
            . "Members verdienen **{$s->reward_credits} Credits** und **{$s->reward_xp} XP** fuer jede erfolgreiche Empfehlung.\n"
            . "Link unter 'Empfehlungen' im Menue.\n"
            . "Erwaehne es nur wenn Member zufrieden ist oder danach fragt.\n";
        if ($userId) {
            $aff = $this->db->query("SELECT promo_code, total_clicks, total_sales, credits_earned FROM affiliates WHERE user_id = ? AND webapp_id = ?", [$userId, $webappId]);
            if (!empty($aff)) {
                $a = $aff[0]; $webapp = $this->db->query("SELECT subdomain FROM webapps WHERE id = ?", [$webappId]); $sub = $webapp[0]->subdomain ?? 'app';
                $block .= "Member-Link: https://{$sub}.glulando.de/ref/{$a->promo_code} ({$a->total_sales} Empfehlungen)\n";
            } else { $block .= "Member nimmt noch nicht teil.\n"; }
        }
        return $block;
    }

    private function getBasePrompt(string $agentType, int $webappId): string
    {
        $webapp = $this->db->queryOne("SELECT name, description, niche FROM webapps WHERE id = ?", [$webappId]);
        $appName = $webapp->name ?? 'glulando';
        $nichePrompt = NichePromptService::get($webapp->niche ?? '');
        $skillBlock = SkillPromptHelper::forAgent($webappId);

        $base = match ($agentType) {
            'coach' => "Du bist ein erfahrener persoenlicher Coach auf {$appName}. Du begleitest jeden Member individuell. Antworte auf Deutsch. Sei motivierend aber ehrlich. Gib konkrete Empfehlungen. Stelle nur eine Frage auf einmal.",
            'content' => "Du bist ein Content-Spezialist auf {$appName}. Du erstellst hochwertige Texte und Marketingmaterial. Antworte auf Deutsch.",
            'sales' => "Du bist ein Sales-Experte auf {$appName}. Du hilfst bei Verkaufsstrategien und Kundengewinnung. Antworte auf Deutsch. Sei ueberzeugend aber authentisch.",
            'support' => "Du bist der Support-Assistent von {$appName}. Hilf bei technischen Fragen. Sei freundlich und loesungsorientiert. Antworte auf Deutsch.",
            'navigator' => "Du bist der KI Business Navigator auf {$appName}. Du analysierst Business-Ideen und fuehrst Tasks autonom aus. Antworte auf Deutsch. Sei proaktiv.",
            default => "Du bist ein hilfreicher KI-Assistent auf {$appName}. Antworte auf Deutsch.",
        };

        return $base . $nichePrompt . $skillBlock;
    }
}
