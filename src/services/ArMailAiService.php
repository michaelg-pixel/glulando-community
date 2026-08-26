<?php
/**
 * ArMailAiService v1.0 (26.08.2026)
 *
 * Schreibt EINE Mail neu — im Kampagnen-Editor und im Sequenz-Editor.
 *
 * WARUM NICHT IN ArFunnelAiService: der baut ganze Strecken, laeuft eine
 * Minute und liest Verkaufsseiten. Hier geht es um einen kurzen Aufruf auf
 * vorhandenem Text. Zusammengelegt waere die Datei ueber 400 Zeilen und
 * jede Aenderung an der einen Haelfte ein Risiko fuer die andere.
 *
 * LINKS BLEIBEN: das Modell bekommt die Anweisung, vorhandene <a>-Links
 * unveraendert zu uebernehmen. Verschwindet der Link trotzdem, wird der
 * bekannte Button-Link wieder angehaengt — eine Verkaufsmail ohne Link
 * waere unbrauchbar.
 */

namespace Glulando\Services;

class ArMailAiService
{
    /**
     * @return array{ok:bool,msg:string,subject?:string,body_html?:string}
     */
    public static function rewrite(int $wid, string $subject, string $body,
                                   string $instruction = '', string $ctaUrl = ''): array
    {
        $subject = trim(mb_substr($subject, 0, 200));
        $body    = trim(mb_substr($body, 0, 12000));
        if ($subject === '' && $body === '') {
            return ['ok' => false, 'msg' => "Es gibt noch keinen Text zum \u{00DC}berarbeiten."];
        }

        $system = "Du bist Verkaufstexter fuer den deutschen Markt (DACH). "
            . "Du ueberarbeitest EINE E-Mail. Sprache Deutsch, Du-Form, warm und konkret.\n\n"
            . "REGELN:\n"
            . "- Inhalt und Angebot bleiben dieselben. ERFINDE KEINE Preise, Zahlen, "
            . "Studien, Testimonials oder URLs, die nicht schon im Text stehen.\n"
            . "- Vorhandene <a href=\"...\">-Links unveraendert uebernehmen.\n"
            . "- body_html: einfaches HTML, nur <p>, <strong>, <ul>, <li>, <br>, <a>. "
            . "{name} wird durch den Vornamen ersetzt und darf stehen bleiben.\n"
            . "- Keine Heils-, Gesundheits- oder Einkommensversprechen (UWG).\n"
            . "- Betreff hoechstens 70 Zeichen, kein CLICKBAIT in Grossbuchstaben.\n\n"
            . 'Antworte AUSSCHLIESSLICH mit validem JSON, ohne Markdown: '
            . '{"subject":"","body_html":""}';

        $user = "Betreff: " . $subject . "\n\nText:\n" . $body;
        if ($instruction !== '') {
            $user .= "\n\nWas anders sein soll:\n" . mb_substr(trim($instruction), 0, 400);
        } else {
            $user .= "\n\nWas anders sein soll:\nKlarer, konkreter, ein sauberer Spannungsbogen "
                . "und ein eindeutiger naechster Schritt am Ende.";
        }

        try {
            $ai  = new AiService();
            $res = $ai->chat($system, [['role' => 'user', 'content' => $user]],
                $ai->resolveModel($wid), $wid, 0.75, 2500);
        } catch (\Throwable $e) {
            error_log('[ArMailAi] ai: ' . $e->getMessage());
            return ['ok' => false, 'msg' => 'Die KI ist gerade nicht erreichbar.'];
        }

        $d = self::parseJson((string)($res['content'] ?? ''));
        if (!is_array($d)) {
            return ['ok' => false, 'msg' => 'Die KI hat keine verwertbare Antwort geliefert.'];
        }

        $newSub  = trim(mb_substr((string)($d['subject'] ?? ''), 0, 200));
        $newBody = trim(mb_substr((string)($d['body_html'] ?? ''), 0, 18000));
        if ($newBody === '') {
            return ['ok' => false, 'msg' => 'Die KI hat keinen Text geliefert.'];
        }

        // Link gerettet, falls das Modell ihn unterschlagen hat.
        $cta = trim($ctaUrl);
        if ($cta !== '' && preg_match('~^https?://~i', $cta) && stripos($newBody, '<a ') === false) {
            $newBody .= '<p><a href="' . htmlspecialchars($cta, ENT_QUOTES, 'UTF-8') . '">'
                . 'Hier geht es zum Angebot</a></p>';
        }

        return [
            'ok'        => true,
            'msg'       => 'Neu geschrieben.',
            'subject'   => $newSub !== '' ? $newSub : $subject,
            'body_html' => $newBody,
        ];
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
