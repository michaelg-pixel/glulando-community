<?php
/**
 * glulando.de - AutoPostPromptBuilder v1.0
 *
 * Baut den System-Prompt fuer Community-Auto-Posts. Ausgelagert aus
 * CommunityAutoPostController v9.7 (Datei war ueber 600 Zeilen).
 * Verhalten unveraendert - reine Struktur-Trennung.
 */
namespace Glulando\Services;

use Glulando\Core\Database;

class AutoPostPromptBuilder
{
    private static array $CAMPAIGNS = [
        'mixed'         => 'Abwechslungsreicher Mix: Tips, Fragen, Motivation, Erfahrungen.',
        'value_8020'    => 'VERKAUFSKAMPAGNE 80/20: 80% Mehrwert, 20% sanfte Produktempfehlungen.',
        'launch'        => 'LAUNCH-KAMPAGNE: Teaser, Reveal, Social Proof, Last-Call.',
        'storytelling'  => 'STORYTELLING-SERIE: Persoenliche Geschichten und Transformationen.',
        'expert_series' => 'EXPERT-SERIE: Deep-Dive Wissen, Grundlagen bis Profi-Tipps.',
        'engagement'    => 'ENGAGEMENT-BOOST: Fragen, Umfragen, Diskussionen - maximale Interaktion.',
        'onboarding'    => 'WILLKOMMENS-KAMPAGNE: Neue Mitglieder abholen und integrieren.',
    ];

    public static function campaignKeys(): array { return array_keys(self::$CAMPAIGNS); }

    public static function build(Database $db, int $wid, ?object $cfg, string $topic, int $sourceId, ?array $author): string
    {
        $campaign = $cfg->autopost_campaign_type ?? 'mixed';
        $tone     = trim($cfg->autopost_tone ?? '') ?: 'motivierend und locker';
        $topics   = trim($topic ?: ($cfg->autopost_topics ?? '')) ?: 'allgemeine Community-Themen';
        $campDesc = self::$CAMPAIGNS[$campaign] ?? self::$CAMPAIGNS['mixed'];

        $coachName = self::coachName($db, $wid);
        $meta = $db->queryOne("SELECT niche, name FROM webapps WHERE id = ? LIMIT 1", [$wid]);
        $niche = trim((string)($meta->niche ?? ''));
        $communityName = trim((string)($meta->name ?? '')) ?: 'die Community';

        $authorName = $author['name'] ?? $coachName;
        $authorRole = $author ? 'erfahrenes Mitglied dieser Community' : 'Coach dieser Community';

        $useCourses     = (int)($cfg->autopost_use_courses ?? 0) && AiSellingComplianceGuard::canReferenceOwnProducts($wid) ? 1 : 0;
        $useProducts    = (int)($cfg->autopost_use_products ?? 0) && AiSellingComplianceGuard::canReferenceOwnProducts($wid) ? 1 : 0;
        $allowAffiliate = (int)($cfg->autopost_allow_affiliate ?? 0) && AiSellingComplianceGuard::canEnrichWithAffiliate($wid) ? 1 : 0;
        $allowPolls     = (int)($cfg->autopost_allow_polls ?? 0);
        $allowChall     = (int)($cfg->autopost_allow_challenges ?? 0);

        $courseBlock    = ($useCourses || $useProducts) ? self::courseBlock($db, $wid, (bool)$useCourses, (bool)$useProducts) : '';
        $affiliateBlock = $allowAffiliate ? self::affiliateBlock($db, $wid) : '';
        $pollInsight    = $allowPolls ? self::pollInsightBlock($db, $wid) : '';

        $sourcePinned = false;
        if ($sourceId > 0) {
            $ragBlock = self::ragBlockFromSource($wid, $sourceId);
            if ($ragBlock !== '') $sourcePinned = true;
        } else {
            $ragBlock = self::ragBlock($wid, $topics !== 'allgemeine Community-Themen' ? $topics : $niche);
        }

        try { $varietyBlock = PostVarietyGuard::promptBlock($wid); }
        catch (\Throwable $e) { $varietyBlock = ''; }

        $sys = "Du bist {$authorName}, {$authorRole} in \"{$communityName}\". Schreibe einen authentischen Community-Post auf Deutsch.";
        if ($niche !== '') {
            $sys .= "\n\nNISCHE (VERBINDLICH): Diese Community dreht sich ausschliesslich um \"{$niche}\". JEDER Post MUSS thematisch in diese Nische passen. Schreibe NIEMALS ueber fremde Themen (z.B. Geld verdienen, Affiliate-Marketing, KI-Tools), es sei denn, sie sind ein echter, natuerlicher Teil dieser Nische.";
        }
        $sys .= "\n\nKAMPAGNEN-MODUS: {$campDesc}";
        $sys .= "\nTONALITAET: {$tone}";
        $sys .= "\nTHEMA: {$topics}";
        if ($courseBlock)    $sys .= "\n\n{$courseBlock}";
        if ($affiliateBlock) $sys .= "\n\n{$affiliateBlock}";
        if ($pollInsight)    $sys .= "\n\n{$pollInsight}";
        if ($ragBlock)       $sys .= "\n\n{$ragBlock}";
        if ($varietyBlock)   $sys .= "\n\n{$varietyBlock}";
        if ($sourcePinned) {
            $sys .= "\n\nWICHTIG: Dieser Post soll INHALTLICH auf der oben stehenden Wissensbasis basieren. Greife die konkreten Aussagen, Fakten und Tipps daraus auf und mache daraus einen eigenstaendigen Community-Post. Erfinde nichts dazu, das der Wissensbasis widerspricht.";
        }
        $sys .= "\n\nREGELN: 850-1200 Zeichen (ca. 130-170 Woerter) - substanziell, kein Mini-Snippet. Max 2 Emojis. Duzen. NUR Post-Text, keine Ueberschrift, kein Label, keine Markdown-Sterne.";
        $sys .= "\n\nFORMAT (PFLICHT - wirkt wie ein echter Social-Media-Post):";
        $sys .= "\n0. ERSTE ZEILE: THEMA:kurz-slug (siehe Anti-Wiederholung), dann Leerzeile.";
        $sys .= "\n1. HOOK: Starte mit 1 kurzem Satz nach dem vorgegebenen HOOK-STIL.";
        $sys .= "\n2. LEERZEILE (\\n\\n).";
        $sys .= "\n3. HAUPTTEIL: 2-3 Absaetze. Liefere mindestens EINEN konkreten, umsetzbaren Tipp oder Schritt - etwas das der Leser direkt anwenden kann, kein reines Motivations-Geschwafel. Max 3 Saetze pro Absatz, trenne Absaetze mit \\n\\n.";
        $sys .= "\n4. LEERZEILE (\\n\\n).";
        $sys .= "\n5. ABSCHLUSS: Frage an die Community ODER kurzer CTA - auf eigener Zeile.";
        $sys .= "\nKein einziger Block-Text. Lieber kurze Saetze und Atempausen.";
        if ($courseBlock) {
            $sys .= "\n\nWenn du einen Kurs/Produkt empfiehlst, baue den EXAKTEN Link natuerlich in den Text ein. Nicht jeder Post muss empfehlen.";
            $sys .= "\nBei JEDEM Link den du in den Text schreibst: direkt dahinter \" (Werbung)\" anfuegen.";
            $sys .= "\nSchreibe am ENDE: KURS_ID:123 (oder KURS_ID:0)";
        }
        if ($affiliateBlock) {
            $sys .= "\n\nAFFILIATE-EMPFEHLUNG: Wenn ein Affiliate-Produkt zum Post-Thema passt, erwaehne es natuerlich. Sei ehrlich - nicht jeder Post braucht eine Empfehlung. Bei Aktionen (\xF0\x9F\x94\xA5) leicht bevorzugen, bei Featured-Produkten (\xE2\xAD\x90) STARK bevorzugen.";
            $sys .= "\nWICHTIG: Schreibe KEINEN Link in den Text! Der Klick-Button mit Link erscheint AUTOMATISCH unter dem Post. Erwaehne das Produkt nur namentlich.";
            $sys .= "\nAm ENDE schreiben: AFFILIATE_ID:123|BUTTON:KurzLabel";
            $sys .= "\nLabel max. 22 Zeichen. Wenn keine Empfehlung passt: AFFILIATE_ID:0|BUTTON:0";
        }
        if ($allowPolls) {
            $sys .= "\n\nUMFRAGEN ERLAUBT: Du darfst gelegentlich (max. 1 von 4 Posts) eine Umfrage einbauen. Format am ENDE des Posts:\nPOLL:Frage hier?|Option 1|Option 2|Option 3";
            $sys .= "\nMax 4 Optionen. Wenn keine Umfrage: POLL:0";
        }
        if ($allowChall) {
            $cw = (int)($cfg->autopost_challenge_credits ?? 5);
            $sys .= "\n\nCHALLENGES ERLAUBT: Du darfst gelegentlich (max. 1 von 5 Posts) eine Mini-Challenge erstellen.";
            $sys .= "\nFordere zur Teilnahme im Kommentarbereich auf. Sieger erhalten {$cw} Punkte, Deadline 5 Tage.";
            $sys .= "\nAm ENDE schreiben: CHALLENGE:1 (oder CHALLENGE:0 wenn keine)";
        }

        try { $sys .= AntiHallucinationGuard::block($wid, true); } catch (\Throwable $e) {}
        try { $sys .= AiComplianceTextRules::block('auto_post', $authorName, true); } catch (\Throwable $e) {}

        return $sys;
    }

    private static function coachName(Database $db, int $wid): string
    {
        $row = $db->queryOne(
            "SELECT u.name, u.first_name FROM users u
             JOIN tenants t ON t.owner_user_id = u.id
             JOIN webapps w ON w.tenant_id = t.id
             WHERE w.id = ? LIMIT 1", [$wid]
        );
        if (!$row) {
            $row = $db->queryOne(
                "SELECT u.name, u.first_name FROM users u JOIN webapps w ON w.tenant_id = u.tenant_id
                 WHERE w.id = ? AND u.role = 'admin' LIMIT 1", [$wid]
            );
        }
        return trim(($row->first_name ?? '') ?: ($row->name ?? 'Coach'));
    }

    private static function courseBlock(Database $db, int $wid, bool $courses, bool $products): string
    {
        $lines = [];
        $tn = $db->queryOne("SELECT subdomain FROM tenants WHERE id = (SELECT tenant_id FROM webapps WHERE id = ?)", [$wid]);
        $base = "https://" . ($tn->subdomain ?? 'app') . ".glulando.de";

        if ($courses) {
            $rows = $db->query(
                "SELECT c.id, c.title, c.description, c.price,
                        pc.purchase_url, pc.price_eur, pc.ai_pitch_hint
                 FROM courses c
                 LEFT JOIN product_catalog pc ON pc.ref_course_id = c.id AND pc.webapp_id = c.webapp_id AND pc.active = 1
                 WHERE c.webapp_id = ? AND c.status = 'published' ORDER BY RAND() LIMIT 3", [$wid]
            );
            if ($rows) {
                $lines[] = "VERFUEGBARE KURSE (empfiehl max. 1 pro Post):";
                foreach ($rows as $r) {
                    $url = $r->purchase_url ?: "{$base}/courses/{$r->id}";
                    $price = (float)($r->price_eur ?: $r->price ?: 0);
                    $ps = $price > 0 ? number_format($price, 0, ',', '.') . ' EUR' : 'kostenlos';
                    $lines[] = "- [ID:{$r->id}] \"{$r->title}\" ({$ps}) - " . mb_substr($r->description ?? '', 0, 100);
                    $lines[] = "  Link: {$url}";
                    if ($r->ai_pitch_hint) $lines[] = "  Pitch-Tipp: " . mb_substr($r->ai_pitch_hint, 0, 120);
                }
            }
        }
        if ($products) {
            $rows = $db->query(
                "SELECT name, description, price_eur, purchase_url
                 FROM product_catalog
                 WHERE webapp_id = ? AND active = 1 AND ref_course_id IS NULL ORDER BY RAND() LIMIT 2", [$wid]
            );
            if ($rows) {
                $lines[] = "\nVERFUEGBARE PRODUKTE:";
                foreach ($rows as $r) {
                    $ps = $r->price_eur ? number_format((float)$r->price_eur, 0, ',', '.') . ' EUR' : '';
                    $lines[] = "- \"{$r->name}\" {$ps}" . ($r->purchase_url ? " - Link: {$r->purchase_url}" : '');
                }
            }
        }
        return empty($lines) ? '' : implode("\n", $lines);
    }

    private static function affiliateBlock(Database $db, int $wid): string
    {
        $rows = $db->query(
            "SELECT id, name, ai_pitch_hint, price_eur, valid_until, featured_until
             FROM product_catalog
             WHERE webapp_id = ? AND category = 'affiliate' AND source = 'digistore24' AND active = 1
             ORDER BY
               (featured_until IS NOT NULL AND featured_until > NOW()) DESC,
               (valid_until    IS NOT NULL AND valid_until    > NOW()) DESC,
               priority DESC,
               RAND()
             LIMIT 5",
            [$wid]
        );
        if (empty($rows)) return '';
        $now = time();
        $lines = ['VERFUEGBARE AFFILIATE-PRODUKTE (max. 1 Empfehlung pro Post - nur wenn das Thema passt):'];
        foreach ($rows as $r) {
            $price = (float)($r->price_eur ?? 0);
            $ps = $price > 0 ? ' (' . number_format($price, 0, ',', '.') . ' EUR)' : '';
            $line = "- [ID:{$r->id}] \"{$r->name}\"{$ps}";
            if (!empty($r->ai_pitch_hint)) $line .= "\n  Wann empfehlen: " . mb_substr($r->ai_pitch_hint, 0, 200);
            if (!empty($r->featured_until) && ($ts = strtotime($r->featured_until)) && $ts > $now)
                $line .= "\n  \xE2\xAD\x90 DIESE WOCHE GEPUSHT - bei halbwegs passendem Thema STARK BEVORZUGEN!";
            if (!empty($r->valid_until) && ($ts = strtotime($r->valid_until)) && $ts > $now)
                $line .= "\n  \xF0\x9F\x94\xA5 AKTION endet " . date('d.m.Y H:i', $ts) . " - bei passendem Thema bevorzugen.";
            $lines[] = $line;
        }
        return implode("\n", $lines);
    }

    private static function pollInsightBlock(Database $db, int $wid): string
    {
        try {
            $rows = $db->query(
                "SELECT p.id, p.metadata,
                        (SELECT option_idx FROM post_poll_votes
                         WHERE post_id = p.id
                         GROUP BY option_idx ORDER BY COUNT(*) DESC LIMIT 1) AS top_opt,
                        (SELECT COUNT(*) FROM post_poll_votes WHERE post_id = p.id) AS total_votes
                 FROM posts p
                 WHERE p.webapp_id = ? AND p.is_ai_generated = 1
                   AND p.created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
                   AND JSON_EXTRACT(p.metadata, '$.poll') IS NOT NULL
                 ORDER BY p.created_at DESC LIMIT 6",
                [$wid]
            );
        } catch (\Throwable $e) {
            error_log("[AutoPost] PollInsight err: " . $e->getMessage());
            return '';
        }
        if (empty($rows)) return '';

        $insights = [];
        foreach ($rows as $r) {
            if ((int)$r->total_votes < 3) continue;
            $meta = is_string($r->metadata) ? json_decode($r->metadata, true) : (array)$r->metadata;
            $poll = $meta['poll'] ?? null;
            if (!$poll || empty($poll['question']) || empty($poll['options'])) continue;
            $opts = is_array($poll['options']) ? $poll['options'] : [];
            $topOption = $opts[(int)$r->top_opt] ?? null;
            if (!$topOption) continue;
            $insights[] = "- \"" . mb_substr((string)$poll['question'], 0, 80) . "\""
                        . " \u{2192} Mehrheit (" . (int)$r->total_votes . " Stimmen) w\u{00e4}hlte: \""
                        . mb_substr((string)$topOption, 0, 50) . "\"";
            if (count($insights) >= 3) break;
        }
        if (empty($insights)) return '';

        return "LETZTE COMMUNITY-UMFRAGEN (Mehrheits-Antworten der letzten 7 Tage):\n"
             . implode("\n", $insights)
             . "\nBeziehe dich gelegentlich darauf - z.B. \"Viele von euch sagten ...\", \""
             . "Eure letzte Umfrage hat gezeigt ...\". Nicht in jeden Post zwingen, nur wenn es thematisch passt.";
    }

    private static function ragBlock(int $wid, string $query): string
    {
        $query = trim($query);
        if ($query === '') return '';
        try {
            $rag = new RagService($wid);
            $chunks = $rag->retrieve($wid, mb_substr($query, 0, 300));
            if (empty($chunks)) return '';
            $block = $rag->buildContextBlock(array_slice($chunks, 0, 3));
            return $block !== ''
                ? $block . "\nNutze dieses Wissen wo es zum Thema passt - zitiere nicht woertlich, formuliere natuerlich."
                : '';
        } catch (\Throwable $e) {
            error_log("[AutoPost] RAG: " . $e->getMessage());
            return '';
        }
    }

    private static function ragBlockFromSource(int $wid, int $sourceId): string
    {
        try {
            $src = (new RagService($wid))->getSourceText($wid, $sourceId, 6000);
            if (!$src) return '';
            return "WISSENSBASIS (Auszug aus der Quelle \"{$src['title']}\"):\n" . $src['text'];
        } catch (\Throwable $e) {
            error_log("[AutoPost] RAG-Source: " . $e->getMessage());
            return '';
        }
    }
}
