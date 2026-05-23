<?php
/**
 * glulando.de — SeoPdfFreebieService v1.1 (23.05.2026)
 *
 * Erzeugt das Lead-Magnet-Freebie einer Ratgeber-Seite:
 *   1. KI generiert einen praktischen Guide/Checkliste passend zum Longtail.
 *   2. Render als gebrandete A4-Print-HTML (dunkles Cover + Gold-Akzent,
 *      Karten-Sektionen, Community-CTA mit /register-Link, KI-Badge).
 *   3. wkhtmltopdf -> echtes PDF, falls auf dem VPS vorhanden (sonst HTML-Fallback).
 *   4. Statische Datei unter public/uploads/seo-freebies/{pageId}.{pdf|html}
 *      -> Cloudflare-cachebar, public, kein PHP/Auth bei Auslieferung.
 *
 * v1.1 23.05.2026: Design-Upgrade (Cover-Header, Karten, Community-CTA-Block mit
 *      community.glulando.de/register?src=seo_freebie) + print-color-adjust:exact
 *      (sonst druckt Browser/wkhtmltopdf die Gold-/Dunkelflaechen weiss).
 *      CTA ist generisch (PDF ist pro Seite statisch -> keine E-Mail-Vorbefuellung);
 *      Consent wird weiterhin aktiv auf /register abgefragt.
 * v1.0: Erste Version.
 *
 * Bewusst ISOLIERT von pdf_resources (kein Community-Ressourcen-Eintrag).
 * Aufruf aus SeoGeneratorService::generatePage(). Fail-silent: scheitert das
 * Freebie, bleibt die Seite trotzdem live (freebie_ref bleibt leer).
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class SeoPdfFreebieService
{
    private Database $db;
    private int $webappId;

    private const REGISTER_URL = 'https://community.glulando.de/register?src=seo_freebie';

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

    // ─── Render (Cover + Karten + Community-CTA) ──────────────────────────────

    private function renderHtml(string $title, array $data): string
    {
        $e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
        $t      = $e($title);
        $intro  = $e($data['intro'] ?? '');
        $outro  = $e($data['outro'] ?? '');
        $genAt  = date('d.m.Y');
        $reg    = self::REGISTER_URL;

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
*{box-sizing:border-box;margin:0;padding:0;-webkit-print-color-adjust:exact;print-color-adjust:exact}
body{font-family:-apple-system,'Segoe UI',Roboto,'Helvetica Neue',Arial,sans-serif;color:#1e293b;background:#f4f4f5;line-height:1.55;font-size:13.5px}
.doc{max-width:780px;margin:0 auto;background:#fff;overflow:hidden}
.cover{background:#0f0f0f;color:#fff;padding:40px 48px 34px;position:relative}
.cover::after{content:"";position:absolute;left:0;right:0;bottom:0;height:4px;background:linear-gradient(90deg,#a48530,#e8c97a)}
.cover .wordmark{font-size:20px;font-weight:800;color:#e8c97a;letter-spacing:.3px;margin-bottom:24px}
.cover .eyebrow{display:inline-block;font-size:10.5px;letter-spacing:2px;text-transform:uppercase;color:#e8c97a;border:1px solid rgba(232,201,122,.45);border-radius:20px;padding:4px 13px;margin-bottom:15px;font-weight:600}
.cover h1{font-size:27px;font-weight:800;color:#fff;line-height:1.25;letter-spacing:-.3px}
.body{padding:34px 48px 40px}
.intro{background:linear-gradient(135deg,#fbf6e7,#fefcf5);padding:16px 20px;border-radius:10px;border-left:4px solid #a48530;margin-bottom:30px;font-size:13.5px;color:#334155}
.sec{margin-bottom:14px;padding:18px 20px;background:#fbfbfc;border:1px solid #eef0f3;border-radius:12px;page-break-inside:avoid}
.sec h2{font-size:15px;margin-bottom:8px;display:flex;align-items:center;gap:10px;font-weight:700}
.sec h2 .num{display:inline-flex;align-items:center;justify-content:center;width:25px;height:25px;background:#a48530;color:#fff;border-radius:50%;font-size:12px;font-weight:700;flex-shrink:0}
.sec-intro{margin:0 0 12px 35px;color:#64748b;font-size:12.5px;font-style:italic}
.sec ul{list-style:none;padding-left:35px}
.sec li{position:relative;padding:9px 0 9px 22px;font-size:13px;border-bottom:1px solid #f1f5f9}
.sec li:last-child{border-bottom:none}
.sec li::before{content:"";position:absolute;left:0;top:14px;width:11px;height:11px;border:2px solid #d6c089;border-radius:3px;background:#fff}
.sec .pt{font-weight:600;color:#1e293b;display:block}
.sec .dt{margin-top:4px;color:#475569;font-size:12.5px}
.outro{margin-top:20px;padding:14px 18px;background:#fbf6e7;border-radius:10px;font-size:12.5px;color:#475569}
.cta{display:block;text-decoration:none;margin-top:30px;background:linear-gradient(135deg,#0f0f0f,#2a2418);border-radius:16px;padding:28px 26px;text-align:center;page-break-inside:avoid}
.cta .ce{font-size:10.5px;letter-spacing:2px;text-transform:uppercase;color:#e8c97a;font-weight:600;margin-bottom:8px}
.cta .ct{font-size:20px;font-weight:800;color:#fff;margin-bottom:9px;line-height:1.3}
.cta .cs{font-size:12.5px;color:#cbd5e1;max-width:440px;margin:0 auto 18px;line-height:1.55}
.cta .cb{display:inline-block;background:linear-gradient(135deg,#a48530,#e8c97a);color:#1a1407;font-weight:800;font-size:14px;padding:12px 28px;border-radius:30px}
.cta .cn{display:block;margin-top:12px;font-size:11px;color:#94a3b8}
.foot{margin-top:30px;padding-top:14px;border-top:1px solid #e2e8f0;font-size:10.5px;color:#94a3b8;text-align:center}
.foot a{color:#a48530;text-decoration:none}
.ai-badge{display:inline-block;padding:2px 8px;background:#fbf6e7;color:#8a6d22;border-radius:4px;font-size:10px;font-weight:600;margin-left:6px}
.print-btn{position:fixed;top:16px;right:16px;background:#a48530;color:#fff;border:none;padding:10px 18px;border-radius:8px;font-weight:600;cursor:pointer;font-size:13px;box-shadow:0 4px 12px rgba(164,133,48,.3);font-family:inherit}
@media print{.print-btn{display:none}.doc{max-width:none}body{background:#fff;font-size:11px}}
@media(max-width:560px){.cover{padding:30px 22px 26px}.cover h1{font-size:22px}.body{padding:26px 22px 32px}}
@page{margin:12mm 0}
</style></head><body>
<button class="print-btn" onclick="window.print()">\u{1f4be} Als PDF speichern</button>
<div class="doc">
<div class="cover">
<div class="wordmark">glulando</div>
<span class="eyebrow">Kostenloser Guide</span>
<h1>{$t}</h1>
</div>
<div class="body">
<div class="intro">{$intro}</div>
{$sections}
<div class="outro">{$outro}</div>
<a class="cta" href="{$reg}">
<div class="ce">Bleib nicht allein dran</div>
<div class="ct">Tritt der kostenlosen Community bei</div>
<div class="cs">Tausch dich mit anderen aus, stell deine Fragen an unsere KI-Experten und hol dir laufend neue Praxis-Tipps \u{2014} 100% kostenlos.</div>
<span class="cb">Jetzt kostenlos beitreten \u{2192}</span>
<span class="cn">{$reg}</span>
</a>
<div class="foot">glulando \u{2022} {$genAt} <span class="ai-badge">\u{1f916} KI-erstellt</span><br>
<a href="https://glulando.de/legal/impressum">Impressum</a> \u{2022} <a href="https://glulando.de/legal/datenschutz">Datenschutz</a></div>
</div>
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
                 . '--margin-top 12mm --margin-bottom 12mm --margin-left 0 --margin-right 0 '
                 . escapeshellarg($htmlPath) . ' ' . escapeshellarg($pdfPath) . ' 2>/dev/null';
            @shell_exec($cmd);
            if (is_file($pdfPath) && filesize($pdfPath) > 1000) {
                $publicUrl = 'https://glulando.de/uploads/seo-freebies/' . $pageId . '.pdf';
            }
        }

        return $publicUrl;
    }
}
