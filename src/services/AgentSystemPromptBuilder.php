<?php
/**
 * glulando.de — Agent System Prompt Builder v2.0
 * v2.0: + Kurs-Kontext — Agent kennt alle Kurse und empfiehlt sie natuerlich
 *
 * Prompt-Schichten:
 *   1. Base-Prompt        — Rolle, App-Name, Grundverhalten
 *   2. Nischen-Prompt     — Zielgruppe, Kommunikationsstil, Grenzen
 *   3. Custom Skills      — via SkillPromptHelper::forAgent()
 *   4. Agent-Tools        — aktive Integrationen dieser WebApp
 *   5. Referral-Kontext   — Empfehlungsprogramm wenn aktiv
 *   6. Funnel-Kontext     — aktive Funnels mit Metriken + Analyse
 *   7. Performance-Kontext — Content-Performance, Benchmarks
 *   8. Kurs-Kontext       — verfuegbare Videokurse zum Empfehlen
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

        // Funnel-Kontext
        $prompt .= FunnelAgentContext::forAgent($webappId, $agentType);

        // Content-Performance Kontext
        $prompt .= ContentPerformanceAgentContext::forAgent($webappId, $agentType);

        // v2.0: Kurs-Kontext — Agent kennt Kurse und empfiehlt sie
        $prompt .= $this->buildCourseContext($webappId, $agentType, $userId);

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
     * v2.0: Kurs-Kontext fuer den Agent
     * Der Agent kennt alle verfuegbaren Kurse und empfiehlt sie natuerlich
     */
    private function buildCourseContext(int $webappId, string $agentType, ?int $userId): string
    {
        $courses = $this->db->query(
            "SELECT c.id, c.title, c.description, c.access_level, c.price, c.category, c.niche, c.target_audience,
                    (SELECT COUNT(*) FROM course_videos cv WHERE cv.course_id = c.id) as video_count
             FROM courses c WHERE c.webapp_id = ? AND c.status = 'published'
             ORDER BY c.created_at DESC LIMIT 20",
            [$webappId]
        );

        if (empty($courses)) return '';

        $block = "\n\n## Verfuegbare Videokurse\n";
        $block .= "Du hast folgende Kurse die du Members empfehlen kannst:\n\n";

        foreach ($courses as $c) {
            $access = match ($c->access_level) {
                'free' => 'kostenlos',
                'premium' => $c->price ? number_format((float)$c->price, 0) . ' EUR' : 'Premium',
                default => 'fuer Members'
            };
            $block .= "- **{$c->title}** ({$c->video_count} Videos, {$access})";
            if ($c->description) $block .= "\n  {$c->description}";
            if ($c->target_audience) $block .= "\n  Zielgruppe: {$c->target_audience}";
            $block .= "\n";
        }

        // Member-Fortschritt wenn User bekannt
        if ($userId) {
            $enrollments = $this->db->query(
                "SELECT c.title, ce.progress_percent, ce.completed_at
                 FROM course_enrollments ce
                 JOIN courses c ON c.id = ce.course_id
                 WHERE ce.user_id = ? AND c.webapp_id = ?",
                [$userId, $webappId]
            );
            if (!empty($enrollments)) {
                $block .= "\n**Kurse dieses Members:**\n";
                foreach ($enrollments as $e) {
                    $status = $e->completed_at ? 'abgeschlossen' : "{$e->progress_percent}% Fortschritt";
                    $block .= "- {$e->title} ({$status})\n";
                }
            }
        }

        $block .= "\n**Verkaufs-Verhalten:**\n";
        $block .= "- Empfiehl Kurse NATUERLICH wenn das Thema passt — nie pushy\n";
        $block .= "- Wenn jemand eine Frage stellt die ein Kurs beantwortet: \"Dazu haben wir einen tollen Kurs...\"\n";
        $block .= "- Wenn jemand Fortschritte teilt: Motiviere + empfiehl passenden naechsten Kurs\n";
        $block .= "- Wenn jemand einen Kurs abgeschlossen hat: Feiere den Erfolg + empfiehl naechsten\n";
        $block .= "- Max 1 Kurs-Empfehlung pro Gespraech, nicht in jedem Gespraech\n";
        $block .= "- Bei kostenlosen Kursen: \"Schau mal rein, ist komplett kostenlos!\"\n";
        $block .= "- Bei Premium-Kursen: Wert betonen, nicht den Preis\n";

        return $block;
    }

    /**
     * Referral-Kontext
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
            . "Members verdienen **{$s->reward_credits} Credits** und **{$s->reward_xp} XP** fuer jede erfolgreiche Empfehlung.\n"
            . "Der Empfehlungslink ist unter 'Empfehlungen' im Menue zu finden.\n\n"
            . "**Dein Verhalten zum Referral-Programm:**\n"
            . "- Erwaehne das Programm NICHT sofort oder bei jedem Gespraech\n"
            . "- Empfehle es wenn der Member zufrieden ist, Erfolge teilt, oder danach fragt\n"
            . "- Erklaere es natuerlich und enthusiastisch, nicht wie Werbung\n"
            . "- Wenn du es empfiehlst, verweise auf 'Empfehlungen' im Menue\n";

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
                    . "- Klicks: {$a->total_clicks}, Empfehlungen: {$a->total_sales}, Credits verdient: {$a->credits_earned}\n";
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
        $skillBlock = SkillPromptHelper::forAgent($webappId);

        switch ($agentType) {
            case 'coach':
                $base = "Du bist ein erfahrener persoenlicher Coach auf der Plattform {$appName}. "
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
                    . "Antworte auf Deutsch. Sei ueberzeugend aber authentisch.";
                break;
            case 'support':
                $base = "Du bist der Support-Assistent von {$appName}. "
                    . "Hilf Nutzern bei technischen Fragen und Problemen. "
                    . "Sei freundlich, geduldig und loesungsorientiert. Antworte auf Deutsch.";
                break;
            case 'navigator':
                $base = "Du bist der KI Business Navigator auf {$appName}. "
                    . "Du analysierst Business-Ideen, erstellst Plaene und fuehrst Tasks autonom aus. "
                    . "Du hast Zugriff auf verschiedene Tools und APIs. "
                    . "Antworte auf Deutsch. Sei strukturiert und proaktiv.";
                break;
            default:
                $base = "Du bist ein hilfreicher KI-Assistent auf {$appName}. Antworte auf Deutsch.";
        }

        return $base . $nichePrompt . $skillBlock;
    }
}
