<?php
/**
 * ArSequenceAiService v1.1 (03.09.2026)
 *
 * v1.1: + SCHREIBSTIL DES KONTOS. Der in ArStyleService gespeicherte Stil
 *       (Framework AIDA/PAS/BAB/HSO/4U + eigene Tonalitaet) wird an das
 *       System-Prompt der Serien-Erzeugung angehaengt. Kein gesetzter
 *       Stil = exakt das bisherige Verhalten (promptBlock liefert '').
 *
 * Erzeugt eine KOMPLETTE Sequenz aus einem Thema: Name, mehrere Mails mit
 * Spannungsbogen und die Abstaende dazwischen. Bisher musste jede Mail
 * einzeln angelegt werden — bei fuenf Schritten sind das fuenf Blaetter,
 * fuenf Betreffe und fuenf Mal die Frage, was schon gesagt wurde.
 *
 * DIE SEQUENZ BLEIBT INAKTIV. AutoresponderSequenceService::create legt
 * grundsaetzlich mit active = 0 an, und das bleibt so. Eine von der KI
 * geschriebene Serie, die sich selbst scharfstellt, waere die schnellste
 * Art, ungelesenen Text an echte Kontakte zu schicken.
 *
 * AUSLOESER IST IMMER "manual". Welcher Tag oder welches Ereignis die
 * Serie starten soll, weiss nur der Kunde — geraten waere hier schlimmer
 * als offen gelassen.
 *
 * ERSTER SCHRITT OHNE VERZOEGERUNG: die Begruessung kommt sofort beim
 * Einschreiben, alles Weitere im gewaehlten Abstand.
 */

namespace Glulando\Services;

use Glulando\Services\AutoresponderSequenceService as Seq;

class ArSequenceAiService
{
    private const MIN_MAILS = 2;
    private const MAX_MAILS = 7;
    private const MAX_DAYS  = 14;

    /**
     * @return array{ok:bool,msg:string,id?:int,name?:string,steps?:int}
     */
    public static function create(int $wid, int $uid, array $in): array
    {
        $topic = trim(mb_substr((string)($in['topic'] ?? ''), 0, 600));
        if (mb_strlen($topic) < 5) {
            return ['ok' => false, 'msg' => 'Bitte das Thema der Serie in einem Satz beschreiben.'];
        }

        $count = (int)($in['count'] ?? 5);
        if ($count < self::MIN_MAILS) $count = self::MIN_MAILS;
        if ($count > self::MAX_MAILS) $count = self::MAX_MAILS;

        $days = (int)($in['days'] ?? 2);
        if ($days < 1)              $days = 1;
        if ($days > self::MAX_DAYS) $days = self::MAX_DAYS;

        $url = trim((string)($in['url'] ?? ''));
        if ($url !== '' && !preg_match('~^https?://[^\s]{6,500}$~i', $url)) $url = '';

        $draft = self::draft($wid, $topic, $count, $days, $url);
        if (!$draft['ok']) return $draft;

        $name = mb_substr(trim((string)($in['name'] ?? '')) ?: $draft['name'], 0, 120);
        $seqId = Seq::create($wid, $uid, ['name' => $name, 'trigger_type' => 'manual']);
        if ($seqId <= 0) {
            return ['ok' => false, 'msg' => 'Die Sequenz konnte nicht angelegt werden.'];
        }

        $n = 0;
        foreach ($draft['mails'] as $i => $m) {
            $step = Seq::saveStep($seqId, $wid, [
                'delay_hours' => $i === 0 ? 0 : $days * 24,
                'subject'     => $m['subject'],
                'body_html'   => $m['body_html'],
                'cta_url'     => $url,
                'cta_text'    => $url !== '' ? 'Jetzt ansehen' : '',
            ]);
            if ($step > 0) $n++;
        }

        // Eine Sequenz ohne einen einzigen Schritt waere eine leere Huelle
        // in der Liste. Lieber sauber zuruecknehmen als halb dastehen.
        if ($n === 0) {
            Seq::delete($seqId, $wid);
            return ['ok' => false, 'msg' => 'Die Mails konnten nicht gespeichert werden.'];
        }

        return [
            'ok'    => true,
            'msg'   => $n . ' Mails erstellt. Bitte durchlesen, dann starten.',
            'id'    => $seqId,
            'name'  => $name,
            'steps' => $n,
        ];
    }

    // ────────────────────────────────────────────── intern

    /**
     * @return array{ok:bool,msg:string,name?:string,mails?:array<int,array{subject:string,body_html:string}>}
     */
    private static function draft(int $wid, string $topic, int $count, int $days, string $url): array
    {
        $system = "Du bist E-Mail-Texter fuer den deutschen Markt (DACH). "
            . "Du schreibst eine Serie aus GENAU {$count} E-Mails zu einem Thema. "
            . "Sprache Deutsch, Du-Form, warm und konkret.\n\n"
            . "AUFBAU DER SERIE:\n"
            . "- Mail 1: begruessen, Erwartung setzen, sofort einen ersten nuetzlichen Gedanken.\n"
            . "- Mittlere Mails: je EIN eigener Gedanke, keine Wiederholung. Jede Mail muss "
            . "auch allein gelesen funktionieren.\n"
            . "- Letzte Mail: zusammenfassen und EIN klarer naechster Schritt.\n"
            . "- Zwischen den Mails liegen {$days} Tag(e). Beziehe dich nie auf Wochentage "
            . "oder Uhrzeiten.\n\n"
            . "REGELN:\n"
            . "- ERFINDE KEINE Preise, Rabatte, Fristen, Zahlen, Studien oder Testimonials. "
            . "Was nicht im Auftrag steht, kommt nicht in die Mail.\n"
            . "- Je Mail 120 bis 220 Woerter. Ein Gedanke je Absatz.\n"
            . "- Betreff hoechstens 60 Zeichen, keine Grossbuchstaben-Woerter, hoechstens "
            . "ein Ausrufezeichen.\n"
            . "- body_html: einfaches HTML, nur <p>, <strong>, <ul>, <li>, <br>, <a>. "
            . "{name} wird durch den Vornamen ersetzt.\n"
            . "- KEIN Abmeldelink, KEIN Impressum, KEINE Grussformel mit erfundenem Namen.\n"
            . "- Keine Heils-, Gesundheits- oder Einkommensversprechen (UWG).\n"
            . ($url !== ''
                ? "- Setze in die letzte Mail EINEN Link auf {$url}. In den uebrigen Mails "
                  . "hoechstens einen, nur wenn er wirklich passt.\n"
                : "- Es gibt keine Zieladresse. Der naechste Schritt ist eine Antwort auf die Mail.\n")
            . "\nAntworte AUSSCHLIESSLICH mit validem JSON, ohne Markdown:\n"
            . '{"name":"","mails":[{"subject":"","body_html":""}]}';

        // v1.1: Konto-Schreibstil (Framework + Tonalitaet) anhaengen.
        $style = ArStyleService::promptBlock($wid);
        if ($style !== '') $system .= "\n\n" . $style;

        $user = "Thema der Serie:\n" . $topic
            . "\n\nname: kurzer interner Name der Serie, hoechstens 60 Zeichen.";

        try {
            $ai  = new AiService();
            $res = $ai->chat($system, [['role' => 'user', 'content' => $user]],
                $ai->resolveModel($wid), $wid, 0.8, 900 * $count);
        } catch (\Throwable $e) {
            error_log('[ArSeqAi] ai: ' . $e->getMessage());
            return ['ok' => false, 'msg' => 'Die KI ist gerade nicht erreichbar.'];
        }

        $d = self::parseJson((string)($res['content'] ?? ''));
        if (!is_array($d) || empty($d['mails']) || !is_array($d['mails'])) {
            return ['ok' => false, 'msg' => 'Die KI hat keine verwertbare Serie geliefert.'];
        }

        $mails = [];
        foreach ($d['mails'] as $m) {
            if (!is_array($m)) continue;
            $s = trim(mb_substr((string)($m['subject'] ?? ''), 0, 200));
            $b = trim(mb_substr((string)($m['body_html'] ?? ''), 0, 18000));
            if ($s === '' || $b === '') continue;
            $mails[] = ['subject' => $s, 'body_html' => $b];
            if (count($mails) >= $count) break;
        }
        if (!$mails) {
            return ['ok' => false, 'msg' => 'Die KI hat keine vollstaendigen Mails geliefert.'];
        }

        $name = trim(mb_substr((string)($d['name'] ?? ''), 0, 120));
        if ($name === '') $name = 'KI-Serie: ' . mb_substr($topic, 0, 60);

        return ['ok' => true, 'msg' => 'Entwurf erstellt.', 'name' => $name, 'mails' => $mails];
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
