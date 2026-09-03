<?php
/**
 * ArYearMailService v1.2 (03.09.2026)
 * v1.2: NACHSCHUB FUER DIE BIBLIOTHEK. Bisher entstanden je Angebot genau
 *       zwei Texte (INITIAL_ANGLES) — und nie mehr. Sechs Aufhaenger sind
 *       definiert, aber vier davon wurden nie geschrieben: bei drei
 *       Angeboten und drei Sendungen je Woche war ein Kontakt nach gut
 *       zwei Wochen durch, und der Motor lief leer.
 *       Jetzt prueft tick(), wenn kein Auftrag ansteht, ob eine AKTIVE
 *       Kampagne duenn steht, und legt einen Auffuell-Auftrag an — je
 *       Woche hoechstens einen Aufhaenger mehr je Angebot, bis alle sechs
 *       stehen. Entwuerfe bekommen keinen Nachschub: was nicht sendet,
 *       braucht keine Texte. Das Ziel steht im Auftrag (payload.target),
 *       weil der Hintergrundlauf den Ausloeser nicht mehr kennt.
 * v1.1: STIL UND STIMME KOMMEN AUS DER KAMPAGNE. Der Aufbau jeder Mail
 *       stand fest im Prompt — Mehrwert, dann Angebot. Gut, aber bei
 *       hundert Mails im Jahr immer dieselbe Melodie. Aufbau und Klang
 *       liegen jetzt in ArYearStyleCatalog und werden je Kampagne gewaehlt
 *       (persona.style / persona.voice).
 *       WAS BEWUSST NICHT WAEHLBAR IST: die Rechtsregeln darunter. Sie
 *       stehen NACH dem Stilblock im Prompt und gelten unveraendert —
 *       sonst waere die Wahl einer Stilrichtung ein Weg, die Bremse zu
 *       loesen.
 *
 * Schreibt die Textbibliothek der Dauer-Kampagne: je Angebot mehrere
 * Mails mit unterschiedlichem Aufhaenger.
 *
 * WARUM TEXTE JE ANGEBOT UND NICHT JE KONTAKT: bei zweitausend Empfaengern
 * waere ein eigener Text je Person zweitausend KI-Aufrufe fuer eine einzige
 * Sendung. Die Bibliothek entsteht einmal; personalisiert wird beim Versand
 * ueber den Namen und darueber, WELCHE Mail wer bekommt — das ist die
 * Entscheidung, auf die es ankommt.
 *
 * WARUM MEHRERE AUFHAENGER JE ANGEBOT: bei vier Mails die Woche laeuft
 * dasselbe Angebot im Jahr mehrfach. Mit einem einzigen Text waere das eine
 * sichtbare Wiederholung. Derselbe Link, aber einmal ueber den Nutzen,
 * einmal ueber den typischen Fehler, einmal ueber den Vergleich — das liest
 * sich wie drei verschiedene Mails.
 *
 * WARUM IM HINTERGRUND: hundert Angebote sind hundert Texte. Der Cron
 * schreibt fuenf je Lauf; der Versand kann derweil schon mit dem beginnen,
 * was fertig ist — ArOfferPicker uebergeht Angebote ohne Text.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class ArYearMailService
{
    /** So viele Angebote je Cron-Lauf. Mehr passt nicht ins Fenster. */
    private const STEP = 5;

    /** Reihenfolge der Aufhaenger. Der erste entsteht zuerst fuer alle. */
    public const ANGLES = [
        'nutzen'    => 'Konkreter Nutzen: was der Leser sofort mitnimmt.',
        'fehler'    => 'Der haeufigste Fehler beim Thema und wie man ihn vermeidet.',
        'vergleich' => 'Womit Leute es sonst versuchen und warum das oft schiefgeht.',
        'frage'     => 'Eine typische Leserfrage aufgreifen und beantworten.',
        'situation' => 'Eine alltaegliche Situation, in der das Thema ploetzlich zaehlt.',
        'ueberblick' => 'Kurzer Ueberblick ueber die Moeglichkeiten, dann die Empfehlung.',
    ];

    /** So viele Aufhaenger bekommt jedes Angebot beim Aufbau. */
    private const INITIAL_ANGLES = 2;

    /** Fruehestens nach so vielen Tagen kommt der naechste Nachschub. */
    private const TOPUP_DAYS = 7;

    public static function queue(int $flowId, int $wid, int $userId, int $target = 0): int
    {
        if ($flowId <= 0) return 0;
        try {
            $db = Database::getInstance();
            $ex = $db->queryOne(
                "SELECT id FROM ar_year_jobs WHERE flow_id = ? AND kind = 'mails'
                   AND status IN ('queued','running') LIMIT 1",
                [$flowId]
            );
            if ($ex) return (int)$ex->id;

            // Das Ziel steht im Auftrag: der Hintergrundlauf kennt den
            // Ausloeser nicht mehr. Ohne Ziel gilt der Aufbauwert.
            $payload = null;
            if ($target > self::INITIAL_ANGLES) {
                $payload = json_encode(['target' => min($target, count(self::ANGLES))]);
            }
            return (int)$db->insert(
                "INSERT INTO ar_year_jobs (flow_id, webapp_id, user_id, kind, payload, status)
                 VALUES (?, ?, ?, 'mails', ?, 'queued')",
                [$flowId, $wid, $userId, $payload]
            );
        } catch (\Throwable $e) {
            error_log('[ArYearMail] queue: ' . $e->getMessage());
            return 0;
        }
    }

    /** Ein Stueck abarbeiten. Rueckgabe: Anzahl geschriebener Mails. */
    public static function tick(): int
    {
        $db = Database::getInstance();
        $job = $db->queryOne(
            "SELECT * FROM ar_year_jobs
              WHERE kind = 'mails' AND status IN ('queued','running')
              ORDER BY id ASC LIMIT 1"
        );
        if (!$job) {
            // Nichts zu tun — Gelegenheit, eine duenne Bibliothek aufzufuellen.
            self::topUp();
            return 0;
        }
        $db->execute("UPDATE ar_year_jobs SET status = 'running' WHERE id = ?", [(int)$job->id]);

        $p = json_decode((string)($job->payload ?? ''), true) ?: [];
        $target = max(self::INITIAL_ANGLES,
            min(count(self::ANGLES), (int)($p['target'] ?? self::INITIAL_ANGLES)));

        $flowId = (int)$job->flow_id;
        $todo = self::pending($flowId, self::STEP, $target);
        if (!$todo) {
            $db->execute(
                "UPDATE ar_year_jobs SET status = 'done', message = ? WHERE id = ?",
                ['Texte stehen bereit.', (int)$job->id]
            );
            return 0;
        }

        $n = 0;
        try {
            $n = self::write($flowId, (int)$job->webapp_id, $todo);
        } catch (\Throwable $e) {
            error_log('[ArYearMail] tick: ' . $e->getMessage());
        }

        $db->execute(
            "UPDATE ar_year_jobs SET cursor_pos = cursor_pos + ?, status = 'queued', message = ?
              WHERE id = ?",
            [$n, ((int)$job->cursor_pos + $n) . ' Mails geschrieben', (int)$job->id]
        );
        return $n;
    }

    // ────────────────────────────────────────────── Nachschub

    /**
     * Eine aktive Kampagne mit duenner Bibliothek auffuellen — hoechstens
     * eine je Aufruf, hoechstens ein Aufhaenger mehr je Woche.
     *
     * WARUM SCHRITTWEISE: alle sechs Aufhaenger sofort zu schreiben, hiesse
     * bei hundert Angeboten vierhundert KI-Aufrufe auf einen Schlag — fuer
     * Texte, die erst in Monaten gebraucht werden. Ein Aufhaenger je Woche
     * haelt die Bibliothek dem Versand immer eine Laenge voraus.
     */
    private static function topUp(): void
    {
        try {
            $db = Database::getInstance();
            $flows = $db->query(
                "SELECT f.id, f.webapp_id, f.owner_user_id FROM ar_flows f
                  WHERE f.status = 'active'
                    AND EXISTS (SELECT 1 FROM ar_year_offers o
                                 WHERE o.flow_id = f.id AND o.status = 'active')
                    AND NOT EXISTS (SELECT 1 FROM ar_year_jobs j
                                     WHERE j.flow_id = f.id AND j.kind = 'mails'
                                       AND (j.status IN ('queued','running')
                                            OR j.updated_at > DATE_SUB(NOW(), INTERVAL "
                                            . self::TOPUP_DAYS . " DAY)))
                  LIMIT 5"
            ) ?: [];

            foreach ($flows as $f) {
                $r = $db->queryOne(
                    "SELECT MIN(c) AS thin FROM (
                        SELECT COUNT(m.id) AS c
                          FROM ar_year_offers o
                          LEFT JOIN ar_year_mails m ON m.offer_id = o.id
                         WHERE o.flow_id = ? AND o.status = 'active'
                         GROUP BY o.id) t",
                    [(int)$f->id]
                );
                $thin = (int)($r->thin ?? 0);
                if ($thin >= count(self::ANGLES)) continue;

                self::queue((int)$f->id, (int)$f->webapp_id,
                    (int)($f->owner_user_id ?? 0), $thin + 1);
                return;   // einer je Lauf genuegt — der Cron kommt jede Minute
            }
        } catch (\Throwable $e) {
            error_log('[ArYearMail] topUp: ' . $e->getMessage());
        }
    }

    // ────────────────────────────────────────────── Auswahl

    /**
     * Angebote, denen zum Ziel noch ein Aufhaenger fehlt — die duennsten
     * zuerst. So bekommt erst jedes Angebot einen Text, bevor eines zwei hat.
     */
    private static function pending(int $flowId, int $limit, int $target = self::INITIAL_ANGLES): array
    {
        $target = max(1, min(count(self::ANGLES), $target));
        try {
            return Database::getInstance()->query(
                "SELECT o.*, COUNT(m.id) AS have
                   FROM ar_year_offers o
                   LEFT JOIN ar_year_mails m ON m.offer_id = o.id
                  WHERE o.flow_id = ? AND o.status = 'active'
                  GROUP BY o.id
                 HAVING have < " . $target . "
                  ORDER BY have ASC, o.strength DESC, o.id ASC
                  LIMIT " . max(1, min(20, $limit)),
                [$flowId]
            ) ?: [];
        } catch (\Throwable $e) {
            error_log('[ArYearMail] pending: ' . $e->getMessage());
            return [];
        }
    }

    /** Welcher Aufhaenger diesem Angebot noch fehlt. */
    private static function nextAngle(int $offerId): string
    {
        try {
            $rows = Database::getInstance()->query(
                "SELECT angle FROM ar_year_mails WHERE offer_id = ?", [$offerId]
            ) ?: [];
        } catch (\Throwable $e) {
            return 'nutzen';
        }
        $have = [];
        foreach ($rows as $r) $have[(string)$r->angle] = true;
        foreach (array_keys(self::ANGLES) as $a) {
            if (!isset($have[$a])) return $a;
        }
        return '';
    }

    // ────────────────────────────────────────────── Schreiben

    private static function write(int $flowId, int $wid, array $offers): int
    {
        $persona = self::persona($flowId);
        $jobs = [];
        foreach ($offers as $o) {
            $angle = self::nextAngle((int)$o->id);
            if ($angle === '') continue;
            $jobs[] = ['offer' => $o, 'angle' => $angle];
        }
        if (!$jobs) return 0;

        $data = self::ask($wid, $jobs, $persona);
        if (!is_array($data)) return 0;
        $items = is_array($data['mails'] ?? null) ? $data['mails'] : [];

        $db = Database::getInstance();
        $n = 0;
        foreach ($items as $it) {
            if (!is_array($it)) continue;
            $i = (int)($it['i'] ?? -1);
            if (!isset($jobs[$i])) continue;
            $o = $jobs[$i]['offer'];
            $subject = mb_substr(trim((string)($it['subject'] ?? '')), 0, 200);
            $body    = self::linkify((string)($it['body_html'] ?? ''), (string)$o->url);
            if ($subject === '' || $body === '') continue;
            try {
                // INSERT IGNORE: der eindeutige Schluessel auf (offer_id, angle)
                // faengt einen doppelt gelaufenen Hintergrundlauf ab.
                $db->execute(
                    "INSERT IGNORE INTO ar_year_mails
                       (flow_id, offer_id, angle, subject, body_html, status)
                     VALUES (?, ?, ?, ?, ?, 'ready')",
                    [$flowId, (int)$o->id, $jobs[$i]['angle'], $subject, $body]
                );
                $n++;
            } catch (\Throwable $e) {
                error_log('[ArYearMail] insert: ' . $e->getMessage());
            }
        }
        return $n;
    }

    private static function persona(int $flowId): array
    {
        try {
            $r = Database::getInstance()->queryOne(
                "SELECT persona FROM ar_flows WHERE id = ? LIMIT 1", [$flowId]
            );
            $p = $r ? json_decode((string)($r->persona ?? ''), true) : null;
            return is_array($p) ? $p : [];
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * Platzhalter durch den echten Link ersetzen. Fehlt er und steht auch
     * sonst kein Link im Text, wird einer angehaengt — eine Mail ohne Weg
     * zum Angebot waere sinnlos.
     */
    private static function linkify(string $html, string $url): string
    {
        $html = trim(mb_substr($html, 0, 18000));
        if ($html === '' || !preg_match('~^https?://~i', $url)) return $html;
        $a = '<p><a href="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '">'
            . 'Hier ansehen</a></p>';
        if (strpos($html, '{{LINK}}') !== false) return str_replace('{{LINK}}', $a, $html);
        if (stripos($html, '<a ') !== false) return $html;
        return $html . $a;
    }

    // ────────────────────────────────────────────── KI

    private static function ask(int $wid, array $jobs, array $persona)
    {
        $sv = ArYearStyleCatalog::normalize(
            $persona['style'] ?? '', $persona['voice'] ?? ''
        );

        $pers = "\n\nDEINE STIMME:\n" . ArYearStyleCatalog::voicePrompt($sv['voice']);
        if (!empty($persona['rolle']) || !empty($persona['ton'])) {
            $pers .= "\nRolle: " . (string)($persona['rolle'] ?? '')
                . "\nTon: "   . (string)($persona['ton'] ?? '')
                . "\nHintergrund: " . (string)($persona['story'] ?? '')
                . "\nBleibe in dieser Figur. Sie schreibt das ganze Jahr dieselbe Liste an.";
        }

        $system = "Du bist E-Mail-Texter fuer den deutschen Markt (DACH). Du schreibst "
            . "Mails an eine Liste, die diese Figur seit Monaten kennt. Du-Form, warm, "
            . "konkret." . $pers . "\n\n"
            . "AUFBAU JEDER MAIL (verbindlich):\n"
            . ArYearStyleCatalog::stylePrompt($sv['style']) . "\n\n"
            // Diese Regeln stehen NACH dem Stilblock und sind nicht waehlbar.
            . "REGELN (gelten immer, unabhaengig vom Stil):\n"
            . "- 150 bis 280 Woerter. body_html nur mit <p>, <strong>, <ul>, <li>, <br>.\n"
            . "- {name} wird beim Versand durch den Vornamen ersetzt. Genau einmal "
            . "verwenden, in der Anrede.\n"
            . "- Betreff ohne Ausrufezeichen, ohne Grossbuchstabenwoerter, ohne Emoji, "
            . "unter 60 Zeichen. Neugier statt Schreierei.\n"
            . "- Kuendige NICHT an, dass Werbung oder Empfehlungen folgen, und nenne die "
            . "Mail nicht 'Produktempfehlung'. Der Leser merkt selbst, was es ist.\n"
            . "- ERFINDE NIEMALS Zahlen, Preise, Renditen, Studien, Erfolge oder "
            . "Testimonials. Nur was im Aufhaenger steht, darf genannt werden.\n"
            . "- Keine Heils-, Gesundheits- oder Einkommensversprechen (UWG). Keine "
            . "Formulierungen wie 'garantiert', 'sicheres Einkommen', 'risikofrei'.\n"
            . "- Bei Finanzthemen kein Rat zu einer konkreten Anlageentscheidung; "
            . "einordnen statt empfehlen.\n\n"
            . "Antworte AUSSCHLIESSLICH mit validem JSON, ohne Markdown:\n"
            . '{"mails":[{"i":0,"subject":"","body_html":""}]}'
            . "\nDas Feld i ist die Nummer aus der Liste. Gib zu JEDEM Eintrag eine Mail.";

        $user = '';
        foreach ($jobs as $i => $j) {
            $o = $j['offer'];
            $user .= "[" . $i . "] " . (string)$o->title . "\n"
                . 'Aufhaenger: ' . (string)$o->hook . "\n"
                . 'Blickwinkel dieser Mail: ' . (self::ANGLES[$j['angle']] ?? '') . "\n\n";
        }

        try {
            $ai  = new AiService();
            $res = $ai->chat($system, [['role' => 'user', 'content' => $user]],
                $ai->resolveModel($wid), $wid, 0.75, 6000);
        } catch (\Throwable $e) {
            error_log('[ArYearMail] ai: ' . $e->getMessage());
            return null;
        }
        return self::parseJson((string)($res['content'] ?? ''));
    }

    private static function parseJson(string $t)
    {
        $t = preg_replace('/^```(?:json)?\s*|\s*```$/m', '', trim($t));
        $d = json_decode($t, true);
        if (is_array($d)) return $d;
        $s = strcspn($t, '{');
        $e = strrpos($t, '}');
        if ($e !== false && $e > $s) return json_decode(substr($t, $s, $e - $s + 1), true);
        return null;
    }
}
