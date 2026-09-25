<?php
/**
 * ArQuizService v1.0 (25.09.2026)
 *
 * Quiz-Modus der Anmeldeformulare: Fragen mit Antworten, jede Antwort kann
 * einen Tag setzen. Die E-Mail wird erst am Ende abgefragt.
 *
 * EIGENE SPALTE ar_forms.quiz: ArFormService::sanitizeSettings() reduziert
 * settings auf eine feste Liste — ein Quiz darin waere beim naechsten
 * Speichern im Formular-Editor spurlos weg.
 *
 * TAGS KOMMEN NUR VOM SERVER: der Browser schickt Frage- und Antwort-IDs,
 * die Tags werden hier aus der gespeicherten Konfiguration nachgeschlagen.
 * Ein manipulierter Aufruf kann so keine beliebigen Tags setzen — und damit
 * auch keine fremden Kampagnen starten.
 *
 * GESTALTUNG: fuenf Themen (vier Nischen + neutral). Nur Systemschriften —
 * nachgeladene Webfonts (Google Fonts) uebertragen die IP an Dritte und
 * waren in DE bereits Abmahngrund (LG Muenchen I, 3 O 17493/20).
 * Mobil zuerst: ein Schritt je Bildschirm, Antwortflaechen >= 56 px hoch,
 * Eingaben 16 px (sonst zoomt iOS beim Antippen).
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class ArQuizService
{
    public const MAX_Q = 6;
    public const MAX_A = 6;

    /** Themen: Farben als CSS-Variablen. `head` = Schrift der Ueberschriften. */
    public const THEMES = [
        'fitness' => [
            'label' => 'Fitness', 'bg' => 'linear-gradient(160deg,#0B1220 0%,#111827 55%,#0B2A1C 100%)',
            'solid' => '#0B1220', 'card' => 'rgba(255,255,255,.04)', 'text' => '#F8FAFC', 'muted' => '#94A3B8',
            'accent' => '#22C55E', 'on' => '#052E16', 'ans' => 'rgba(255,255,255,.05)',
            'line' => 'rgba(148,163,184,.28)', 'radius' => 14,
            'head' => "-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Arial,sans-serif", 'weight' => 900,
        ],
        'abnehmen' => [
            'label' => 'Abnehmen', 'bg' => 'linear-gradient(160deg,#ECFDF5 0%,#F0FDFA 55%,#FFFFFF 100%)',
            'solid' => '#ECFDF5', 'card' => '#FFFFFF', 'text' => '#0F172A', 'muted' => '#475569',
            'accent' => '#10B981', 'on' => '#FFFFFF', 'ans' => '#FFFFFF',
            'line' => '#D1FAE5', 'radius' => 18,
            'head' => "-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Arial,sans-serif", 'weight' => 800,
        ],
        'esoterik' => [
            'label' => 'Spiritualität', 'bg' => 'linear-gradient(160deg,#1E1B4B 0%,#3B0764 55%,#4C1D95 100%)',
            'solid' => '#1E1B4B', 'card' => 'rgba(255,255,255,.06)', 'text' => '#F5F3FF', 'muted' => '#C4B5FD',
            'accent' => '#F5C451', 'on' => '#2E1065', 'ans' => 'rgba(255,255,255,.07)',
            'line' => 'rgba(245,196,81,.35)', 'radius' => 16,
            'head' => "Georgia,'Times New Roman',serif", 'weight' => 700,
        ],
        'persoenlichkeit' => [
            'label' => 'Persönlichkeit', 'bg' => 'linear-gradient(160deg,#EEF2FF 0%,#F8FAFC 60%,#FFFFFF 100%)',
            'solid' => '#EEF2FF', 'card' => '#FFFFFF', 'text' => '#0F172A', 'muted' => '#64748B',
            'accent' => '#6366F1', 'on' => '#FFFFFF', 'ans' => '#FFFFFF',
            'line' => '#E0E7FF', 'radius' => 16,
            'head' => "-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Arial,sans-serif", 'weight' => 800,
        ],
        'neutral' => [
            'label' => 'Neutral', 'bg' => '#F1F5F9',
            'solid' => '#F1F5F9', 'card' => '#FFFFFF', 'text' => '#0F172A', 'muted' => '#64748B',
            'accent' => '#0891B2', 'on' => '#FFFFFF', 'ans' => '#FFFFFF',
            'line' => '#E2E8F0', 'radius' => 14,
            'head' => "-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Arial,sans-serif", 'weight' => 800,
        ],
    ];

    // ────────────────────────────────────────────── Konfiguration

    /** Gespeichertes Quiz eines Formulars (nur eigener Mandant). Null = keins. */
    public static function forForm(int $formId, int $wid): ?array
    {
        try {
            $r = Database::getInstance()->queryOne(
                "SELECT quiz FROM ar_forms WHERE id = ? AND webapp_id = ? LIMIT 1", [$formId, $wid]
            );
            return $r ? self::decode($r->quiz ?? null) : null;
        } catch (\Throwable $e) {
            error_log('[ArQuiz] forForm: ' . $e->getMessage());
            return null;
        }
    }

    /** JSON aus der Spalte → gereinigtes Quiz oder null. */
    public static function decode($raw): ?array
    {
        if ($raw === null || $raw === '') return null;
        $v = json_decode((string)$raw, true);
        return is_array($v) ? self::sanitize($v) : null;
    }

    /**
     * Eingabe aus dem Editor reinigen. Alles ist Klartext — die Texte
     * landen auf oeffentlichen und fremden Seiten.
     */
    public static function sanitize(array $in): array
    {
        $theme = (string)($in['theme'] ?? 'neutral');
        if (!isset(self::THEMES[$theme])) $theme = 'neutral';

        $intro = is_array($in['intro'] ?? null) ? $in['intro'] : [];
        $final = is_array($in['final'] ?? null) ? $in['final'] : [];

        $qs = [];
        $qn = 0;
        foreach (array_slice(is_array($in['questions'] ?? null) ? $in['questions'] : [], 0, self::MAX_Q) as $q) {
            if (!is_array($q)) continue;
            $text = self::txt($q['text'] ?? '', 160);
            if ($text === '') continue;
            $ans = [];
            $an  = 0;
            foreach (array_slice(is_array($q['answers'] ?? null) ? $q['answers'] : [], 0, self::MAX_A) as $a) {
                if (!is_array($a)) continue;
                $at = self::txt($a['text'] ?? '', 80);
                if ($at === '') continue;
                $an++;
                $ans[] = [
                    'id'    => 'a' . $an,
                    'text'  => $at,
                    'emoji' => self::emoji((string)($a['emoji'] ?? '')),
                    'tag'   => TagService::normalizeKey((string)($a['tag'] ?? '')),
                ];
            }
            if (count($ans) < 2) continue;
            $qn++;
            $qs[] = ['id' => 'q' . $qn, 'text' => $text, 'answers' => $ans];
        }

        $img = trim((string)($intro['image'] ?? ''));
        $img = (preg_match('~^https://~i', $img) && filter_var($img, FILTER_VALIDATE_URL)) ? mb_substr($img, 0, 500) : '';

        return [
            'enabled'   => !empty($in['enabled']) && $qs,
            'theme'     => $theme,
            'intro'     => [
                'title'  => self::txt($intro['title'] ?? '', 120) ?: 'Finde heraus, was zu dir passt',
                'text'   => self::txt($intro['text'] ?? '', 300),
                'button' => self::txt($intro['button'] ?? '', 40) ?: 'Los geht\'s',
                'image'  => $img,
            ],
            'questions' => $qs,
            'final'     => [
                'title' => self::txt($final['title'] ?? '', 120) ?: 'Fast geschafft!',
                'text'  => self::txt($final['text'] ?? '', 300)
                           ?: 'Wohin dürfen wir dir dein Ergebnis schicken?',
            ],
        ];
    }

    public static function save(int $formId, int $wid, array $quiz): bool
    {
        try {
            return Database::getInstance()->execute(
                "UPDATE ar_forms SET quiz = ?, updated_at = NOW() WHERE id = ? AND webapp_id = ?",
                [json_encode($quiz, JSON_UNESCAPED_UNICODE), $formId, $wid]
            ) >= 0;
        } catch (\Throwable $e) {
            error_log('[ArQuiz] save: ' . $e->getMessage());
            return false;
        }
    }

    // ────────────────────────────────────────────── Antworten

    /**
     * Antworten einer Anmeldung verbuchen: Tags setzen, Antwort speichern.
     *
     * @param array $answers ['q1' => 'a2', …] — nur IDs, nie Tags
     * @return int Anzahl verbuchter Antworten
     */
    public static function apply(int $wid, int $contactId, int $formId, $answers): int
    {
        if ($wid <= 0 || $contactId <= 0 || $formId <= 0 || !is_array($answers)) return 0;
        $quiz = self::forForm($formId, $wid);
        if (!$quiz || empty($quiz['enabled'])) return 0;

        $n  = 0;
        $db = Database::getInstance();
        foreach ($quiz['questions'] as $q) {
            $aid = (string)($answers[$q['id']] ?? '');
            if ($aid === '') continue;
            foreach ($q['answers'] as $a) {
                if ($a['id'] !== $aid) continue;
                try {
                    $db->execute(
                        "INSERT INTO ar_quiz_answers (webapp_id, form_id, contact_id, question_id, answer_id, created_at)
                         VALUES (?, ?, ?, ?, ?, NOW())
                         ON DUPLICATE KEY UPDATE answer_id = VALUES(answer_id), created_at = NOW()",
                        [$wid, $formId, $contactId, $q['id'], $a['id']]
                    );
                    if ($a['tag'] !== '') ContactService::tag($contactId, $wid, $a['tag'], 'quiz');
                    $n++;
                } catch (\Throwable $e) {
                    error_log('[ArQuiz] apply: ' . $e->getMessage());
                }
                break;
            }
        }
        return $n;
    }

    /** Verteilung der Antworten je Frage. @return array q_id => [a_id => Anzahl] */
    public static function stats(int $formId, int $wid): array
    {
        $out = [];
        try {
            $rows = Database::getInstance()->query(
                "SELECT question_id, answer_id, COUNT(*) AS n FROM ar_quiz_answers
                  WHERE form_id = ? AND webapp_id = ? GROUP BY question_id, answer_id",
                [$formId, $wid]
            );
            foreach ($rows as $r) $out[(string)$r->question_id][(string)$r->answer_id] = (int)$r->n;
        } catch (\Throwable $e) {
            error_log('[ArQuiz] stats: ' . $e->getMessage());
        }
        return $out;
    }

    // ────────────────────────────────────────────── Darstellung

    /**
     * Markup des Quiz. Das normale Formular (E-Mail, Einwilligung, Knopf)
     * steckt im letzten Schritt und wird per CSS ans Thema angepasst.
     *
     * @param bool $page true = eigene Seite (volle Hoehe), false = eingebettet
     */
    public static function html(int $formId, array $quiz, string $formHtml, bool $page): string
    {
        $t   = self::THEMES[$quiz['theme']] ?? self::THEMES['neutral'];
        $cls = 'glq-' . $formId;
        $n   = count($quiz['questions']);

        $h = '<div class="glq ' . $cls . ($page ? ' glq-page' : '') . '" data-glq>' . self::css($cls, $t)
           . '<div class="glq-in"><div class="glq-bar" aria-hidden="true"><i></i></div>';

        // Start
        $i = $quiz['intro'];
        $h .= '<section class="glq-s on" data-glq-step>'
            . ($i['image'] !== '' ? '<img class="glq-img" src="' . self::e($i['image']) . '" alt="">' : '')
            . '<h1 class="glq-h1">' . self::e($i['title']) . '</h1>'
            . ($i['text'] !== '' ? '<p class="glq-p">' . self::e($i['text']) . '</p>' : '')
            . '<button type="button" class="glq-cta" data-glq-next>' . self::e($i['button']) . '</button>'
            . '<p class="glq-meta">' . $n . ' kurze ' . ($n === 1 ? 'Frage' : 'Fragen') . ' &middot; unter 1 Minute</p>'
            . '</section>';

        // Fragen
        foreach ($quiz['questions'] as $k => $q) {
            $h .= '<section class="glq-s" data-glq-step data-q="' . self::e($q['id']) . '">'
                . '<p class="glq-n">Frage ' . ($k + 1) . ' von ' . $n . '</p>'
                . '<h2 class="glq-h2">' . self::e($q['text']) . '</h2><div class="glq-ans">';
            foreach ($q['answers'] as $a) {
                $h .= '<button type="button" class="glq-a" data-a="' . self::e($a['id']) . '">'
                    . ($a['emoji'] !== '' ? '<span class="glq-e" aria-hidden="true">' . self::e($a['emoji']) . '</span>' : '')
                    . '<span>' . self::e($a['text']) . '</span></button>';
            }
            $h .= '</div><button type="button" class="glq-back" data-glq-back>&larr; Zur&uuml;ck</button></section>';
        }

        // Abschluss mit Formular
        $f = $quiz['final'];
        $h .= '<section class="glq-s glq-final" data-glq-step>'
            . '<div class="glq-check" aria-hidden="true">&#10003;</div>'
            . '<h2 class="glq-h2">' . self::e($f['title']) . '</h2>'
            . ($f['text'] !== '' ? '<p class="glq-p">' . self::e($f['text']) . '</p>' : '')
            . $formHtml
            . '<button type="button" class="glq-back" data-glq-back>&larr; Zur&uuml;ck</button></section>';

        return $h . '</div></div>';
    }

    /** Hintergrund fuer den <body> der eigenen Seite. */
    public static function pageBackground(array $quiz): string
    {
        $t = self::THEMES[$quiz['theme']] ?? self::THEMES['neutral'];
        return $t['solid'];
    }

    private static function css(string $c, array $t): string
    {
        $r  = (int)$t['radius'];
        $sc = '.' . $c;
        return '<style>'
            . $sc . '{--bg:' . $t['bg'] . ';--card:' . $t['card'] . ';--tx:' . $t['text'] . ';--mu:' . $t['muted']
            . ';--ac:' . $t['accent'] . ';--on:' . $t['on'] . ';--an:' . $t['ans'] . ';--ln:' . $t['line']
            . ';--r:' . $r . 'px;background:var(--bg);color:var(--tx);border-radius:' . ($r + 6) . 'px;'
            . 'font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',Roboto,Arial,sans-serif;'
            . 'box-sizing:border-box;width:100%;max-width:620px;margin:0 auto;overflow:hidden;text-align:left;'
            . '-webkit-font-smoothing:antialiased}'
            . $sc . '.glq-page{max-width:none;border-radius:0;min-height:100vh;min-height:100svh;display:flex;'
            . 'justify-content:center;align-items:flex-start}'
            . $sc . ' *{box-sizing:border-box}'
            . $sc . ' .glq-in{width:100%;max-width:560px;padding:22px 20px 28px;margin:0 auto}'
            . $sc . '.glq-page .glq-in{padding:max(22px,env(safe-area-inset-top)) 20px 40px}'
            . $sc . ' .glq-bar{height:6px;border-radius:99px;background:var(--ln);overflow:hidden;margin:0 0 22px}'
            . $sc . ' .glq-bar i{display:block;height:100%;width:0;background:var(--ac);border-radius:99px;'
            . 'transition:width .35s ease}'
            . $sc . ' .glq-s{display:none}'
            . $sc . ' .glq-s.on{display:block;animation:glqIn .32s ease both}'
            . '@keyframes glqIn{from{opacity:0;transform:translateY(10px)}to{opacity:1;transform:none}}'
            . $sc . ' .glq-img{display:block;width:100%;max-height:230px;object-fit:cover;border-radius:var(--r);margin:0 0 18px}'
            . $sc . ' .glq-h1{font-family:' . $t['head'] . ';font-weight:' . (int)$t['weight'] . ';'
            . 'font-size:clamp(25px,7vw,34px);line-height:1.15;letter-spacing:-.02em;margin:0 0 12px;color:var(--tx)}'
            . $sc . ' .glq-h2{font-family:' . $t['head'] . ';font-weight:' . (int)$t['weight'] . ';'
            . 'font-size:clamp(21px,5.6vw,27px);line-height:1.25;letter-spacing:-.01em;margin:0 0 18px;color:var(--tx)}'
            . $sc . ' .glq-p{font-size:16px;line-height:1.6;color:var(--mu);margin:0 0 20px}'
            . $sc . ' .glq-n{font-size:12px;font-weight:700;letter-spacing:.08em;text-transform:uppercase;'
            . 'color:var(--ac);margin:0 0 8px}'
            . $sc . ' .glq-meta{font-size:13px;color:var(--mu);text-align:center;margin:14px 0 0}'
            . $sc . ' .glq-cta{display:block;width:100%;min-height:58px;border:0;border-radius:var(--r);'
            . 'background:var(--ac);color:var(--on);font:inherit;font-size:18px;font-weight:800;cursor:pointer;'
            . 'box-shadow:0 10px 24px -10px var(--ac);transition:transform .12s ease}'
            . $sc . ' .glq-cta:active{transform:scale(.98)}'
            . $sc . ' .glq-ans{display:flex;flex-direction:column;gap:10px}'
            . $sc . ' .glq-a{display:flex;align-items:center;gap:12px;width:100%;min-height:58px;padding:14px 16px;'
            . 'border:2px solid var(--ln);border-radius:var(--r);background:var(--an);color:var(--tx);font:inherit;'
            . 'font-size:16px;font-weight:600;line-height:1.35;text-align:left;cursor:pointer;'
            . 'transition:border-color .15s ease,background .15s ease,transform .12s ease;'
            . '-webkit-tap-highlight-color:transparent}'
            . $sc . ' .glq-a:hover{border-color:var(--ac)}'
            . $sc . ' .glq-a:active{transform:scale(.985)}'
            . $sc . ' .glq-a.sel{border-color:var(--ac);background:var(--ac);color:var(--on)}'
            . $sc . ' .glq-e{font-size:24px;line-height:1;flex:0 0 auto}'
            . $sc . ' .glq-back{display:inline-block;margin:18px 0 0;padding:6px 0;border:0;background:none;'
            . 'color:var(--mu);font:inherit;font-size:14px;cursor:pointer}'
            . $sc . ' .glq-check{width:54px;height:54px;border-radius:50%;background:var(--ac);color:var(--on);'
            . 'display:flex;align-items:center;justify-content:center;font-size:28px;font-weight:900;margin:0 0 14px}'
            // Formular im letzten Schritt ans Thema anpassen.
            . $sc . ' form{background:transparent!important;box-shadow:none!important;padding:0!important;'
            . 'max-width:none!important;color:var(--tx)!important;margin:0!important}'
            . $sc . ' form label{color:var(--tx)!important}'
            . $sc . ' form input[type=email],' . $sc . ' form input[type=text],' . $sc . ' form input[type=tel],'
            . $sc . ' form input[type=url],' . $sc . ' form input[type=date],' . $sc . ' form select,'
            . $sc . ' form textarea{min-height:54px;font-size:16px!important;border:2px solid var(--ln)!important;'
            . 'border-radius:var(--r)!important;background:#fff!important;color:#0f172a!important}'
            . $sc . ' form input:focus,' . $sc . ' form select:focus,' . $sc . ' form textarea:focus{'
            . 'outline:none;border-color:var(--ac)!important}'
            . $sc . ' form input[type=checkbox]{width:20px;height:20px;accent-color:var(--ac)}'
            . $sc . ' form label span{color:var(--mu)}'
            . $sc . ' form a{color:var(--tx)!important}'
            . $sc . ' form button[type=submit]{width:100%!important;min-height:58px;border-radius:var(--r)!important;'
            . 'background:var(--ac)!important;color:var(--on)!important;font-size:18px!important;font-weight:800!important;'
            . 'box-shadow:0 10px 24px -10px var(--ac)}'
            . $sc . ' [data-glf-msg]{color:var(--tx)!important}'
            . '@media (prefers-reduced-motion:reduce){' . $sc . ' .glq-s.on{animation:none}' . $sc . ' .glq-bar i{transition:none}}'
            . '</style>';
    }

    // ────────────────────────────────────────────── Helfer

    private static function txt($v, int $max): string
    {
        $v = trim(strip_tags((string)$v));
        $v = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]+/u', '', $v) ?? '';
        $v = preg_replace('/\s{2,}/u', ' ', $v) ?? '';
        return mb_substr($v, 0, $max);
    }

    /**
     * Ein Emoji: keine Buchstaben/Ziffern, hoechstens 8 Codepunkte (reicht
     * fuer zusammengesetzte Emojis mit Hautton oder ZWJ-Folge).
     */
    private static function emoji(string $v): string
    {
        $v = trim($v);
        if ($v === '' || preg_match('/[\p{L}\p{N}<>"\'&\s]/u', $v)) return '';
        return mb_substr($v, 0, 8);
    }

    private static function e(string $v): string
    {
        return htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
    }
}
