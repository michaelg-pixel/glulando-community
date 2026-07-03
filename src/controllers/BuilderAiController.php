<?php
/**
 * glulando.de — BuilderAiController v1.4 (03.07.2026)
 *
 * KI-Generierung fuer den Page/Funnel-Builder (Phase 3).
 *   POST /api/v1/admin/builder/ai/generate    {prompt}            -> {blocks, title}
 *   POST /api/v1/admin/builder/ai/edit-block  {block, instruction} -> {block}
 *
 * v1.4: OwnAiKeyGuard — Generierung/Block-Edit nur mit EIGENEM KI-Key des
 *       Tenants. Kein stiller Platform-Key-Verbrauch; sonst Hinweis (402).
 * v1.3: TREUE-REGEL — Nutzer-Beschreibung hat absoluten Vorrang, KI erfindet
 *       keine eigenen Design-Entscheidungen. BILD-REGEL — "ein Bild" = eigener
 *       image-Block, hero.image_prompt NUR bei explizitem Hero-Hintergrund-
 *       Wunsch. VIDEO-REGEL — genannte URLs (YouTube/Vimeo/Bunny/Wistia)
 *       exakt in video.src uebernehmen.
 * v1.2: Design-Regel geschaerft — Gestaltungswunsch (dunkel/hell/warm/…) hat
 *       Vorrang; gradient nur als Fallback. Behebt "dunkel ignoriert".
 * v1.1: design-Block (Hintergrund/Animationen) + Bild-Prompts.
 *
 * Nutzt AiService (Tenant-Model via resolveModel, Fallback-Chain).
 * Antwort wird als JSON geparst und mit denselben Regeln validiert
 * wie BuilderPageController (max 40 Bloecke, type Pflicht).
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiService;
use Glulando\Services\OwnAiKeyGuard;

class BuilderAiController
{
    private const BLOCK_SPEC = <<<'SPEC'
Verfuegbare Block-Typen und ihre props:
- design: {bg: "light|gradient|dark|warm|cool", bg_prompt, animate: true|false} (max 1x, IMMER als ERSTER Block; bg_prompt nur wenn der Nutzer ein Hintergrund-BILD fuer die GANZE Seite beschreibt — dann deutsche Bildbeschreibung, sonst weglassen)
- hero: {headline, subheadline, cta_text, cta_url, image_prompt} (image_prompt NUR wenn der Nutzer AUSDRUECKLICH ein Hintergrundbild im Hero/Header will — sonst IMMER weglassen)
- text: {content}
- bullets: {items: ["...", ...]} (3-6 kurze Vorteile)
- image: {prompt, alt} (eigenstaendiger Bild-Block; prompt = Bildbeschreibung, KEINE URL erfinden — Bild wird spaeter per KI generiert)
- video: {src} (YouTube/Vimeo/Bunny/Wistia/MP4 — NUR die vom Nutzer genannte URL EXAKT uebernehmen, NIE eine URL erfinden)
- cta: {headline, text, url, note}
- countdown: {label, until: "JJJJ-MM-TT HH:MM"}
- testimonial: {quote, author}
- pricing: {old_price, price, note, cta_text, cta_url}
- faq: {items: [{q, a}, ...]} (3-5 Fragen)
- optin: {headline, button}
- divider: {}
SPEC;

    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    private function jsonInput(): array
    {
        $d = json_decode(file_get_contents('php://input') ?: '[]', true);
        return is_array($d) ? $d : [];
    }

    /** Antworttext -> JSON (Code-Fences entfernen, ersten JSON-Teil extrahieren). */
    private function parseJson(string $text)
    {
        $text = preg_replace('/^```(?:json)?\s*|\s*```$/m', '', trim($text));
        $d = json_decode($text, true);
        if ($d !== null) return $d;
        // Fallback: erstes { oder [ bis letztes } oder ] extrahieren
        $s = strcspn($text, '{[');
        $e = max(strrpos($text, '}') ?: 0, strrpos($text, ']') ?: 0);
        if ($e > $s) {
            $d = json_decode(substr($text, $s, $e - $s + 1), true);
        }
        return $d;
    }

    private function validBlocks($blocks): bool
    {
        if (!is_array($blocks) || count($blocks) === 0 || count($blocks) > 40) return false;
        foreach ($blocks as $b) {
            if (!is_array($b) || empty($b['type']) || !is_string($b['type'])) return false;
            if (isset($b['props']) && !is_array($b['props'])) return false;
        }
        return true;
    }

    // ---------------------------------------------------- GENERATE PAGE
    public function generate(): void
    {
        $wid = (int)($GLOBALS['webapp_id'] ?? 0);
        if ($wid <= 0) { Response::error('Keine Community', 400); return; }
        // v1.4: Nur mit EIGENEM KI-Key — kein stiller Platform-Key-Verbrauch.
        if (!OwnAiKeyGuard::has($wid)) { OwnAiKeyGuard::deny(); return; }

        $prompt = trim((string)($this->jsonInput()['prompt'] ?? ''));
        if ($prompt === '' || mb_strlen($prompt) > 2000) {
            Response::error('Beschreibung fehlt oder zu lang', 422); return;
        }

        $system = "Du bist ein Conversion-Experte fuer moderne deutsche Landingpages (DACH-Markt). "
            . "Erstelle aus der Beschreibung des Nutzers eine komplette Landingpage als Block-JSON.\n\n"
            . self::BLOCK_SPEC . "\n\n"
            . "TREUE-REGEL (WICHTIGSTE REGEL): Setze EXAKT um, was der Nutzer beschreibt — "
            . "Reihenfolge, Inhalte, Design, Bloecke. Erfinde KEINE eigenen Design-Entscheidungen, "
            . "die seiner Beschreibung widersprechen. Ergaenze nur, was er offen laesst.\n"
            . "Weitere Regeln: 5-9 Bloecke (design zaehlt nicht mit). Starte mit design, dann hero. "
            . "DESIGN-REGEL: Nennt der Nutzer \"dunkel/dark/edel/elegant/schwarz/modern dunkel\" -> bg:\"dark\". "
            . "\"hell/clean/minimal/weiss\" -> bg:\"light\". \"warm/freundlich\" -> bg:\"warm\". "
            . "\"kuehl/serioes/tech/blau\" -> bg:\"cool\". NUR wenn der Nutzer NICHTS zum Look sagt: bg:\"gradient\". "
            . "animate:true als Standard, ausser er will keine Animationen.\n"
            . "BILD-REGEL: Wuenscht der Nutzer \"ein Bild\" -> eigener image-Block mit prompt. "
            . "hero.image_prompt und design.bg_prompt NUR setzen, wenn er AUSDRUECKLICH ein "
            . "Hintergrundbild im Hero/Header bzw. fuer die ganze Seite verlangt — im Zweifel image-Block.\n"
            . "VIDEO-REGEL: Nennt der Nutzer eine Video-URL (YouTube, Vimeo, Bunny, Wistia, MP4) -> "
            . "video-Block mit EXAKT dieser URL in src. Nennt er keine URL, aber will ein Video -> "
            . "video-Block mit src:\"\" (Platzhalter zum spaeteren Eintragen). NIE URLs erfinden.\n"
            . "Emotionale, klare deutsche Texte (Du-Form). "
            . "CTA-Links: nutze den vom Nutzer genannten Link, sonst \"#\".\n\n"
            . "Antworte AUSSCHLIESSLICH mit validem JSON, ohne Markdown, ohne Erklaerung:\n"
            . '{"title":"Seitentitel","blocks":[{"type":"design","props":{...}},{"type":"hero","props":{...}}, ...]}';

        try {
            $ai  = new AiService();
            $res = $ai->chat($system, [['role' => 'user', 'content' => $prompt]],
                $ai->resolveModel($wid), $wid, 0.7, 3000);
        } catch (\Throwable $e) {
            Response::error('KI nicht verfuegbar: ' . $e->getMessage(), 502); return;
        }

        $data = $this->parseJson((string)($res['content'] ?? ''));
        $blocks = $data['blocks'] ?? null;
        if (!$this->validBlocks($blocks)) {
            Response::error('KI-Antwort ungueltig — bitte erneut versuchen', 502); return;
        }

        Response::success([
            'title'  => mb_substr(trim((string)($data['title'] ?? 'Neue Seite')), 0, 255),
            'blocks' => $blocks,
        ]);
    }

    // ---------------------------------------------------- EDIT BLOCK
    public function editBlock(): void
    {
        $wid = (int)($GLOBALS['webapp_id'] ?? 0);
        if ($wid <= 0) { Response::error('Keine Community', 400); return; }
        // v1.4: Nur mit EIGENEM KI-Key — kein stiller Platform-Key-Verbrauch.
        if (!OwnAiKeyGuard::has($wid)) { OwnAiKeyGuard::deny(); return; }

        $in    = $this->jsonInput();
        $block = $in['block'] ?? null;
        $instr = trim((string)($in['instruction'] ?? ''));

        if (!is_array($block) || empty($block['type']) || $instr === '' || mb_strlen($instr) > 500) {
            Response::error('Block oder Anweisung fehlt', 422); return;
        }

        $system = "Du bearbeitest EINEN Block einer deutschen Landingpage nach Anweisung des Nutzers.\n\n"
            . self::BLOCK_SPEC . "\n\n"
            . "Behalte den type bei. Aendere NUR was die Anweisung verlangt, alles andere bleibt exakt gleich. "
            . "Gehe offen auf Gestaltungswuensche ein (Hintergrund, Animation, Stil, Bild-Prompts). "
            . "Antworte AUSSCHLIESSLICH mit dem validen JSON des Blocks: {\"type\":\"...\",\"props\":{...}}";

        $user = "Block: " . json_encode($block, JSON_UNESCAPED_UNICODE)
            . "\nAnweisung: " . $instr;

        try {
            $ai  = new AiService();
            $res = $ai->chat($system, [['role' => 'user', 'content' => $user]],
                $ai->resolveModel($wid), $wid, 0.7, 1200);
        } catch (\Throwable $e) {
            Response::error('KI nicht verfuegbar: ' . $e->getMessage(), 502); return;
        }

        $nb = $this->parseJson((string)($res['content'] ?? ''));
        if (!is_array($nb) || empty($nb['type']) || !is_string($nb['type'])
            || (isset($nb['props']) && !is_array($nb['props']))) {
            Response::error('KI-Antwort ungueltig — bitte erneut versuchen', 502); return;
        }

        Response::success(['block' => ['type' => $nb['type'], 'props' => $nb['props'] ?? []]]);
    }
}
