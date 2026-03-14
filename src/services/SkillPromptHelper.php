<?php
/**
 * glulando.de — Skill Prompt Helper
 * Zentraler Service: Baut aus custom_skills einen Prompt-Block.
 * Wird von AgentSystemPromptBuilder UND allen Wizards genutzt.
 *
 * Wizard-Modus: Nur relevante Kategorien + kompakter Output
 * Agent-Modus:  Alle Skills, ausfuehrlich
 */
namespace Glulando\Services;

use Glulando\Core\Database;

class SkillPromptHelper
{
    private static array $catLabels = [
        'boundaries'      => '🚫 Grenzen & Regeln',
        'orientation'     => '🧭 Orientierung',
        'execution'       => '⚡ Methoden',
        'motivation'      => '💪 Motivation',
        'recommendation'  => '🎯 Empfehlungen',
        'knowledge_rules' => '📚 Wissensregeln',
    ];

    /**
     * Vollstaendiger Skill-Block fuer Agents (Chat).
     */
    public static function forAgent(int $webappId): string
    {
        $skills = self::loadSkills($webappId);
        if (empty($skills)) return '';

        $block = "\n\n## Deine Coaching-Skills & Verhaltensregeln:\n";
        $block .= "Befolge die folgenden Skills — sie definieren dein Verhalten, deine Methoden und deine Grenzen.\n";
        $block .= self::groupedBlock($skills);
        return $block;
    }

    /**
     * Kompakter Skill-Block fuer Wizards (Content-Generierung).
     * Filtert auf relevante Kategorien je nach Wizard-Typ.
     */
    public static function forWizard(int $webappId, string $wizardType = 'landing'): string
    {
        $skills = self::loadSkills($webappId);
        if (empty($skills)) return '';

        // Welche Kategorien sind fuer welchen Wizard relevant?
        $relevantCats = match($wizardType) {
            'landing', 'vsl' => ['boundaries', 'recommendation', 'motivation', 'orientation'],
            'course'         => ['boundaries', 'execution', 'orientation', 'knowledge_rules'],
            'webinar'        => ['boundaries', 'motivation', 'recommendation'],
            'email'          => ['boundaries', 'motivation', 'recommendation'],
            default          => ['boundaries', 'execution', 'motivation'],
        };

        $filtered = array_filter($skills, fn($s) => in_array($s->category, $relevantCats));
        if (empty($filtered)) return '';

        $block = "\n\nWICHTIG — Coach-Regeln (muessen im Content beachtet werden):\n";
        foreach ($filtered as $s) {
            $label = self::$catLabels[$s->category] ?? $s->category;
            $block .= "- [{$label}] {$s->name}: {$s->instruction}\n";
        }
        return $block;
    }

    /**
     * Skills als Array (fuer JSON-Kontext in API-Calls).
     */
    public static function asArray(int $webappId): array
    {
        return array_map(fn($s) => [
            'name' => $s->name,
            'category' => $s->category,
            'instruction' => $s->instruction,
        ], self::loadSkills($webappId));
    }

    private static function loadSkills(int $webappId): array
    {
        $db = Database::getInstance();
        return $db->query(
            "SELECT name, category, instruction, situation_hint
             FROM custom_skills
             WHERE webapp_id = ? AND active = 1
             ORDER BY priority DESC LIMIT 30",
            [$webappId]
        );
    }

    private static function groupedBlock(array $skills): string
    {
        $byCategory = [];
        foreach ($skills as $s) {
            $byCategory[$s->category ?? 'execution'][] = $s;
        }
        $block = '';
        foreach ($byCategory as $cat => $items) {
            $label = self::$catLabels[$cat] ?? ucfirst($cat);
            $block .= "\n### {$label}\n";
            foreach ($items as $s) {
                $block .= "\n**{$s->name}**";
                if ($s->situation_hint) $block .= " _(Wann: {$s->situation_hint})_";
                $block .= "\n{$s->instruction}\n";
            }
        }
        return $block;
    }
}
