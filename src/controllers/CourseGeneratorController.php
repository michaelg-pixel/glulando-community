<?php
/**
 * glulando.de — Course Generator Controller v1.0
 * API fuer die komplette Video-Kurs-Pipeline
 * 
 * POST /api/v1/admin/generate/course-complete    → Pipeline starten
 * GET  /api/v1/admin/generate/course-progress/{id} → Fortschritt
 * GET  /api/v1/admin/generate/tts-providers      → Verfuegbare TTS-Provider
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\CourseGeneratorPipeline;
use Glulando\Services\TtsService;

class CourseGeneratorController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * Kompletten Videokurs generieren (Pipeline starten)
     */
    public function generateComplete(array $params): void
    {
        $user = $this->getAuthUser();
        $webappId = $GLOBALS['webapp_id'] ?? 0;

        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $topic = trim($input['topic'] ?? '');

        if (empty($topic)) {
            Response::error('Thema ist erforderlich.', 422);
            return;
        }

        $voiceProvider = $input['voice_provider'] ?? 'google';
        $voiceConfig = $input['voice_config'] ?? [];

        // Validieren: Provider verfuegbar?
        $tts = TtsService::create($webappId, $voiceProvider);
        if (!$tts) {
            Response::error("TTS-Provider '{$voiceProvider}' ist nicht konfiguriert. Bitte API-Key unter Einstellungen eintragen.", 422);
            return;
        }

        // Credit-Check
        $chapters = max(3, min(15, (int)($input['chapters'] ?? 5)));
        $creditsNeeded = $this->estimateCredits($chapters, $voiceProvider);
        $balance = $this->getCredits($webappId);

        if ($balance < $creditsNeeded) {
            Response::error("Nicht genug Credits. Benoetigt: {$creditsNeeded}, Verfuegbar: {$balance}.", 422);
            return;
        }

        // Pipeline starten (synchron — spaeter optional async via Cronjob)
        $pipeline = new CourseGeneratorPipeline($webappId, $user->sub, $voiceProvider, $voiceConfig);

        // Maximale Ausfuehrungszeit erhoehen (Pipeline kann 5-10 Min dauern)
        set_time_limit(600);
        ignore_user_abort(true);

        $result = $pipeline->execute($input);

        if ($result['success']) {
            // Credits abbuchen
            $this->deductCredits($webappId, $creditsNeeded, 'course_complete');

            Response::success([
                'job_id' => $result['job_id'],
                'course_id' => $result['course_id'],
                'chapters_created' => $result['chapters_created'],
                'credits_used' => $creditsNeeded,
                'voice_provider' => $result['voice_provider'],
            ], 'Videokurs wurde erfolgreich generiert!');
        } else {
            Response::error('Pipeline fehlgeschlagen: ' . ($result['error'] ?? 'Unbekannter Fehler'), 500);
        }
    }

    /**
     * Pipeline-Fortschritt abfragen (fuer Polling)
     */
    public function getProgress(array $params): void
    {
        $jobId = (int)($params['id'] ?? 0);
        if (!$jobId) { Response::error('Job-ID erforderlich.', 422); return; }

        $progress = CourseGeneratorPipeline::getProgress($jobId);
        if (!$progress) { Response::error('Job nicht gefunden.', 404); return; }

        Response::success($progress);
    }

    /**
     * Verfuegbare TTS-Provider fuer diese WebApp
     */
    public function ttsProviders(array $params): void
    {
        $webappId = $GLOBALS['webapp_id'] ?? 0;
        $available = TtsService::availableProviders($webappId);

        $providers = [];
        $meta = [
            'elevenlabs' => ['label' => 'ElevenLabs', 'quality' => 'Premium', 'icon' => '🎤', 'credits_10min' => 6],
            'openai'     => ['label' => 'OpenAI TTS', 'quality' => 'Mittel',  'icon' => '🔊', 'credits_10min' => 3],
            'google'     => ['label' => 'Google TTS', 'quality' => 'Gut',     'icon' => '🌐', 'credits_10min' => 1],
        ];

        foreach ($available as $p) {
            $providers[] = array_merge($meta[$p] ?? ['label' => $p], ['key' => $p]);
        }

        Response::success(['providers' => $providers]);
    }

    // ═══════════════════════════════════════════════════════════

    private function estimateCredits(int $chapters, string $provider): int
    {
        $perChapter = match ($provider) {
            'elevenlabs' => 12,  // 1 script + 6 tts + 2 render + 2 image + 1 upload
            'openai'     => 9,
            'google'     => 7,
            default      => 7,
        };
        return 1 + ($chapters * $perChapter); // +1 fuer Kursstruktur
    }

    private function getCredits(int $webappId): int
    {
        $row = $this->db->queryOne("SELECT balance FROM webapp_credits WHERE webapp_id = ?", [$webappId]);
        return $row ? (int)$row->balance : 0;
    }

    private function deductCredits(int $webappId, int $amount, string $feature): void
    {
        try {
            $this->db->execute("UPDATE webapp_credits SET balance = balance - ? WHERE webapp_id = ?", [$amount, $webappId]);
            $balance = $this->getCredits($webappId);
            $this->db->insert("INSERT INTO credit_transactions (webapp_id, amount, type, feature_key, balance_after, created_at) VALUES (?, ?, 'debit', ?, ?, NOW())", [$webappId, -$amount, $feature, $balance]);
        } catch (\Exception $e) { /* Credits noch nicht aktiv */ }
    }

    private function getAuthUser(): object
    {
        $u = $GLOBALS['auth_user'] ?? null;
        if (!$u) { Response::error('Nicht autorisiert', 401); exit; }
        return $u;
    }
}
