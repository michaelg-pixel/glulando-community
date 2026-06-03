<?php
/**
 * glulando.de — AntiHallucinationGuard v1.5
 *
 * v1.5 03.06.2026: Affiliate-LINKS in den Block aufgenommen (DE+EN).
 *   Bisher wurden Affiliate-Produkte NUR mit Name + Pitch-Hint gelistet, OHNE
 *   affiliate_promo_url. Folge: die KI nannte das Produkt korrekt, konnte aber
 *   keinen Link setzen -> AdvertLabelEnforcer fand kein http -> KEIN Werbe-Label
 *   -> ungekennzeichnete Affiliate-Erwaehnung (UWG §5a Abs. 4 Risiko).
 *   loadResources() laedt jetzt affiliate_promo_url + purchase_url; libraryBlock
 *   gibt "Link: ..." je Affiliate aus + Anweisung, GENAU diesen Link zu nutzen,
 *   wenn das Produkt erwaehnt wird. Damit greift der Werbe-Label-Backstop.
 * v1.4 29.05.2026: + LINK-FORMAT-Regel in libraryBlock (DE+EN). Verbietet
 *   Links in Klammern "(https://...)" — die KI hat Werbe-Links gerne wie
 *   Quellenangaben in runde Klammern gesetzt, das schliessende ")" landete
 *   im href -> toter Link -> Login-Redirect. Frontend-Linkify (community-
 *   helpers v3.10) strippt jetzt zwar unbalancierte Klammern, aber Defense
 *   in Depth: Quelle (Prompt) sauber halten ist robuster. Greift fuer alle
 *   KI-Prompts die diesen Guard einbinden (AutoPost, AutoReply, AiCuration,
 *   ProactiveAgent, KiExpertCoursePromo etc.).
 * v1.3 25.05.2026: + "MAX. EINE Resource pro Post"-Regel in libraryBlock (DE+EN).
 *   Die KI verlinkte mehrere Resources in einem Post; Prompt-Regel reduziert das
 *   an der Quelle. Harte Durchsetzung erfolgt zusaetzlich in
 *   AdvertLabelEnforcer::limitResourceLinks() (deterministischer Backstop).
 * v1.2 22.05.2026: Lueckenschluss gegen Platzhalter & erfundene Namen.
 *   - libraryBlock + emptyLibraryBlock: explizites Verbot von Platzhalter-Tokens
 *     wie "[Link zum Kurs]", "[Link]", "(Link)", "-> [Link]", "[hier klicken]".
 *   - Verbot, Kurs-/Produkt-/Markennamen zu ERFINDEN. Kurse/Produkte duerfen NUR
 *     mit dem exakt unten gelisteten Titel erwaehnt werden. Existiert nichts:
 *     gar keinen Kurs/kein Produkt erwaehnen.
 * v1.1 19.05.2026: Stufe-3 Smart-Rotation (least-recently-linked first).
 * v1.0: Pflicht-Block fuer System-Prompts, Liste echter Resources/Courses/Affiliates.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class AntiHallucinationGuard
{
    private static array $cache = [];

    public static function block(int $webappId, bool $isDE = true): string
    {
        $resources = self::loadResources($webappId);
        if (empty($resources['pdfs']) && empty($resources['courses']) && empty($resources['affiliates'])) {
            return self::emptyLibraryBlock($isDE);
        }
        return self::libraryBlock($resources, $isDE);
    }

    public static function clearCache(?int $webappId = null): void
    {
        if ($webappId === null) { self::$cache = []; return; }
        unset(self::$cache[$webappId]);
    }

    /**
     * Stufe 3: Sortierung nach last_linked_at (NULL first, dann ASC).
     */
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
             ORDER BY (last_linked_at IS NULL) DESC, last_linked_at ASC, id DESC
             LIMIT 30",
            [$webappId]
        ) ?: [];

        $courses = $db->query(
            "SELECT id, title, description FROM courses
             WHERE webapp_id = ? AND status = 'published'
             ORDER BY id DESC LIMIT 20",
            [$webappId]
        ) ?: [];

        // v1.5: affiliate_promo_url + purchase_url mitladen, damit die KI einen
        // ECHTEN Link setzen kann (Voraussetzung fuer den Werbe-Label-Backstop).
        $affiliates = $db->query(
            "SELECT id, name, ai_pitch_hint, affiliate_promo_url, purchase_url FROM product_catalog
             WHERE webapp_id = ? AND active = 1 AND category = 'affiliate'
             ORDER BY priority DESC, RAND() LIMIT 10",
            [$webappId]
        ) ?: [];

        $out = ['pdfs' => $pdfs, 'courses' => $courses, 'affiliates' => $affiliates, 'base' => $base];
        self::$cache[$webappId] = $out;
        return $out;
    }

    /**
     * Liefert die beste verfuegbare URL fuer ein Affiliate-Produkt (promo > purchase).
     */
    private static function affiliateUrl(object $a): string
    {
        $promo = trim((string)($a->affiliate_promo_url ?? ''));
        if ($promo !== '') return $promo;
        $purchase = trim((string)($a->purchase_url ?? ''));
        return $purchase;
    }

    /**
     * Scannt einen Text nach /resources/{id} Links und updated last_linked_at + link_count.
     */
    public static function recordUsageInText(int $webappId, string $text): int
    {
        if ($text === '' || $webappId <= 0) return 0;
        if (!preg_match_all('#/resources/(\d+)#', $text, $m)) return 0;
        $ids = array_unique(array_map('intval', $m[1]));
        if (empty($ids)) return 0;

        $db = Database::getInstance();
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $params = $ids;
        $params[] = $webappId;
        try {
            $db->execute(
                "UPDATE pdf_resources
                 SET last_linked_at = NOW(), link_count = link_count + 1
                 WHERE id IN ({$placeholders}) AND webapp_id = ?",
                $params
            );
            self::clearCache($webappId);
            return count($ids);
        } catch (\Throwable $e) {
            error_log("[AntiHalluc] recordUsageInText err wid={$webappId}: " . $e->getMessage());
            return 0;
        }
    }

    /**
     * v1.4: Link-Format-Regel — sprachneutral, wird in DE+EN angehaengt.
     */
    private static function linkFormatRuleDE(): string
    {
        return "\n## LINK-FORMAT (PFLICHT)\n"
             . "Setze Links NIEMALS in runde, eckige oder geschweifte Klammern. NICHT erlaubt:\n"
             . "  \"(https://...)\", \"[https://...]\", \"{https://...}\", \"(Link: https://...)\".\n"
             . "Grund: schliessende Klammern werden faelschlich als Teil des Links interpretiert.\n"
             . "ERLAUBT sind nur diese drei Muster:\n"
             . "  1. Link am Satzende, durch Doppelpunkt eingeleitet:\n"
             . "     \"Hol dir die Checkliste hier: https://example.de/resources/2\"\n"
             . "  2. Link auf eigener Zeile nach Doppelpunkt:\n"
             . "     \"Mehr dazu:\\nhttps://example.de/resources/2\"\n"
             . "  3. Link mit Leerzeichen davor und nach dem Link (kein Satzzeichen direkt davor/danach).\n"
             . "Direkt VOR dem Link: Leerzeichen oder Zeilenumbruch. Direkt NACH dem Link: Leerzeichen,\n"
             . "Zeilenumbruch oder Satzende (. ! ?). KEIN \")\" \"]\" \"}\" direkt nach dem Link.\n";
    }

    private static function linkFormatRuleEN(): string
    {
        return "\n## LINK FORMAT (MANDATORY)\n"
             . "NEVER wrap links in round, square or curly brackets. NOT allowed:\n"
             . "  \"(https://...)\", \"[https://...]\", \"{https://...}\", \"(Link: https://...)\".\n"
             . "Reason: trailing brackets get parsed as part of the URL.\n"
             . "ALLOWED patterns only:\n"
             . "  1. Link at end of sentence after a colon: \"Get it here: https://example.com/resources/2\"\n"
             . "  2. Link on its own line: \"More:\\nhttps://example.com/resources/2\"\n"
             . "  3. Link with spaces before and after.\n"
             . "Before the link: space or newline. After the link: space, newline or sentence end (. ! ?).\n"
             . "NEVER \")\" \"]\" \"}\" directly after the URL.\n";
    }

    private static function libraryBlock(array $r, bool $isDE): string
    {
        $base = $r['base'];
        if ($isDE) {
            $out = "\n\n## ANTI-HALLUZINATIONS-REGEL (PFLICHT)\n"
                 . "Erfinde NIEMALS Downloads, Templates, Checklisten, PDFs, Vorlagen, Bonusmaterial,\n"
                 . "\"meine kostenlose Anleitung\" o.\u{00e4}. Verlinke ausschliesslich auf die unten\n"
                 . "gelisteten REAL EXISTIERENDEN Inhalte. Wenn nichts thematisch passt: schreibe\n"
                 . "reinen Wissens-/Erfahrungs-Content OHNE Link und OHNE CTA auf ein Asset.\n"
                 . "Erfinde NIEMALS Kurs-, Produkt- oder Markennamen. Erwaehne einen Kurs oder ein\n"
                 . "Produkt NUR mit dem exakt unten gelisteten Titel — kein einziger anderer Name.\n\n";

            if (!empty($r['pdfs'])) {
                $out .= "ECHTE RESOURCES (Reihenfolge: zuerst selten/nie verlinkte - bevorzuge diese!):\n";
                foreach ($r['pdfs'] as $p) {
                    $desc = trim((string)($p->description ?? '')) !== ''
                        ? ' \u{2014} ' . mb_substr((string)$p->description, 0, 120)
                        : '';
                    $out .= "- \"" . $p->title . "\"{$desc}\n";
                    $out .= "  Link: {$base}/resources/{$p->id}\n";
                }
                $out .= "Wenn du eine Resource erw\u{00e4}hnst: nutze GENAU den obigen Link, nichts anderes.\n"
                      . "Verlinke MAXIMAL EINE Resource pro Post — und nur wenn sie thematisch wirklich\n"
                      . "passt. Lieber GAR KEINE Resource verlinken als zwei. Nie mehrere Links stapeln.\n\n";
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
                    // v1.5: echten Affiliate-Link mitgeben (sofern vorhanden)
                    $url = self::affiliateUrl($a);
                    if ($url !== '') {
                        $out .= "  Link: {$url}\n";
                    }
                }
                $out .= "Wenn du ein Affiliate-Produkt empfiehlst: nutze GENAU den obigen Link und\n"
                      . "kennzeichne die Empfehlung als Werbung. Empfiehl ein Produkt NUR MIT seinem\n"
                      . "Link — niemals einen Produktnamen ohne den dazugehoerigen Link nennen.\n"
                      . "Maximal EIN Affiliate-Produkt pro Post.\n\n";
            }

            $out .= "VERBOTEN: Phrasen wie \"lade meine Checkliste\", \"hier mein Template\",\n"
                  . "\"Link im Profil\", \"DM mir fuer die PDF\", \"in meiner Bio\".\n"
                  . "VERBOTEN sind ausserdem JEGLICHE Platzhalter statt eines echten Links, z.B.\n"
                  . "\"[Link zum Kurs]\", \"[Link]\", \"(Link)\", \"[hier klicken]\", \"[hier]\",\n"
                  . "\"\u{2192} [Link]\", \"{link}\" oder \"[URL]\". Schreibe entweder GENAU einen der\n"
                  . "oben gelisteten echten Links — oder gar keinen Link und keinen Klick-CTA.\n";

            // v1.4: Link-Format-Regel zusaetzlich anhaengen
            $out .= self::linkFormatRuleDE();
            return $out;
        }

        // EN
        $out = "\n\n## ANTI-HALLUCINATION RULE (MANDATORY)\n"
             . "NEVER invent downloads, templates, checklists, PDFs, bonus material, \"my free guide\"\n"
             . "etc. Only link to the REAL items listed below. If nothing fits thematically:\n"
             . "write pure knowledge/experience content WITHOUT a link and WITHOUT any asset CTA.\n"
             . "NEVER invent course, product or brand names. Mention a course/product ONLY with the\n"
             . "exact title listed below — no other name.\n\n";
        if (!empty($r['pdfs'])) {
            $out .= "REAL RESOURCES (order: rarely/never linked first - prefer these!):\n";
            foreach ($r['pdfs'] as $p) {
                $out .= "- \"" . $p->title . "\"\n  Link: {$base}/resources/{$p->id}\n";
            }
            $out .= "Link AT MOST ONE resource per post — and only if it truly fits.\n"
                  . "Better link NO resource than two. Never stack multiple links.\n\n";
        }
        if (!empty($r['courses'])) {
            $out .= "REAL COURSES:\n";
            foreach ($r['courses'] as $c) $out .= "- [Course #{$c->id}] \"{$c->title}\"\n  Link: {$base}/courses/{$c->id}\n";
            $out .= "\n";
        }
        if (!empty($r['affiliates'])) {
            $out .= "REAL AFFILIATE PRODUCTS (mark as ad!):\n";
            foreach ($r['affiliates'] as $a) {
                $out .= "- \"" . $a->name . "\"\n";
                $url = self::affiliateUrl($a);
                if ($url !== '') $out .= "  Link: {$url}\n";
            }
            $out .= "If you recommend an affiliate product: use EXACTLY the link above and mark it as\n"
                  . "an ad. Only ever name a product TOGETHER with its link. Max one per post.\n\n";
        }
        $out .= "FORBIDDEN phrases: \"download my checklist\", \"my template\", \"DM me for the PDF\",\n"
              . "\"link in bio\". ALSO FORBIDDEN: any placeholder instead of a real link, e.g.\n"
              . "\"[link to course]\", \"[Link]\", \"(link)\", \"[click here]\", \"-> [Link]\", \"{link}\".\n"
              . "Use exactly one of the real links above, or no link/CTA at all.\n";

        // v1.4: append link-format rule
        $out .= self::linkFormatRuleEN();
        return $out;
    }

    private static function emptyLibraryBlock(bool $isDE): string
    {
        if ($isDE) {
            return "\n\n## ANTI-HALLUZINATIONS-REGEL (PFLICHT)\n"
                 . "Es gibt derzeit KEINE freigegebenen Downloads, Kurse oder Affiliate-Produkte in\n"
                 . "dieser Community. Erfinde NIEMALS Templates, Checklisten, PDFs, Vorlagen,\n"
                 . "Bonusmaterial oder \"meine kostenlose Anleitung\".\n"
                 . "Erwaehne KEINEN Kurs, KEIN Produkt und KEINEN Markennamen — es existiert nichts\n"
                 . "davon. Erfinde insbesondere keine Kursnamen wie \"...-Masterclass\".\n"
                 . "Schreibe ausschliesslich reinen Wissens-/Erfahrungs-Content OHNE Link,\n"
                 . "OHNE CTA auf ein Asset und OHNE Phrasen wie \"Link im Profil\" oder \"DM mir\".\n"
                 . "VERBOTEN sind auch Platzhalter wie \"[Link zum Kurs]\", \"[Link]\", \"(Link)\" oder\n"
                 . "\"[hier klicken]\" — schreibe gar keinen Link und keinen Klick-CTA.\n";
        }
        return "\n\n## ANTI-HALLUCINATION RULE (MANDATORY)\n"
             . "There are currently NO published downloads, courses or affiliate products in this\n"
             . "community. NEVER invent templates, checklists, PDFs, bonus material or \"my free\n"
             . "guide\". Do NOT mention any course, product or brand name — none exist (no invented\n"
             . "\"...Masterclass\" either). Write pure knowledge/experience content only \u{2014} no link,\n"
             . "no asset CTA, no \"link in bio\"/\"DM me\", and no placeholders like \"[link to course]\".\n";
    }
}
