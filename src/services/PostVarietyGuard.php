<?php
/**
 * glulando.de — PostVarietyGuard v1.4 (2026-08-06)
 *
 * v1.4 (2026-08-06): recent() schliesst userbezogene Posts aus
 *      (posts.visible_user_id IS NULL). Workshop-Funnel-Posts tragen
 *      is_ai_generated = 1 und existieren pro Teilnehmer einzeln — bei 500
 *      Leads waeren das hunderte nahezu identische Pitch-Texte in der
 *      Negativliste gewesen. Zwei Folgen, beide schwer:
 *        1) Der Aehnlichkeits-Guard haette danach fast jedes regulaere Thema
 *           als Duplikat verworfen (Wort-Overlap dauerhaft ueber Limit) —
 *           die Auto-Posts der Community waeren stillschweigend versiegt.
 *        2) Personalisierter Verkaufstext waere als Kontext in den Prompt
 *           OEFFENTLICHER Posts gewandert.
 *      Bewusst sqlPublicOnly() (ohne Bind): der Guard laeuft im Cron ohne
 *      User-Kontext, und Funnel-Posts sind fuer die Varianz-Bewertung der
 *      Community grundsaetzlich irrelevant.
 *
 * v1.3 (2026-07-26): Serien-Ausnahme. Bei laufendem Serien-Bogen
 *      (CampaignPhaseService::seriesActive() -> storytelling/launch ab Phase 2)
 *      werden isTopicBlocked() und die Aehnlichkeits-Heuristik in isDuplicate()
 *      ausgesetzt. Grund: eine Serie bleibt ABSICHTLICH beim selben Thema und
 *      denselben Personen — der Themen-Ledger haette jede Fortsetzung als
 *      Wiederholung verworfen. Der Schutz greift wieder voll, sobald ein neuer
 *      Bogen beginnt (Phase 1) oder eine Nicht-Serien-Kampagne laeuft.
 *      Die Floskel-Sperre (BANNED_HOOKS) bleibt IMMER aktiv.
 *
 * v1.2 (2026-07-26): + Kampagnen-Phase. promptBlock() haengt am Ende
 *      CampaignPhaseService::block($wid) an. Damit wird der Kampagnen-Modus
 *      aus /admin/community-autopost bei Modi mit Dramaturgie zu einer echten
 *      Sequenz statt einer einzelnen Prompt-Zeile. Bewusst hier eingehaengt:
 *      promptBlock() ist die EINE Stelle, durch die alle Auto-Post-Pfade
 *      laufen (Vorschau, Jetzt testen, Generieren, Cron) — so bleibt der
 *      grosse CommunityAutoPostController unangetastet.
 *
 * Verhindert Wiederholungen bei KI-Auto-Posts (gleiche Hook-Floskel,
 * gleiches Thema zweimal). Drei Schichten:
 *
 *  1) promptBlock()  — Negativliste der letzten Einstiege + belegte Themen,
 *     rotierender HOOK-STIL, Pflicht-Zeile "THEMA:slug" am Anfang.
 *  2) isTopicBlocked() — deterministischer Themen-Ledger
 *     (Tabelle autopost_topics_used, Cooldown 90 Tage, Fuzzy-Match auf
 *     Slug-Tokens). Belegt -> Post wird verworfen.
 *  3) isDuplicate()  — Heuristik als Fallback: Aehnlichkeit erster Satz
 *     + Wortprofil gegen die letzten Posts.
 *
 * Fail-silent: jeder Fehler -> '' / false / kein Claim. Der Post laeuft dann
 * exakt wie ohne diese Schicht.
 *
 * DB: autopost_topics_used (webapp_id, topic_slug UNIQUE, post_id, created_at)
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class PostVarietyGuard
{
    /** Rotierende Hook-Vorgabe — pro Post zufaellig einer davon. */
    private const HOOK_STYLES = [
        'Starte mit einer konkreten Zahl oder einem ueberraschenden Fakt.',
        'Starte mit einer Mini-Szene aus dem Alltag (ein Satz, konkret, bildhaft).',
        'Starte mit einer klaren These, die dem Bauchgefuehl widerspricht.',
        'Starte mit einem eigenen Fehler ("Ich habe lange ... falsch gemacht").',
        'Starte direkt mit dem Tipp — ohne jede Einleitung.',
        'Starte mit einer Beobachtung aus der Community ("Mir faellt auf, dass ...").',
        'Starte mit einem Vergleich oder Bild ("X ist wie Y").',
        'Starte mit einem kurzen Zitat-Gedanken oder einer Faustregel.',
    ];

    /** Verbotene Einstiegs-Floskeln (normalisiert). */
    private const BANNED_HOOKS = [
        'kennst du das gefuehl',
        'kennst du das',
        'wer kennt es nicht',
        'hand aufs herz',
        'mal ehrlich',
    ];

    private const HOOK_SIM_THRESHOLD  = 72.0; // % Aehnlichkeit erster Satz
    private const TOPIC_OVERLAP_LIMIT = 0.50; // Wort-Ueberschneidung Volltext
    private const SLUG_OVERLAP_LIMIT  = 0.60; // Token-Ueberschneidung Slug
    private const TOPIC_COOLDOWN_DAYS = 90;   // danach darf ein Thema wieder

    // ---------------------------------------------------------------- Prompt

    public static function promptBlock(int $wid, int $limit = 12): string
    {
        try {
            // v1.3: In einer laufenden Serie ist Wiederholung gewollt — dann
            // keine Negativliste, sonst arbeitet der Prompt gegen sich selbst.
            $series = self::seriesActive($wid);

            $recent = $series ? [] : self::recent($wid, $limit);
            $slugs  = $series ? [] : self::usedSlugs($wid, 40);
            $style  = self::HOOK_STYLES[array_rand(self::HOOK_STYLES)];

            $out = 'ANTI-WIEDERHOLUNG (PFLICHT):';
            $out .= "\nErste Zeile deiner Antwort MUSS lauten: THEMA:kurz-slug";
            $out .= "\n(2-4 Woerter, klein, mit Bindestrichen, beschreibt den Kern des Posts, "
                  . 'z.B. THEMA:eiweiss-zum-fruehstueck). Danach eine Leerzeile, dann der Post.';

            if (!empty($slugs)) {
                $out .= "\n\nBEREITS BELEGTE THEMEN — dein Slug darf keinem davon entsprechen oder aehneln:";
                foreach (array_slice($slugs, 0, 40) as $s) $out .= "\n- {$s}";
            }
            if (!empty($recent)) {
                $out .= "\n\nDiese Posts gibt es bereits — weder Thema noch Einstieg wiederholen:";
                foreach ($recent as $t) {
                    $line = trim(self::firstLine($t));
                    if ($line === '') continue;
                    $out .= "\n- " . mb_substr($line, 0, 90);
                }
                $out .= "\nWaehle einen Aspekt oder Blickwinkel, der oben NICHT vorkommt.";
            }
            $out .= "\n\nVerbotene Einstiegs-Floskeln: \"Kennst du das Gefuehl, wenn ...\", "
                  . "\"Kennst du das?\", \"Wer kennt es nicht\", \"Hand aufs Herz\", \"Mal ehrlich\". "
                  . 'Nicht jeder Post darf mit einer rhetorischen Frage beginnen.';
            $out .= "\nHOOK-STIL FUER DIESEN POST: {$style}";

            // v1.2: Kampagnen-Phase (eigener Guard — darf den Block nie kippen).
            try { $out .= CampaignPhaseService::block($wid); }
            catch (\Throwable $e) { /* fail-silent */ }

            return $out;
        } catch (\Throwable $e) {
            return '';
        }
    }

    /** v1.3: Laeuft gerade ein Serien-Bogen? Fail-silent -> false. */
    private static function seriesActive(int $wid): bool
    {
        try { return CampaignPhaseService::seriesActive($wid); }
        catch (\Throwable $e) { return false; }
    }

    // ------------------------------------------------------------ Themen-ID

    /**
     * Zieht die THEMA:-Zeile aus dem KI-Text und entfernt sie.
     * @return array{slug:string,text:string}
     */
    public static function extractTopic(string $text): array
    {
        $slug = '';
        try {
            if (preg_match('/THEMA\s*:\s*([^\r\n]+)/i', $text, $m)) {
                $slug = self::slugify($m[1]);
                $text = trim(preg_replace('/^\s*THEMA\s*:[^\r\n]*\r?\n?/im', '', $text, 1) ?? $text);
            }
            if ($slug === '') $slug = self::fallbackSlug($text);
        } catch (\Throwable $e) { /* fail-silent */ }
        return ['slug' => $slug, 'text' => trim($text)];
    }

    /** true, wenn dieses Thema innerhalb des Cooldowns schon belegt ist. */
    public static function isTopicBlocked(int $wid, string $slug): bool
    {
        try {
            // v1.3: Serien-Fortsetzung darf beim selben Thema bleiben.
            if (self::seriesActive($wid)) return false;

            $slug = self::slugify($slug);
            if ($slug === '') return false;
            $new = self::slugTokens($slug);
            foreach (self::usedSlugs($wid, 200) as $old) {
                if ($old === $slug) return true;
                if (self::overlapRaw($new, self::slugTokens($old)) >= self::SLUG_OVERLAP_LIMIT) {
                    return true;
                }
            }
            return false;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /** Thema als belegt eintragen (nach erfolgreichem Insert aufrufen). */
    public static function claimTopic(int $wid, string $slug, ?int $postId = null): void
    {
        try {
            $slug = self::slugify($slug);
            if ($slug === '') return;
            Database::getInstance()->execute(
                "INSERT INTO autopost_topics_used (webapp_id, topic_slug, post_id, created_at)
                 VALUES (?,?,?,NOW())
                 ON DUPLICATE KEY UPDATE created_at = NOW(), post_id = VALUES(post_id)",
                [$wid, $slug, $postId]
            );
        } catch (\Throwable $e) {
            error_log('[PostVarietyGuard] claimTopic: ' . $e->getMessage());
        }
    }

    private static function usedSlugs(int $wid, int $limit = 100): array
    {
        try {
            $limit = max(1, min(200, $limit));
            $days  = self::TOPIC_COOLDOWN_DAYS;
            $rows  = Database::getInstance()->query(
                "SELECT topic_slug FROM autopost_topics_used
                 WHERE webapp_id = ? AND created_at >= DATE_SUB(NOW(), INTERVAL {$days} DAY)
                 ORDER BY created_at DESC LIMIT {$limit}",
                [$wid]
            );
            $out = [];
            foreach (($rows ?: []) as $r) {
                $s = trim((string)($r->topic_slug ?? ''));
                if ($s !== '') $out[] = $s;
            }
            return $out;
        } catch (\Throwable $e) {
            return [];
        }
    }

    // ----------------------------------------------------------- Heuristik

    /** true, wenn der neue Text einem bestehenden Post zu aehnlich ist. */
    public static function isDuplicate(int $wid, string $text, int $limit = 20): bool
    {
        try {
            $newHook = self::norm(self::firstLine($text));
            if ($newHook === '') return false;

            // Floskel-Sperre gilt IMMER, auch in einer Serie.
            foreach (self::BANNED_HOOKS as $b) {
                if (strpos($newHook, $b) === 0) return true;
            }

            // v1.3: Serien-Fortsetzung ist absichtlich thematisch nah.
            if (self::seriesActive($wid)) return false;

            $newWords = self::topWords($text);
            foreach (self::recent($wid, $limit) as $old) {
                $oldHook = self::norm(self::firstLine($old));
                if ($oldHook !== '') {
                    $p = 0.0;
                    similar_text($newHook, $oldHook, $p);
                    if ($p >= self::HOOK_SIM_THRESHOLD) return true;
                }
                if (self::overlap($newWords, self::topWords($old)) >= self::TOPIC_OVERLAP_LIMIT) {
                    return true;
                }
            }
            return false;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Letzte KI-Posts (veroeffentlicht + geplant).
     *
     * v1.4: userbezogene Posts (Workshop-Funnel) sind ausgeschlossen. Sie
     * gehoeren nicht zum Community-Content und wuerden die Varianz-Bewertung
     * sowohl inhaltlich verfaelschen als auch mengenmaessig dominieren.
     */
    private static function recent(int $wid, int $limit): array
    {
        $limit = max(1, min(40, $limit));
        $db    = Database::getInstance();
        $out   = [];

        $rows = $db->query(
            "SELECT content FROM posts
             WHERE webapp_id = ? AND is_ai_generated = 1
               AND " . PostVisibility::sqlPublicOnly('posts') . "
               AND created_at >= DATE_SUB(NOW(), INTERVAL 45 DAY)
             ORDER BY created_at DESC LIMIT {$limit}",
            [$wid]
        );
        foreach (($rows ?: []) as $r) {
            $c = trim((string)($r->content ?? ''));
            if ($c !== '') $out[] = $c;
        }

        try {
            $sp = $db->query(
                "SELECT content FROM scheduled_posts
                 WHERE webapp_id = ? AND status = 'scheduled' AND is_ai_generated = 1
                 ORDER BY scheduled_at DESC LIMIT {$limit}",
                [$wid]
            );
            foreach (($sp ?: []) as $r) {
                $c = trim((string)($r->content ?? ''));
                if ($c !== '') $out[] = $c;
            }
        } catch (\Throwable $e) { /* optional */ }

        return $out;
    }

    // ------------------------------------------------------------- Helpers

    private static function firstLine(string $t): string
    {
        $parts = preg_split('/\r?\n/', trim($t), 2);
        return trim($parts[0] ?? '');
    }

    private static function norm(string $t): string
    {
        $t = mb_strtolower($t, 'UTF-8');
        $t = strtr($t, [
            "\u{00e4}" => 'ae', "\u{00f6}" => 'oe', "\u{00fc}" => 'ue',
            "\u{00df}" => 'ss',
        ]);
        $t = preg_replace('/[^a-z0-9 ]+/u', ' ', $t) ?? '';
        $t = preg_replace('/\s+/', ' ', $t) ?? '';
        return trim($t);
    }

    private static function slugify(string $s): string
    {
        $n = self::norm($s);
        if ($n === '') return '';
        $tok = array_slice(array_filter(explode(' ', $n)), 0, 4);
        return mb_substr(implode('-', $tok), 0, 120);
    }

    private static function slugTokens(string $slug): array
    {
        return array_values(array_filter(explode('-', $slug), static fn($w) => mb_strlen($w) >= 4));
    }

    /** Slug aus den haeufigsten Inhaltswoertern, wenn die KI kein THEMA liefert. */
    private static function fallbackSlug(string $text): string
    {
        $w = self::topWords($text, 3);
        return empty($w) ? '' : self::slugify(implode(' ', $w));
    }

    /** Inhaltswoerter (>=6 Zeichen) als Themen-Fingerprint. */
    private static function topWords(string $text, int $max = 14): array
    {
        $norm = self::norm(mb_substr($text, 0, 1200));
        if ($norm === '') return [];
        $freq = [];
        foreach (explode(' ', $norm) as $w) {
            if (mb_strlen($w) < 6) continue;
            $freq[$w] = ($freq[$w] ?? 0) + 1;
        }
        if (empty($freq)) return [];
        arsort($freq);
        return array_slice(array_keys($freq), 0, $max);
    }

    /** Overlap fuer Volltext-Profile — braucht Mindest-Signal. */
    private static function overlap(array $a, array $b): float
    {
        if (empty($a) || empty($b)) return 0.0;
        $min = min(count($a), count($b));
        if ($min < 5) return 0.0;
        return count(array_intersect($a, $b)) / $min;
    }

    /** Overlap fuer kurze Slugs — ohne Mindest-Signal-Guard. */
    private static function overlapRaw(array $a, array $b): float
    {
        if (empty($a) || empty($b)) return 0.0;
        return count(array_intersect($a, $b)) / min(count($a), count($b));
    }
}
