<?php
/**
 * glulando.de — AntiHallucinationGuard v1.0
 *
 * Verhindert dass die KI Downloads, Templates, Checklisten, PDFs oder
 * Bonusmaterial erfindet. Liefert stattdessen eine Liste echter, in der
 * DB existierender Resources (PDFs, Kurse, Affiliate-Produkte) und einen
 * harten Prompt-Block der die KI an genau diese Liste bindet.
 *
 * Wird ans Ende von System-Prompts gehaengt:
 *   - AgentSystemPromptBuilder (alle Agents)
 *   - CommunityAutoPostController (Auto-Posts vom Coach)
 *   - FakeMember-Services (Posts/Comments der KI-Experten)
 *
 * Keine externe Abhaengigkeit, idempotent, in-process Cache pro Webapp.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class AntiHallucinationGuard
{
    private static array $cache = [];

    /**
     * Hauptmethode: liefert den vollstaendigen Block fuer den System-Prompt.
     *
     * @param int  $webappId
     * @param bool $isDE
     * @return string
     */
    public static function block(int $webappId, bool $isDE = true): string
    {
        $resources = self::loadResources($webappId);

        // Wenn KEINE echten Assets existieren -> hartes Verbot mit Hinweis auf Wissens-Content
        if (empty($resources['pdfs']) && empty($resources['courses']) && empty($resources['affiliates'])) {
            return self::emptyLibraryBlock($isDE);
        }

        return self::libraryBlock($resources, $isDE);
    }

    /** Loescht den Cache (nach Updates an pdf_resources / courses / product_catalog). */
    public static function clearCache(?int $webappId = null): void
    {
        if ($webappId === null) { self::$cache = []; return; }
        unset(self::$cache[$webappId]);
    }

    /** Liefert die Resource-Liste fuer Skripte (z.B. PdfResourceController). */
    public static function loadResources(int $webappId): array
    {
        if (isset(self::$cache[$webappId])) return self::$cache[$webappId];

        $db = Database::getInstance();
        $tn = $db->queryOne(
            "SELECT t.subdomain FROM tenants t JOIN webapps w ON w.tenant_id = t.id WHERE w.id = ?",
            [$webappId]
        );
        $sub = $tn->subdomain ?? 'app';
        $base = "https://{$sub}.glulando.de";

        $pdfs = $db->query(
            "SELECT id, title, description, icon FROM pdf_resources
             WHERE webapp_id = ? AND status = 'active' AND is_public = 1
             ORDER BY id DESC LIMIT 30",
            [$webappId]
        ) ?: [];

        $courses = $db->query(
            "SELECT id, title, description FROM courses
             WHERE webapp_id = ? AND status = 'published'
             ORDER BY id DESC LIMIT 20",
            [$webappId]
        ) ?: [];

        $affiliates = $db->query(
            "SELECT id, name, ai_pitch_hint FROM product_catalog
             WHERE webapp_id = ? AND active = 1 AND category = 'affiliate'
             ORDER BY priority DESC, RAND() LIMIT 10",
            [$webappId]
        ) ?: [];

        $out = ['pdfs' => $pdfs, 'courses' => $courses, 'affiliates' => $affiliates, 'base' => $base];
        self::$cache[$webappId] = $out;
        return $out;
    }

    /** Block wenn echte Resources vorhanden sind. */
    private static function libraryBlock(array $r, bool $isDE): string
    {
        $base = $r['base'];
        if ($isDE) {
            $out = "\n\n## ANTI-HALLUZINATIONS-REGEL (PFLICHT)\n"
                 . "Erfinde NIEMALS Downloads, Templates, Checklisten, PDFs, Vorlagen, Bonusmaterial,\n"
                 . "\"meine kostenlose Anleitung\" o.\u{00e4}. Verlinke ausschliesslich auf die unten\n"
                 . "gelisteten REAL EXISTIERENDEN Inhalte. Wenn nichts thematisch passt: schreibe\n"
                 . "reinen Wissens-/Erfahrungs-Content OHNE Link und OHNE CTA auf ein Asset.\n\n";

            if (!empty($r['pdfs'])) {
                $out .= "ECHTE RESOURCES (PDFs / Checklisten / Templates) - frei verfuegbar fuer Member:\n";
                foreach ($r['pdfs'] as $p) {
                    $desc = trim((string)($p->description ?? '')) !== ''
                        ? ' \u{2014} ' . mb_substr((string)$p->description, 0, 120)
                        : '';
                    $out .= "- \"" . $p->title . "\"{$desc}\n";
                    $out .= "  Link: {$base}/resources/{$p->id}\n";
                }
                $out .= "Wenn du eine Resource erw\u{00e4}hnst: nutze GENAU den obigen Link, nichts anderes.\n\n";
            }

            if (!empty($r['courses'])) {
                $out .= "ECHTE KURSE (im Kurse-Space):\n";
                foreach ($r['courses'] as $c) {
                    $out .= "- [Kurs #{$c->id}] \"{$c->title}\"\n";
                    $out .= "  Link: {$base}/courses/{$c->id}\n";
                }
                $out .= "\n";
            }

            if (!empty($r['affiliates'])) {
                $out .= "ECHTE AFFILIATE-PRODUKTE (Werbung kennzeichnen!):\n";
                foreach ($r['affiliates'] as $a) {
                    $hint = trim((string)($a->ai_pitch_hint ?? '')) !== ''
                        ? ' \u{2014} ' . mb_substr((string)$a->ai_pitch_hint, 0, 100)
                        : '';
                    $out .= "- \"" . $a->name . "\"{$hint}\n";
                }
                $out .= "\n";
            }

            $out .= "VERBOTEN: Phrasen wie \"lade meine Checkliste\", \"hier mein Template\",\n"
                  . "\"Link im Profil\", \"DM mir fuer die PDF\", \"in meiner Bio\", oder ein generisches\n"
                  . "\"\u{2192} [Link]\" ohne dass dieser Link OBEN gelistet ist.\n";
            return $out;
        }

        // EN
        $out = "\n\n## ANTI-HALLUCINATION RULE (MANDATORY)\n"
             . "NEVER invent downloads, templates, checklists, PDFs, bonus material, \"my free guide\"\n"
             . "etc. Only link to the REAL items listed below. If nothing fits thematically:\n"
             . "write pure knowledge/experience content WITHOUT a link and WITHOUT any asset CTA.\n\n";
        if (!empty($r['pdfs'])) {
            $out .= "REAL RESOURCES (PDFs / Checklists / Templates) - free for members:\n";
            foreach ($r['pdfs'] as $p) {
                $out .= "- \"" . $p->title . "\"\n  Link: {$base}/resources/{$p->id}\n";
            }
            $out .= "\n";
        }
        if (!empty($r['courses'])) {
            $out .= "REAL COURSES:\n";
            foreach ($r['courses'] as $c) $out .= "- [Course #{$c->id}] \"{$c->title}\"\n  Link: {$base}/courses/{$c->id}\n";
            $out .= "\n";
        }
        if (!empty($r['affiliates'])) {
            $out .= "REAL AFFILIATE PRODUCTS (mark as ad!):\n";
            foreach ($r['affiliates'] as $a) $out .= "- \"" . $a->name . "\"\n";
            $out .= "\n";
        }
        $out .= "FORBIDDEN phrases: \"download my checklist\", \"my template\", \"DM me for the PDF\",\n"
              . "\"link in bio\" or any generic link not listed above.\n";
        return $out;
    }

    /** Block wenn NICHTS in der DB existiert -> KI darf NICHTS empfehlen. */
    private static function emptyLibraryBlock(bool $isDE): string
    {
        if ($isDE) {
            return "\n\n## ANTI-HALLUZINATIONS-REGEL (PFLICHT)\n"
                 . "Es gibt derzeit KEINE freigegebenen Downloads, Kurse oder Affiliate-Produkte in\n"
                 . "dieser Community. Erfinde NIEMALS Templates, Checklisten, PDFs, Vorlagen,\n"
                 . "Bonusmaterial oder \"meine kostenlose Anleitung\".\n"
                 . "Schreibe ausschliesslich reinen Wissens-/Erfahrungs-Content OHNE Link,\n"
                 . "OHNE CTA auf ein Asset und OHNE Phrasen wie \"Link im Profil\" oder \"DM mir\".\n";
        }
        return "\n\n## ANTI-HALLUCINATION RULE (MANDATORY)\n"
             . "There are currently NO published downloads, courses or affiliate products in this\n"
             . "community. NEVER invent templates, checklists, PDFs, bonus material or \"my free\n"
             . "guide\". Write pure knowledge/experience content only \u{2014} no link, no asset CTA,\n"
             . "no \"link in bio\" or \"DM me\" phrases.\n";
    }
}
