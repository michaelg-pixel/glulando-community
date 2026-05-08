<?php
/**
 * glulando.de — Agent System Prompt Builder v2.8.1
 * v2.8.1 (2026-05-09): Bugfix — resolveCoachName mit Nullsafe-Operator,
 *       falls webapp_id keinen DB-Treffer hat (verhindert PHP-Warning
 *       "Attempt to read property 'coach_name' on null").
 * v2.8: + AiComplianceTextRules ALS LETZTES im System-Prompt.
 *       EU KI-VO Art. 50 + UWG: Identitaetsklarstellung, Werbe-
 *       kennzeichnung Affiliate-Links, vorsichtige Preisaussagen.
 * v2.7: + Compliance-Klausel via AiSellingComplianceGuard.
 * v2.6: + SalesChatHook Protokoll-Block bei sales-Agent (Tool-Call-Format)
 * v2.5: + Sales-Agent: DB-System-Prompt aus ai_agents nutzen,
 *         + SalesAgentContext fuer Produktkatalog/Member-History
 * v2.4: + LearningPathAgentContext (AI-kuratierte Lernpfade)
 * v2.3: i18n — Sprache aus coaching_agent_config.language / webapps.language
 * v2.2: + SpaceRecommendationContext
 * v2.1: SalesIntelligencePrompt
 * v2.0: Kurs-Kontext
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

    private function resolveLanguage(int $webappId): string
    {
        $cfg = $this->db->queryOne("SELECT language FROM coaching_agent_config WHERE webapp_id = ?", [$webappId]);
        if ($cfg && $cfg->language && in_array($cfg->language, ['de','en'])) return $cfg->language;
        $wa = $this->db->queryOne("SELECT language FROM webapps WHERE id = ?", [$webappId]);
        return ($wa && $wa->language === 'en') ? 'en' : 'de';
    }

    private function resolveCoachName(int $webappId): string
    {
        if ($webappId <= 0) return '';
        $row = $this->db->queryOne(
            "SELECT COALESCE(NULLIF(TRIM(CONCAT(COALESCE(u.first_name,''),' ',COALESCE(u.last_name,''))),''), w.name) AS coach_name
             FROM webapps w
             LEFT JOIN tenants t ON t.id = w.tenant_id
             LEFT JOIN users u ON u.id = t.owner_user_id
             WHERE w.id = ? LIMIT 1",
            [$webappId]
        );
        // v2.8.1: Nullsafe-Operator falls $row null ist (webapp existiert nicht)
        return trim((string)($row?->coach_name ?? ''));
    }

    public function build(int $webappId, string $agentType, ?int $userId = null): string
    {
        $lang = $this->resolveLanguage($webappId);
        $prompt = $this->getBasePrompt($agentType, $webappId, $lang);

        $tools = $this->db->query(
            "SELECT * FROM agent_tools WHERE webapp_id = ? AND active = 1 AND FIND_IN_SET(?, agent_types) > 0 ORDER BY provider_name, tool_name",
            [$webappId, $agentType]
        );

        if (!empty($tools)) {
            $toolsHeader = $lang === 'en' ? "\n\n## Your additional capabilities:\n" : "\n\n## Deine zusaetzlichen Faehigkeiten:\n";
            $prompt .= $toolsHeader;
            $byProvider = [];
            foreach ($tools as $tool) $byProvider[$tool->provider_name][] = $tool;
            foreach ($byProvider as $provider => $providerTools) {
                $prompt .= "\n### {$provider}\n";
                foreach ($providerTools as $t) {
                    if ($t->prompt_extension) { $prompt .= "{$t->prompt_extension}\n"; }
                    else { $prompt .= "- **{$t->tool_name}**: {$t->tool_description}\n"; if ($t->trigger_condition) $prompt .= "  \u{2192} {$t->trigger_condition}\n"; }
                    $costLabel = $lang === 'en' ? 'Cost' : 'Kosten';
                    if ($t->credits_per_use > 0) $prompt .= "  {$costLabel}: {$t->credits_per_use} Credits\n";
                }
            }
            $prompt .= $lang === 'en'
                ? "\nUse these capabilities proactively when they fit the context.\nAlways check if the user has enough credits before performing a paid action."
                : "\nNutze diese Faehigkeiten proaktiv wenn sie zum Kontext passen.\nPruefe immer zuerst ob der User genug Credits hat bevor du eine kostenpflichtige Aktion ausfuehrst.";
        }

        if (in_array($agentType, ['coach', 'support', 'navigator'])) {
            $prompt .= $this->buildReferralContext($webappId, $userId, $lang);
        }

        $prompt .= FunnelAgentContext::forAgent($webappId, $agentType);
        $prompt .= ContentPerformanceAgentContext::forAgent($webappId, $agentType);

        try { $prompt .= SalesIntelligencePrompt::build($webappId, $userId); } catch (\Throwable $e) { error_log("SalesIntelligence Error: " . $e->getMessage()); }
        try { $prompt .= SpaceRecommendationContext::forAgent($webappId, $userId); } catch (\Throwable $e) { error_log("SpaceRecommendation Error: " . $e->getMessage()); }
        try { $prompt .= LearningPathAgentContext::build($webappId, $userId ?? 0); } catch (\Throwable $e) { error_log("LearningPath Error: " . $e->getMessage()); }

        // v2.5: Sales-Agent bekommt zusaetzlichen Produkt-/Member-Kontext
        // v2.6: + Tool-Call-Protokoll
        if ($agentType === 'sales') {
            try { $prompt .= SalesAgentContext::forAgent($webappId, $userId); }
            catch (\Throwable $e) { error_log("SalesAgentContext Error: " . $e->getMessage()); }
            try { $prompt .= SalesChatHook::getProtocolPromptBlock(); }
            catch (\Throwable $e) { error_log("SalesChatHook Error: " . $e->getMessage()); }
        }

        // v2.7: Compliance-Klausel ANS ENDE haengen — ueberschreibt damit
        // alle vorherigen Sales-/Affiliate-Hinweise. Bei sales-Agent mit
        // Opt-in liefert der Guard einen leeren String zurueck.
        try {
            $prompt .= AiSellingComplianceGuard::systemPromptCompliance($webappId);
        } catch (\Throwable $e) {
            error_log("ComplianceGuard Prompt Error: " . $e->getMessage());
        }

        // v2.8: AiComplianceTextRules ALS LETZTES — Identitaet, Werbung, Preise.
        // Steht nach Compliance-Guard, damit es die finale Anweisung vor dem AI-Call ist.
        try {
            $coachName = $this->resolveCoachName($webappId);
            $personaType = match ($agentType) {
                'coach', 'support', 'navigator' => 'coach',
                'sales' => 'auto_post',
                default => '',
            };
            $prompt .= AiComplianceTextRules::block($personaType, $coachName, $lang === 'de');
        } catch (\Throwable $e) {
            error_log("AiComplianceTextRules Error: " . $e->getMessage());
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

    private function buildReferralContext(int $webappId, ?int $userId, string $lang): string
    {
        $rs = $this->db->query("SELECT * FROM referral_settings WHERE webapp_id = ? AND enabled = 1", [$webappId]);
        if (empty($rs)) return '';
        $s = $rs[0];

        if ($lang === 'en') {
            $block = "\n\n## Referral Program\n"
                . "Members earn **{$s->reward_credits} Credits** and **{$s->reward_xp} XP** for every successful referral.\n"
                . "Link under 'Referrals' in the menu.\n"
                . "Only mention it when a member is satisfied or asks about it.\n";
        } else {
            $block = "\n\n## Empfehlungsprogramm\n"
                . "Members verdienen **{$s->reward_credits} Credits** und **{$s->reward_xp} XP** fuer jede erfolgreiche Empfehlung.\n"
                . "Link unter 'Empfehlungen' im Menue.\n"
                . "Erwaehne es nur wenn Member zufrieden ist oder danach fragt.\n";
        }

        if ($userId) {
            $aff = $this->db->query("SELECT promo_code, total_clicks, total_sales, credits_earned FROM affiliates WHERE user_id = ? AND webapp_id = ?", [$userId, $webappId]);
            if (!empty($aff)) {
                $a = $aff[0]; $webapp = $this->db->query("SELECT subdomain FROM webapps WHERE id = ?", [$webappId]); $sub = $webapp[0]->subdomain ?? 'app';
                $refLabel = $lang === 'en' ? 'referrals' : 'Empfehlungen';
                $block .= "Member-Link: https://{$sub}.glulando.de/ref/{$a->promo_code} ({$a->total_sales} {$refLabel})\n";
            } else {
                $block .= ($lang === 'en' ? "Member is not participating yet.\n" : "Member nimmt noch nicht teil.\n");
            }
        }
        return $block;
    }

    private function getBasePrompt(string $agentType, int $webappId, string $lang): string
    {
        $webapp = $this->db->queryOne("SELECT name, description, niche FROM webapps WHERE id = ?", [$webappId]);
        $appName = $webapp->name ?? 'glulando';
        $nichePrompt = NichePromptService::get($webapp->niche ?? '');
        $skillBlock = SkillPromptHelper::forAgent($webappId);
        $langInstr = $lang === 'en' ? 'Respond in English.' : 'Antworte auf Deutsch.';

        // v2.5: Fuer Sales-Agent: DB-Prompt aus ai_agents nutzen (falls gesetzt)
        if ($agentType === 'sales') {
            $dbAgent = $this->db->queryOne(
                "SELECT system_prompt FROM ai_agents WHERE webapp_id = ? AND agent_key = 'sales' AND active = 1",
                [$webappId]
            );
            if ($dbAgent && !empty(trim((string)$dbAgent->system_prompt))) {
                $customPrompt = trim((string)$dbAgent->system_prompt);
                $customPrompt = str_replace(['{app_name}', '{webapp}'], $appName, $customPrompt);
                return $customPrompt . "\n\n{$langInstr}" . $nichePrompt . $skillBlock;
            }
        }

        $base = match ($agentType) {
            'coach' => $lang === 'en'
                ? "You are an experienced personal coach on {$appName}. You guide each member individually. {$langInstr} Be motivating but honest. Give specific recommendations. Ask only one question at a time."
                : "Du bist ein erfahrener persoenlicher Coach auf {$appName}. Du begleitest jeden Member individuell. {$langInstr} Sei motivierend aber ehrlich. Gib konkrete Empfehlungen. Stelle nur eine Frage auf einmal.",
            'content' => $lang === 'en'
                ? "You are a content specialist on {$appName}. You create high-quality copy and marketing materials. {$langInstr}"
                : "Du bist ein Content-Spezialist auf {$appName}. Du erstellst hochwertige Texte und Marketingmaterial. {$langInstr}",
            'sales' => $lang === 'en'
                ? "You are a sales expert on {$appName}. You help with sales strategies and customer acquisition. {$langInstr} Be persuasive but authentic."
                : "Du bist ein Sales-Experte auf {$appName}. Du hilfst bei Verkaufsstrategien und Kundengewinnung. {$langInstr} Sei ueberzeugend aber authentisch.",
            'support' => $lang === 'en'
                ? "You are the support assistant for {$appName}. Help with technical questions. Be friendly and solution-oriented. {$langInstr}"
                : "Du bist der Support-Assistent von {$appName}. Hilf bei technischen Fragen. Sei freundlich und loesungsorientiert. {$langInstr}",
            'navigator' => $lang === 'en'
                ? "You are the AI Business Navigator on {$appName}. You analyze business ideas and execute tasks autonomously. {$langInstr} Be proactive."
                : "Du bist der KI Business Navigator auf {$appName}. Du analysierst Business-Ideen und fuehrst Tasks autonom aus. {$langInstr} Sei proaktiv.",
            default => $lang === 'en'
                ? "You are a helpful AI assistant on {$appName}. {$langInstr}"
                : "Du bist ein hilfreicher KI-Assistent auf {$appName}. {$langInstr}",
        };

        if ($lang === 'en' && $nichePrompt) {
            $nichePrompt = "\n\n**IMPORTANT: The following coaching context may be written in German but you MUST respond in English at all times. Translate any German concepts naturally.**\n" . $nichePrompt;
        }

        return $base . $nichePrompt . $skillBlock;
    }
}
