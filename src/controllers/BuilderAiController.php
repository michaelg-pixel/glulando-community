<?php
/**
 * glulando.de — BuilderAiController v1.7 (08.07.2026)
 *
 * KI-Generierung fuer den Page/Funnel-Builder (Phase 3).
 *   POST /api/v1/admin/builder/ai/generate    {prompt}            -> {blocks, title}
 *   POST /api/v1/admin/builder/ai/edit-block  {block, instruction} -> {block}
 *
 * v1.7: VIELFALT — behebt "alle generierten Seiten sehen gleich aus".
 *       Wenn der Nutzer KEINEN Look nennt, waehlt der Server EIN zufaelliges
 *       Stil-Preset (Look + Layout + Struktur-Hinweis) statt immer "gradient".
 *       System-Prompt fordert jetzt aktiv Abwechslung: wechselnde Sektions-
 *       Reihenfolge, Testimonials/Preis/FAQ, split reverse alternierend,
 *       preheadline-Pill, Section-Rhythmus. Nutzer-Wunsch hat weiter Vorrang
 *       (Preset greift nur wenn der Prompt nichts zum Aussehen sagt).
 * v1.6.1: Schutznetz-Regex erweitert — auch "Bild im Hero/Header" gilt als
 *         expliziter Wunsch (wird nicht faelschlich entfernt).
 * v1.6: design.bg_color/btn_color/text_color auch bei ERST-Generierung
 *       (behebt "Schriftfarbe-Wunsch ignoriert") + design.layout "boxed|full"
 *       — KI entscheidet: Sales-/Longform -> full, kurze Optin -> boxed.
 *       Hero-Bild-Regel geschaerft: ohne expliziten Wunsch NIE image_prompt.
 * v1.5: split-Block (zweispaltig: Bild/Video links, Aufzaehlung rechts) +
 *       LAYOUT-REGEL. hero.preheadline. KI baut Sektionen mit Medium + Vorteilen
 *       jetzt als split statt getrennter image/video + bullets Bloecke.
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
- design: {bg: "light|gradient|dark|warm|cool", bg_color: "#rrggbb", btn_color: "#rrggbb", text_color: "#rrggbb", layout: "boxed|full", bg_prompt, animate: true|false} (max 1x, IMMER als ERSTER Block. bg_color/btn_color/text_color = konkrete Wunschfarben des Nutzers fuer Seiten-Hintergrund/Buttons/Schrift — NUR setzen wenn er eine Farbe fuer genau dieses Element nennt. layout: "full" = Sektionen direkt auf dem Seitenhintergrund (moderner Sales-Page-Look), "boxed" = zentrierte Karte. bg_prompt nur wenn der Nutzer ein Hintergrund-BILD fuer die GANZE Seite beschreibt — dann deutsche Bildbeschreibung, sonst weglassen)
- hero: {preheadline, headline, subheadline, cta_text, cta_url, image_prompt} (preheadline = kurze Zeile UEBER der Headline, optional; image_prompt NUR wenn der Nutzer AUSDRUECKLICH ein Hintergrundbild im Hero/Header will — sonst IMMER weglassen)
- text: {content}
- bullets: {items: ["...", ...]} (3-6 kurze Vorteile — nur wenn KEIN Bild/Video daneben stehen soll; sonst split verwenden)
- split: {media_type: "image|video", image_prompt, image_alt, video_src, headline, items: ["...", ...], cta_text, cta_url, reverse: true|false} (ZWEISPALTIG: Medium links, Aufzaehlung rechts, optional CTA-Button darunter. Auf dem Handy automatisch untereinander. media_type "image" -> image_prompt (Bildbeschreibung, KEINE URL erfinden); "video" -> video_src nur mit vom Nutzer genannter URL. reverse:true = Medium rechts.)
- image: {prompt, alt} (eigenstaendiger Bild-Block ueber volle Breite; prompt = Bildbeschreibung, KEINE URL erfinden)
- video: {src} (Video ueber volle Breite — YouTube/Vimeo/Bunny/Wistia/MP4, NUR genannte URL EXAKT uebernehmen, NIE erfinden)
- cta: {headline, text, url, note}
- countdown: {label, until: "JJJJ-MM-TT HH:MM"}
- testimonial: {quote, author}
- pricing: {old_price, price, note, cta_text, cta_url}
- faq: {items: [{q, a}, ...]} (3-5 Fragen)
- optin: {headline, button}
- divider: {}
SPEC;

    /**
     * v1.7: Stil-Presets fuer VIELFALT. Wird nur genutzt, wenn der Nutzer
     * NICHTS zum Aussehen sagt (sonst hat sein Wunsch Vorrang). Jedes Preset
     * gibt einen Look (bg), ein Layout und einen Struktur-Hinweis vor, damit
     * nicht jede Seite gleich aussieht. Server waehlt zufaellig eins aus.
     */
    private const STYLE_PRESETS = [
        [
            'bg' => 'dark', 'layout' => 'full',
            'hint' => 'Edler, moderner Dark-Look. Struktur: hero (mit preheadline-Pill) -> split (Bild links, Vorteile rechts) -> testimonial -> pricing -> faq -> cta. Grosszuegige Sektionen.',
        ],
        [
            'bg' => 'light', 'layout' => 'full',
            'hint' => 'Cleaner, heller Minimal-Look. Struktur: hero -> bullets (3-5 Vorteile ueber volle Breite) -> split (reverse:true, Bild rechts) -> testimonial -> cta. Viel Weissraum.',
        ],
        [
            'bg' => 'warm', 'layout' => 'boxed',
            'hint' => 'Warmer, freundlicher Look in einer zentrierten Karte. Struktur: hero -> text (kurze persoenliche Einleitung) -> split (Bild links) -> testimonial -> pricing -> cta.',
        ],
        [
            'bg' => 'cool', 'layout' => 'full',
            'hint' => 'Kuehler, serioeser Tech-Look. Struktur: hero (mit preheadline-Pill) -> split (Bild links, Vorteile rechts) -> bullets -> faq -> cta. Sachlich, vertrauenswuerdig.',
        ],
        [
            'bg' => 'gradient', 'layout' => 'full',
            'hint' => 'Lebendiger Verlaufs-Look. Struktur: hero -> split (Video- oder Bild-Medium links) -> testimonial -> countdown ODER pricing -> cta. Dynamisch, verkaufsstark.',
        ],
        [
            'bg' => 'light', 'layout' => 'boxed',
            'hint' => 'Kompakte helle Squeeze-/Optin-Seite in einer Karte. Struktur: hero (kurz, ein starkes Versprechen) -> bullets (3-4 Vorteile) -> optin ODER cta. Wenige Bloecke, klarer Fokus.',
        ],
    ];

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

    /**
     * v1.7: Erkennt, ob der Nutzer im Prompt selbst etwas zum AUSSEHEN sagt
     * (Look/Farbe/Layout). Falls ja, KEIN Preset erzwingen — sein Wunsch zaehlt.
     */
    private function userSpecifiedLook(string $prompt): bool
    {
        return (bool)preg_match(
            '/dunkel|dark|hell|light|clean|minimal|weiss|wei\x{00df}|warm|freundlich|'
            . 'k\x{00fc}hl|kuehl|serioes|seri\x{00f6}s|tech|blau|verlauf|gradient|'
            . 'farbe|farben|#[0-9a-f]{3,6}|gold|rot|gr\x{00fc}n|gruen|violett|lila|'
            . 'volle\s*breite|full|box|karte|boxed|stil|look|design/iu',
            $prompt
        );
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

        // v1.7: Preset nur waehlen, wenn der Nutzer NICHTS zum Look sagt.
        $preset = null;
        if (!$this->userSpecifiedLook($prompt)) {
            $preset = self::STYLE_PRESETS[array_rand(self::STYLE_PRESETS)];
        }

        $variety = $preset !== null
            ? "STIL-VORGABE (der Nutzer hat keinen Look genannt — nutze GENAU diesen): "
                . "bg:\"" . $preset['bg'] . "\", layout:\"" . $preset['layout'] . "\". "
                . $preset['hint'] . " Uebernimm die vorgeschlagene Sektions-Struktur, "
                . "fuelle sie aber mit Inhalten passend zur Beschreibung des Nutzers.\n"
            : "";

        $system = "Du bist ein Conversion-Experte fuer moderne deutsche Landingpages (DACH-Markt). "
            . "Erstelle aus der Beschreibung des Nutzers eine komplette Landingpage als Block-JSON.\n\n"
            . self::BLOCK_SPEC . "\n\n"
            . "TREUE-REGEL (WICHTIGSTE REGEL): Setze EXAKT um, was der Nutzer beschreibt — "
            . "Reihenfolge, Inhalte, Design, Bloecke. Erfinde KEINE eigenen Design-Entscheidungen, "
            . "die seiner Beschreibung widersprechen. Ergaenze nur, was er offen laesst.\n"
            . $variety
            . "VIELFALT-REGEL: Baue NICHT jede Seite gleich auf. Variiere Sektions-Reihenfolge "
            . "und -Auswahl passend zum Angebot: nutze wo sinnvoll testimonial (Sozialer Beweis), "
            . "pricing (klares Angebot), faq (Einwaende), countdown (Dringlichkeit), divider (Rhythmus). "
            . "Bei mehreren split-Bloecken das Medium abwechselnd links/rechts setzen (reverse alternierend). "
            . "Nutze hero.preheadline als kleine Pill-Zeile fuer einen professionellen Auftakt.\n"
            . "LAYOUT-REGEL: Der Hero traegt preheadline, headline und subheadline. Danach folgt oft "
            . "EIN split-Block: Bild oder Video links, die wichtigsten Vorteile als Aufzaehlung rechts, "
            . "darunter der CTA-Button. Nutze split, wenn ein Medium (Bild/Video) und eine Vorteils-"
            . "Aufzaehlung zusammen gehoeren — NICHT getrennte image/video + bullets Bloecke. "
            . "Volle-Breite image/video/bullets nur, wenn kein Nebeneinander gewollt ist.\n"
            . "BREITE-REGEL: Setze design.layout — \"full\" fuer Sales Pages, VSLs und laengere "
            . "Landingpages (professioneller, moderner Look), \"boxed\" fuer kurze Squeeze-/Optin-Seiten. "
            . "Nennt der Nutzer selbst \"volle Breite\" oder \"Box/Karte\", hat sein Wunsch Vorrang.\n"
            . "Weitere Regeln: 5-9 Bloecke (design zaehlt nicht mit). Starte mit design, dann hero. "
            . "DESIGN-REGEL: Nennt der Nutzer \"dunkel/dark/edel/elegant/schwarz/modern dunkel\" -> bg:\"dark\". "
            . "\"hell/clean/minimal/weiss\" -> bg:\"light\". \"warm/freundlich\" -> bg:\"warm\". "
            . "\"kuehl/serioes/tech/blau\" -> bg:\"cool\". Sagt der Nutzer NICHTS zum Look und es gibt oben "
            . "eine STIL-VORGABE, nutze deren bg/layout.\n"
            . "animate:true als Standard, ausser er will keine Animationen.\n"
            . "FARBEN-REGEL: Nennt der Nutzer eine konkrete Farbe fuer die Schrift -> design.text_color "
            . "(Hex). Fuer Buttons -> design.btn_color (Hex). Fuer den Seiten-Hintergrund -> "
            . "design.bg_color (Hex). Farbnamen in Hex umwandeln (z.B. \"gold\" -> #d4a017). "
            . "Setze NUR die Farb-props, die der Nutzer nennt.\n"
            . "BILD-REGEL: Bilder werden spaeter per KI generiert -> beschreibe sie in image_prompt "
            . "(bei split) bzw. prompt (bei image). NIE Bild-URLs erfinden. "
            . "hero.image_prompt und design.bg_prompt sind VERBOTEN, wenn der Nutzer nicht "
            . "woertlich ein Hintergrundbild im Hero bzw. fuer die Seite verlangt — auch bei "
            . "Sales Pages NIEMALS ungefragt ein Hero-Hintergrundbild ergaenzen.\n"
            . "VIDEO-REGEL: Nennt der Nutzer eine Video-URL (YouTube, Vimeo, Bunny, Wistia, MP4) -> "
            . "in split (media_type:\"video\", video_src) ODER video-Block mit EXAKT dieser URL. "
            . "Keine URL genannt aber Video gewuenscht -> video_src:\"\" bzw. src:\"\". NIE URLs erfinden.\n"
            . "Emotionale, klare deutsche Texte (Du-Form). "
            . "CTA-Links: nutze den vom Nutzer genannten Link, sonst \"#\".\n\n"
            . "Antworte AUSSCHLIESSLICH mit validem JSON, ohne Markdown, ohne Erklaerung:\n"
            . '{"title":"Seitentitel","blocks":[{"type":"design","props":{...}},{"type":"hero","props":{...}}, ...]}';

        try {
            $ai  = new AiService();
            // v1.7: Temperatur leicht angehoben (0.7 -> 0.85) fuer mehr Varianz.
            $res = $ai->chat($system, [['role' => 'user', 'content' => $prompt]],
                $ai->resolveModel($wid), $wid, 0.85, 3000);
        } catch (\Throwable $e) {
            Response::error('KI nicht verfuegbar: ' . $e->getMessage(), 502); return;
        }

        $data = $this->parseJson((string)($res['content'] ?? ''));
        $blocks = $data['blocks'] ?? null;
        if (!$this->validBlocks($blocks)) {
            Response::error('KI-Antwort ungueltig — bitte erneut versuchen', 502); return;
        }

        // v1.6.1: Schutznetz — Hero-Hintergrundbild nur bei explizitem Wunsch im
        // Prompt ("Hintergrundbild", "Hero-Bild", "Bild im Header", ...).
        $wantsHeroImg = (bool)preg_match(
            '/hintergrundbild|hero.?(bild|image)|header.?(bild|image)'
            . '|(bild|image|foto)\s+(im|in\s+dem|hinter\s+der|hinter\s+dem)\s+(hero|header|headline)'
            . '|background/iu',
            $prompt
        );
        if (!$wantsHeroImg) {
            foreach ($blocks as &$b) {
                if (($b['type'] ?? '') === 'hero' && isset($b['props']['image_prompt'])) {
                    unset($b['props']['image_prompt']);
                }
            }
            unset($b);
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
            . "Gehe offen auf Gestaltungswuensche ein (Hintergrund, Animation, Stil, Farben, Layout, Bild-Prompts). "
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
