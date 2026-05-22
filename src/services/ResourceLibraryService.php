<?php
/**
 * glulando.de — ResourceLibraryService v1.3
 *
 * v1.3 22.05.2026: Qualitaets-Upgrade der KI-Resources.
 *      1) aiBrainstormTitles(): description verspricht KEINE Seitenzahlen/
 *         Umfangsangaben mehr ("ca. 10-15 Seiten") -> Anspruch passt zur
 *         Lieferung. Nur noch Nutzen/Ergebnis in 1-2 Saetzen.
 *      2) aiGenerateContent(): items sind jetzt {point, detail} mit 2-4
 *         erklaerenden Saetzen statt reiner Stichpunkte; 5-7 sections mit
 *         Abschnitts-Intro; max_tokens 2000 -> 4000. Ergebnis: echter
 *         Fliesstext-Guide (~4-6 Seiten) statt 2-Seiten-Bullet-Liste.
 *      3) renderHtml(): rendert point (fett) + detail (Absatz) + Abschnitts-
 *         Intro. Backward-kompatibel: alte String-Items werden weiter als
 *         einfache Bullets gerendert.
 * v1.2 19.05.2026: + Stufe-2 seedSpotlightPosts() — erstellt 3 scheduled_posts
 *      die echte Resources verlinken (verteilt auf Tag 4/11/18). KI generiert
 *      pro Resource einen kurzen Spotlight-Text. Resource-ID/URL ist HART
 *      verdrahtet -> kein Halluzinations-Risiko. Wird am Ende von
 *      seedForWebapp() automatisch aufgerufen.
 *      + AntiHallucinationGuard::recordUsageInText() Hook nach Insert.
 * v1.1 19.05.2026: + statische seedForWebapp() — wird vom signupAdmin-
 *      register_shutdown_function aufgerufen. Atomarer Lock via
 *      feature_flags(resources_seeded) gegen Doppel-Seeding.
 * v1.0: generateForNiche/generateOne, KI-JSON->HTML->PDF-Konvertierung.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class ResourceLibraryService
{
    private const PLATFORM_WEBAPP_ID = 1;
    private const MIN_NICHE_LEN = 3;
    private const DEFAULT_SEED_COUNT = 5;
    private const SPOTLIGHT_DAYS = [4, 11, 18]; // Tage nach Onboarding fuer Spotlight-Posts

    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    /** Onboarding-Hook: einmaliges Seeding + Spotlight-Posts. */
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
                $db->execute("UPDATE feature_flags SET enabled = 0 WHERE webapp_id = ? AND feature = 'resources_seeded'", [$webappId]);
                error_log("[ResLib] no_resources_created wid={$webappId} niche={$niche}");
                return ['created' => 0, 'errors' => ['ai_failed']];
            }
            // Stufe 2: nach erfolgreichem Seeding 3 Spotlight-Posts planen
            try {
                $spotIds = $svc->seedSpotlightPosts($webappId, array_slice($ids, 0, 3));
                error_log("[ResLib] spotlight_posts wid={$webappId} created=" . count($spotIds));
            } catch (\Throwable $e) {
                error_log("[ResLib] spotlight err wid={$webappId}: " . $e->getMessage());
            }
            error_log("[ResLib] done wid={$webappId} created=" . count($ids) . " niche={$niche}");
            return ['created' => count($ids), 'ids' => $ids];
        } catch (\Throwable $e) {
            $db->execute("UPDATE feature_flags SET enabled = 0 WHERE webapp_id = ? AND feature = 'resources_seeded'", [$webappId]);
            error_log("[ResLib] seed_exception wid={$webappId}: " . $e->getMessage());
            return ['created' => 0, 'errors' => [$e->getMessage()]];
        }
    }

    /**
     * Stufe 2: erzeugt scheduled_posts die echte Resources hart verlinken.
     * Jeder Post wird einem zufaelligen KI-Experten zugeschrieben.
     */
    public function seedSpotlightPosts(int $webappId, array $resourceIds): array
    {
        if (empty($resourceIds)) return [];
        $tenant = $this->db->queryOne(
            "SELECT t.owner_user_id, t.subdomain FROM tenants t JOIN webapps w ON w.tenant_id = t.id WHERE w.id = ?",
            [$webappId]
        );
        if (!$tenant || !$tenant->owner_user_id) return [];
        $ownerId = (int)$tenant->owner_user_id;
        $base = 'https://' . ($tenant->subdomain ?? 'app') . '.glulando.de';

        // Experten der Webapp holen (zufaellig zuweisen)
        $experts = $this->db->query(
            "SELECT id, display_name, avatar_url FROM fake_community_members
             WHERE webapp_id = ? AND is_ai_agent = 1 AND is_active = 1
             ORDER BY RAND() LIMIT 5",
            [$webappId]
        ) ?: [];

        $spaceId = $this->resolveFeedSpaceId($webappId);
        $created = [];
        foreach ($resourceIds as $i => $rid) {
            $rid = (int)$rid;
            $res = $this->db->queryOne(
                "SELECT id, title, description FROM pdf_resources WHERE id = ? AND webapp_id = ?",
                [$rid, $webappId]
            );
            if (!$res) continue;

            $expert = $experts[$i % max(1, count($experts))] ?? null;
            $dayOffset = self::SPOTLIGHT_DAYS[$i] ?? (4 + $i * 7);
            $when = (new \DateTimeImmutable("+{$dayOffset} days 09:30"))->format('Y-m-d H:i:s');
            $url = $base . '/resources/' . $rid;
            $content = $this->buildSpotlightText($webappId, (string)$res->title, (string)($res->description ?? ''), $url);

            try {
                $postId = $this->db->insert(
                    "INSERT INTO scheduled_posts
                     (webapp_id, user_id, space_id, content, status, is_ai_generated,
                      fake_member_id, display_name_override, avatar_url_override,
                      seeding_source, cta_url, cta_text, scheduled_at, created_at)
                     VALUES (?, ?, ?, ?, 'scheduled', 1, ?, ?, ?, 'resource_spotlight', ?, ?, ?, NOW())",
                    [
                        $webappId, $ownerId, $spaceId, $content,
                        $expert->id ?? null,
                        $expert->display_name ?? null,
                        $expert->avatar_url ?? null,
                        $url, "\u{1f4cb} Jetzt ansehen", $when,
                    ]
                );
                if ($postId) {
                    $created[] = (int)$postId;
                    // Stufe 3: Usage gleich tracken
                    AntiHallucinationGuard::recordUsageInText($webappId, $content);
                }
            } catch (\Throwable $e) {
                error_log("[ResLib] spotlight insert err rid={$rid}: " . $e->getMessage());
            }
        }
        return $created;
    }

    /** Feed-Space-ID holen — bevorzugt 'feed', sonst erster aktiver Space. */
    private function resolveFeedSpaceId(int $webappId): ?int
    {
        $row = $this->db->queryOne(
            "SELECT id FROM community_spaces WHERE webapp_id = ? AND status = 'active'
             ORDER BY (space_type = 'feed') DESC, id ASC LIMIT 1",
            [$webappId]
        );
        return $row ? (int)$row->id : null;
    }

    /** KI generiert kurzen Spotlight-Text. URL ist hart verdrahtet. */
    private function buildSpotlightText(int $webappId, string $title, string $desc, string $url): string
    {
        $fallback = "Ich hab gerade nochmal die \"" . $title . "\" durchgearbeitet "
                  . "und ehrlich gesagt – das gehoert in jede Toolbox. Wer noch nicht reingeschaut hat: "
                  . $url . " (kostenlos, direkt nutzbar).";
        try {
            $ai = new AiService();
            $model = $ai->resolveModel($webappId, 'community');
            $sys = "Du schreibst einen kurzen, natuerlichen Community-Post (kein Werbetext) der eine "
                 . "Resource empfiehlt. Deutsch, du-Form, max 280 Zeichen. KEINE Hashtags, KEINE Emojis "
                 . "ausser max. 1. Ende mit dem genauen Link (kein anderer Link erlaubt!). KEINE "
                 . "Phrasen wie 'Link in Bio' oder 'DM mir'.";
            $user = "Titel: \"{$title}\"\nBeschreibung: \"{$desc}\"\nPflicht-Link am Ende: {$url}\n"
                  . "Schreibe persoenlich, als haettest du es gerade benutzt.";
            $r = $ai->chat($sys, [['role' => 'user', 'content' => $user]], $model, $webappId, 0.8, 250);
            $txt = trim((string)($r['content'] ?? ''));
            if ($txt === '') return $fallback;
            // Sicherheits-Check: enthaelt der Text den Pflicht-Link? Sonst Fallback.
            if (strpos($txt, $url) === false) {
                $txt = rtrim($txt, " .!?") . ' ' . $url;
            }
            return $txt;
        } catch (\Throwable $e) {
            error_log("[ResLib] spotlight_text err: " . $e->getMessage());
            return $fallback;
        }
    }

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

    public function generateOne(int $webappId, string $title, string $description = '', string $icon = "\u{1f4cb}"): ?int
    {
        $data = $this->aiGenerateContent($webappId, $title, $description);
        if (!$data) return null;
        $html = $this->renderHtml($webappId, $title, $description, $data);
        $spaceId = $this->resolveResourcesSpaceId($webappId);
        $paths = $this->writeFiles($webappId, $title, $html);
        $id = $this->db->insert(
            "INSERT INTO pdf_resources
             (webapp_id, title, description, file_path, file_size, status,
              is_public, space_id, icon, content_html, ai_generated, created_at)
             VALUES (?, ?, ?, ?, ?, 'active', 1, ?, ?, ?, 1, NOW())",
            [$webappId, $title, $description, $paths['public_rel'], $paths['file_size'],
             $spaceId, mb_substr($icon, 0, 20), $html]
        );
        return $id ? (int)$id : null;
    }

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

    private function aiBrainstormTitles(int $webappId, string $niche, int $count): array
    {
        $niche = trim($niche) ?: 'allgemein';
        $sys = "Du bist Content-Stratege fuer Online-Communities. Erstelle exakt {$count} hochwertige PDF-Resource-Ideen fuer Nische \"{$niche}\".\n"
             . "Jede Idee: konkret umsetzbar (Checkliste, Vorlage, 7-Schritte-Plan, Spickzettel, Mini-Guide), eigenstaendig wertvoll.\n"
             . "Die 'description' ist 1-2 Saetze und beschreibt NUR den Nutzen bzw. das Ergebnis fuer den Leser.\n"
             . "STRENG VERBOTEN in 'description': Seitenzahlen oder Umfangsangaben jeder Art "
             . "(z.B. 'ca. 10-15 Seiten', 'umfangreicher Guide mit X Seiten', 'auf 20 Seiten'). "
             . "Verspreche keinen Umfang den du nicht kennst.\n"
             . "Antworte als JSON-Array: [{\"title\":\"...\",\"description\":\"...\",\"icon\":\"\u{1f4cb}\"}, ...]. NUR JSON.";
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

    private function aiGenerateContent(int $webappId, string $title, string $description): ?array
    {
        $sys = "Du erstellst einen hochwertigen, AUSFUEHRLICHEN PDF-Guide. Titel: \"{$title}\". Beschreibung: \"{$description}\".\n"
             . "JSON-Struktur:\n"
             . "{\"intro\":\"2-4 Saetze Einleitung die das Versprechen des Guides setzt\","
             . "\"sections\":[{\"heading\":\"Abschnitts-Titel\",\"intro\":\"1-2 Saetze die den Abschnitt einleiten\","
             . "\"items\":[{\"point\":\"kurze, praegnante Aussage\",\"detail\":\"2-4 Saetze die KONKRET erklaeren WIE und WARUM, mit einem Beispiel oder einer konkreten Zahl/Handlung\"}]}],"
             . "\"outro\":\"2-3 Saetze Fazit plus konkreter naechster Schritt\"}.\n"
             . "REGELN: 5-7 sections. 4-6 items je section. JEDES item MUSS ein 'detail' mit 2-4 erklaerenden Saetzen haben "
             . "— ein reiner Stichpunkt ohne detail ist NICHT erlaubt. Konkret und umsetzbar, mit Beispielen statt Floskeln. "
             . "Duzen. Deutsch. NUR JSON, kein Text drumherum.";
        try {
            $ai = new AiService();
            $model = $ai->resolveModel($webappId, 'coaching');
            $r = $ai->chat($sys, [['role' => 'user', 'content' => "Generiere den vollstaendigen, ausfuehrlichen Inhalt."]], $model, $webappId, 0.6, 4000);
            $text = trim($r['content'] ?? '');
            $text = preg_replace('/^```(?:json)?|```$/m', '', $text);
            $data = json_decode($text, true);
            return is_array($data) && !empty($data['sections']) ? $data : null;
        } catch (\Throwable $e) {
            error_log("[ResLib] content err: " . $e->getMessage());
            return null;
        }
    }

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
            $secIntro = htmlspecialchars((string)($sec['intro'] ?? ''), ENT_QUOTES, 'UTF-8');
            $items = '';
            foreach (($sec['items'] ?? []) as $item) {
                if (is_array($item)) {
                    // v1.3: strukturierte Items {point, detail}
                    $point  = htmlspecialchars((string)($item['point'] ?? ''), ENT_QUOTES, 'UTF-8');
                    $detail = htmlspecialchars((string)($item['detail'] ?? ''), ENT_QUOTES, 'UTF-8');
                    $items .= '<li><span class="pt">' . $point . '</span>'
                            . ($detail !== '' ? '<p class="dt">' . $detail . '</p>' : '') . '</li>';
                } else {
                    // Backward-kompatibel: alte String-Items
                    $items .= '<li><span class="pt">' . htmlspecialchars((string)$item, ENT_QUOTES, 'UTF-8') . '</span></li>';
                }
            }
            $secIntroHtml = $secIntro !== '' ? "<p class=\"sec-intro\">{$secIntro}</p>" : '';
            $sectionsHtml .= "<section class=\"sec\"><h2><span class=\"num\">" . ($i + 1) . "</span>{$h}</h2>{$secIntroHtml}<ul>{$items}</ul></section>";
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
.sec{margin-bottom:26px;page-break-inside:avoid}
.sec h2{font-size:15px;color:#1e293b;margin-bottom:8px;display:flex;align-items:center;gap:10px;font-weight:700}
.sec h2 .num{display:inline-flex;align-items:center;justify-content:center;width:24px;height:24px;background:#6366f1;color:#fff;border-radius:50%;font-size:12px;font-weight:700;flex-shrink:0}
.sec-intro{margin:0 0 12px 34px;color:#64748b;font-size:12.5px;font-style:italic;line-height:1.5}
.sec ul{list-style:none;padding-left:34px}
.sec li{position:relative;padding:9px 0 9px 22px;color:#334155;font-size:13px;border-bottom:1px solid #f1f5f9}
.sec li:last-child{border-bottom:none}
.sec li::before{content:"";position:absolute;left:0;top:14px;width:11px;height:11px;border:2px solid #cbd5e1;border-radius:3px;background:#fff}
.sec .pt{font-weight:600;color:#1e293b;display:block}
.sec .dt{margin-top:4px;color:#475569;font-size:12.5px;line-height:1.55}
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
