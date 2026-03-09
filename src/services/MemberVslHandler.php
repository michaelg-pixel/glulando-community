<?php
/**
 * glulando.de — Member VSL Handler v1.1
 * v1.1: Dynamische TTS-Verfuegbarkeit in Instructions + user_id in vsls
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class MemberVslHandler
{
    /**
     * VSL-Creator Prompt-Block — dynamisch basierend auf verfuegbaren TTS-Providern
     */
    public static function getInstructions(int $webappId = 0): string
    {
        // Dynamisch pruefen welche Provider aktiv sind
        $providers = [];
        if ($webappId > 0) {
            $providers = TtsService::availableProviders($webappId);
        }
        $hasEL = in_array('elevenlabs', $providers);
        $hasOAI = in_array('openai', $providers);
        $hasGoogle = in_array('google', $providers);
        $hasAnyVoice = !empty($providers);

        $t = "VSL-CREATOR (Video Sales Letter erstellen):\n\n";
        $t .= "Du kannst fuer den User ein professionelles Verkaufsvideo (VSL) erstellen.\n";

        if ($hasAnyVoice) {
            $t .= "Verfuegbar: KI-Skript + Voice-Over + fertiges Video mit Hosting.\n\n";
        } else {
            $t .= "Verfuegbar: KI-Skript-Erstellung. (Voice-Over aktuell nicht konfiguriert — nur Skript moeglich.)\n\n";
        }

        $t .= "WANN VSL VORSCHLAGEN:\n";
        $t .= "- User spricht ueber Verkauf, Marketing, Angebote, Produkte\n";
        $t .= "- User will mehr Kunden gewinnen oder Conversion steigern\n";
        $t .= "- User fragt direkt nach Video, VSL, Verkaufsvideo\n";
        $t .= "- User hat eine Landing Page und braucht ein Video dazu\n";
        $t .= "- User ist unsicher wie er sein Angebot praesentieren soll\n\n";

        $t .= "WENN USER UNSICHER IST — STILE VORSCHLAGEN:\n";
        $t .= "Zeige diese 4 Stile als Auswahl:\n\n";
        $t .= "💔 **Emotional & Storytelling** — Persoenliche Geschichte, zeigt Transformation. Ideal fuer Coaching, Gesundheit.\n";
        $t .= "Beispiel: \"Vor 2 Jahren stand ich am gleichen Punkt wie du...\"\n\n";
        $t .= "📊 **Direkt & Faktenbasiert** — Zahlen, Ergebnisse, Autoritaet. Ideal fuer Business, Tech, B2B.\n";
        $t .= "Beispiel: \"97% meiner Kunden verdoppeln ihren Umsatz in 90 Tagen.\"\n\n";
        $t .= "🎯 **Problem → Loesung** — Schmerz zeigen, dann Loesung. Funktioniert fuer 80% aller Produkte.\n";
        $t .= "Beispiel: \"Du postest taeglich aber niemand kauft?\"\n\n";
        $t .= "👑 **Premium & Exklusiv** — Gehobener Ton. Ideal fuer High-Ticket ab 1000 EUR.\n";
        $t .= "Beispiel: \"Das hier ist nicht fuer jeden.\"\n\n";

        // Dynamische Credit-Kosten
        $t .= "CREDIT-KOSTEN (IMMER vorher nennen!):\n";
        $t .= "- Nur Skript: 2 Credits\n";
        if ($hasGoogle) $t .= "- Mit Google TTS + Video: 5 Credits\n";
        if ($hasOAI) $t .= "- Mit OpenAI TTS + Video: 7 Credits\n";
        if ($hasEL) $t .= "- Mit ElevenLabs TTS + Video: 10 Credits (Premium-Stimme)\n";
        if (!$hasAnyVoice) $t .= "- Voice-Over: Aktuell nicht verfuegbar. Empfehle dem User das Skript selbst einzusprechen.\n";
        $t .= "\n";

        $t .= "ABLAUF:\n";
        $t .= "1. Frage: Was willst du verkaufen?\n";
        $t .= "2. Frage: Wer ist deine Zielgruppe?\n";
        $t .= "3. Schlage Stile vor (wenn User unsicher: alle 4 zeigen mit Beispielen)\n";
        $t .= "4. Frage: Wie lang? (5/10/15 Min) — unter 200 EUR = 5 Min, ab 500 EUR = 10-15 Min\n";

        if ($hasAnyVoice) {
            $t .= "5. Zeige verfuegbare Voice-Optionen mit Credits und frage welche\n";
        } else {
            $t .= "5. Erklaere: Aktuell nur Skript moeglich, User kann es selbst einsprechen\n";
        }
        $t .= "6. Nach Bestaetigung: Tag setzen\n\n";

        $t .= 'Tag-Format am Ende der Antwort:' . "\n";
        $t .= '[VSL_CREATE]{"topic":"THEMA","audience":"ZIELGRUPPE","style":"STIL","duration":10,"voice":"PROVIDER"}[/VSL_CREATE]' . "\n\n";

        // Erlaubte Voice-Werte dynamisch
        $voiceValues = ['none'];
        if ($hasGoogle) $voiceValues[] = 'google';
        if ($hasOAI) $voiceValues[] = 'openai';
        if ($hasEL) $voiceValues[] = 'elevenlabs';
        $t .= "voice-Werte: " . implode(', ', $voiceValues) . "\n";
        $t .= "style-Werte: emotional, fakten, problem_loesung, premium\n\n";

        $t .= "BEI BLOCKADEN:\n";
        $t .= "- Geduldig und ermutigend. NICHT draengen.\n";
        $t .= "- Einfache Frage: \"Was bietest du an?\"\n";
        $t .= "- 3-4 Beispiele passend zur Nische geben\n";
        $t .= "- \"Ein VSL funktioniert fuer JEDES Angebot.\"\n\n";

        $t .= "WICHTIG:\n";
        $t .= "- [VSL_CREATE] Tag NUR wenn ALLE Infos gesammelt + bestaetigt\n";
        $t .= "- IMMER Credits VOR Erstellung nennen\n";
        $t .= "- Bei unsicheren Usern: Stile zeigen, Empfehlung geben\n";
        $t .= "- Max 1 VSL pro Nachricht";

        return $t;
    }

    public static function extractTag(string $text): ?array
    {
        if (preg_match('/\[VSL_CREATE\](.*?)\[\/VSL_CREATE\]/s', $text, $m)) {
            $json = json_decode(trim($m[1]), true);
            if ($json && !empty($json['topic'])) return $json;
        }
        return null;
    }

    public static function stripTag(string $text): string
    {
        return trim(preg_replace('/\[VSL_CREATE\].*?\[\/VSL_CREATE\]/s', '', $text));
    }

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

        $creditMap = ['none' => 2, 'google' => 5, 'openai' => 7, 'elevenlabs' => 10];
        $totalCredits = $creditMap[$voice] ?? 2;

        $credits = new CreditService();
        $balance = $credits->getBalance($userId, $webappId);
        if ($balance < $totalCredits) {
            return ['success' => false, 'error' => "Nicht genug Credits. Benoetigt: {$totalCredits}, Guthaben: {$balance}"];
        }

        $ctaTs = (int)($duration * 0.75 * 60);
        $vslId = $db->insert('vsls', [
            'webapp_id'         => $webappId,
            'user_id'           => $userId,
            'title'             => $topic,
            'audience'          => $audience,
            'style'             => $styleLabel,
            'headline'          => $topic,
            'subheadline'       => '',
            'video_url'         => '',
            'voice_provider'    => $voice,
            'duration_minutes'  => $duration,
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

        $credits->deduct($userId, $webappId, $totalCredits, "VSL erstellt: {$topic}");

        $db->insert('async_jobs', [
            'webapp_id'  => $webappId,
            'user_id'    => $userId,
            'job_type'   => 'vsl_render',
            'payload'    => json_encode([
                'vsl_id' => $vslId, 'topic' => $topic, 'audience' => $audience,
                'style' => $styleLabel, 'duration' => $duration, 'voice' => $voice,
            ]),
            'status' => 'pending',
        ]);

        return [
            'success' => true, 'vsl_id' => $vslId, 'credits_used' => $totalCredits,
            'has_video' => $voice !== 'none', 'status' => 'pending',
        ];
    }
}
