<?php
/**
 * glulando.de — Prompt Anonymizer Service v1.1
 * v1.1: FIX — SQL 3065: DISTINCT entfernt (ORDER BY created_at war inkompatibel)
 * v1.0: DSGVO-Pseudonymisierung vor KI-API-Calls
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class PromptAnonymizerService
{
    private array $map = [];
    private int $nameCounter = 0;
    private int $emailCounter = 0;

    public function anonymize(string $text, int $userId, int $webappId): string
    {
        $this->map = [];
        $this->nameCounter = 0;
        $this->emailCounter = 0;

        $db = Database::getInstance();
        $user = $db->queryOne(
            "SELECT name, first_name, email FROM users WHERE id = ?",
            [$userId]
        );

        if ($user) {
            $firstName = trim($user->first_name ?? '');
            $fullName  = trim($user->name ?? '');
            $email     = trim($user->email ?? '');

            if ($fullName && mb_strlen($fullName) >= 2) {
                $this->addMapping($fullName, '[NUTZER]');
            }
            if ($firstName && mb_strlen($firstName) >= 2 && $firstName !== $fullName) {
                $this->addMapping($firstName, '[NUTZER_VORNAME]');
            }
            if ($email) {
                $this->addMapping($email, '[NUTZER_EMAIL]');
            }
        }

        // v1.1: DISTINCT entfernt — ORDER BY created_at war inkompatibel mit DISTINCT
        // Duplikate werden vom addMapping()-Check gefiltert
        $tid = $GLOBALS['tenant_id'] ?? null;
        if ($tid) {
            try {
                $members = $db->query(
                    "SELECT name, email FROM users
                     WHERE tenant_id = ? AND id != ? AND role IN ('member','free')
                     AND (name IS NOT NULL OR email IS NOT NULL)
                     ORDER BY created_at DESC LIMIT 20",
                    [$tid, $userId]
                );
                foreach ($members as $m) {
                    $mName  = trim($m->name ?? '');
                    $mEmail = trim($m->email ?? '');
                    if ($mName && mb_strlen($mName) >= 2 && mb_stripos($text, $mName) !== false) {
                        $this->nameCounter++;
                        $this->addMapping($mName, '[PERSON_' . $this->nameCounter . ']');
                    }
                    if ($mEmail && mb_stripos($text, $mEmail) !== false) {
                        $this->emailCounter++;
                        $this->addMapping($mEmail, '[EMAIL_' . $this->emailCounter . ']');
                    }
                }
            } catch (\Throwable $e) {
                // DB-Fehler nicht die Chat-Antwort blockieren
            }
        }

        // Regex: E-Mail-Adressen
        $text = preg_replace_callback(
            '/[a-zA-Z0-9._%+\-]+@[a-zA-Z0-9.\-]+\.[a-zA-Z]{2,}/',
            function ($match) {
                $email = $match[0];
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

        // Regex: Telefonnummern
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

        // Statische Mappings anwenden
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

    public function anonymizeMessages(array $messages, int $userId, int $webappId): array
    {
        return array_map(function ($msg) {
            if (!empty($msg['content'])) {
                $msg['content'] = $this->applyExistingMap($msg['content']);
            }
            return $msg;
        }, $messages);
    }

    public function restore(string $text): string
    {
        $reverseMap = array_flip($this->map);
        uksort($reverseMap, fn($a, $b) => mb_strlen($b) - mb_strlen($a));
        foreach ($reverseMap as $placeholder => $real) {
            $text = str_replace($placeholder, $real, $text);
        }
        return $text;
    }

    public function getMap(): array { return $this->map; }
    public function getReplacementCount(): int { return count($this->map); }

    private function addMapping(string $real, string $placeholder): void
    {
        if (isset($this->map[$real])) return;
        $this->map[$real] = $placeholder;
    }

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
