<?php
/**
 * ArQuizService v1.2 (25.09.2026)
 *
 * v1.2: GEWINNSPIEL IM VORDERGRUND + RASTER.
 *       - Antworten wahlweise als Liste oder 2er-Raster (quadratische
 *         Kacheln). Ungerade Anzahl: die letzte Kachel geht ueber die volle
 *         Breite, damit kein Loch entsteht.
 *       - Preis-Karte auf der Startseite (Bild, Preis, Wert, Teilnahmeschluss),
 *         Preis-Chip ueber jeder Frage, kompakte Karte vor der E-Mail-Abfrage.
 *       - Auszahlungsart: Sachpreis, Ueberweisung oder Gutschein. Wird auf der
 *         Seite UND in den Teilnahmebedingungen genannt — einen Fitness-Tracker
 *         zeigen und stillschweigend Geld ueberweisen waere irrefuehrend
 *         (§ 5 UWG).
 *       - Einwilligung bei Gewinnspiel: EIN Pflicht-Haekchen, Text wird hier
 *         erzeugt (Teilnahme + Newsletter + Veranstalter + Themen + Widerruf +
 *         Links). Der frei editierbare Text aus dem Formular-Editor wird dann
 *         ersetzt — sonst koennte er der Kopplung widersprechen.
 *
 * v1.1: LANDINGPAGE. Kurz-URL (/q/{slug}, Spalte ar_forms.quiz_slug),
 *       Rechtliches (Veranstalter, Impressum, Datenschutz, verknuepftes
 *       Gewinnspiel), Footer mit Meta-Hinweis und automatisch erzeugte
 *       Teilnahmebedingungen (termsPage). Teilnehmer bekommen den Tag des
 *       verknuepften Gewinnspiels serverseitig — nur solange es offen ist.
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

        $legal = is_array($in['legal'] ?? null) ? $in['legal'] : [];
        $mail  = strtolower(trim((string)($legal['email'] ?? '')));
        $prize = is_array($in['prize'] ?? null) ? $in['prize'] : [];
        $mode  = (string)($prize['mode'] ?? 'item');
        if (!in_array($mode, ['item', 'cash', 'voucher'], true)) $mode = 'item';

        $img = trim((string)($intro['image'] ?? ''));
        $img = (preg_match('~^https://~i', $img) && filter_var($img, FILTER_VALIDATE_URL)) ? mb_substr($img, 0, 500) : '';

        return [
            'enabled'   => !empty($in['enabled']) && $qs,
            'theme'     => $theme,
            'layout'    => ((string)($in['layout'] ?? 'list') === 'grid') ? 'grid' : 'list',
            'prize'     => [
                'image' => self::https($prize['image'] ?? ''),
                'value' => max(0, min(100000, (int)($prize['value'] ?? 0))),
                'mode'  => $mode,
            ],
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
            'slug'      => self::slug((string)($in['slug'] ?? '')),
            'legal'     => [
                'raffle_id'     => max(0, (int)($legal['raffle_id'] ?? 0)),
                'organizer'     => self::txt($legal['organizer'] ?? '', 120),
                'address'       => self::lines((string)($legal['address'] ?? ''), 300),
                'email'         => filter_var($mail, FILTER_VALIDATE_EMAIL) ? $mail : '',
                'impressum_url' => self::https($legal['impressum_url'] ?? ''),
                'privacy_url'   => self::https($legal['privacy_url'] ?? ''),
                'topic'         => self::txt($legal['topic'] ?? '', 160),
            ],
        ];
    }

    /** Kurz-URL-Teil: klein, Umlaute umschreiben, nur a-z 0-9 und Bindestrich. */
    public static function slug(string $v): string
    {
        $v = mb_strtolower(trim($v));
        $v = strtr($v, ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss']);
        $v = preg_replace('~[^a-z0-9]+~', '-', $v) ?? '';
        $v = trim(substr($v, 0, 60), '-');
        return strlen($v) >= 3 ? $v : '';
    }

    /** Oeffentliche Adresse der Quiz-Seite (oder leer). */
    public static function publicUrl(array $quiz): string
    {
        return ($quiz['slug'] ?? '') !== '' ? self::base() . '/q/' . $quiz['slug'] : '';
    }

    private static function base(): string
    {
        return rtrim((string)(getenv('APP_URL') ?: 'https://glulando.de'), '/');
    }

    /** Gewinnspiel des Mandanten (oder null). */
    public static function raffle(int $raffleId, int $wid): ?object
    {
        if ($raffleId <= 0 || $wid <= 0) return null;
        try {
            return Database::getInstance()->queryOne(
                "SELECT id, title, prize, tag_key, ends_at, winners, status,
                        (status = 'open' AND ends_at > UTC_TIMESTAMP()) AS running
                   FROM ar_raffles WHERE id = ? AND webapp_id = ? LIMIT 1",
                [$raffleId, $wid]
            ) ?: null;
        } catch (\Throwable $e) {
            error_log('[ArQuiz] raffle: ' . $e->getMessage());
            return null;
        }
    }

    public static function save(int $formId, int $wid, array $quiz): bool
    {
        try {
            return Database::getInstance()->execute(
                "UPDATE ar_forms SET quiz = ?, quiz_slug = ?, updated_at = NOW() WHERE id = ? AND webapp_id = ?",
                [json_encode($quiz, JSON_UNESCAPED_UNICODE),
                 ($quiz['slug'] ?? '') !== '' ? $quiz['slug'] : null, $formId, $wid]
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

        // Gewinnspiel-Los: Tag des verknuepften Gewinnspiels, nur solange es
        // laeuft. Serverseitig — der Browser kann es weder setzen noch weglassen.
        $r = self::raffle((int)($quiz['legal']['raffle_id'] ?? 0), $wid);
        if ($r && (int)$r->running === 1 && (string)$r->tag_key !== '') {
            try {
                ContactService::tag($contactId, $wid, (string)$r->tag_key, 'raffle');
            } catch (\Throwable $e) {
                error_log('[ArQuiz] raffle tag: ' . $e->getMessage());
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
    public static function html(int $formId, array $quiz, string $formHtml, bool $page, int $wid = 0): string
    {
        $t   = self::THEMES[$quiz['theme']] ?? self::THEMES['neutral'];
        $cls = 'glq-' . $formId;
        $n   = count($quiz['questions']);
        $pz  = self::prizeInfo($quiz, $wid);
        $grid = ($quiz['layout'] ?? 'list') === 'grid';

        $h = '<div class="glq ' . $cls . ($page ? ' glq-page' : '') . '" data-glq>' . self::css($cls, $t)
           . '<div class="glq-in"><div class="glq-bar" aria-hidden="true"><i></i></div>';

        // Start — mit Gewinnspiel steht der Preis oben, das eigene Bild entfaellt.
        $i = $quiz['intro'];
        $h .= '<section class="glq-s on glq-intro" data-glq-step>'
            . ($pz ? self::prizeCard($pz, false)
                   : ($i['image'] !== '' ? '<img class="glq-img" src="' . self::e($i['image']) . '" alt="">' : ''))
            . '<h1 class="glq-h1">' . self::e($i['title']) . '</h1>'
            . ($i['text'] !== '' ? '<p class="glq-p">' . self::e($i['text']) . '</p>' : '')
            . '<button type="button" class="glq-cta" data-glq-next>' . self::e($i['button']) . '</button>'
            . '<p class="glq-meta">' . $n . ' kurze ' . ($n === 1 ? 'Frage' : 'Fragen') . ' &middot; unter 1 Minute</p>'
            . '</section>';

        // Fragen
        foreach ($quiz['questions'] as $k => $q) {
            $h .= '<section class="glq-s" data-glq-step data-q="' . self::e($q['id']) . '">'
                . ($pz ? self::prizeChip($pz) : '')
                . '<p class="glq-n">Frage ' . ($k + 1) . ' von ' . $n . '</p>'
                . '<h2 class="glq-h2">' . self::e($q['text']) . '</h2><div class="glq-ans' . ($grid ? ' glq-grid' : '') . '">';
            foreach ($q['answers'] as $a) {
                $h .= '<button type="button" class="glq-a" data-a="' . self::e($a['id']) . '">'
                    . ($a['emoji'] !== '' ? '<span class="glq-e" aria-hidden="true">' . self::e($a['emoji']) . '</span>' : '')
                    . '<span>' . self::e($a['text']) . '</span></button>';
            }
            $h .= '</div><button type="button" class="glq-back" data-glq-back>&larr; Zur&uuml;ck</button></section>';
        }

        // Abschluss mit Formular. Die Kopplung steht im Einwilligungstext
        // (consentHtml), der hier das Haekchen des Formulars ersetzt.
        $f = $quiz['final'];
        $h .= '<section class="glq-s glq-final" data-glq-step>'
            . ($pz ? self::prizeCard($pz, true) : '<div class="glq-check" aria-hidden="true">&#10003;</div>')
            . '<h2 class="glq-h2">' . self::e($f['title']) . '</h2>'
            . ($f['text'] !== '' ? '<p class="glq-p">' . self::e($f['text']) . '</p>' : '')
            . $formHtml
            . '<button type="button" class="glq-back" data-glq-back>&larr; Zur&uuml;ck</button></section>';

        return $h . '</div></div>';
    }

    /**
     * Preis-Daten fuer die Anzeige, nur mit verknuepftem Gewinnspiel.
     * @return array|null [title, image, value, mode, winners, until, running]
     */
    public static function prizeInfo(array $quiz, int $wid): ?array
    {
        $r = self::raffle((int)($quiz['legal']['raffle_id'] ?? 0), $wid);
        if (!$r) return null;
        $until = '';
        try {
            $d = new \DateTimeImmutable((string)$r->ends_at, new \DateTimeZone('UTC'));
            $until = $d->setTimezone(new \DateTimeZone('Europe/Berlin'))->format('d.m.Y');
        } catch (\Throwable $e) {
            $until = '';
        }
        $p = $quiz['prize'] ?? [];
        return [
            'title'   => (string)$r->prize ?: (string)$r->title,
            'image'   => (string)($p['image'] ?? ''),
            'value'   => (int)($p['value'] ?? 0),
            'mode'    => (string)($p['mode'] ?? 'item'),
            'winners' => max(1, (int)$r->winners),
            'until'   => $until,
            'running' => (int)$r->running === 1,
        ];
    }

    /** "im Wert von 199 € · per Überweisung" — gleiche Aussage wie in den Bedingungen. */
    public static function payoutLine(array $pz): string
    {
        $v = $pz['value'] > 0 ? number_format($pz['value'], 0, ',', '.') . ' €' : '';
        if ($pz['mode'] === 'cash') {
            return $v !== '' ? 'Wert ' . $v . ' – du erhältst den Betrag per Überweisung' : 'Auszahlung per Überweisung';
        }
        if ($pz['mode'] === 'voucher') {
            return $v !== '' ? 'als Gutschein im Wert von ' . $v : 'als Gutschein';
        }
        return $v !== '' ? 'im Wert von ' . $v : '';
    }

    private static function prizeCard(array $pz, bool $compact): string
    {
        $pay = self::payoutLine($pz);
        return '<div class="glq-prize' . ($compact ? ' sm' : '') . '">'
            . '<div class="glq-pl">&#127873; ' . ($pz['winners'] > 1 ? $pz['winners'] . '&times; zu gewinnen' : 'Zu gewinnen') . '</div>'
            . ($pz['image'] !== '' ? '<div class="glq-pimg"><img src="' . self::e($pz['image']) . '" alt="' . self::e($pz['title']) . '"></div>' : '')
            . '<div class="glq-pt">' . self::e($pz['title']) . '</div>'
            . ($pay !== '' ? '<div class="glq-pv">' . self::e($pay) . '</div>' : '')
            . (!$compact && $pz['until'] !== '' ? '<div class="glq-pu">' . ($pz['running'] ? 'Teilnahme bis ' : 'Beendet am ')
                . self::e($pz['until']) . '</div>' : '')
            . '</div>';
    }

    private static function prizeChip(array $pz): string
    {
        return '<div class="glq-chip">'
            . ($pz['image'] !== '' ? '<img src="' . self::e($pz['image']) . '" alt="">' : '<span aria-hidden="true">&#127873;</span>')
            . '<span>Gewinne: <b>' . self::e($pz['title']) . '</b></span></div>';
    }

    /**
     * Einwilligungstext bei Gewinnspiel (HTML, sicher maskiert). Ersetzt den
     * Text des Formular-Haekchens. Enthalten sein muss: Teilnahme, Newsletter,
     * wer schreibt, worueber, Widerruf, Bedingungen, Datenschutz.
     * Null = kein Gewinnspiel, Formulartext bleibt.
     */
    public static function consentHtml(array $quiz): ?string
    {
        $lg = $quiz['legal'] ?? [];
        if ((int)($lg['raffle_id'] ?? 0) <= 0) return null;
        $org   = ($lg['organizer'] ?? '') !== '' ? self::e($lg['organizer']) : 'dem Veranstalter';
        $topic = ($lg['topic'] ?? '') !== '' ? self::e($lg['topic']) : 'Tipps, Neuigkeiten und passende Angebote';
        $terms = ($quiz['slug'] ?? '') !== ''
            ? '<a href="' . self::e(self::base() . '/q/' . $quiz['slug'] . '/teilnahme') . '" target="_blank" rel="noopener">Teilnahmebedingungen</a>'
            : 'Teilnahmebedingungen';
        $priv = ($lg['privacy_url'] ?? '') !== ''
            ? '<a href="' . self::e($lg['privacy_url']) . '" target="_blank" rel="noopener">Datenschutzerklärung</a>'
            : 'Datenschutzerklärung';
        return 'Ich möchte am Gewinnspiel teilnehmen und melde mich dafür zum kostenlosen E-Mail-Newsletter von '
            . $org . ' an (' . $topic . '). Diese Einwilligung kann ich jederzeit über den Abmeldelink in jeder '
            . 'E-Mail widerrufen. Es gelten die ' . $terms . ' und die ' . $priv . '.';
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
            // v1.2: mittig, Preis-Karte, Chip, Raster
            . $sc . ' .glq-h1,' . $sc . ' .glq-h2,' . $sc . ' .glq-n,' . $sc . ' .glq-p{text-align:center}'
            . $sc . ' .glq-back{display:block;margin:18px auto 0}'
            . $sc . ' .glq-check{margin:0 auto 14px}'
            . $sc . ' .glq-prize{text-align:center;background:var(--card);border:2px solid var(--ac);border-radius:calc(var(--r) + 6px);'
            . 'padding:16px 16px 18px;margin:0 0 20px;box-shadow:0 14px 34px -18px var(--ac)}'
            . $sc . ' .glq-prize.sm{padding:12px;margin:0 0 16px}'
            . $sc . ' .glq-pl{display:inline-block;font-size:12px;font-weight:800;letter-spacing:.08em;text-transform:uppercase;'
            . 'background:var(--ac);color:var(--on);border-radius:99px;padding:5px 12px;margin:0 0 12px}'
            . $sc . ' .glq-pimg{background:#fff;border-radius:var(--r);padding:10px;margin:0 auto 12px;max-width:260px}'
            . $sc . ' .glq-prize.sm .glq-pimg{max-width:120px;padding:6px;margin-bottom:8px}'
            . $sc . ' .glq-pimg img{display:block;width:100%;aspect-ratio:1/1;object-fit:contain}'
            . $sc . ' .glq-pt{font-family:' . $t['head'] . ';font-weight:' . (int)$t['weight'] . ';font-size:22px;line-height:1.2;color:var(--tx)}'
            . $sc . ' .glq-prize.sm .glq-pt{font-size:17px}'
            . $sc . ' .glq-pv{font-size:14px;color:var(--mu);margin-top:4px}'
            . $sc . ' .glq-pu{font-size:13px;font-weight:700;color:var(--ac);margin-top:8px}'
            . $sc . ' .glq-chip{display:flex;align-items:center;justify-content:center;gap:8px;margin:0 auto 14px;'
            . 'width:max-content;max-width:100%;background:var(--card);border:1px solid var(--ln);border-radius:99px;'
            . 'padding:5px 12px 5px 5px;font-size:13px;color:var(--mu)}'
            . $sc . ' .glq-chip img{width:28px;height:28px;border-radius:50%;object-fit:contain;background:#fff}'
            . $sc . ' .glq-chip span:first-child:not(:last-child){font-size:18px;padding-left:6px}'
            . $sc . ' .glq-chip b{color:var(--tx)}'
            . $sc . ' .glq-grid{display:grid;grid-template-columns:1fr 1fr;gap:10px}'
            . $sc . ' .glq-grid .glq-a{flex-direction:column;justify-content:center;text-align:center;aspect-ratio:1/1;'
            . 'min-height:0;padding:12px 10px;gap:8px;font-size:15px}'
            . $sc . ' .glq-grid .glq-e{font-size:38px}'
            . $sc . ' .glq-grid .glq-a:last-child:nth-child(odd){grid-column:1/-1;aspect-ratio:auto;min-height:88px}'
            . $sc . ' form label span a{color:var(--tx)!important}'
            . '@media (prefers-reduced-motion:reduce){' . $sc . ' .glq-s.on{animation:none}' . $sc . ' .glq-bar i{transition:none}}'
            . '</style>';
    }

    // ────────────────────────────────────────────── Landingpage

    /**
     * Footer der Quiz-Seite: Meta-Hinweis + Rechtslinks. Farben aus dem
     * Thema, damit er auf dunklen und hellen Designs lesbar bleibt.
     */
    public static function footer(array $quiz, bool $cookieLink): string
    {
        $t  = self::THEMES[$quiz['theme']] ?? self::THEMES['neutral'];
        $lg = $quiz['legal'] ?? [];
        $raffle = (int)($lg['raffle_id'] ?? 0) > 0;

        $links = [];
        if (($lg['impressum_url'] ?? '') !== '') $links[] = '<a href="' . self::e($lg['impressum_url']) . '" target="_blank" rel="noopener">Impressum</a>';
        if (($lg['privacy_url'] ?? '') !== '')   $links[] = '<a href="' . self::e($lg['privacy_url']) . '" target="_blank" rel="noopener">Datenschutz</a>';
        if ($raffle && ($quiz['slug'] ?? '') !== '') {
            $links[] = '<a href="' . self::e(self::base() . '/q/' . $quiz['slug'] . '/teilnahme') . '" target="_blank" rel="noopener">Teilnahmebedingungen</a>';
        }
        if ($cookieLink) $links[] = '<a href="#" id="glf-cb-open">Cookie-Einstellungen</a>';

        $meta = $raffle
            ? 'Dieses Gewinnspiel steht in keiner Verbindung zu Facebook oder Instagram und wird in keiner Weise '
              . 'von Meta gesponsert, unterstützt oder organisiert. Ansprechpartner ist ausschließlich der Veranstalter.'
            : 'Diese Seite ist nicht Teil von Facebook oder Instagram und wird nicht von Meta unterstützt. '
              . 'Facebook und Instagram sind Marken von Meta Platforms, Inc.';

        return '<footer style="background:' . $t['solid'] . ';color:' . $t['muted'] . ';font:12.5px/1.6 -apple-system,'
            . 'BlinkMacSystemFont,\'Segoe UI\',Roboto,Arial,sans-serif;padding:22px 20px calc(26px + env(safe-area-inset-bottom));'
            . 'text-align:center"><div style="max-width:560px;margin:0 auto">'
            . '<p style="margin:0 0 10px">' . self::e($meta) . '</p>'
            . ($links ? '<p style="margin:0">' . str_replace('<a ', '<a style="color:' . $t['text'] . ';margin:0 8px;text-decoration:underline" ', implode(' ', $links)) . '</p>' : '')
            . '</div></footer>';
    }

    /**
     * Teilnahmebedingungen als eigene Seite — aus Gewinnspiel und
     * Veranstalterangaben erzeugt. Eine VORLAGE: der Veranstalter traegt
     * die Verantwortung fuer den Inhalt.
     */
    public static function termsPage(object $form, array $quiz): string
    {
        $wid = (int)$form->webapp_id;
        $lg  = $quiz['legal'];
        $r   = self::raffle((int)$lg['raffle_id'], $wid);
        $t   = self::THEMES[$quiz['theme']] ?? self::THEMES['neutral'];

        $org  = self::e($lg['organizer'] ?: 'der Veranstalter');
        $addr = nl2br(self::e($lg['address']));
        $mail = self::e($lg['email']);
        $end  = '';
        $prize = 'einen Sachpreis';
        $win  = 1;
        $title = 'Gewinnspiel';
        if ($r) {
            try {
                $d = new \DateTimeImmutable((string)$r->ends_at, new \DateTimeZone('UTC'));
                $end = $d->setTimezone(new \DateTimeZone('Europe/Berlin'))->format('d.m.Y, H:i') . ' Uhr';
            } catch (\Throwable $e) {
                $end = '';
            }
            $prize = self::e((string)$r->prize) ?: $prize;
            $win   = max(1, (int)$r->winners);
            $title = self::e((string)$r->title) ?: $title;
        }
        $priv = $lg['privacy_url'] !== '' ? '<a href="' . self::e($lg['privacy_url']) . '">Datenschutzerklärung</a>' : 'Datenschutzerklärung';

        // Auszahlungsart — muss mit der Aussage auf der Seite uebereinstimmen.
        $pv   = (int)($quiz['prize']['value'] ?? 0);
        $val  = $pv > 0 ? number_format($pv, 0, ',', '.') . ' €' : '';
        $mode = (string)($quiz['prize']['mode'] ?? 'item');
        if ($mode === 'cash') {
            $pay = 'Der Gewinn wird nicht als Sachpreis versendet, sondern als Geldbetrag'
                . ($val !== '' ? ' in Höhe von ' . $val : ' in Höhe des genannten Werts')
                . ' per Überweisung auf ein vom Gewinner angegebenes Konto ausgezahlt.';
        } elseif ($mode === 'voucher') {
            $pay = 'Der Gewinn wird als Gutschein' . ($val !== '' ? ' im Wert von ' . $val : '')
                . ' per E-Mail übermittelt. Eine Barauszahlung ist ausgeschlossen.';
        } else {
            $pay = 'Der Gewinn wird als Sachpreis an eine vom Gewinner angegebene Anschrift in Deutschland, '
                . 'Österreich oder der Schweiz versendet. Eine Barauszahlung ist ausgeschlossen.';
        }

        $sec = [
            ['1. Veranstalter', 'Veranstalter des Gewinnspiels „' . $title . '“ ist ' . $org
                . ($addr !== '' ? ',<br>' . $addr : '') . ($mail !== '' ? '<br>E-Mail: ' . $mail : '') . '.'],
            ['2. Teilnahme', 'Teilnahmeberechtigt sind natürliche Personen ab 18 Jahren mit Wohnsitz in Deutschland, '
                . 'Österreich oder der Schweiz. Die Teilnahme ist kostenlos und unabhängig vom Kauf einer Ware oder '
                . 'Dienstleistung. Teilgenommen wird, indem die Fragen auf der Aktionsseite beantwortet, eine eigene '
                . 'E-Mail-Adresse eingetragen und die Anmeldung über den Link in der Bestätigungsmail bestätigt wird. '
                . ($end !== '' ? 'Teilnahmeschluss ist der ' . $end . '. ' : '')
                . 'Jede Person darf nur einmal teilnehmen.'],
            ['3. Newsletter', 'Die Teilnahme ist mit der Anmeldung zum kostenlosen E-Mail-Newsletter von ' . $org
                . ' verbunden' . (($lg['topic'] ?? '') !== '' ? ' (' . self::e($lg['topic']) . ')' : '')
                . '. Die Anmeldung ist die Voraussetzung für die Teilnahme; darauf wird vor dem Absenden ausdrücklich '
                . 'hingewiesen. Die Einwilligung kann jederzeit über den Abmeldelink in jeder E-Mail widerrufen werden. '
                . 'Wer sich vor der Auslosung abmeldet, nimmt an der Auslosung nicht mehr teil.'],
            ['4. Gewinn und Ermittlung', 'Verlost ' . ($win === 1 ? 'wird ' : 'werden ') . $win . '× ' . $prize
                . ($val !== '' ? ' im Wert von je ' . $val : '') . '. ' . $pay . ' '
                . 'Die Gewinner werden nach Teilnahmeschluss unter allen bestätigten Teilnehmern per Zufallsverfahren '
                . 'ermittelt. Das Verfahren ist kryptografisch gesichert und nachträglich überprüfbar. Die Gewinner '
                . 'werden per E-Mail benachrichtigt. Meldet sich ein Gewinner nicht innerhalb von 14 Tagen, verfällt '
                . 'der Gewinn und es wird ein Ersatzgewinner ausgelost. Der Gewinn ist nicht übertragbar.'],
            ['5. Ausschluss', 'Ausgeschlossen werden Teilnehmer, die falsche Angaben machen, mehrfach oder mit '
                . 'Wegwerf-Adressen teilnehmen, technische Hilfsmittel zur Manipulation einsetzen oder gegen diese '
                . 'Bedingungen verstoßen. In diesen Fällen kann ein Gewinn auch nachträglich aberkannt werden.'],
            ['6. Datenschutz', 'Die angegebenen Daten werden ausschließlich zur Durchführung des Gewinnspiels und '
                . 'für den Newsletter verarbeitet. Einzelheiten stehen in der ' . $priv . '.'],
            ['7. Keine Verbindung zu Meta', 'Das Gewinnspiel steht in keiner Verbindung zu Facebook oder Instagram '
                . 'und wird in keiner Weise von Meta gesponsert, unterstützt oder organisiert. Meta ist nicht '
                . 'Ansprechpartner für das Gewinnspiel. Jeder Teilnehmer stellt Meta von Ansprüchen im Zusammenhang '
                . 'mit dem Gewinnspiel frei.'],
            ['8. Schlussbestimmungen', 'Der Veranstalter kann das Gewinnspiel aus wichtigem Grund vorzeitig beenden, '
                . 'insbesondere wenn eine ordnungsgemäße Durchführung nicht mehr gewährleistet ist. Es gilt deutsches '
                . 'Recht. Der Rechtsweg ist hinsichtlich der Gewinnermittlung ausgeschlossen.'],
        ];

        $body = '';
        foreach ($sec as $x) {
            $body .= '<h2 style="font-size:17px;margin:26px 0 8px;color:#0f172a">' . $x[0] . '</h2>'
                . '<p style="margin:0;color:#334155">' . $x[1] . '</p>';
        }

        return '<!doctype html><html lang="de"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width,initial-scale=1">'
            . '<meta name="robots" content="noindex"><title>Teilnahmebedingungen – ' . $title . '</title></head>'
            . '<body style="margin:0;background:#f8fafc;font:15px/1.7 -apple-system,BlinkMacSystemFont,\'Segoe UI\','
            . 'Roboto,Arial,sans-serif"><main style="max-width:720px;margin:0 auto;padding:32px 20px 60px">'
            . '<div style="height:5px;width:64px;border-radius:9px;background:' . $t['accent'] . ';margin:0 0 18px"></div>'
            . '<h1 style="font-size:26px;line-height:1.25;margin:0 0 6px;color:#0f172a">Teilnahmebedingungen</h1>'
            . '<p style="margin:0;color:#64748b">' . $title . '</p>' . $body
            . '</main></body></html>';
    }

    // ────────────────────────────────────────────── Helfer

    private static function https($v): string
    {
        $v = trim((string)$v);
        return (preg_match('~^https://~i', $v) && filter_var($v, FILTER_VALIDATE_URL)) ? mb_substr($v, 0, 500) : '';
    }

    /** Mehrzeiliger Klartext (Anschrift): Zeilen bleiben, hoechstens 5. */
    private static function lines(string $v, int $max): string
    {
        $v = str_replace(["\r\n", "\r"], "\n", strip_tags($v));
        $rows = [];
        foreach (explode("\n", $v) as $l) {
            $l = self::txt($l, 120);
            if ($l !== '') $rows[] = $l;
            if (count($rows) >= 5) break;
        }
        return mb_substr(implode("\n", $rows), 0, $max);
    }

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
