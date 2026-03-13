<?php
/**
 * glulando.de — Course Generator Controller v1.1
 * v1.1: Limit 15 → 30 Lektionen, Timeout 900s fuer grosse Kurse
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

    public function generateComplete(array $params): void
    {
        $user = $this->getAuthUser();
        $webappId = $GLOBALS['webapp_id'] ?? 0;

        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        // Wizard kann _RAW_INPUT setzen
        if (empty($input) && !empty($GLOBALS['_RAW_INPUT'])) {
            $input = json_decode($GLOBALS['_RAW_INPUT'], true) ?: [];
        }
        $topic = trim($input['topic'] ?? '');
        if (empty($topic)) { Response::error('Thema ist erforderlich.', 422); return; }

        $voiceProvider = $input['voice_provider'] ?? 'google';
        $voiceConfig = $input['voice_config'] ?? [];

        $tts = TtsService::create($webappId, $voiceProvider);
        if (!$tts) { Response::error("TTS '{$voiceProvider}' nicht konfiguriert.", 422); return; }

        $chapters = max(3, min(30, (int)($input['chapters'] ?? 5)));
        $creditsNeeded = $this->estimateCredits($chapters, $voiceProvider);
        $balance = $this->getCredits($webappId);
        if ($balance < $creditsNeeded) {
            Response::error("Nicht genug Credits. Benoetigt: {$creditsNeeded}, Verfuegbar: {$balance}.", 422);
            return;
        }

        $pipeline = new CourseGeneratorPipeline($webappId, $user->sub, $voiceProvider, $voiceConfig);
        set_time_limit($chapters > 15 ? 1200 : 600);
        ignore_user_abort(true);

        $result = $pipeline->execute($input);

        if ($result['success']) {
            $this->deductCredits($webappId, $creditsNeeded, 'course_complete');
            Response::success([
                'job_id' => $result['job_id'], 'course_id' => $result['course_id'],
                'chapters_created' => $result['chapters_created'],
                'credits_used' => $creditsNeeded, 'voice_provider' => $result['voice_provider'],
            ], 'Videokurs wurde erfolgreich generiert!');
        } else {
            Response::error('Pipeline fehlgeschlagen: ' . ($result['error'] ?? 'Unbekannter Fehler'), 500);
        }
    }

    public function getProgress(array $params): void
    {
        $jobId = (int)($params['id'] ?? 0);
        if (!$jobId) { Response::error('Job-ID erforderlich.', 422); return; }
        $progress = CourseGeneratorPipeline::getProgress($jobId);
        if (!$progress) { Response::error('Job nicht gefunden.', 404); return; }
        Response::success($progress);
    }

    public function ttsProviders(array $params): void
    {
        $webappId = $GLOBALS['webapp_id'] ?? 0;
        $available = TtsService::availableProviders($webappId);
        $providers = [];
        $meta = [
            'cartesia'   => ['label' => 'Cartesia Sonic', 'quality' => 'Premium', 'icon' => '⚡', 'credits_10min' => 4],
            'elevenlabs' => ['label' => 'ElevenLabs', 'quality' => 'Premium', 'icon' => '🎤', 'credits_10min' => 6],
            'openai'     => ['label' => 'OpenAI TTS', 'quality' => 'Mittel',  'icon' => '🔊', 'credits_10min' => 3],
            'google'     => ['label' => 'Google TTS', 'quality' => 'Gut',     'icon' => '🌐', 'credits_10min' => 1],
        ];
        foreach ($available as $p) { $providers[] = array_merge($meta[$p] ?? ['label'=>$p], ['key'=>$p]); }
        Response::success(['providers' => $providers]);
    }

    private function estimateCredits(int $chapters, string $provider): int
    {
        $per = match ($provider) { 'elevenlabs'=>12, 'cartesia'=>8, 'openai'=>9, default=>7 };
        return 1 + ($chapters * $per);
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
        } catch (\Exception $e) {}
    }

    private function getAuthUser(): object
    {
        $u = $GLOBALS['auth_user'] ?? null;
        if (!$u) { Response::error('Nicht autorisiert', 401); exit; }
        return $u;
    }
}
