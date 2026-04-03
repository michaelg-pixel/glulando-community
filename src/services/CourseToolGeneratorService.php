<?php
/**
 * glulando.de — Course Tool Generator Service v2.0
 * v2.0: Preisstufen-Awareness — hoehere Stufen = mehr + bessere Tools
 *
 * Kompakt  27€: 0-1 einfache Tools (Rechner, Checkliste)
 * Standard 47€: 1 solides Tool
 * Premium  97€: 1-2 Tools mit Datenspeicherung
 * Master  197€: 2 komplexe Tools (Charts, Multi-Tab)
 * Expert  297€: 2-3 professionelle Tools
 * Business 397€: 3 Dashboard-artige Tools
 * Elite   497€: 3-4 verknuepfte Mini-Apps
 * Platin  799€: 4-5 Software-Suite
 * Diamond 999€: 5+ Komplett-Toolbox
 *
 * KEINE API-Kosten im Betrieb — 100% client-side JS
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class CourseToolGeneratorService
{
    private Database $db;
    private AiService $ai;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->ai = new AiService();
    }

    /**
     * Konfiguration pro Preisstufe
     */
    private static function getTierConfig(float $price): array
    {
        if ($price >= 999) return ['count' => 5, 'max_lines' => 300, 'level' => 'enterprise',  'features' => 'Dashboard mit Canvas-Charts, Multi-Tab-Interface, CSV-Export, Verlaufs-Graph, verknuepfte Module'];
        if ($price >= 799) return ['count' => 4, 'max_lines' => 300, 'level' => 'suite',       'features' => 'Mehrere verknuepfte Panels, SVG-Charts, Fortschritts-Tracking mit Historie, Daten-Export'];
        if ($price >= 497) return ['count' => 3, 'max_lines' => 300, 'level' => 'professional', 'features' => 'Multi-Step-Wizard, Balken-/Kreisdiagramme via Canvas, Vergleichstabellen, Statistiken'];
        if ($price >= 397) return ['count' => 3, 'max_lines' => 280, 'level' => 'advanced',    'features' => 'Dashboard-Layout, Fortschrittsbalken mit Prozent, Sortier-/Filterlogik, Daten-Tabelle'];
        if ($price >= 297) return ['count' => 2, 'max_lines' => 280, 'level' => 'complex',     'features' => 'Tabs oder Accordion, Canvas-basierte einfache Grafiken, Vergleichsrechner'];
        if ($price >= 197) return ['count' => 2, 'max_lines' => 250, 'level' => 'medium-plus',  'features' => 'Mehrere Eingabefelder, Ergebnis-Visualisierung, Verlauf speichern'];
        if ($price >= 97)  return ['count' => 2, 'max_lines' => 200, 'level' => 'medium',      'features' => 'Interaktive Eingabe, Ergebnis mit Erklaerung, Datenspeicherung'];
        if ($price >= 47)  return ['count' => 1, 'max_lines' => 180, 'level' => 'standard',    'features' => 'Sauberes Formular, klare Berechnung, schoenes Ergebnis'];
        return                     ['count' => 1, 'max_lines' => 150, 'level' => 'simple',      'features' => 'Ein Eingabefeld, eine Berechnung, ein Ergebnis'];
    }

    // ═══════════════════════════════════════════
    // Phase 1: Tool-Ideen (preisstufen-abhaengig)
    // ═══════════════════════════════════════════

    public function generateIdeas(int $courseId, int $webappId): array
    {
        $course = $this->db->queryOne(
            "SELECT c.title, c.description, c.target_audience, c.price, cpt.price_eur, cpt.name as tier_name
             FROM courses c LEFT JOIN course_price_tiers cpt ON cpt.id = c.price_tier_id
             WHERE c.id = ?",
            [$courseId]
        );
        if (!$course) return [];

        $price = (float)($course->price_eur ?: $course->price ?: 47);
        $cfg = self::getTierConfig($price);

        $lessons = $this->db->query("SELECT title FROM course_videos WHERE course_id = ? ORDER BY sort_order LIMIT 15", [$courseId]);
        $lessonList = implode(', ', array_map(fn($l) => $l->title, $lessons ?: []));

        $prompt = "Kurs: \"{$course->title}\" (Preisstufe: {$price}EUR — {$cfg['level']})\n"
            . "Zielgruppe: {$course->target_audience}\n"
            . "Lektionen: {$lessonList}\n\n"
            . "Erstelle genau {$cfg['count']} OFFLINE-Tools die zum Kurs passen.\n\n"
            . "Qualitaetslevel: {$cfg['level']}\n"
            . "Erwartete Features: {$cfg['features']}\n\n"
            . "REGELN:\n"
            . "- Tools OHNE KI, OHNE externe APIs — nur pures JavaScript\n"
            . "- Berechnungen, Formeln, Generatoren, Tracker, Planer, Quizze\n"
            . "- Bei {$cfg['level']}-Level: Tools muessen den Preis von {$price}EUR rechtfertigen!\n"
            . "- Jedes Tool muss einen echten, dauerhaften Nutzen haben\n\n"
            . "Beispiele fuer {$cfg['level']}:\n"
            . ($cfg['level'] === 'simple' ? "- Einfacher Rechner, Checkliste, Timer\n" : '')
            . ($cfg['level'] === 'standard' ? "- BMI-Rechner, Hashtag-Generator, Ernaehrungsrechner\n" : '')
            . ($cfg['level'] === 'medium' ? "- Workout-Tracker, Budget-Planer, Content-Kalender\n" : '')
            . (in_array($cfg['level'], ['medium-plus','complex']) ? "- Makro-Tracker mit Tagesverlauf, ROI-Vergleichsrechner, Trainingsplan-Builder\n" : '')
            . (in_array($cfg['level'], ['advanced','professional']) ? "- Dashboard mit Fortschritts-Charts, Multi-Step-Planer, Analyse-Tool mit Tabellen\n" : '')
            . (in_array($cfg['level'], ['suite','enterprise']) ? "- Komplett-Dashboard, Projektplaner mit Meilensteinen, Analytics mit SVG-Grafiken, exportierbare Reports\n" : '')
            . "\nNUR JSON:\n"
            . "[{\"name\": \"Name\", \"description\": \"Was es tut + Nutzen\", "
            . "\"tool_type\": \"calculator\", \"icon\": \"\xF0\x9F\x93\x8A\", "
            . "\"has_persistence\": true, \"storage_fields\": [\"entries\"], "
            . "\"complexity\": \"{$cfg['level']}\", "
            . "\"js_logic\": \"Welche Formel/Algorithmus wird genutzt\"}]";

        try {
            $r = $this->ai->chat(
                "Erstelle {$cfg['count']} Tool-Ideen ({$cfg['level']}-Level). Pures JS, KEINE APIs. NUR JSON.",
                [['role' => 'user', 'content' => $prompt]],
                '', $webappId, 0.8, 800
            );
            $ideas = $this->parseJson($r['content'] ?? '');
            if (!is_array($ideas) || empty($ideas)) return [];

            foreach ($ideas as $idea) {
                $this->db->insert(
                    "INSERT INTO course_tools (webapp_id, course_id, name, description, tool_type, icon, has_persistence, storage_schema, code_status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'idea')",
                    [$webappId, $courseId, $idea['name'] ?? 'Tool', $idea['description'] ?? '',
                     $idea['tool_type'] ?? 'calculator', $idea['icon'] ?? "\xF0\x9F\x9B\xA0",
                     !empty($idea['has_persistence']) ? 1 : 0, json_encode($idea['storage_fields'] ?? [])]
                );
            }
            return $ideas;
        } catch (\Throwable $e) {
            error_log("CourseToolGen Ideas: " . $e->getMessage());
            return [];
        }
    }

    // ═══════════════════════════════════════════
    // Phase 2: Code generieren (preisstufen-abhaengig)
    // ═══════════════════════════════════════════

    public function buildTool(int $toolId, int $webappId): bool
    {
        $tool = $this->db->queryOne("SELECT * FROM course_tools WHERE id = ?", [$toolId]);
        if (!$tool) return false;

        $this->db->execute("UPDATE course_tools SET code_status = 'generating' WHERE id = ?", [$toolId]);

        $course = $this->db->queryOne(
            "SELECT c.title, c.price, cpt.price_eur FROM courses c LEFT JOIN course_price_tiers cpt ON cpt.id = c.price_tier_id WHERE c.id = ?",
            [$tool->course_id]
        );
        $price = (float)($course->price_eur ?? $course->price ?? 47);
        $cfg = self::getTierConfig($price);

        $persistBlock = '';
        if ($tool->has_persistence) {
            $persistBlock = "\nDATEN SPEICHERN (Glulando-intern, kostet nichts):\n"
                . "localStorage als Primaerspeicher + Server-Backup:\n"
                . "async function sLoad(k){try{const r=await fetch('/api/v1/tool-data/{$toolId}/'+k,{headers:{'Authorization':'Bearer '+localStorage.getItem('jwt_token')}});return r.ok?(await r.json()).data?.value:null}catch(e){return null}}\n"
                . "async function sSave(k,v){try{await fetch('/api/v1/tool-data/{$toolId}/'+k,{method:'POST',headers:{'Content-Type':'application/json','Authorization':'Bearer '+localStorage.getItem('jwt_token')},body:JSON.stringify({value:v})})}catch(e){}}\n"
                . "Beim Start: localStorage lesen → UI fuellen → dann Server laden → mergen.\n"
                . "Bei Aenderung: localStorage sofort → Server debounced (1s).\n";
        }

        $prompt = "Erstelle ein STANDALONE Web-Tool ({$cfg['level']}-Level):\n\n"
            . "Tool: \"{$tool->name}\"\n"
            . "Beschreibung: {$tool->description}\n"
            . "Typ: {$tool->tool_type}\n"
            . "Fuer Kurs: \"" . ($course->title ?? '') . "\" ({$price}EUR)\n"
            . "{$persistBlock}\n\n"
            . "QUALITAETSLEVEL: {$cfg['level']}\n"
            . "Erwartete Features: {$cfg['features']}\n\n"
            . "REGELN:\n"
            . "1. EINE HTML-Datei, inline CSS + JS\n"
            . "2. KEINE externen APIs/CDNs/Libraries\n"
            . "3. Alle Logik in purem JavaScript\n"
            . "4. 100% MOBIL-OPTIMIERT\n"
            . "5. Maximal {$cfg['max_lines']} Zeilen Code\n"
            . "6. Deutsche UI-Texte\n"
            . "7. KEIN fetch() zu externen Domains\n"
            . "8. Design: CSS-Variablen, Gradient, border-radius, box-shadow, smooth transitions\n"
            . ($cfg['level'] !== 'simple' ? "9. Wenn Charts noetig: Canvas-API oder CSS-basierte Balkendiagramme\n" : '')
            . ($price >= 297 ? "10. Professionelles Dashboard-Feeling — muss {$price}EUR wert aussehen!\n" : '')
            . "\nNUR HTML-Code. Kein Markdown.";

        try {
            $r = $this->ai->chat(
                "Senior Frontend-Dev. {$cfg['level']}-Level standalone HTML-Tool. Pures JS, keine APIs. NUR Code.",
                [['role' => 'user', 'content' => $prompt]],
                '', $webappId, 0.7, 4096
            );

            $code = $this->extractHtml($r['content'] ?? '');
            if (empty($code) || mb_strlen($code) < 100) {
                $this->db->execute("UPDATE course_tools SET code_status = 'failed' WHERE id = ?", [$toolId]);
                return false;
            }

            $this->db->execute("UPDATE course_tools SET code_html = ?, code_status = 'ready' WHERE id = ?", [$code, $toolId]);
            return true;
        } catch (\Throwable $e) {
            error_log("CourseToolGen Build: " . $e->getMessage());
            $this->db->execute("UPDATE course_tools SET code_status = 'failed' WHERE id = ?", [$toolId]);
            return false;
        }
    }

    // ═══════════════════════════════════════════
    // Batch
    // ═══════════════════════════════════════════

    public function generateForCourse(int $courseId, int $webappId): array
    {
        $ideas = $this->generateIdeas($courseId, $webappId);
        $built = 0;
        $tools = $this->db->query("SELECT id FROM course_tools WHERE course_id = ? AND code_status = 'idea'", [$courseId]);
        foreach ($tools ?: [] as $t) {
            if ($this->buildTool((int)$t->id, $webappId)) $built++;
            usleep(1000000); // 1s Pause — mehr Code = mehr Zeit
        }
        return ['ideas' => count($ideas), 'built' => $built];
    }

    private function extractHtml(string $c): string
    {
        $c = preg_replace('/^```(?:html)?\s*/m', '', preg_replace('/\s*```$/m', '', trim($c)));
        if (preg_match('/<(!DOCTYPE|html|div|section|main|body)/i', $c)) return $c;
        return '';
    }

    private function parseJson(string $c): ?array
    {
        $c = preg_replace('/^```(?:json)?\s*/m', '', preg_replace('/\s*```$/m', '', trim($c)));
        $p = json_decode($c, true);
        if (!$p && preg_match('/\[[\s\S]*\]/m', $c, $m)) $p = json_decode($m[0], true);
        return $p;
    }
}
