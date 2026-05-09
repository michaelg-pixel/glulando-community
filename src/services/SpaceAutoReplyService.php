<?php
/**
 * glulando.de — Space Auto-Reply Service v3.3
 * v3.3 (2026-05-09):
 *      + Depth-Request-Detection: bei "wie/schritte/anleitung/X steps/erklaer mir"
 *        antwortet Coach-AI strukturiert (3-5 Schritte, max 1500 Zeichen, max_tokens 900).
 *        Vorher kam bei "kannst du mir 10 steps geben?" eine 1-Satz-Antwort, weil
 *        REPLY_STYLES random (z.B. emoji_react = 5-15 Woerter) gepickt wurde.
 *      + Random-Style nur bei NICHT-Tiefen-Fragen.
 *      + Zusaetzlicher Push fuer Plain-Text (kein Markdown, da Frontend nichts rendert).
 * v3.2 (2026-05-09):
 *      - Wenn Produkt im Prompt ist: MAX_REPLY_CHARS 280->600, max_tokens 220->450.
 *      - Neue Methode ensureAdvertLabel() haengt automatisch " (Werbung)" hinter Links.
 *      - getBestMatch erhaelt jetzt $item->post_id fuer Trust-Buildup-Check.
 * v3.1: + AiComplianceTextRules::block() im System-Prompt (EU KI-VO Art. 50 + UWG).
 * v3.0: Lite-Mode — KI antwortet auch auf Preis-/Empfehlungs-Fragen (OfferContextHelper).
 * v2.9: + 'smart'-Mode (Fragen + Hilfegesuche).
 * v2.8: getAdminUser-Fallback auf tenants.owner_user_id.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class SpaceAutoReplyService
{
    private Database $db;
    private AiService $ai;

    private const MAX_REPLY_CHARS = 280;
    private const MAX_REPLY_CHARS_WITH_PRODUCT = 600;
    private const MAX_REPLY_CHARS_DEPTH = 1500; // v3.3

    private const REPLY_STYLES = [
        'zustimmung'        => 'Stimme kurz zu oder teile eine aehnliche Erfahrung. 1 Satz reicht.',
        'gegenfrage'        => 'Stelle eine kurze Gegenfrage die zum Nachdenken anregt. Nur die Frage.',
        'tipp'              => 'Gib genau EINEN konkreten Tipp. Kein Aufzaehlen.',
        'persoenlich'       => 'Teile eine kurze persoenliche Anekdote. 1-2 Saetze.',
        'emoji_react'       => 'Reagiere sehr kurz (5-15 Woerter). Wie WhatsApp.',
        'inhaltlich'        => 'Geh auf einen Punkt ein und ergaenze etwas Neues. Max 2 Saetze.',
        'direkte_ansprache' => 'Sprich den Autor direkt mit @AUTHOR_NAME an und bezieh dich auf seinen Kommentar. Wie "@max guter Punkt!" oder "@lisa probier mal X". Immer mit @ anfangen.',
    ];

    public function __construct() { $this->db = Database::getInstance(); $this->ai = new AiService(); }

    public function handleNewPost(int $postId, int $webappId, int $authorId): bool
    {
        try {
            $post = $this->db->queryOne("SELECT id, space_id, content FROM posts WHERE id = ? AND webapp_id = ?", [$postId, $webappId]);
            if (!$post || empty($post->content)) return false;
            $author = $this->db->queryOne("SELECT role FROM users WHERE id = ?", [$authorId]);
            if (in_array($author->role ?? '', ['admin', 'superadmin'])) return false;

            if ($post->space_id) {
                $config = SpaceAiConfigService::getConfig($webappId, $postId);
                $delayMin = max(1, (int)($config->auto_reply_delay_minutes ?? 2));
            } else {
                $cfg = $this->db->queryOne("SELECT enabled, auto_reply_mode FROM community_ai_config WHERE webapp_id = ?", [$webappId]);
                if (!$cfg) return false;
                $config = (object)[
                    'enabled' => (bool)$cfg->enabled,
                    'auto_reply_mode' => $cfg->auto_reply_mode ?? 'smart',
                ];
                $delayMin = 2;
            }

            if (!$config->enabled || $config->auto_reply_mode === 'off') return false;
            $reason = $this->checkTrigger($config->auto_reply_mode, $post->content);
            if (!$reason) return false;

            $this->db->insert(
                "INSERT INTO comment_auto_reply_queue (webapp_id, comment_id, post_id, user_id, trigger_reason, source_type, status, process_after, created_at) VALUES (?, 0, ?, ?, ?, 'post', 'pending', DATE_ADD(NOW(), INTERVAL ? MINUTE), NOW())",
                [$webappId, $postId, $authorId, $reason, $delayMin]
            );
            return true;
        } catch (\Throwable $e) {
            error_log("SpaceAutoReply::handleNewPost: " . $e->getMessage());
            return false;
        }
    }

    public function processQueue(int $limit = 5): int
    {
        $pending = $this->db->query(
            "SELECT * FROM comment_auto_reply_queue WHERE status = 'pending' AND source_type = 'post' AND (process_after IS NULL OR process_after <= NOW()) ORDER BY created_at ASC LIMIT ?",
            [$limit]
        );
        $processed = 0;
        foreach ($pending as $item) {
            $affected = $this->db->execute("UPDATE comment_auto_reply_queue SET status = 'processing' WHERE id = ? AND status = 'pending'", [$item->id]);
            if (!$affected) continue;

            if (SalesSignalDetector::isHandled((int)$item->webapp_id, (int)$item->post_id, $item->comment_id ? (int)$item->comment_id : null)) {
                $this->db->execute("UPDATE comment_auto_reply_queue SET status = 'skipped', processed_at = NOW() WHERE id = ?", [$item->id]);
                continue;
            }

            try {
                $result = $this->executeReply($item);
                $status = $result ? 'done' : 'skipped';
            } catch (\Throwable $e) {
                error_log("SpaceAutoReply queue #{$item->id}: " . $e->getMessage());
                $status = 'failed';
            }
            $this->db->execute("UPDATE comment_auto_reply_queue SET status = ?, processed_at = NOW() WHERE id = ?", [$status, $item->id]);
            if ($status === 'done') $processed++;
        }
        return $processed;
    }

    private function executeReply(object $item): bool
    {
        $post = $this->db->queryOne("SELECT id, space_id, content FROM posts WHERE id = ? AND webapp_id = ?", [$item->post_id, $item->webapp_id]);
        if (!$post) return false;
        $content = $post->content;
        $authorName = '';
        $authorUser = $this->db->queryOne("SELECT first_name, name FROM users WHERE id = ?", [$item->user_id]);
        if ($authorUser) $authorName = $authorUser->first_name ?: $authorUser->name ?: '';

        if ($item->source_type === 'comment' && $item->comment_id) {
            $comment = $this->db->queryOne("SELECT content, display_name_override, fake_member_id FROM comments WHERE id = ?", [$item->comment_id]);
            if (!$comment) return false;
            $content = $comment->content ?: $post->content;
            if (!empty($comment->display_name_override)) $authorName = $comment->display_name_override;
        }
        if (empty($content)) return false;
        $adminUser = $this->getAdminUser($item->webapp_id);
        if (!$adminUser) {
            error_log("[SpaceAutoReply] No admin user found for wid={$item->webapp_id}");
            return false;
        }

        if ($post->space_id) {
            $config = SpaceAiConfigService::getConfig($item->webapp_id, $item->post_id);
            $space = $this->db->queryOne("SELECT name, description FROM community_spaces WHERE id = ?", [$post->space_id]);
        } else {
            $cfg = $this->db->queryOne("SELECT * FROM community_ai_config WHERE webapp_id = ?", [$item->webapp_id]);
            if (!$cfg || !$cfg->enabled) return false;
            $config = (object)[
                'enabled' => (bool)$cfg->enabled, 'auto_reply_mode' => $cfg->auto_reply_mode ?? 'smart',
                'comment_style' => $cfg->comment_style ?? 'freundlich, hilfsbereit',
                'comment_prompt' => $cfg->comment_prompt ?? '', 'use_rag' => (bool)($cfg->use_rag ?? true),
                'rag_collection' => null, 'ai_persona_name' => null, 'recommend_products' => (bool)($cfg->recommend_products ?? true),
            ];
            $space = null;
        }

        $genResult = $this->generateReply($content, $config, $space, (int)$item->webapp_id, (int)$item->user_id, $authorName, (int)$item->post_id);
        if (!$genResult || empty($genResult['reply'])) return false;
        $reply   = $genResult['reply'];
        $product = $genResult['product'] ?? null;

        $commentId = 0;
        if ($item->source_type === 'comment' && $item->comment_id) {
            $commentId = $this->db->insert(
                "INSERT INTO comments (post_id, user_id, parent_id, content, is_ai_reply, created_at) VALUES (?, ?, ?, ?, 1, NOW())",
                [$item->post_id, $adminUser->id, $item->comment_id, $reply]
            );
        } else {
            $commentId = $this->db->insert(
                "INSERT INTO comments (post_id, user_id, content, is_ai_reply, created_at) VALUES (?, ?, ?, 1, NOW())",
                [$item->post_id, $adminUser->id, $reply]
            );
        }
        $this->db->execute("UPDATE posts SET comments_count = comments_count + 1, last_activity_at = NOW() WHERE id = ?", [$item->post_id]);

        if ($product && $this->replyContainsProduct($reply, $product)) {
            try {
                (new ProductRecommendationService())->trackRecommendationShown(
                    (int)$item->webapp_id, (int)$item->user_id, (int)$product['id'], (float)($product['relevance'] ?? 0)
                );
            } catch (\Throwable $e) { error_log('[SpaceAutoReply] Product-Tracking: ' . $e->getMessage()); }
        }

        if ($commentId) {
            $coachName = $adminUser->name ?? 'Coach';
            try { (new CommentNotificationService())->notify($item->post_id, $commentId, $coachName, (int)$adminUser->id); } catch (\Throwable $e) {}
        }
        return true;
    }

    private function checkTrigger(string $mode, string $content): ?string
    {
        return ReplyTriggerHelper::getReason($mode, $content);
    }

    /**
     * v3.3: erkennt Tiefen-/How-to-Fragen die eine strukturierte Antwort verlangen.
     */
    private function isDepthRequest(string $content): bool
    {
        $c = mb_strtolower($content);
        // Frage nach Schritten/Anleitung/Vorgehen
        if (preg_match('/\b(\d{1,2})\s*(schritte|steps|tipps|punkte)\b/u', $c)) return true;
        if (preg_match('/(schritt[\s-]?fuer[\s-]?schritt|step[\s-]?by[\s-]?step)/u', $c)) return true;
        if (preg_match('/(anleitung|guide|tutorial|wie\s+gehe?\s+ich\s+vor|wie\s+fang|wie\s+sollte\s+ich|wie\s+kann\s+ich|how\s+do\s+i)/u', $c)) return true;
        if (preg_match('/(erklaer\w*\s+mir|kannst\s+du\s+mir.*(geben|zeigen|erklaer))/u', $c)) return true;
        if (preg_match('/(action\s?plan|aktionsplan|roadmap|vorgehen|vorgehensweise)/u', $c)) return true;
        return false;
    }

    /**
     * v3.3: + Depth-Mode (1500 Zeichen, festes Step-by-Step Format)
     * v3.2: + dynamische Limits abhaengig von Produkt-Praesenz; + ensureAdvertLabel
     * v3.1: + AiComplianceTextRules am Prompt-Ende.
     * @return array{reply:string,product:?array}|null
     */
    private function generateReply(string $content, object $config, ?object $space, int $webappId, int $authorId = 0, string $authorName = '', int $postId = 0): ?array
    {
        $spaceName = $space->name ?? 'Community';
        $spaceDesc = $space->description ?? '';
        $personaName = $config->ai_persona_name ?? null;
        if (!$personaName) {
            $personaUser = $this->getAdminUser($webappId);
            $personaName = $personaUser ? ($personaUser->first_name ?? $personaUser->name ?? 'Coach') : 'Coach';
        }

        $style = $config->comment_style ?? 'freundlich, hilfsbereit, motivierend';
        $customPrompt = $config->comment_prompt ?? '';
        $modeInstruction = match ($config->auto_reply_mode) {
            'questions' => 'Antworte NUR bei echten Fragen. Bei reinen Aussagen: [NO_REPLY]',
            'smart'     => 'Antworte bei Fragen ODER erkennbaren Hilfegesuchen / Problemen. Bei reinen Zustimmungen oder Erfolgsmeldungen: [NO_REPLY]',
            'all'       => 'Antworte auf jeden Beitrag.',
            'tagged'    => 'Antworte NUR wenn @ki/@bot enthalten. Sonst: [NO_REPLY]',
            default     => '[NO_REPLY]',
        };

        // v3.3: Depth-Detection bestimmt Format/Limits
        $isDepth = $this->isDepthRequest($content);

        if ($isDepth) {
            $firstName = $authorName ? explode(' ', trim($authorName))[0] : '';
            $askLine = $firstName ? "@{$firstName} " : '';
            $styleInstruction = "Strukturierte Step-by-Step-Antwort. Format:"
                . "\n- 1 kurzer Einstieg (max 1 Satz, beginne mit '{$askLine}')"
                . "\n- 3-5 nummerierte Schritte. Schreibe sie als '1. Titel: Beschreibung...' (NICHT mit '**' oder Markdown)"
                . "\n- Pro Schritt 1-2 Saetze, konkret, mit Tools/Zahlen wenn moeglich."
                . "\n- 1 Abschluss-Satz mit Frage oder Motivation."
                . "\n- Absaetze durch Leerzeilen trennen."
                . "\n- KEIN **fett**, KEIN ## Header, KEIN * Bullet (Frontend rendert KEIN Markdown).";
        } else {
            $styleKeys = array_keys(self::REPLY_STYLES);
            $chosenKey = $styleKeys[array_rand($styleKeys)];
            $styleInstruction = self::REPLY_STYLES[$chosenKey];
            if ($authorName) {
                $firstName = explode(' ', trim($authorName))[0];
                $styleInstruction = str_replace('AUTHOR_NAME', $firstName, $styleInstruction);
            } else {
                if ($chosenKey === 'direkte_ansprache') $styleInstruction = self::REPLY_STYLES['inhaltlich'];
            }
        }

        // Produkt zuerst pruefen, damit das richtige Char-Limit gesetzt werden kann.
        $product = null;
        if ($authorId > 0 && !empty($config->recommend_products)) {
            try {
                $rec = new ProductRecommendationService();
                $product = $rec->getBestMatch($webappId, $authorId, $content, $postId > 0 ? $postId : null);
            } catch (\Throwable $e) { error_log('[SpaceAutoReply] Product-Match: ' . $e->getMessage()); }
        }

        if ($isDepth) {
            $maxChars  = self::MAX_REPLY_CHARS_DEPTH;
            $maxTokens = 900;
        } elseif ($product) {
            $maxChars  = self::MAX_REPLY_CHARS_WITH_PRODUCT;
            $maxTokens = 450;
        } else {
            $maxChars  = self::MAX_REPLY_CHARS;
            $maxTokens = 220;
        }

        $sys = "Du bist '{$personaName}' in der Community '{$spaceName}'. Stil: {$style}";
        if ($spaceDesc) $sys .= " | Thema: {$spaceDesc}";
        if ($customPrompt) $sys .= "\nAdmin-Vorgabe: {$customPrompt}";
        $sys .= "\n\n{$modeInstruction}\n\nDEINE AUFGABE: {$styleInstruction}";
        $sys .= "\n\nSTRIKTE REGELN:\n- MAX {$maxChars} Zeichen.";
        $sys .= "\n- ZWINGEND: Antwort MUSS vollstaendig abgeschlossen sein (Link inkl. \" (Werbung)\" passt rein).";
        $sys .= "\n- KEIN Markdown (kein **, kein ##, kein * Bullet). Reiner Text.";
        if (!$isDepth) $sys .= "\n- Max 1 Emoji. Wie WhatsApp.";
        $sys .= "\n- Du DARFST und SOLLST passende Angebote aus der ANGEBOTSLISTE (siehe weiter unten) mit Preis und Link nennen, wenn der Member nach einer Empfehlung oder einem Preis fragt.";
        $sys .= "\n- Erfinde NIE Produkte, Preise oder Links die NICHT in der Angebotsliste stehen.";
        $sys .= "\n- Wenn du einen Link nennst: IMMER vollstaendigen URL ausschreiben + direkt dahinter \" (Werbung)\".";

        if (!$isDepth) {
            $sys .= "\n\nBEISPIELE:\n- \"Guter Punkt! Bei mir hats geholfen, erstmal klein anzufangen.\"";
            $sys .= "\n- \"Spannend \xF0\x9F\x91\x80 Welche Nische hast du dir ausgeguckt?\"";
            if ($authorName) {
                $fn = explode(' ', trim($authorName))[0];
                $sys .= "\n- \"@{$fn} das kenn ich, die ersten Monate waren bei mir auch wild.\"";
            }
        }

        $sys .= $this->buildReferralHint($webappId, $authorId);

        try { $sys .= OfferContextHelper::getOfferBlock($webappId); } catch (\Throwable $e) {}

        $sys .= GlulandoKnowledgeBase::getGlobalGuardBlock();

        try { $sys .= AiComplianceTextRules::block('coach', $personaName, true); } catch (\Throwable $e) {}

        if ($config->use_rag ?? false) {
            try {
                $rag = new RagService();
                $collection = $config->rag_collection ?? null;
                $chunks = $collection ? $rag->retrieve($webappId, $content, $collection) : $rag->retrieve($webappId, $content);
                if (!empty($chunks)) $sys .= "\n\n---\nWissen (nur wenn relevant):\n" . $rag->buildContextBlock($chunks);
            } catch (\Throwable $e) {}
        }

        if ($product) {
            try {
                $rec = new ProductRecommendationService();
                $sys .= "\n\n---\n" . $rec->getRecommendationPromptBlock($product);
            } catch (\Throwable $e) {}
        }

        $model = $this->ai->resolveModel($webappId, 'coaching');
        $temp  = $isDepth ? 0.7 : 0.9;
        $result = $this->ai->chat($sys, [['role' => 'user', 'content' => $content]], $model, $webappId, $temp, $maxTokens);
        $reply = trim($result['content'] ?? '');
        if (empty($reply) || str_contains($reply, '[NO_REPLY]')) return null;

        $reply = $this->stripMarkdown($reply);
        $reply = $this->ensureAdvertLabel($reply);

        return ['reply' => $this->enforceCharLimit($reply, $maxChars), 'product' => $product];
    }

    /**
     * v3.3: Markdown raus — Frontend rendert nur Plain-Text.
     */
    private function stripMarkdown(string $text): string
    {
        $text = preg_replace('/\*\*(.+?)\*\*/s', '$1', $text);
        $text = preg_replace('/__(.+?)__/s', '$1', $text);
        $text = preg_replace('/(?<!\*)\*(?!\*)(.+?)(?<!\*)\*(?!\*)/s', '$1', $text);
        $text = preg_replace('/^#+\s+/m', '', $text);
        $text = preg_replace('/^[\*\-]\s+/m', '- ', $text);
        $text = preg_replace('/\[([^\]]+)\]\(([^)]+)\)/', '$1: $2', $text);
        return $text;
    }

    /**
     * v3.2: Findet alle Links und stellt sicher dass " (Werbung)" direkt dahinter steht.
     */
    private function ensureAdvertLabel(string $text): string
    {
        return preg_replace_callback(
            '#(https?://[^\s<>"\']+)#u',
            function ($m) use ($text) {
                $url = rtrim($m[1], '.,;:!?)');
                $trailing = substr($m[1], strlen($url));
                $pos = mb_strpos($text, $m[1]);
                if ($pos === false) return $m[1] . ' (Werbung)';
                $after = mb_substr($text, $pos + mb_strlen($m[1]), 25);
                if (preg_match('/^\s*\((?:Werbung|Anzeige|Ad)\)/iu', $after)) {
                    return $m[1];
                }
                return $url . $trailing . ' (Werbung)';
            },
            $text
        );
    }

    private function replyContainsProduct(string $reply, array $product): bool
    {
        $hay = mb_strtolower($reply);
        $name = mb_strtolower($product['name'] ?? '');
        if ($name && mb_strlen($name) >= 4 && mb_strpos($hay, $name) !== false) return true;
        $url = $product['url'] ?? '';
        if ($url) {
            $host = parse_url($url, PHP_URL_HOST) ?: '';
            if ($host && mb_strpos($hay, mb_strtolower($host)) !== false) return true;
        }
        return false;
    }

    private function enforceCharLimit(string $text, int $max = self::MAX_REPLY_CHARS): string
    {
        if (mb_strlen($text) <= $max) return $text;
        $cut = mb_substr($text, 0, $max);
        $lastDot = max((int)mb_strrpos($cut, '.'), (int)mb_strrpos($cut, '!'), (int)mb_strrpos($cut, '?'));
        return $lastDot > 50 ? mb_substr($cut, 0, $lastDot + 1) : $cut;
    }

    private function buildReferralHint(int $webappId, int $authorId): string
    {
        if (!$authorId) return '';
        $rs = $this->db->query("SELECT reward_credits, reward_xp FROM referral_settings WHERE webapp_id = ? AND enabled = 1", [$webappId]);
        if (empty($rs)) return '';
        $isAffiliate = $this->db->query("SELECT 1 FROM affiliates WHERE user_id = ? AND webapp_id = ? AND status = 'active'", [$authorId, $webappId]);
        $credits = (int)$rs[0]->reward_credits; $xp = (int)$rs[0]->reward_xp;
        if (!empty($isAffiliate)) return "\n\nEMPFEHLUNGSPROGRAMM: Member nimmt teil.";
        return "\n\nEMPFEHLUNGSPROGRAMM: Vorhanden ({$credits} Credits + {$xp} XP). Bei positiven Posts dezent erwaehnen.";
    }

    private function getAdminUser(int $webappId): ?object
    {
        $admin = $this->db->queryOne(
            "SELECT u.id, u.name, u.first_name, u.avatar_url
             FROM users u JOIN webapps w ON w.tenant_id = u.tenant_id
             WHERE w.id = ? AND u.role IN ('admin','superadmin') LIMIT 1",
            [$webappId]
        );
        if ($admin) return $admin;

        return $this->db->queryOne(
            "SELECT u.id, u.name, u.first_name, u.avatar_url
             FROM users u JOIN tenants t ON t.owner_user_id = u.id
             JOIN webapps w ON w.tenant_id = t.id
             WHERE w.id = ? LIMIT 1",
            [$webappId]
        );
    }
}
