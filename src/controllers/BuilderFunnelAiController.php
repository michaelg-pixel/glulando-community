<?php
/**
 * glulando.de — BuilderFunnelAiController v1.3 (03.07.2026)
 *
 * KI-Funnel-Builder (Phase 3b) + Live-Vorschau.
 *   POST /api/v1/admin/builder/ai/generate-funnel  {funnel_type, prompt}
 *        -> legt builder_funnels + 2-4 builder_pages an (funnel_id/funnel_step),
 *           CTA-Verkettung: "#NEXT" wird zur URL der Folgeseite.
 *   POST /api/v1/admin/builder/preview             {title, blocks}
 *        -> {html} — rendert UNGESPEICHERTE Bloecke via BuilderRenderService.
 *
 * v1.3: OwnAiKeyGuard — Generierung nur mit EIGENEM KI-Key des Tenants.
 *       Kein stiller Platform-Key-Verbrauch mehr; sonst Hinweis (402).
 * v1.2: Design-Regel geschaerft — Gestaltungswunsch (dunkel/hell/warm/…) hat
 *       Vorrang; gradient nur als Fallback. Behebt "dunkel ignoriert".
 * v1.1: design-Block + Bild-Prompts.
 *
 * Additiv — BuilderPageController/BuilderAiController bleiben unveraendert.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiService;
use Glulando\Services\BuilderRenderService;
use Glulando\Services\OwnAiKeyGuard;

class BuilderFunnelAiController
{
    private const BLOCK_SPEC = <<<'SPEC'
Verfuegbare Block-Typen und ihre props:
- design: {bg: "light|gradient|dark|warm|cool", bg_prompt, animate: true|false} (max 1x pro Seite, IMMER als ERSTER Block; bg_prompt nur wenn der Nutzer ein Hintergrund-BILD beschreibt — dann deutsche Bildbeschreibung, sonst weglassen)
- hero: {headline, subheadline, cta_text, cta_url, image_prompt} (image_prompt optional: Beschreibung fuer ein Hero-Hintergrundbild)
- text: {content}
- bullets: {items: ["...", ...]} (3-6 kurze Vorteile)
- image: {prompt, alt} (prompt = Bildbeschreibung, KEINE URL erfinden — Bild wird spaeter per KI generiert)
- video: {src} (nur wenn der Nutzer eine Video-URL genannt hat, sonst src leer "")
- cta: {headline, text, url, note}
- countdown: {label, until: "JJJJ-MM-TT HH:MM"} (nur wenn Datum bekannt)
- testimonial: {quote, author}
- pricing: {old_price, price, note, cta_text, cta_url}
- faq: {items: [{q, a}, ...]} (3-5 Fragen)
- optin: {headline, button}
- divider: {}
SPEC;

    /** Funnel-Typen: Label + Seitenplan fuer den KI-Prompt. */
    private const TYPES = [
        'lead' => [
            'label' => 'Lead-Funnel',
            'plan'  => "Seite 1 \"Opt-in\": hero (Freebie-Versprechen), bullets (4 Vorteile), optin, faq (3 Einwaende). "
                . "Seite 2 \"Danke\": hero (Bestaetigung, cta_url \"#\"), text (naechste Schritte: E-Mail-Postfach pruefen).",
        ],
        'sales' => [
            'label' => 'Sales-Funnel',
            'plan'  => "Seite 1 \"Verkaufsseite\": hero, text (Problem->Loesung, 3-5 Saetze), bullets, testimonial, "
                . "pricing (cta_url \"#NEXT\"), faq, cta (url \"#NEXT\"). "
                . "Seite 2 \"Danke\": hero (Kauf-Bestaetigung, cta_url \"#\"), text (wie es weitergeht).",
        ],
        'vsl' => [
            'label' => 'VSL-Funnel',
            'plan'  => "Seite 1 \"VSL\": hero (kurze Neugier-Headline, ohne cta), video, bullets, cta (url \"#NEXT\"). "
                . "Seite 2 \"Danke\": hero (Bestaetigung, cta_url \"#\"), text.",
        ],
        'webinar' => [
            'label' => 'Webinar-Funnel',
            'plan'  => "Seite 1 \"Anmeldung\": hero (Webinar-Titel + Nutzen), bullets (was Teilnehmer lernen), optin "
                . "(Anmelde-Formular), faq. Seite 2 \"Danke\": hero (Platz gesichert, cta_url \"#\"), "
                . "text (Termin + Kalender-Hinweis).",
        ],
    ];

    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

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

    private function slugify(string $s): string
    {
        $s = mb_strtolower(trim($s));
        $s = str_replace(['ä','ö','ü','ß'], ['ae','oe','ue','ss'], $s);
        $s = preg_replace('/[^a-z0-9]+/', '-', $s) ?? '';
        return trim(substr($s, 0, 110), '-');
    }

    /** Freien Slug finden (DB + bereits geplante Slugs dieses Funnels). */
    private function freeSlug(int $wid, string $base, array &$taken): string
    {
        $base = $this->slugify($base) ?: 'seite';
        $slug = $base; $i = 1;
        while (in_array($slug, $taken, true) || $this->db->queryOne(
            "SELECT id FROM builder_pages WHERE webapp_id = ? AND slug = ? LIMIT 1", [$wid, $slug]
        )) {
            $slug = $base . '-' . (++$i);
            if ($i > 60) { $slug = $base . '-' . time(); break; }
        }
        $taken[] = $slug;
        return $slug;
    }

    // ------------------------------------------------ GENERATE FUNNEL
    public function generateFunnel(): void
    {
        $wid = (int)($GLOBALS['webapp_id'] ?? 0);
        if ($wid <= 0) { Response::error('Keine Community', 400); return; }
        // v1.3: Nur mit EIGENEM KI-Key — kein stiller Platform-Key-Verbrauch.
        if (!OwnAiKeyGuard::has($wid)) { OwnAiKeyGuard::deny(); return; }

        $in     = $this->jsonInput();
        $type   = (string)($in['funnel_type'] ?? '');
        $prompt = trim((string)($in['prompt'] ?? ''));

        if (!isset(self::TYPES[$type])) { Response::error('Unbekannter Funnel-Typ', 422); return; }
        if ($prompt === '' || mb_strlen($prompt) > 2000) {
            Response::error('Beschreibung fehlt oder zu lang', 422); return;
        }

        $spec = self::TYPES[$type];
        $system = "Du bist ein Conversion-Experte fuer moderne deutsche Funnels (DACH-Markt). "
            . "Erstelle aus der Angebots-Beschreibung des Nutzers einen kompletten "
            . $spec['label'] . " mit MEHREREN Seiten als Block-JSON.\n\n"
            . self::BLOCK_SPEC . "\n\n"
            . "Seitenplan (genau einhalten, jede Seite beginnt zusaetzlich mit design):\n" . $spec['plan'] . "\n\n"
            . "DESIGN-REGEL (WICHTIG, Nutzerwunsch hat IMMER Vorrang): Lies die Beschreibung genau. "
            . "Nennt der Nutzer \"dunkel/dark/edel/elegant/schwarz/modern dunkel\" -> bg:\"dark\". "
            . "\"hell/clean/minimal/weiss\" -> bg:\"light\". \"warm/freundlich\" -> bg:\"warm\". "
            . "\"kuehl/serioes/tech/blau\" -> bg:\"cool\". Beschreibt er ein Hintergrund-BILD -> "
            . "zusaetzlich design.bg_prompt (deutsche Bildbeschreibung). NUR wenn der Nutzer NICHTS "
            . "zum Look sagt: bg:\"gradient\". animate:true als Standard, ausser er will keine Animationen. "
            . "design steht auf JEDER Seite als erster Block. "
            . "Emotionale, klare deutsche Texte (Du-Form). "
            . "NIEMALS Bild-/Video-URLs erfinden — fuer Bilder nur prompt/image_prompt/bg_prompt nutzen. "
            . "Links zur NAECHSTEN Funnel-Seite: exakt \"#NEXT\" als URL. "
            . "Kauf-/externe Links: nur die vom Nutzer genannte URL, sonst \"#\".\n\n"
            . "Antworte AUSSCHLIESSLICH mit validem JSON, ohne Markdown:\n"
            . '{"name":"Funnel-Name","pages":[{"title":"Seitentitel","slug":"kurzer-slug","blocks":[{"type":"design","props":{...}},{"type":"hero","props":{...}}]}]}';

        try {
            $ai  = new AiService();
            $res = $ai->chat($system, [['role' => 'user', 'content' => $prompt]],
                $ai->resolveModel($wid), $wid, 0.7, 6000);
        } catch (\Throwable $e) {
            Response::error('KI nicht verfuegbar: ' . $e->getMessage(), 502); return;
        }

        $data  = $this->parseJson((string)($res['content'] ?? ''));
        $pages = $data['pages'] ?? null;
        if (!is_array($pages) || count($pages) < 1 || count($pages) > 4) {
            Response::error('KI-Antwort ungueltig — bitte erneut versuchen', 502); return;
        }
        foreach ($pages as $p) {
            if (!is_array($p) || !$this->validBlocks($p['blocks'] ?? null)) {
                Response::error('KI-Antwort ungueltig — bitte erneut versuchen', 502); return;
            }
        }

        // Slugs vorab reservieren (fuer #NEXT-Verkettung)
        $taken = []; $slugs = [];
        foreach ($pages as $idx => $p) {
            $slugs[$idx] = $this->freeSlug($wid, (string)($p['slug'] ?? $p['title'] ?? 'seite'), $taken);
        }

        $name = mb_substr(trim((string)($data['name'] ?? $spec['label'])), 0, 255) ?: $spec['label'];
        $this->db->execute(
            "INSERT INTO builder_funnels (webapp_id, name, funnel_type, goal, status)
             VALUES (?, ?, ?, ?, 'draft')",
            [$wid, $name, $type, mb_substr($prompt, 0, 500)]
        );
        $frow = $this->db->queryOne(
            "SELECT id FROM builder_funnels WHERE webapp_id = ? ORDER BY id DESC LIMIT 1", [$wid]
        );
        $funnelId = (int)($frow->id ?? 0);
        if ($funnelId <= 0) { Response::error('Funnel konnte nicht angelegt werden', 500); return; }

        $created = [];
        foreach ($pages as $idx => $p) {
            $next = isset($slugs[$idx + 1]) ? '/p/' . $slugs[$idx + 1] : '#';
            $json = json_encode($p['blocks'], JSON_UNESCAPED_UNICODE);
            $json = str_replace('"#NEXT"', json_encode($next), $json);

            $this->db->execute(
                "INSERT INTO builder_pages
                   (webapp_id, funnel_id, funnel_step, slug, title, blocks_json, status)
                 VALUES (?, ?, ?, ?, ?, ?, 'draft')",
                [$wid, $funnelId, $idx + 1, $slugs[$idx],
                 mb_substr(trim((string)($p['title'] ?? 'Seite ' . ($idx + 1))), 0, 255), $json]
            );
            $row = $this->db->queryOne(
                "SELECT id, title FROM builder_pages WHERE webapp_id = ? AND slug = ? LIMIT 1",
                [$wid, $slugs[$idx]]
            );
            $created[] = [
                'id'    => (int)($row->id ?? 0),
                'title' => (string)($row->title ?? ''),
                'url'   => '/p/' . $slugs[$idx],
            ];
        }

        Response::success([
            'funnel_id'     => $funnelId,
            'funnel_name'   => $name,
            'pages'         => $created,
            'first_page_id' => $created[0]['id'] ?? 0,
        ]);
    }

    // ------------------------------------------------ LIVE PREVIEW
    public function preview(): void
    {
        $wid = (int)($GLOBALS['webapp_id'] ?? 0);
        if ($wid <= 0) { Response::error('Keine Community', 400); return; }

        $in     = $this->jsonInput();
        $blocks = $in['blocks'] ?? [];
        if (!is_array($blocks)) { Response::error('blocks muss ein Array sein', 422); return; }
        if (count($blocks) > 40) { Response::error('Maximal 40 Bloecke', 422); return; }
        foreach ($blocks as $b) {
            if (!is_array($b) || empty($b['type']) || !is_string($b['type'])
                || (isset($b['props']) && !is_array($b['props']))) {
                Response::error('Ungueltiger Block', 422); return;
            }
        }

        $w = $this->db->queryOne("SELECT primary_color FROM webapps WHERE id = ? LIMIT 1", [$wid]);
        $svc  = new BuilderRenderService((string)($w->primary_color ?? '') ?: '#10B981', 0);
        $html = $svc->render([
            'title'            => mb_substr(trim((string)($in['title'] ?? 'Vorschau')), 0, 255),
            'meta_title'       => '',
            'meta_description' => '',
        ], $blocks);

        Response::success(['html' => $html]);
    }
}
