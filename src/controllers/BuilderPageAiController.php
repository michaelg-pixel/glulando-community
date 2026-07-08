<?php
/**
 * glulando.de — BuilderPageAiController v1.6 (08.07.2026)
 *
 * KI-Bearbeitung der GANZEN Seite in einer Anweisung (z.B. "Texte
 * emotionaler UND Hintergrund dunkel").
 *   POST /api/v1/admin/builder/ai/edit-page {blocks, instruction} -> {blocks}
 *
 * Eigene Klasse (additiv), damit BuilderAiController unangetastet bleibt.
 * Gleiche Guards: OwnAiKeyGuard, Block-Validierung (max 40, type Pflicht).
 * v1.6: cards-Block (Feature-Karten) in BLOCK_SPEC ergaenzt.
 * v1.5: design.layout "boxed|full" — "volle Breite"/"Box" per Anweisung
 *       umschaltbar (Renderer v2.4).
 * v1.4: Bild "nach/unter der Headline" -> eigener image-Block direkt nach
 *       dem hero (statt hero.image = Vollflaechen-Hintergrund). Behebt
 *       "Bild wurde nicht nach der Headline eingefuegt".
 * v1.3: design.btn_color + design.text_color; hero-Bild nur auf Wunsch.
 * v1.2: split-Block + hero.preheadline. v1.1: design.bg_color.
 */

namespace Glulando\Controllers;

use Glulando\Core\Response;
use Glulando\Services\AiService;
use Glulando\Services\OwnAiKeyGuard;

class BuilderPageAiController
{
    private const BLOCK_SPEC = <<<'SPEC'
Verfuegbare Block-Typen und ihre props:
- design: {bg: "light|gradient|dark|warm|cool", bg_color: "#rrggbb", btn_color: "#rrggbb", text_color: "#rrggbb", layout: "boxed|full", bg_prompt, bg_image, animate} (max 1x, IMMER erster Block. bg_color = Seiten-Hintergrund als Wunschfarbe (Vorrang vor bg). btn_color = Farbe ALLER Buttons. text_color = Farbe der Ueberschriften/Textfarbe. layout: "full" = Sektionen direkt auf dem Seitenhintergrund (Sales-Page-Look), "boxed" = zentrierte Karte. Jeweils nur setzen, wenn der Nutzer es fuer genau dieses Element verlangt.)
- hero: {preheadline, headline, subheadline, cta_text, cta_url, image_prompt, image} (image_prompt = Vollflaechen-Hintergrundbild HINTER der Headline; nur bei ausdruecklichem Wunsch)
- text: {content}
- bullets: {items: ["...", ...]}
- cards: {headline, columns: "2|3|4", items: [{icon, title, text}, ...]} (Feature-Karten im Raster; icon = EIN Emoji, title = kurze Ueberschrift, text = 1-2 Saetze. Desktop mehrspaltig, mobil untereinander. Ideal fuer "Vorteile in Kacheln", "So funktioniert es", "Features".)
- split: {media_type: "image|video", image_prompt, image_src, image_alt, video_src, preview_src, headline, items: ["...", ...], cta_text, cta_url, reverse: true|false} (ZWEISPALTIG: Medium links, Aufzaehlung rechts, optional CTA darunter; mobil untereinander. reverse:true = Medium rechts.)
- image: {prompt, src, alt} (eigenstaendiges Bild im Seitenfluss; prompt = deutsche Bildbeschreibung, wird per KI generiert)
- video: {src, preview_src, reveal_at}
- cta: {headline, text, url, note}
- countdown: {label, mode, until, duration_min, redirect_url}
- testimonial: {quote, author}
- pricing: {old_price, price, note, cta_text, cta_url}
- faq: {items: [{q, a}, ...]}
- optin: {headline, button}
- divider: {}
SPEC;

    private function jsonInput(): array
    {
        $d = json_decode(file_get_contents('php://input') ?: '[]', true);
        return is_array($d) ? $d : [];
    }

    private function parseJson(string $text)
    {
        $text = preg_replace('/^```(?:json)?\s*|\s*```$/m', '', trim($text));
        $d = json_decode($text, true);
        if ($d !== null) return $d;
        $s = strcspn($text, '{[');
        $e = max(strrpos($text, '}') ?: 0, strrpos($text, ']') ?: 0);
        if ($e > $s) $d = json_decode(substr($text, $s, $e - $s + 1), true);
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

    // POST /admin/builder/ai/edit-page
    public function editPage(): void
    {
        $wid = (int)($GLOBALS['webapp_id'] ?? 0);
        if ($wid <= 0) { Response::error('Keine Community', 400); return; }
        if (!OwnAiKeyGuard::has($wid)) { OwnAiKeyGuard::deny(); return; }

        $in     = $this->jsonInput();
        $blocks = $in['blocks'] ?? null;
        $instr  = trim((string)($in['instruction'] ?? ''));

        if (!$this->validBlocks($blocks) || $instr === '' || mb_strlen($instr) > 800) {
            Response::error('Bloecke oder Anweisung fehlen', 422); return;
        }

        $system = "Du bearbeitest die Bloecke einer deutschen Landingpage nach Anweisung des Nutzers.\n\n"
            . self::BLOCK_SPEC . "\n\n"
            . "REGELN:\n"
            . "1. Aendere NUR was die Anweisung verlangt — alle anderen Bloecke und props "
            . "bleiben EXAKT unveraendert (inkl. URLs, Bild-URLs, reveal_at).\n"
            . "2. Anzahl und Reihenfolge der Bloecke beibehalten, ausser die Anweisung "
            . "verlangt ausdruecklich Hinzufuegen/Entfernen/Umsortieren.\n"
            . "3. FARBEN im design-Block: Seiten-Hintergrund -> bg_color (Hex) bei konkreter "
            . "Farbe, sonst bg (hell/dunkel/warm/kuehl/Verlauf). Buttonfarbe -> btn_color (Hex). "
            . "Schrift-/Textfarbe -> text_color (Hex). Setze NUR die Farb-props, die der Nutzer "
            . "ausdruecklich nennt, und lass die anderen weg/unveraendert. Fehlt ein design-Block "
            . "und der Nutzer will eine Farbe -> design-Block als ERSTEN Block ergaenzen.\n"
            . "4. LAYOUT: Will der Nutzer \"volle Breite\"/\"ohne Box\" -> design.layout:\"full\". "
            . "Will er \"Box\"/\"Karte\"/\"zentriert\" -> design.layout:\"boxed\". Sonst unveraendert.\n"
            . "5. BILDER: Will der Nutzer ein Bild NACH/UNTER der Headline (z.B. 'Bild vor der "
            . "Headline', 'Bild unter der Ueberschrift') -> fuege einen EIGENEN image-Block mit "
            . "prompt (deutsche Bildbeschreibung) DIREKT NACH dem hero-Block ein. NUR wenn der "
            . "Nutzer ausdruecklich ein Vollflaechen-Hintergrundbild HINTER der Headline will, "
            . "nutze hero.image_prompt. Ohne Bild-Wunsch: KEIN Bild erfinden, vorhandene Bilder "
            . "nur entfernen wenn verlangt. KEINE Bild-URLs erfinden.\n"
            . "6. Medium (Bild/Video) NEBEN einer Aufzaehlung -> split-Block. Bilder per KI "
            . "-> image_prompt setzen. Fuer Vorteile/Features als Kacheln (3er-Raster) -> cards-Block "
            . "mit items:[{icon,title,text}] (icon = ein Emoji).\n"
            . "7. Keine URLs erfinden. Emotionale, klare deutsche Texte (Du-Form).\n"
            . "Antworte AUSSCHLIESSLICH mit validem JSON, ohne Markdown:\n"
            . '{"blocks":[{"type":"...","props":{...}}, ...]}';

        $user = "Bloecke: " . json_encode($blocks, JSON_UNESCAPED_UNICODE)
            . "\nAnweisung: " . $instr;

        try {
            $ai  = new AiService();
            $res = $ai->chat($system, [['role' => 'user', 'content' => $user]],
                $ai->resolveModel($wid), $wid, 0.5, 6000);
        } catch (\Throwable $e) {
            Response::error('KI nicht verfuegbar: ' . $e->getMessage(), 502); return;
        }

        $data = $this->parseJson((string)($res['content'] ?? ''));
        $nb   = is_array($data) ? ($data['blocks'] ?? $data) : null;
        if (!$this->validBlocks($nb)) {
            Response::error('KI-Antwort ungueltig — bitte erneut versuchen', 502); return;
        }

        Response::success(['blocks' => array_values($nb)]);
    }
}
