<?php
/**
 * glulando.de — Encryption Service
 * AES-256-GCM Verschlüsselung für sensible Daten (API-Keys, Secrets).
 *
 * Eigenschaften:
 * - AES-256-GCM (authentifizierte Verschlüsselung)
 * - Zufälliger IV pro Verschlüsselung (kein IV-Reuse)
 * - Auth-Tag verhindert Manipulation
 * - Base64-Encoding für DB-Speicherung
 * - Singleton-Pattern für Performance
 *
 * Speicherformat in DB: base64(iv + tag + ciphertext)
 *   iv  = 12 Bytes (GCM Standard)
 *   tag = 16 Bytes (Auth-Tag)
 *   rest = Ciphertext
 *
 * ENCRYPTION_KEY in .env muss 64 Hex-Zeichen lang sein (= 32 Bytes).
 * Generieren: php -r "echo bin2hex(random_bytes(32));"
 */

namespace Glulando\Services;

class EncryptionService
{
    private const CIPHER = 'aes-256-gcm';
    private const IV_LENGTH = 12;    // GCM empfiehlt 12 Bytes
    private const TAG_LENGTH = 16;   // 128-bit Auth-Tag

    private string $key;
    private static ?self $instance = null;

    private function __construct()
    {
        $hexKey = getenv('ENCRYPTION_KEY');

        if (empty($hexKey)) {
            throw new \RuntimeException(
                'ENCRYPTION_KEY ist nicht in .env gesetzt. ' .
                'Generieren mit: php -r "echo bin2hex(random_bytes(32));"'
            );
        }

        if (strlen($hexKey) !== 64) {
            throw new \RuntimeException(
                'ENCRYPTION_KEY muss exakt 64 Hex-Zeichen (32 Bytes) lang sein. ' .
                'Aktuell: ' . strlen($hexKey) . ' Zeichen.'
            );
        }

        $this->key = hex2bin($hexKey);

        if ($this->key === false || strlen($this->key) !== 32) {
            throw new \RuntimeException('ENCRYPTION_KEY enthält ungültige Hex-Zeichen.');
        }
    }

    public static function getInstance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Verschlüsselt einen String mit AES-256-GCM.
     *
     * @param string $plaintext Klartext (z.B. API-Key)
     * @return string Base64-kodierter Ciphertext (iv + tag + encrypted)
     */
    public function encrypt(string $plaintext): string
    {
        if (empty($plaintext)) {
            return '';
        }

        $iv = random_bytes(self::IV_LENGTH);
        $tag = '';

        $ciphertext = openssl_encrypt(
            $plaintext,
            self::CIPHER,
            $this->key,
            OPENSSL_RAW_DATA,
            $iv,
            $tag,
            '',              // AAD (Additional Authenticated Data)
            self::TAG_LENGTH
        );

        if ($ciphertext === false) {
            throw new \RuntimeException('Verschlüsselung fehlgeschlagen: ' . openssl_error_string());
        }

        // Format: iv (12) + tag (16) + ciphertext (variabel)
        return base64_encode($iv . $tag . $ciphertext);
    }

    /**
     * Entschlüsselt einen AES-256-GCM verschlüsselten String.
     *
     * @param string $encoded Base64-kodierter Ciphertext
     * @return string|null Klartext oder null bei Fehler
     */
    public function decrypt(string $encoded): ?string
    {
        if (empty($encoded)) {
            return null;
        }

        // Prüfen ob der Wert überhaupt verschlüsselt ist
        // (Plaintext-Keys sind kein gültiges Base64 mit IV+Tag)
        $raw = base64_decode($encoded, true);

        if ($raw === false) {
            // Nicht Base64 → wahrscheinlich noch Klartext
            return $this->isLikelyPlaintext($encoded) ? $encoded : null;
        }

        $minLength = self::IV_LENGTH + self::TAG_LENGTH + 1;
        if (strlen($raw) < $minLength) {
            // Zu kurz für verschlüsselten Wert → Klartext
            return $this->isLikelyPlaintext($encoded) ? $encoded : null;
        }

        $iv         = substr($raw, 0, self::IV_LENGTH);
        $tag        = substr($raw, self::IV_LENGTH, self::TAG_LENGTH);
        $ciphertext = substr($raw, self::IV_LENGTH + self::TAG_LENGTH);

        $plaintext = openssl_decrypt(
            $ciphertext,
            self::CIPHER,
            $this->key,
            OPENSSL_RAW_DATA,
            $iv,
            $tag
        );

        if ($plaintext === false) {
            // Entschlüsselung fehlgeschlagen → evtl. Klartext-Altbestand
            if ($this->isLikelyPlaintext($encoded)) {
                error_log("EncryptionService: Klartext-Fallback für Wert (Migration nötig)");
                return $encoded;
            }
            error_log("EncryptionService: Entschlüsselung fehlgeschlagen - " . openssl_error_string());
            return null;
        }

        return $plaintext;
    }

    /**
     * Prüft ob ein Wert bereits verschlüsselt ist.
     * Verschlüsselte Werte sind immer Base64 mit Mindestlänge.
     */
    public function isEncrypted(string $value): bool
    {
        if (empty($value)) return false;

        $raw = base64_decode($value, true);
        if ($raw === false) return false;

        $minLength = self::IV_LENGTH + self::TAG_LENGTH + 1;
        if (strlen($raw) < $minLength) return false;

        // Versuch zu entschlüsseln als finale Prüfung
        $iv         = substr($raw, 0, self::IV_LENGTH);
        $tag        = substr($raw, self::IV_LENGTH, self::TAG_LENGTH);
        $ciphertext = substr($raw, self::IV_LENGTH + self::TAG_LENGTH);

        $result = openssl_decrypt($ciphertext, self::CIPHER, $this->key, OPENSSL_RAW_DATA, $iv, $tag);
        return $result !== false;
    }

    /**
     * Heuristische Prüfung ob ein Wert ein Klartext-API-Key sein könnte.
     * API-Keys beginnen typischerweise mit bekannten Prefixes.
     */
    private function isLikelyPlaintext(string $value): bool
    {
        $prefixes = [
            'sk-',       // OpenAI, Anthropic
            'sk-ant-',   // Anthropic
            'AIza',      // Google/Gemini
            'pk_',       // Stripe publishable
            'whsec_',    // Stripe webhook
            'gsk_',      // Groq
            'r8_',       // Replicate
            'fal-',      // fal.ai
        ];

        foreach ($prefixes as $prefix) {
            if (str_starts_with($value, $prefix)) return true;
        }

        // Allgemeine Heuristik: druckbare ASCII, keine Leerzeichen, 10-200 Zeichen
        if (strlen($value) >= 10 && strlen($value) <= 200 && preg_match('/^[\x21-\x7E]+$/', $value)) {
            return true;
        }

        return false;
    }

    /**
     * Verschlüsselt nur wenn noch nicht verschlüsselt (für Migration).
     */
    public function encryptIfNeeded(string $value): string
    {
        if (empty($value)) return '';

        if ($this->isEncrypted($value)) {
            return $value; // Bereits verschlüsselt
        }

        return $this->encrypt($value);
    }

    /**
     * Sicher entschlüsseln mit Fallback auf Klartext.
     * Für Übergangsphase während der Migration.
     */
    public function decryptSafe(string $value): ?string
    {
        if (empty($value)) return null;
        return $this->decrypt($value);
    }

    /**
     * Maskiert einen entschlüsselten Key für die Frontend-Anzeige.
     * Zeigt die ersten 4 Zeichen + Sternchen.
     */
    public static function mask(?string $value): ?string
    {
        if (empty($value)) return null;
        if (strlen($value) <= 8) return str_repeat('•', strlen($value));
        return substr($value, 0, 4) . str_repeat('•', 8);
    }
}
