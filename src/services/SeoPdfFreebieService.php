<?php
/**
 * glulando.de — SeoPdfFreebieService v1.0 (23.05.2026)
 *
 * Erzeugt das Lead-Magnet-Freebie einer Ratgeber-Seite:
 *   1. KI generiert einen praktischen Guide/Checkliste passend zum Longtail.
 *   2. Render als gebrandete A4-Print-HTML (gold, „Als PDF speichern", KI-Badge).
 *   3. wkhtmltopdf -> echtes PDF, falls auf dem VPS vorhanden (sonst HTML-Fallback).
 *   4. Statische Datei unter public/uploads/seo-freebies/{pageId}.{pdf|html}
 *      -> Cloudflare-cachebar, public, kein PHP/Auth bei Auslieferung.
 *
 * Bewusst ISOLIERT von pdf_resources (kein Community-Ressourcen-Eintrag).
 * Folgt exakt dem wkhtmltopdf-oder-HTML-Muster aus ResourceLibraryService.
 * Aufruf aus SeoGeneratorService::generatePage(). Fail-silent: scheitert das
 * Freebie, bleibt die Seite trotzdem live (freebie_ref bleibt leer).
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class SeoPdfFreebieService
{
    private Database $db;
    private int $webappId;

    public function __construct(int $webappId = 1)
    {
        $this->db = Database::getInstance();
        $this->webappId = $webappId;
    }

    /**
     * @return string|null  Public-URL des Freebies (oder null bei Fehler).
     */
    public function generateForPage(int $pageId, string $keyword, string $h1): ?string
    {
        $data = $this->aiGenerate($keyword, $h1);
        if (!$data || empty($data['sections'])) {
            error_log("[SeoFreebie] KI-Content leer p#{$pageId}");
            return null;
        }

        $title = mb_substr(trim((string)($data['freebie_title'] ?? '')) ?: ('Praxis-Guide: ' . $keyword), 0, 200);
        $html  = $this->renderHtml($title, $data);

        return $this->writeFiles($pageId, $html);
    }

    // ─── KI-Content ──────────────────────────────────────────────────────────

    private function aiGenerate(string $keyword, string $h1): ?array
    {
        $sys = "Du erstellst ein hochwertiges, kostenloses PDF-Freebie (Lead-Magnet) zum Thema "
             . "\"{$keyword}\" fuer den deutschen Markt. Es muss eigenstaendig sofort umsetzbaren "
             . "Mehrwert liefern — eine konkrete Checkliste / ein Schritt-fuer-Schritt-Plan, kein "
             . "Werbetext.\n\n"
             . "STIL: direkte Du-Ansprache, seriaes, motivierend aber ehrlich. KEINE 'schnell reich'-, "
             . "'garantiert'-, 'muehelos'-Versprechen (YMYL/Google-sicher). Konkrete Schritte, Zahlen, "
             . "Beispiele statt Floskeln.\n\n"
             . "Antworte AUSSCHLIESSLICH mit gueltigem JSON in genau dieser Struktur:\n"
             . "{\n"
             . "  \"freebie_title\": \"griffiger Titel des Freebies (max 70 Zeichen)\",\n"
             . "  \"intro\": \"2-3 Saetze, was der Leser nach diesem Guide kann\",\n"
             . "  \"sections\": [{\"heading\":\"Abschnitt\",\"intro\":\"1 Satz Einleitung\","
             . "\"items\":[{\"point\":\"praegnante Aussage\",\"detail\":\"2-3 Saetze die konkret WIE/WARUM erklaeren\"}]}],\n"
             . "  \"outro\": \"2 Saetze Fazit + Hinweis: kostenlose Community fuer Austausch & weitere Tipps\"\n"
             . "}\n"
             . "REGELN: 4-6 sections, je 3-5 items. Jedes item MUSS ein detail haben. NUR JSON.";
        $user = "Ziel-Keyword: \"{$keyword}\"\nKontext-Titel der Ratgeber-Seite: \"{$h1}\"\n"
              . "Erstelle jetzt das vollstaendige Freebie als JSON.";

        try {
            $ai = new AiService();
            $model = $ai->resolveModel($this->webappId, 'coaching');
            $r = $ai->chat($sys, [['role' => 'user', 'content' => $user]], $model, $this->webappId, 0.6, 4000);
            $text = trim((string)($r['content'] ?? ''));
            $text = preg_replace('/^```(?:json)?|```$/m', '', $text);
            $arr = json_decode($text, true);
            return is_array($arr) ? $arr : null;
        } catch (\Throwable $e) {
            error_log("[SeoFreebie] KI-Fehler: " . $e->getMessage());
            return null;
        }
    }

    // ─── Render (gebrandete A4-Print-Seite, gold) ─────────────────────────────

    private function renderHtml(string $title, array $data): string
    {
        $e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
        $t      = $e($title);
        $intro  = $e($data['intro'] ?? '');
        $outro  = $e($data['outro'] ?? '');
        $genAt  = date('d.m.Y');

        $sections = '';
        foreach (($data['sections'] ?? []) as $i => $sec) {
            $h = $e($sec['heading'] ?? '');
            $secIntro = $e($sec['intro'] ?? '');
            $items = '';
            foreach (($sec['items'] ?? []) as $item) {
                if (is_array($item)) {
                    $point  = $e($item['point'] ?? '');
                    $detail = $e($item['detail'] ?? '');
                    $items .= '<li><span class="pt">' . $point . '</span>'
                            . ($detail !== '' ? '<p class="dt">' . $detail . '</p>' : '') . '</li>';
                } else {
                    $items .= '<li><span class="pt">' . $e($item) . '</span></li>';
                }
            }
            $secIntroHtml = $secIntro !== '' ? "<p class=\"sec-intro\">{$secIntro}</p>" : '';
            $sections .= "<section class=\"sec\"><h2><span class=\"num\">" . ($i + 1) . "</span>{$h}</h2>{$secIntroHtml}<ul>{$items}</ul></section>";
        }

        return <<<HTML
<!DOCTYPE html><html lang="de"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow"><title>{$t}</title>
<style>
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:-apple-system,'Segoe UI',Roboto,'Helvetica Neue',Arial,sans-serif;color:#1e293b;background:#f4f4f5;line-height:1.55;font-size:13.5px}
.page{max-width:760px;margin:0 auto;padding:40px 48px;background:#fff}
.head{border-bottom:3px solid #a48530;padding-bottom:18px;margin-bottom:28px;display:flex;justify-content:space-between;align-items:flex-end}
.head .brand{font-size:13px;color:#a48530;font-weight:800;letter-spacing:.5px}
.head .date{font-size:11px;color:#94a3b8}
h1{font-size:26px;margin-bottom:10px;font-weight:800;letter-spacing:-.3px}
.intro{background:linear-gradient(135deg,#fbf6e7,#fefcf5);padding:16px 20px;border-radius:10px;border-left:4px solid #a48530;margin-bottom:28px;font-size:13.5px;color:#334155}
.sec{margin-bottom:26px;page-break-inside:avoid}
.sec h2{font-size:15px;margin-bottom:8px;display:flex;align-items:center;gap:10px;font-weight:700}
.sec h2 .num{display:inline-flex;align-items:center;justify-content:center;width:24px;height:24px;background:#a48530;color:#fff;border-radius:50%;font-size:12px;font-weight:700;flex-shrink:0}
.sec-intro{margin:0 0 12px 34px;color:#64748b;font-size:12.5px;font-style:italic}
.sec ul{list-style:none;padding-left:34px}
.sec li{position:relative;padding:9px 0 9px 22px;font-size:13px;border-bottom:1px solid #f1f5f9}
.sec li:last-child{border-bottom:none}
.sec li::before{content:"";position:absolute;left:0;top:14px;width:11px;height:11px;border:2px solid #d6c089;border-radius:3px;background:#fff}
.sec .pt{font-weight:600;color:#1e293b;display:block}
.sec .dt{margin-top:4px;color:#475569;font-size:12.5px}
.outro{margin-top:28px;padding:14px 18px;background:#fbf6e7;border-radius:8px;font-size:12.5px;color:#475569}
.foot{margin-top:32px;padding-top:14px;border-top:1px solid #e2e8f0;font-size:10.5px;color:#94a3b8;text-align:center}
.foot a{color:#a48530;text-decoration:none}
.ai-badge{display:inline-block;padding:2px 8px;background:#fbf6e7;color:#8a6d22;border-radius:4px;font-size:10px;font-weight:600;margin-left:6px}
.print-btn{position:fixed;top:16px;right:16px;background:#a48530;color:#fff;border:none;padding:10px 18px;border-radius:8px;font-weight:600;cursor:pointer;font-size:13px;box-shadow:0 4px 12px rgba(164,133,48,.3);font-family:inherit}
@media print{.print-btn{display:none}.page{padding:0;max-width:none}body{background:#fff;font-size:11px}}
@media(max-width:560px){.page{padding:28px 20px}h1{font-size:21px}}
@page{margin:14mm 12mm}
</style></head><body>
<button class="print-btn" onclick="window.print()">\u{1f4be} Als PDF speichern</button>
<div class="page">
<div class="head"><div class="brand">glulando</div><div class="date">{$genAt}</div></div>
<h1>{$t}</h1>
<div class="intro">{$intro}</div>
{$sections}
<div class="outro">{$outro}</div>
<div class="foot">glulando \u{2022} {$genAt} <span class="ai-badge">\u{1f916} KI-erstellt</span><br>
<a href="https://glulando.de/legal/impressum">Impressum</a> \u{2022} <a href="https://glulando.de/legal/datenschutz">Datenschutz</a></div>
</div>
<script>setTimeout(function(){if(location.search.indexOf('print=1')>=0){window.print()}},400);</script>
</body></html>
HTML;
    }

    // ─── Speichern (statische Datei + optional echtes PDF) ─────────────────────

    private function writeFiles(int $pageId, string $html): ?string
    {
        $root = realpath(__DIR__ . '/../../') ?: dirname(__DIR__, 2);
        $dir = $root . '/public/uploads/seo-freebies';
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            error_log("[SeoFreebie] Ordner nicht erstellbar: {$dir}");
            return null;
        }

        $htmlPath = "{$dir}/{$pageId}.html";
        if (@file_put_contents($htmlPath, $html) === false) {
            error_log("[SeoFreebie] HTML-Schreiben fehl p#{$pageId}");
            return null;
        }
        $publicUrl = 'https://glulando.de/uploads/seo-freebies/' . $pageId . '.html';

        // Echtes PDF, falls wkhtmltopdf auf dem VPS verfuegbar (sonst HTML-Fallback).
        $wkhtml = trim((string)@shell_exec('command -v wkhtmltopdf 2>/dev/null'));
        if ($wkhtml !== '') {
            $pdfPath = "{$dir}/{$pageId}.pdf";
            $cmd = escapeshellarg($wkhtml) . ' --quiet --enable-local-file-access '
                 . '--margin-top 14mm --margin-bottom 14mm --margin-left 12mm --margin-right 12mm '
                 . escapeshellarg($htmlPath) . ' ' . escapeshellarg($pdfPath) . ' 2>/dev/null';
            @shell_exec($cmd);
            if (is_file($pdfPath) && filesize($pdfPath) > 1000) {
                $publicUrl = 'https://glulando.de/uploads/seo-freebies/' . $pageId . '.pdf';
            }
        }

        return $publicUrl;
    }
}
