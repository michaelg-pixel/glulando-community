<?php
/**
 * glulando.de — Prompt Anonymizer Service v1.0
 * DSGVO-Schutzschicht: Pseudonymisiert personenbezogene Daten
 * BEVOR sie an externe KI-APIs (Gemini/OpenAI/Anthropic) gesendet werden.
 *
 * Ablauf:
 *   1. anonymize() — ersetzt PII durch Platzhalter vor dem API-Call
 *   2. KI-API wird mit pseudonymisierten Daten aufgerufen
 *   3. restore() — setzt echte Daten in der Antwort wieder ein
 *
 * Was geschuetzt wird:
 *   - Vorname, Nachname, voller Name des Users
 *   - E-Mail-Adressen (Regex)
 *   - Namen anderer Members (Admin-Dashboard-Block)
 *   - Telefonnummern (Regex)
 *
 * Was NICHT anonymisiert wird (kein PII):
 *   - Kursnamen, Statistiken, Credit-Zahlen
 *   - Coach-Name (oeffentlich sichtbar, kein PII)
 *   - Zeitstempel, Seitenpfade
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class PromptAnonymizerService
{
    /** Platzhalter -> Echtdaten (wird pro Request befuellt) */
    private array $map = [];

    /** Zaehler fuer dynamische Platzhalter */
    private int $nameCounter = 0;
    private int $emailCounter = 0;

    /**
     * Sammelt PII des aktuellen Users und aller im Prompt
     * vorkommenden Members. Gibt anonymisierten Text zurueck.
     */
    public function anonymize(string $text, int $userId, int $webappId): string
    {
        $this->map = [];
        $this->nameCounter = 0;
        $this->emailCounter = 0;

        // 1) Aktuellen User laden und seine Daten als erstes registrieren
        $db = Database::getInstance();
        $user = $db->queryOne(
            "SELECT name, first_name, email FROM users WHERE id = ?",
            [$userId]
        );

        if ($user) {
            $firstName = trim($user->first_name ?? '');
            $fullName  = trim($user->name ?? '');
            $email     = trim($user->email ?? '');

            // Voller Name zuerst (laenger = spezifischer)
            if ($fullName && mb_strlen($fullName) >= 2) {
                $this->addMapping($fullName, '[NUTZER]');
            }
            // Vorname (nur wenn anders als voller Name)
            if ($firstName && mb_strlen($firstName) >= 2 && $firstName !== $fullName) {
                $this->addMapping($firstName, '[NUTZER_VORNAME]');
            }
            // E-Mail
            if ($email) {
                $this->addMapping($email, '[NUTZER_EMAIL]');
            }
        }

        // 2) Member-Namen im Text finden (Admin-Dashboard zeigt andere Members)
        $tid = $GLOBALS['tenant_id'] ?? null;
        if ($tid) {
            $members = $db->query(
                "SELECT DISTINCT name, email FROM users
                 WHERE tenant_id = ? AND id != ? AND role IN ('member','free')
                 AND (name IS NOT NULL OR email IS NOT NULL)
                 ORDER BY created_at DESC LIMIT 20",
                [$tid, $userId]
            );
            foreach ($members as $m) {
                $mName  = trim($m->name ?? '');
                $mEmail = trim($m->email ?? '');
                // Nur registrieren wenn der Name tatsaechlich im Text vorkommt
                if ($mName && mb_strlen($mName) >= 2 && mb_stripos($text, $mName) !== false) {
                    $this->nameCounter++;
                    $this->addMapping($mName, '[PERSON_' . $this->nameCounter . ']');
                }
                if ($mEmail && mb_stripos($text, $mEmail) !== false) {
                    $this->emailCounter++;
                    $this->addMapping($mEmail, '[EMAIL_' . $this->emailCounter . ']');
                }
            }
        }

        // 3) Regex: verbleibende E-Mail-Adressen ersetzen
        $text = preg_replace_callback(
            '/[a-zA-Z0-9._%+\-]+@[a-zA-Z0-9.\-]+\.[a-zA-Z]{2,}/',
            function ($match) {
                $email = $match[0];
                // Schon gemappt?
                foreach ($this->map as $real => $placeholder) {
                    if (strcasecmp($real, $email) === 0) return $placeholder;
                }
                $this->emailCounter++;
                $placeholder = '[EMAIL_' . $this->emailCounter . ']';
                $this->map[$email] = $placeholder;
                return $placeholder;
            },
            $text
        );

        // 4) Regex: Telefonnummern ersetzen
        $text = preg_replace_callback(
            '/(?:\+49|0049|0)\s*[\d\s\/\-]{6,15}/',
            function ($match) {
                $phone = trim($match[0]);
                if (mb_strlen(preg_replace('/\D/', '', $phone)) < 6) return $phone;
                if (!isset($this->map[$phone])) {
                    $this->map[$phone] = '[TELEFON]';
                }
                return $this->map[$phone];
            },
            $text
        );

        // 5) Statische Mappings anwenden (Name/Vorname/bekannte E-Mails)
        foreach ($this->map as $real => $placeholder) {
            // Case-insensitive ersetzen, aber nur ganze Woerter bei kurzen Namen
            if (mb_strlen($real) <= 3) {
                // Kurze Namen: nur mit Wortgrenzen ersetzen
                $pattern = '/\b' . preg_quote($real, '/') . '\b/ui';
                $text = preg_replace($pattern, $placeholder, $text);
            } else {
                $text = str_ireplace($real, $placeholder, $text);
            }
        }

        return $text;
    }

    /**
     * Anonymisiert ein messages-Array (Chat-History).
     */
    public function anonymizeMessages(array $messages, int $userId, int $webappId): array
    {
        return array_map(function ($msg) use ($userId, $webappId) {
            if (!empty($msg['content'])) {
                $msg['content'] = $this->applyExistingMap($msg['content']);
            }
            return $msg;
        }, $messages);
    }

    /**
     * Setzt echte Daten in der KI-Antwort wieder ein.
     * Umgekehrtes Mapping: Platzhalter -> Echtdaten.
     */
    public function restore(string $text): string
    {
        // Umgekehrte Map: Platzhalter -> Echtdaten
        $reverseMap = array_flip($this->map);

        // Laengste Platzhalter zuerst ersetzen (verhindert Teil-Matches)
        uksort($reverseMap, fn($a, $b) => mb_strlen($b) - mb_strlen($a));

        foreach ($reverseMap as $placeholder => $real) {
            $text = str_replace($placeholder, $real, $text);
        }

        return $text;
    }

    /**
     * Gibt die aktuelle Map zurueck (fuer Debugging/Logging).
     */
    public function getMap(): array
    {
        return $this->map;
    }

    /**
     * Gibt die Anzahl der pseudonymisierten Eintraege zurueck.
     */
    public function getReplacementCount(): int
    {
        return count($this->map);
    }

    // ═══════════════════════════════════════════════════════
    // PRIVATE HELPERS
    // ═══════════════════════════════════════════════════════

    private function addMapping(string $real, string $placeholder): void
    {
        // Kein Doppelt-Mapping
        if (isset($this->map[$real])) return;
        $this->map[$real] = $placeholder;
    }

    /**
     * Wendet die bereits aufgebaute Map auf neuen Text an.
     * Fuer Chat-History-Messages die nach anonymize() kommen.
     */
    private function applyExistingMap(string $text): string
    {
        foreach ($this->map as $real => $placeholder) {
            if (mb_strlen($real) <= 3) {
                $pattern = '/\b' . preg_quote($real, '/') . '\b/ui';
                $text = preg_replace($pattern, $placeholder, $text);
            } else {
                $text = str_ireplace($real, $placeholder, $text);
            }
        }
        return $text;
    }
}
