<?php
/**
 * glulando.de — Member VSL Handler v1.0
 * Verarbeitet [VSL_CREATE] Tags aus dem Chat-Agent
 * Erstellt VSL mit TTS + Video Pipeline
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class MemberVslHandler
{
    /**
     * VSL-Creator Prompt-Block fuer den Chat-Agent System-Prompt
     */
    public static function getInstructions(): string
    {
        $t = "VSL-CREATOR (Video Sales Letter erstellen):\n\n";
        $t .= "Du kannst fuer den User ein professionelles Verkaufsvideo (VSL) erstellen.\n";
        $t .= "Ein VSL ist ein Video mit Sprechtext das ein Produkt/Angebot verkauft.\n\n";

        $t .= "WANN VSL VORSCHLAGEN:\n";
        $t .= "- User spricht ueber Verkauf, Marketing, Angebote, Produkte\n";
        $t .= "- User will mehr Kunden gewinnen oder Conversion steigern\n";
        $t .= "- User fragt direkt nach Video, VSL, Verkaufsvideo\n";
        $t .= "- User hat eine Landing Page und braucht ein Video dazu\n";
        $t .= "- User ist unsicher wie er sein Angebot praesentieren soll\n\n";

        $t .= "WENN USER UNSICHER IST — STILE VORSCHLAGEN:\n";
        $t .= "Zeige diese 4 Stile als Auswahl:\n\n";
        $t .= "💔 **Emotional & Storytelling** — Persoenliche Geschichte, zeigt Transformation. Ideal fuer Coaching, Gesundheit, persoenliche Entwicklung.\n";
        $t .= "Beispiel: \"Vor 2 Jahren stand ich am gleichen Punkt wie du...\"\n\n";
        $t .= "📊 **Direkt & Faktenbasiert** — Zahlen, Ergebnisse, Autoritaet. Ideal fuer Business, Tech, B2B.\n";
        $t .= "Beispiel: \"97% meiner Kunden verdoppeln ihren Umsatz in 90 Tagen.\"\n\n";
        $t .= "🎯 **Problem → Loesung** — Schmerz zeigen, dann Angebot als Rettung. Funktioniert fuer 80% aller Produkte.\n";
        $t .= "Beispiel: \"Du postest taeglich aber niemand kauft? Das Problem ist nicht dein Content...\"\n\n";
        $t .= "👑 **Premium & Exklusiv** — Gehobener Ton, Exklusivitaet. Ideal fuer High-Ticket ab 1000 EUR.\n";
        $t .= "Beispiel: \"Das hier ist nicht fuer jeden. Nur fuer die, die wirklich bereit sind.\"\n\n";

        $t .= "CREDIT-KOSTEN (IMMER vorher nennen!):\n";
        $t .= "- Nur Skript: 2 Credits\n";
        $t .= "- Mit Google TTS + Video: 5 Credits\n";
        $t .= "- Mit OpenAI TTS + Video: 7 Credits\n";
        $t .= "- Mit ElevenLabs TTS + Video: 10 Credits\n\n";

        $t .= "ABLAUF:\n";
        $t .= "1. Frage: Was willst du verkaufen?\n";
        $t .= "2. Frage: Wer ist deine Zielgruppe?\n";
        $t .= "3. Schlage Stile vor (wenn User unsicher: alle 4 zeigen mit Beispielen)\n";
        $t .= "4. Frage: Wie lang? (5/10/15 Min) — Empfehlung: unter 200 EUR = 5 Min, ab 500 EUR = 10-15 Min\n";
        $t .= "5. Zeige Credit-Kosten und frage: Voice-Over? (ElevenLabs/OpenAI/Google/Kein)\n";
        $t .= "6. Wenn User alles bestaetigt hat:\n\n";

        $t .= 'Setze am Ende deiner Antwort genau diesen Tag:' . "\n";
        $t .= '[VSL_CREATE]{"topic":"THEMA","audience":"ZIELGRUPPE","style":"STIL","duration":10,"voice":"openai"}[/VSL_CREATE]' . "\n\n";

        $t .= "voice-Werte: elevenlabs, openai, google, none\n";
        $t .= "style-Werte: emotional, fakten, problem_loesung, premium\n\n";

        $t .= "BEI BLOCKADEN (User weiss nicht weiter):\n";
        $t .= "- Sei geduldig und ermutigend. NICHT draengen.\n";
        $t .= "- Stelle eine einfache Frage: \"Was bietest du an?\"\n";
        $t .= "- Gib 3-4 konkrete Beispiele passend zur Nische des Users\n";
        $t .= "- Erklaere: \"Ein VSL funktioniert fuer JEDES Angebot — egal ob Kurs, Coaching oder Produkt.\"\n";
        $t .= "- Biete an, gemeinsam das Thema zu finden\n\n";

        $t .= "WICHTIG:\n";
        $t .= "- Setze den [VSL_CREATE] Tag NUR wenn ALLE Infos gesammelt sind\n";
        $t .= "- Nenne IMMER die Credits VOR der Erstellung\n";
        $t .= "- Frage immer nach Bestaetigung bevor du den Tag setzt\n";
        $t .= "- Bei unsicheren Usern: Stile mit Beispielen zeigen, Empfehlung geben\n";
        $t .= "- Maximal 1 VSL pro Nachricht";

        return $t;
    }

    /**
     * Extrahiert [VSL_CREATE]{...}[/VSL_CREATE] Tag aus AI-Response
     * @return array|null Parsed VSL data oder null
     */
    public static function extractTag(string $text): ?array
    {
        if (preg_match('/\[VSL_CREATE\](.*?)\[\/VSL_CREATE\]/s', $text, $m)) {
            $json = json_decode(trim($m[1]), true);
            if ($json && !empty($json['topic'])) {
                return $json;
            }
        }
        return null;
    }

    /**
     * Entfernt den [VSL_CREATE] Tag aus dem Text
     */
    public static function stripTag(string $text): string
    {
        return trim(preg_replace('/\[VSL_CREATE\].*?\[\/VSL_CREATE\]/s', '', $text));
    }

    /**
     * VSL asynchron erstellen (wird vom Chat-Response getriggert)
     * Gibt sofort VSL-ID zurueck, Pipeline laeuft im Hintergrund
     */
    public static function createFromChat(int $userId, int $webappId, array $vslData): array
    {
        $db = Database::getInstance();
        $topic = $vslData['topic'] ?? 'Mein VSL';
        $audience = $vslData['audience'] ?? '';
        $style = $vslData['style'] ?? 'problem_loesung';
        $duration = (int)($vslData['duration'] ?? 10);
        $voice = $vslData['voice'] ?? 'none';

        $styleLabel = match ($style) {
            'emotional' => 'Emotional & Storytelling',
            'fakten' => 'Direkt & Faktenbasiert',
            'problem_loesung' => 'Problem → Loesung (Klassisch)',
            'premium' => 'Premium & Exklusiv',
            default => 'Problem → Loesung (Klassisch)',
        };

        // Credit-Kosten berechnen
        $creditMap = ['none' => 2, 'google' => 5, 'openai' => 7, 'elevenlabs' => 10];
        $totalCredits = $creditMap[$voice] ?? 2;

        // Credit-Check
        $credits = new CreditService();
        $balance = $credits->getBalance($userId, $webappId);
        if ($balance < $totalCredits) {
            return ['success' => false, 'error' => "Nicht genug Credits. Benoetigt: {$totalCredits}, Guthaben: {$balance}"];
        }

        // VSL in DB anlegen (Draft)
        $ctaTs = (int)($duration * 0.75 * 60);
        $vslId = $db->insert('vsls', [
            'webapp_id'         => $webappId,
            'title'             => $topic,
            'headline'          => $topic,
            'subheadline'       => "Zielgruppe: {$audience} | Stil: {$styleLabel}",
            'video_url'         => '',
            'cta_enabled'       => 1,
            'cta_timestamp'     => $ctaTs,
            'cta_text'          => 'Jetzt sichern!',
            'cta_url'           => '',
            'countdown_enabled' => 1,
            'countdown_minutes' => 15,
            'exit_popup_enabled'=> 0,
            'exit_popup_text'   => '',
            'background_color'  => '#000000',
            'text_color'        => '#FFFFFF',
            'status'            => 'pending',
        ]);

        // Credits abziehen
        $credits->deduct($userId, $webappId, $totalCredits, "VSL erstellt: {$topic}");

        // Pipeline-Job speichern (wird von Cron verarbeitet)
        $db->insert('async_jobs', [
            'webapp_id'  => $webappId,
            'user_id'    => $userId,
            'job_type'   => 'vsl_render',
            'payload'    => json_encode([
                'vsl_id'   => $vslId,
                'topic'    => $topic,
                'audience' => $audience,
                'style'    => $styleLabel,
                'duration' => $duration,
                'voice'    => $voice,
            ]),
            'status'     => 'pending',
        ]);

        return [
            'success'       => true,
            'vsl_id'        => $vslId,
            'credits_used'  => $totalCredits,
            'has_video'     => $voice !== 'none',
            'status'        => 'pending',
        ];
    }
}
