<?php
/**
 * glulando.de — ResourceLibraryService v1.1
 *
 * v1.1 19.05.2026: + statische seedForWebapp() — wird vom signupAdmin-
 *      register_shutdown_function aufgerufen. Atomarer Lock via
 *      feature_flags(resources_seeded) gegen Doppel-Seeding (analog
 *      KiExpertSeedingService v1.4). SuperAdmin-Schutz (wid > 1).
 *      Min-Niche-Length 3.
 * v1.0: generateForNiche/generateOne, KI-JSON->HTML->PDF-Konvertierung
 *      via wkhtmltopdf falls verfuegbar.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class ResourceLibraryService
{
    private const PLATFORM_WEBAPP_ID = 1;
    private const MIN_NICHE_LEN = 3;
    private const DEFAULT_SEED_COUNT = 5;

    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    /**
     * Onboarding-Hook: einmaliges Seeding von Default-Resources beim Admin-Signup.
     * Atomarer Lock verhindert Doppel-Aufruf (analog KiExpertSeedingService).
     */
    public static function seedForWebapp(int $webappId, string $niche, int $count = self::DEFAULT_SEED_COUNT): array
    {
        if ($webappId <= self::PLATFORM_WEBAPP_ID) {
            error_log("[ResLib] REFUSED wid={$webappId} reason=superadmin_protected");
            return ['created' => 0, 'errors' => ['superadmin_protected']];
        }
        $niche = trim(mb_substr($niche, 0, 400));
        if (mb_strlen($niche) < self::MIN_NICHE_LEN) {
            error_log("[ResLib] skip wid={$webappId} reason=niche_too_short");
            return ['created' => 0, 'errors' => ['niche_too_short']];
        }
        $db = Database::getInstance();
        try {
            $locked = $db->execute(
                "INSERT IGNORE INTO feature_flags (webapp_id, feature, enabled, source, activated_at)
                 VALUES (?, 'resources_seeded', 1, 'superadmin', NOW())",
                [$webappId]
            );
            if ($locked === 0) {
                error_log("[ResLib] LOCKED wid={$webappId} reason=already_seeded");
                return ['created' => 0, 'errors' => ['already_seeded']];
            }
        } catch (\Throwable $e) {
            error_log("[ResLib] lock_insert_fail wid={$webappId}: " . $e->getMessage());
            return ['created' => 0, 'errors' => ['lock_failed']];
        }

        // Belt-and-suspenders: falls schon Resources existieren (manueller Run), abbrechen.
        $existing = $db->queryOne(
            "SELECT COUNT(*) AS cnt FROM pdf_resources WHERE webapp_id = ? AND is_public = 1 AND ai_generated = 1",
            [$webappId]
        );
        if ((int)($existing->cnt ?? 0) > 0) {
            error_log("[ResLib] skip wid={$webappId} reason=already_has_resources");
            return ['created' => 0, 'errors' => ['already_has_resources']];
        }

        try {
            $svc = new self();
            $ids = $svc->generateForNiche($webappId, $niche, max(1, min(10, $count)));
            if (empty($ids)) {
                // Lock zuruecksetzen damit ein spaeterer Retry moeglich ist
                $db->execute("UPDATE feature_flags SET enabled = 0 WHERE webapp_id = ? AND feature = 'resources_seeded'", [$webappId]);
                error_log("[ResLib] no_resources_created wid={$webappId} niche={$niche}");
                return ['created' => 0, 'errors' => ['ai_failed']];
            }
            error_log("[ResLib] done wid={$webappId} created=" . count($ids) . " niche={$niche}");
            return ['created' => count($ids), 'ids' => $ids];
        } catch (\Throwable $e) {
            $db->execute("UPDATE feature_flags SET enabled = 0 WHERE webapp_id = ? AND feature = 'resources_seeded'", [$webappId]);
            error_log("[ResLib] seed_exception wid={$webappId}: " . $e->getMessage());
            return ['created' => 0, 'errors' => [$e->getMessage()]];
        }
    }

    /** Erstellt N nischen-passende Resources auf einen Schlag. */
    public function generateForNiche(int $webappId, string $niche, int $count = 5): array
    {
        $titles = $this->aiBrainstormTitles($webappId, $niche, $count);
        $created = [];
        foreach ($titles as $t) {
            try {
                $id = $this->generateOne($webappId, $t['title'], $t['description'] ?? '', $t['icon'] ?? "\u{1f4cb}");
                if ($id) $created[] = $id;
            } catch (\Throwable $e) {
                error_log("[ResLib] generateOne err: " . $e->getMessage());
            }
        }
        AntiHallucinationGuard::clearCache($webappId);
        return $created;
    }

    /** Erstellt eine einzelne Resource. Liefert die DB-ID oder null. */
    public function generateOne(int $webappId, string $title, string $description = '', string $icon = "\u{1f4cb}"): ?int
    {
        $data = $this->aiGenerateContent($webappId, $title, $description);
        if (!$data) return null;

        $html = $this->renderHtml($webappId, $title, $description, $data);
        $spaceId = $this->resolveResourcesSpaceId($webappId);
        $paths = $this->writeFiles($webappId, $title, $html);

        $sql = "INSERT INTO pdf_resources
                (webapp_id, title, description, file_path, file_size, status,
                 is_public, space_id, icon, content_html, ai_generated, created_at)
                VALUES (?, ?, ?, ?, ?, 'active', 1, ?, ?, ?, 1, NOW())";
        $id = $this->db->insert($sql, [
            $webappId, $title, $description,
            $paths['public_rel'], $paths['file_size'],
            $spaceId, mb_substr($icon, 0, 20), $html,
        ]);
        return $id ? (int)$id : null;
    }

    /** Hole oder erstelle den "resources"-Space fuer diese Webapp. */
    private function resolveResourcesSpaceId(int $webappId): ?int
    {
        $row = $this->db->queryOne(
            "SELECT id FROM community_spaces WHERE webapp_id = ? AND space_type = 'resources' AND status = 'active' ORDER BY id ASC LIMIT 1",
            [$webappId]
        );
        if ($row) return (int)$row->id;
        $id = $this->db->insert(
            "INSERT INTO community_spaces (webapp_id, name, space_type, slug, description, icon, status, created_at)
             VALUES (?, 'Ressourcen', 'resources', 'ressourcen', 'Kostenlose Checklisten, Templates & Guides', 'BookMarked', 'active', NOW())",
            [$webappId]
        );
        return $id ? (int)$id : null;
    }

    /** KI brainstormt Titel und Kurzbeschreibungen passend zur Nische. */
    private function aiBrainstormTitles(int $webappId, string $niche, int $count): array
    {
        $niche = trim($niche) ?: 'allgemein';
        $sys = "Du bist ein erfahrener Content-Stratege fuer Online-Communities. Erstelle exakt {$count} hochwertige, sofort nutzbare PDF-Resource-Ideen fuer die Nische \"{$niche}\".\n"
             . "Jede Idee MUSS sein:\n"
             . "- Konkret umsetzbar (Checkliste, Vorlage, 7-Schritte-Plan, Spickzettel, Mini-Guide)\n"
             . "- Eigenstaendig wertvoll (kein Teaser, kein Lead-Magnet-Trick)\n"
             . "- 1-Wort-Theme: schreib KEINE Werbe-Floskeln\n\n"
             . "Antworte als JSON-Array: [{\"title\":\"...\",\"description\":\"...\",\"icon\":\"\u{1f4cb}\"}, ...]\n"
             . "NUR das JSON, kein Markdown, keine Erklaerung.";

        try {
            $ai = new AiService();
            $model = $ai->resolveModel($webappId, 'coaching');
            $r = $ai->chat($sys, [['role' => 'user', 'content' => "Nische: {$niche}. Erstelle {$count} Ideen."]], $model, $webappId, 0.7, 800);
            $text = trim($r['content'] ?? '');
            $text = preg_replace('/^```(?:json)?|```$/m', '', $text);
            $arr = json_decode($text, true);
            if (!is_array($arr)) return [];
            return array_slice($arr, 0, $count);
        } catch (\Throwable $e) {
            error_log("[ResLib] brainstorm err: " . $e->getMessage());
            return [];
        }
    }

    /** KI generiert den Inhalt: sections mit items. */
    private function aiGenerateContent(int $webappId, string $title, string $description): ?array
    {
        $sys = "Du erstellst hochwertige, professionelle PDF-Inhalte fuer eine Community.\n"
             . "Titel: \"{$title}\"\nKurzbeschreibung: \"{$description}\"\n\n"
             . "Erstelle strukturierten Inhalt als JSON mit dieser exakten Struktur:\n"
             . "{\n"
             . "  \"intro\": \"1-2 Saetze Einleitung (warum diese Resource wertvoll ist)\",\n"
             . "  \"sections\": [\n"
             . "    {\"heading\": \"Abschnitt 1\", \"items\": [\"Punkt 1\", \"Punkt 2\", ...]},\n"
             . "    ...\n"
             . "  ],\n"
             . "  \"outro\": \"1 Satz Schlussbemerkung mit konkreter Handlungsempfehlung\"\n"
             . "}\n\n"
             . "REGELN:\n"
             . "- 3-5 sections\n"
             . "- 4-7 items pro section\n"
             . "- items sind kurz, konkret, sofort umsetzbar (max. 1 Satz)\n"
             . "- KEINE Floskeln, KEINE Verkaufstexte\n"
             . "- Duzen, deutsche Sprache\n"
             . "- NUR JSON, kein Markdown.";

        try {
            $ai = new AiService();
            $model = $ai->resolveModel($webappId, 'coaching');
            $r = $ai->chat($sys, [['role' => 'user', 'content' => "Generiere den Inhalt."]], $model, $webappId, 0.6, 2000);
            $text = trim($r['content'] ?? '');
            $text = preg_replace('/^```(?:json)?|```$/m', '', $text);
            $data = json_decode($text, true);
            return is_array($data) && !empty($data['sections']) ? $data : null;
        } catch (\Throwable $e) {
            error_log("[ResLib] content err: " . $e->getMessage());
            return null;
        }
    }

    /** Rendert professionelles HTML (print-optimiert, deutsche Umlaute korrekt). */
    private function renderHtml(int $webappId, string $title, string $desc, array $data): string
    {
        $brand = $this->db->queryOne("SELECT name FROM webapps WHERE id = ?", [$webappId]);
        $brandName = htmlspecialchars((string)($brand->name ?? 'Community'), ENT_QUOTES, 'UTF-8');
        $t = htmlspecialchars($title, ENT_QUOTES, 'UTF-8');
        $d = htmlspecialchars($desc, ENT_QUOTES, 'UTF-8');
        $intro = htmlspecialchars((string)($data['intro'] ?? ''), ENT_QUOTES, 'UTF-8');
        $outro = htmlspecialchars((string)($data['outro'] ?? ''), ENT_QUOTES, 'UTF-8');
        $genAt = date('d.m.Y');

        $sectionsHtml = '';
        foreach (($data['sections'] ?? []) as $i => $sec) {
            $h = htmlspecialchars((string)($sec['heading'] ?? ''), ENT_QUOTES, 'UTF-8');
            $items = '';
            foreach (($sec['items'] ?? []) as $item) {
                $items .= '<li>' . htmlspecialchars((string)$item, ENT_QUOTES, 'UTF-8') . '</li>';
            }
            $num = $i + 1;
            $sectionsHtml .= "<section class=\"sec\"><h2><span class=\"num\">{$num}</span>{$h}</h2><ul>{$items}</ul></section>";
        }

        return <<<HTML
<!DOCTYPE html><html lang="de"><head><meta charset="utf-8"><title>{$t}</title>
<style>
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:-apple-system,'Segoe UI',Roboto,'Helvetica Neue',Arial,sans-serif;color:#1e293b;background:#fff;line-height:1.55;font-size:13.5px}
.page{max-width:760px;margin:0 auto;padding:40px 48px}
.head{border-bottom:3px solid #6366f1;padding-bottom:18px;margin-bottom:28px;display:flex;justify-content:space-between;align-items:flex-end}
.head .brand{font-size:11px;color:#94a3b8;text-transform:uppercase;letter-spacing:1.5px;font-weight:600}
.head .date{font-size:11px;color:#94a3b8}
h1{font-size:26px;color:#1e293b;margin-bottom:6px;font-weight:700;letter-spacing:-0.3px}
.subtitle{font-size:14px;color:#64748b;margin-bottom:24px}
.intro{background:linear-gradient(135deg,#eef2ff 0%,#faf5ff 100%);padding:16px 20px;border-radius:10px;border-left:4px solid #6366f1;margin-bottom:28px;font-size:13.5px;color:#334155}
.sec{margin-bottom:22px;page-break-inside:avoid}
.sec h2{font-size:15px;color:#1e293b;margin-bottom:10px;display:flex;align-items:center;gap:10px;font-weight:700}
.sec h2 .num{display:inline-flex;align-items:center;justify-content:center;width:24px;height:24px;background:#6366f1;color:#fff;border-radius:50%;font-size:12px;font-weight:700;flex-shrink:0}
.sec ul{list-style:none;padding-left:34px}
.sec li{position:relative;padding:6px 0 6px 22px;color:#334155;font-size:13px;border-bottom:1px solid #f1f5f9}
.sec li:last-child{border-bottom:none}
.sec li::before{content:"";position:absolute;left:0;top:13px;width:11px;height:11px;border:2px solid #cbd5e1;border-radius:3px;background:#fff}
.outro{margin-top:28px;padding:14px 18px;background:#f1f5f9;border-radius:8px;font-size:12.5px;color:#475569;font-style:italic}
.foot{margin-top:32px;padding-top:14px;border-top:1px solid #e2e8f0;font-size:10.5px;color:#94a3b8;text-align:center}
.ai-badge{display:inline-block;padding:2px 8px;background:#dbeafe;color:#1e40af;border-radius:4px;font-size:10px;font-weight:600;margin-left:6px}
.print-btn{position:fixed;top:16px;right:16px;background:#6366f1;color:#fff;border:none;padding:10px 18px;border-radius:8px;font-weight:600;cursor:pointer;font-size:13px;box-shadow:0 4px 12px rgba(99,102,241,0.3);font-family:inherit}
@media print{.print-btn{display:none}.page{padding:0;max-width:none}body{font-size:11px}}
@page{margin:14mm 12mm}
</style></head><body>
<button class="print-btn" onclick="window.print()">\u{1f4be} Als PDF speichern</button>
<div class="page">
<div class="head"><div class="brand">{$brandName}</div><div class="date">{$genAt}</div></div>
<h1>{$t}</h1>
<div class="subtitle">{$d}</div>
<div class="intro">{$intro}</div>
{$sectionsHtml}
<div class="outro">{$outro}</div>
<div class="foot">{$brandName} \u{2022} {$genAt} <span class="ai-badge">\u{1f916} KI-erstellt</span></div>
</div>
<script>setTimeout(function(){if(location.search.indexOf('print=1')>=0){window.print()}},400);</script>
</body></html>
HTML;
    }

    /**
     * Schreibt HTML zur Disk, versucht PDF-Konvertierung via wkhtmltopdf.
     * Bei verfuegbarem wkhtmltopdf: PDF wird zusaetzlich erzeugt und als file_path verwendet.
     * Sonst: nur HTML, file_path zeigt auf .html (Member klickt "Als PDF speichern" im Browser).
     */
    private function writeFiles(int $webappId, string $title, string $html): array
    {
        $root = realpath(__DIR__ . '/../../') ?: dirname(__DIR__, 2);
        $publicDir = $root . '/public/uploads/resources/' . $webappId;
        if (!is_dir($publicDir)) @mkdir($publicDir, 0775, true);

        $slug = preg_replace('/[^a-z0-9]+/i', '-', mb_strtolower($title, 'UTF-8'));
        $slug = trim($slug, '-') . '-' . substr(md5($title . microtime(true)), 0, 6);

        $htmlPath = $publicDir . '/' . $slug . '.html';
        @file_put_contents($htmlPath, $html);
        $publicRel = 'public/uploads/resources/' . $webappId . '/' . $slug . '.html';
        $size = @filesize($htmlPath) ?: 0;

        $wkhtml = trim((string)@shell_exec('command -v wkhtmltopdf 2>/dev/null'));
        if ($wkhtml !== '') {
            $pdfPath = $publicDir . '/' . $slug . '.pdf';
            $cmd = escapeshellarg($wkhtml) . ' --quiet --enable-local-file-access --margin-top 14mm --margin-bottom 14mm '
                 . '--margin-left 12mm --margin-right 12mm '
                 . escapeshellarg($htmlPath) . ' ' . escapeshellarg($pdfPath) . ' 2>/dev/null';
            @shell_exec($cmd);
            if (is_file($pdfPath) && filesize($pdfPath) > 1000) {
                $publicRel = 'public/uploads/resources/' . $webappId . '/' . $slug . '.pdf';
                $size = filesize($pdfPath);
            }
        }

        return ['public_rel' => $publicRel, 'file_size' => $size];
    }
}
