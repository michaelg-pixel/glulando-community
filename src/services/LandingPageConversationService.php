<?php
/**
 * glulando.de — Landing Page Conversation Service v1.1
 * KI-gesteuerter Konversations-Layer fuer den Wizard.
 * v1.1: Type-Phase hinzugefuegt, Multi-Intent-Erkennung (Typ+Thema in einem Satz)
 */
namespace Glulando\Services;

class LandingPageConversationService
{
    private AiService $ai;

    public function __construct(AiService $ai) { $this->ai = $ai; }

    /**
     * Interpretiert User-Nachricht im Kontext der aktuellen Wizard-Phase.
     * @return array{intent: string, value: string, reply: string, page_type?: string, topic?: string}
     */
    public function interpret(string $phase, string $message, array $state, int $wid): array
    {
        $ctx = json_encode([
            'phase' => $phase, 'page_type' => $state['page_type'] ?? '',
            'topic' => $state['topic'] ?? '', 'audience' => $state['audience'] ?? ''
        ], JSON_UNESCAPED_UNICODE);

        $phaseDesc = match($phase) {
            'type'      => 'Was fuer eine Seite soll erstellt werden? (Opt-in zum E-Mail-Sammeln ODER Salespage zum Verkaufen)',
            'topic'     => 'Welches Produkt/Angebot soll die Landing Page bewerben?',
            'audience'  => 'Wer ist die Zielgruppe fuer das Angebot?',
            'content'   => 'Vorteile, Pain Points und USP des Angebots beschreiben',
            'trust'     => 'Social Proof, Testimonials oder Vertrauenselemente',
            'reference' => 'Referenz-Webseite oder gewuenschter Stil',
            default     => "Wizard-Schritt: {$phase}",
        };

        $typeExtra = '';
        if ($phase === 'type') {
            $typeExtra = '
WICHTIG fuer Phase "type":
- Wenn der User sagt was er will (z.B. "Ich will eine Seite fuer mein Coaching"), erkenne BEIDES: page_type UND topic
- "optin" = E-Mails sammeln, Freebie, Lead-Magnet, Newsletter, Anmeldung
- "salespage" = Verkaufen, Produkt anbieten, Kurs verkaufen, Coaching verkaufen
- Wenn unklar ob optin oder salespage → frag nach, aber zeig Verstaendnis
- Wenn der User fragt "warum kann ich keine normale Webseite machen" → erklaere freundlich den Unterschied und hilf bei der Wahl
- Wenn der User ein komplett anderes Thema beschreibt → intent=answer, extrahiere page_type + topic
- JSON-Feld "page_type" NUR bei intent=answer setzen: "optin" oder "salespage"
- JSON-Feld "topic" setzen wenn der User schon ein Thema nennt';
        }

        $prompt = <<<P
Du bist ein freundlicher, INTELLIGENTER Landing-Page-Coach.
Du reagierst wie eine echte KI — nicht wie ein starrer Chatbot.
Aktueller Schritt: "{$phaseDesc}"
Bisheriger Kontext: {$ctx}
User schreibt: "{$message}"
{$typeExtra}
Klassifiziere UND antworte. NUR JSON:
{"intent":"answer|uncertain|question|skip|back","value":"extrahierter Kern","reply":"deine Antwort","page_type":"optin|salespage|","topic":"erkanntes Thema oder leer"}

REGELN:
- "answer": User gibt Infos → extrahiere alles was du kannst (Typ, Thema, Zielgruppe)
- "uncertain": User unsicher → motiviere mit konkreten Vorschlaegen
- "question": User stellt Frage → beantworte hilfreich, bleib im Kontext
- "skip": User will ueberspringen
- "back": User will zurueck
- WICHTIG: Verstehe den INTENT hinter der Nachricht, nicht nur Keywords
- Wenn jemand "normale Webseite" sagt, erklaere was Landing Pages besser macht
- Wenn jemand sein ganzes Projekt beschreibt, extrahiere ALLES (Typ, Thema, Zielgruppe)
- Antworte IMMER auf Deutsch, freundlich, mit Emojis, wie ein Profi-Coach
P;

        try {
            $r = $this->ai->chat(
                'Intent-Classifier + Coach. NUR valides JSON. Kein Markdown.',
                [['role' => 'user', 'content' => $prompt]],
                '', $wid, 0.7, 600
            );
            $p = $this->pj($r['content'] ?? '');
            if ($p && isset($p['intent'])) return $p;
        } catch (\Throwable $e) {
            error_log("ConversationService interpret error: " . $e->getMessage());
        }

        // Fallback: Lokale Keyword-Erkennung fuer type-Phase
        if ($phase === 'type') {
            $lower = mb_strtolower($message);
            $isOptin = preg_match('/opt.?in|e.?mail|newsletter|freebie|lead|anmeld|sammel|eintrag/i', $lower);
            $isSales = preg_match('/verkauf|sales|shop|produkt|kurs|coaching|bezahl|preis|kaufen/i', $lower);
            if ($isOptin || $isSales) {
                return ['intent' => 'answer', 'value' => $message, 'reply' => '', 'page_type' => $isOptin ? 'optin' : 'salespage', 'topic' => ''];
            }
            // Wenn Text > 10 Zeichen → wahrscheinlich beschreibt er sein Projekt
            if (mb_strlen($message) > 10) {
                return ['intent' => 'answer', 'value' => $message, 'reply' => '', 'page_type' => 'salespage', 'topic' => $message];
            }
        }

        return ['intent' => 'answer', 'value' => $message, 'reply' => ''];
    }

    /**
     * Generiert kreative Vorschlaege wenn User komplett blank ist
     */
    public function brainstorm(string $phase, array $state, int $wid): string
    {
        $prompts = [
            'type'     => "Der User weiss nicht welche Art Landing Page er braucht. Erklaere kurz und freundlich:\n1. 📧 **Opt-in Page**: Zum E-Mail-Sammeln (Freebie, Newsletter, Warteliste)\n2. 💰 **Salespage**: Zum Verkaufen (Kurs, Coaching, Produkt)\n\nGib 2-3 konkrete Beispiele fuer jede Art. Frag am Ende welche besser passt.",
            'topic'    => "Schlage 5 konkrete digitale Produkt-Ideen vor die 2025/2026 gut funktionieren (Mix: Online-Kurs, E-Book, Template-Paket, Coaching-Programm, Tool). Nummerierte Liste, je 1 Satz.",
            'audience' => "Fuer das Angebot \"{$state['topic']}\": Schlage 4 spezifische Zielgruppen vor mit je einem konkreten Schmerzpunkt. Format: Emoji + Zielgruppe: Schmerzpunkt.",
            'content'  => "Fuer \"{$state['topic']}\" (Zielgruppe: {$state['audience']}): Erstelle 3 verschiedene Blickwinkel. Jeder mit: 1 Headline-Idee, 1 Hauptvorteil, 1 Vorher-Nachher-Transformation.",
            'trust'    => "Fuer \"{$state['topic']}\": 3 Social-Proof-Strategien die auch OHNE echte Testimonials funktionieren.",
        ];

        $p = $prompts[$phase] ?? "Hilf dem User beim Schritt '{$phase}'. Kontext: " . json_encode($state, JSON_UNESCAPED_UNICODE);

        try {
            $r = $this->ai->chat(
                'Marketing-Coach. Deutsch. Motivierend. Emojis. Konkret.',
                [['role' => 'user', 'content' => $p]],
                '', $wid, 0.9, 600
            );
            return $r['content'] ?? 'Schreib einfach ein Stichwort und ich helfe dir weiter! 🚀';
        } catch (\Throwable $e) {
            if ($phase === 'type') {
                return "Kein Problem! 💡 Es gibt zwei Arten:\n\n📧 **Opt-in Page** — Zum E-Mail-Sammeln\n→ z.B. Freebie, Newsletter, Warteliste\n\n💰 **Salespage** — Zum Verkaufen\n→ z.B. Online-Kurs, Coaching, E-Book\n\nWas passt besser zu deinem Ziel? 🎯";
            }
            return "Kein Problem! 💡 Schreib einfach ein Stichwort und ich mache Vorschlaege! 🚀";
        }
    }

    private function pj(string $c): ?array
    {
        $c = preg_replace('/^```(?:json)?\s*/m', '', trim($c));
        $c = preg_replace('/\s*```$/m', '', $c);
        $p = json_decode($c, true);
        if (!$p && preg_match('/\{[\s\S]*\}/m', $c, $m)) $p = json_decode($m[0], true);
        return $p;
    }
}
