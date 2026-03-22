<?php
/**
 * glulando.de — Agent Vision Service v1.0
 * Bild-Analyse in der KI-Bubble via Vision API.
 * Members koennen Screenshots/Fotos senden, KI analysiert im Coach-Kontext.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class AgentVisionService
{
    private Database $db;
    private AiService $aiService;

    private const MAX_FILE_SIZE = 5 * 1024 * 1024; // 5MB
    private const ALLOWED_TYPES = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
    private const UPLOAD_DIR = '/uploads/bubble-images/';

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->aiService = new AiService();
    }

    /**
     * Bild hochladen und validieren.
     * @return array{success: bool, path?: string, error?: string}
     */
    public function uploadImage(array $file, int $webappId): array
    {
        if (!isset($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
            return ['success' => false, 'error' => 'Keine Datei erhalten'];
        }

        if ($file['size'] > self::MAX_FILE_SIZE) {
            return ['success' => false, 'error' => 'Datei zu gross (max 5MB)'];
        }

        $mime = mime_content_type($file['tmp_name']);
        if (!in_array($mime, self::ALLOWED_TYPES)) {
            return ['success' => false, 'error' => 'Nur JPG, PNG, WebP oder GIF erlaubt'];
        }

        $ext = match ($mime) {
            'image/jpeg' => 'jpg',
            'image/png'  => 'png',
            'image/webp' => 'webp',
            'image/gif'  => 'gif',
            default      => 'jpg',
        };

        $dir = rtrim($_SERVER['DOCUMENT_ROOT'] ?? '', '/') . self::UPLOAD_DIR . $webappId;
        if (!is_dir($dir)) mkdir($dir, 0755, true);

        $filename = 'bubble_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
        $fullPath = $dir . '/' . $filename;

        if (!move_uploaded_file($file['tmp_name'], $fullPath)) {
            return ['success' => false, 'error' => 'Upload fehlgeschlagen'];
        }

        $relativePath = self::UPLOAD_DIR . $webappId . '/' . $filename;
        return ['success' => true, 'path' => $relativePath];
    }

    /**
     * Bild analysieren mit Vision API im Coach-Kontext.
     * @return array{success: bool, response?: string, error?: string}
     */
    public function analyzeImage(string $imagePath, string $userMessage, int $webappId, string $coachName, string $ragContext = ''): array
    {
        $fullPath = rtrim($_SERVER['DOCUMENT_ROOT'] ?? '', '/') . $imagePath;
        if (!file_exists($fullPath)) {
            return ['success' => false, 'error' => 'Bild nicht gefunden'];
        }

        $imageData = base64_encode(file_get_contents($fullPath));
        $mime = mime_content_type($fullPath);

        $systemPrompt = "Du bist {$coachName}, ein persoenlicher Coach. "
            . "Analysiere das Bild das der User dir schickt. "
            . "Antworte hilfreich, konkret und im Kontext seiner Frage. "
            . "Sei ermutigend aber ehrlich.\n";

        if ($ragContext) {
            $systemPrompt .= "\nDEIN WISSEN (RAG):\n{$ragContext}\n";
        }

        // IntegrationKeyHelper fuer API-Key
        $apiKey = IntegrationKeyHelper::getKey($webappId, 'anthropic');
        if (!$apiKey) $apiKey = IntegrationKeyHelper::getKey($webappId, 'openai');

        if (!$apiKey) {
            return ['success' => false, 'error' => 'Kein Vision-API Key konfiguriert'];
        }

        try {
            $response = $this->aiService->visionAnalysis(
                $apiKey,
                $systemPrompt,
                $userMessage ?: 'Was siehst du auf diesem Bild?',
                $imageData,
                $mime
            );
            return ['success' => true, 'response' => $response];
        } catch (\Throwable $e) {
            error_log("AgentVision Error: " . $e->getMessage());
            return ['success' => false, 'error' => 'Bildanalyse fehlgeschlagen'];
        }
    }

    /**
     * Alte Bubble-Bilder bereinigen (aelter als 30 Tage).
     */
    public static function cleanup(int $daysOld = 30): int
    {
        $dir = rtrim($_SERVER['DOCUMENT_ROOT'] ?? '', '/') . self::UPLOAD_DIR;
        if (!is_dir($dir)) return 0;

        $count = 0;
        $cutoff = time() - ($daysOld * 86400);

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)
        );

        foreach ($iterator as $file) {
            if ($file->isFile() && $file->getMTime() < $cutoff) {
                unlink($file->getPathname());
                $count++;
            }
        }
        return $count;
    }
}
