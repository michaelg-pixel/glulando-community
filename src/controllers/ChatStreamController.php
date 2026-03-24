<?php
/**
 * ChatStreamController — SSE Streaming fuer KI-Chat
 * Token-fuer-Token Antwort via Server-Sent Events
 * Unterstuetzt: Gemini, Anthropic, OpenAI
 * UPD 24.03.2026: FIX — Admin-Credits (webapp_credits) werden jetzt korrekt geprueft
 * UPD 23.03.2026: Bug 1 — claude-sonnet-4-6 Model-ID fix
 *                 Bug 2 — Webapp via $GLOBALS['webapp_id'] (TenantMiddleware)
 * UPD 19.03.2026: Referral-Kontext im System-Prompt
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Services\AiService;
use Glulando\Services\CreditService;
use Glulando\Services\CoachMemoryService;
use Glulando\Services\RagService;
use Glulando\Services\ReferralAutomationService;
use Glulando\Services\SkillPromptHelper;
use Glulando\Services\IntegrationKeyHelper;

class ChatStreamController
{
    private Database $db;
    private AiService $ai;
    private CreditService $credits;

    private const AGENTS = ['coach','support','sales'];
    private const HISTORY_LIMIT = 20;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->ai = new AiService();
        $this->credits = new CreditService();
    }

    public function stream(array $params): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { $this->sseError('Nicht autorisiert'); return; }

        $wid = $GLOBALS['webapp_id'] ?? null;
        if (!$wid) { $this->sseError('Keine aktive WebApp'); return; }

        $webapp = $this->db->queryOne(
            "SELECT id, tenant_id, name, niche FROM webapps WHERE id = ? AND status = 'active' LIMIT 1",
            [$wid]
        );
        if (!$webapp) { $this->sseError('Keine aktive WebApp'); return; }

        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $msg = trim($input['message'] ?? '');
        $agentKey = $input['agent'] ?? 'coach';
        $noSave = !empty($input['no_save']);
        if (!$msg) { $this->sseError('Nachricht fehlt'); return; }
        if (!in_array($agentKey, self::AGENTS)) { $this->sseError('Unbekannter Agent'); return; }

        // Rolle bestimmen
        $userRow = $this->db->queryOne("SELECT role FROM users WHERE id = ?", [$user->sub]);
        $isAdmin = in_array($userRow->role ?? '', ['admin', 'superadmin']);

        $adminSettings = $this->ai->getWebappAiSettings($webapp->id);
        $usePro = !empty($input['use_pro']);
        $featureKey = $usePro ? 'chat_message_pro' : 'chat_message';
        $cost = $noSave ? 0 : $this->credits->getCost($featureKey);

        // FIX: Credit-Check fuer Admin UND Member
        if ($cost > 0) {
            $userBal = $this->credits->getBalance($user->sub, $webapp->id);
            $webappBal = $this->credits->getWebappBalance($webapp->id);
            if ($userBal < $cost && $webappBal < $cost) {
                $this->sseError('Nicht genug Credits'); return;
            }
        }

        $model = $usePro ? 'claude-sonnet-4' : $this->ai->resolveModel($webapp->id, 'coaching');
        $prompt = $this->buildPrompt($agentKey, $user, $webapp, $adminSettings, $isAdmin);

        $ctx = $input['context'] ?? null;
        if ($ctx && !empty($ctx['page_content'])) {
            $c = mb_substr(strip_tags($ctx['page_content']), 0, 3000);
            $label = $ctx['page_title'] ?? $ctx['type'] ?? 'Seite';
            $prompt .= "\n\n---\nSEITEN-KONTEXT ({$label}):\n{$c}\nBeziehe dich auf den Seiteninhalt.";
        }

        try {
            $rag = new RagService();
            $chunks = $rag->retrieve($webapp->id, $msg);
            if ($chunks) $prompt .= "\n\n---\n" . $rag->buildContextBlock($chunks);
        } catch (\Throwable $e) {}

        $history = $this->ai->getChatHistory($webapp->id, $user->sub, $agentKey, self::HISTORY_LIMIT);
        $messages = array_merge($history, [['role'=>'user','content'=>$msg]]);

        $providerMap = [
            'gemini-2.0-flash'=>'gemini','gemini-1.5-flash'=>'gemini','gemini-1.5-pro'=>'gemini',
            'claude-sonnet-4'=>'anthropic','claude-haiku'=>'anthropic',
            'gpt-4o'=>'openai','gpt-4o-mini'=>'openai'
        ];
        $provider = $providerMap[$model] ?? 'gemini';

        try {
            $apiKey = IntegrationKeyHelper::getProviderKey($provider, $webapp->id);
        } catch (\Throwable $e) {
            $envMap = ['gemini'=>'GEMINI_API_KEY','anthropic'=>'CLAUDE_API_KEY','openai'=>'OPENAI_API_KEY'];
            $apiKey = getenv($envMap[$provider] ?? '') ?: null;
        }
        if (!$apiKey) { $this->sseError('Kein API-Key'); return; }

        header('Content-Type: text/event-stream');
        header('Cache-Control: no-cache');
        header('Connection: keep-alive');
        header('X-Accel-Buffering: no');
        if (function_exists('apache_setenv')) apache_setenv('no-gzip', '1');
        ob_implicit_flush(true);
        while (ob_get_level()) ob_end_flush();

        $fullText = '';
        $tokensUsed = 0;

        try {
            match ($provider) {
                'gemini' => $this->streamGemini($prompt, $messages, $model, $apiKey, $fullText, $tokensUsed),
                'anthropic' => $this->streamAnthropic($prompt, $messages, $model, $apiKey, $fullText, $tokensUsed),
                'openai' => $this->streamOpenAI($prompt, $messages, $model, $apiKey, $fullText, $tokensUsed),
            };
        } catch (\Throwable $e) {
            $this->sse('error', json_encode(['error' => $e->getMessage()]));
        }

        // FIX: Credits von der richtigen Quelle abziehen
        $balance = 0;
        if ($cost > 0) {
            $balance = $this->deductSmart($user->sub, $webapp->id, $isAdmin, $featureKey, "Chat stream ($agentKey)");
        } else {
            $balance = $isAdmin
                ? $this->credits->getWebappBalance($webapp->id)
                : $this->credits->getBalance($user->sub, $webapp->id);
        }

        if (!$noSave && $fullText) {
            $this->ai->saveMessage($webapp->id, $user->sub, $agentKey, 'user', $msg);
            $this->ai->saveMessage($webapp->id, $user->sub, $agentKey, 'assistant', $fullText, $tokensUsed, $model);
        }

        if ($agentKey === 'coach' && $fullText) {
            try { (new CoachMemoryService())->extractAndSaveFromResponse($user->sub, $webapp->id, $fullText); } catch (\Throwable $e) {}
        }

        $this->sse('done', json_encode(['credits'=>['used'=>$cost,'balance'=>$balance],'tokens'=>$tokensUsed,'model'=>$model]));
        exit;
    }

    /**
     * Credits smart abziehen: User-Credits zuerst, dann WebApp-Credits.
     * Admins nutzen immer WebApp-Credits.
     */
    private function deductSmart(int $userId, int $webappId, bool $isAdmin, string $featureKey, string $desc): int
    {
        $costDetails = $this->credits->getCostDetails($featureKey, $webappId);
        $cost = $costDetails['credits'];

        if ($isAdmin) {
            // Admin: immer von WebApp-Credits
            return $this->credits->deductWebapp($webappId, $featureKey, $desc);
        }

        // Member: User-Credits zuerst, dann WebApp als Fallback
        $userBal = $this->credits->getBalance($userId, $webappId);
        if ($userBal >= $cost) {
            return $this->credits->deduct($userId, $webappId, $featureKey, $desc);
        }

        // Fallback: WebApp-Credits (Admin-Pool)
        return $this->credits->deductWebapp($webappId, $featureKey, $desc);
    }

    private function streamGemini(string $prompt, array $msgs, string $model, string $key, string &$full, int &$tokens): void
    {
        $contents = [];
        foreach ($msgs as $m) {
            if ($m['role']==='system') continue;
            $contents[] = ['role'=>$m['role']==='assistant'?'model':'user','parts'=>[['text'=>$m['content']]]];
        }
        $payload = json_encode([
            'systemInstruction'=>['parts'=>[['text'=>$prompt]]],
            'contents'=>$contents,
            'generationConfig'=>['temperature'=>0.7,'maxOutputTokens'=>2048]
        ]);
        $url = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:streamGenerateContent?alt=sse&key={$key}";
        $this->curlStream($url, $payload, ['Content-Type: application/json'], function($line) use (&$full, &$tokens) {
            if (!str_starts_with($line, 'data: ')) return;
            $json = json_decode(substr($line, 6), true);
            $text = $json['candidates'][0]['content']['parts'][0]['text'] ?? '';
            if ($text) { $full .= $text; $this->sse('token', $text); }
            $tokens = ($json['usageMetadata']['totalTokenCount'] ?? $tokens);
        });
    }

    private function streamAnthropic(string $prompt, array $msgs, string $model, string $key, string &$full, int &$tokens): void
    {
        $amsg = [];
        foreach ($msgs as $m) { if ($m['role']!=='system') $amsg[] = ['role'=>$m['role'],'content'=>$m['content']]; }
        $modelId = $model === 'claude-haiku' ? 'claude-haiku-4-5-20251001' : 'claude-sonnet-4-6';
        $payload = json_encode(['model'=>$modelId,'max_tokens'=>2048,'system'=>$prompt,'messages'=>$amsg,'temperature'=>0.7,'stream'=>true]);
        $this->curlStream('https://api.anthropic.com/v1/messages', $payload, [
            'Content-Type: application/json', "x-api-key: {$key}", 'anthropic-version: 2023-06-01'
        ], function($line) use (&$full, &$tokens) {
            if (!str_starts_with($line, 'data: ')) return;
            $json = json_decode(substr($line, 6), true);
            if (!$json) return;
            if (($json['type'] ?? '') === 'content_block_delta') {
                $text = $json['delta']['text'] ?? '';
                if ($text) { $full .= $text; $this->sse('token', $text); }
            }
            if (($json['type'] ?? '') === 'message_delta') {
                $tokens = ($json['usage']['input_tokens'] ?? 0) + ($json['usage']['output_tokens'] ?? 0);
            }
        });
    }

    private function streamOpenAI(string $prompt, array $msgs, string $model, string $key, string &$full, int &$tokens): void
    {
        $omsg = [['role'=>'system','content'=>$prompt]];
        foreach ($msgs as $m) { if ($m['role']!=='system') $omsg[] = ['role'=>$m['role'],'content'=>$m['content']]; }
        $modelId = $model === 'gpt-4o-mini' ? 'gpt-4o-mini' : 'gpt-4o';
        $payload = json_encode(['model'=>$modelId,'messages'=>$omsg,'temperature'=>0.7,'max_tokens'=>2048,'stream'=>true]);
        $this->curlStream('https://api.openai.com/v1/chat/completions', $payload, [
            'Content-Type: application/json', "Authorization: Bearer {$key}"
        ], function($line) use (&$full, &$tokens) {
            if (!str_starts_with($line, 'data: ')) return;
            $d = substr($line, 6);
            if (trim($d) === '[DONE]') return;
            $json = json_decode($d, true);
            $text = $json['choices'][0]['delta']['content'] ?? '';
            if ($text) { $full .= $text; $this->sse('token', $text); }
        });
    }

    private function curlStream(string $url, string $payload, array $headers, callable $onLine): void
    {
        $ch = curl_init($url);
        $buf = '';
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => false,
            CURLOPT_TIMEOUT => 120,
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_WRITEFUNCTION => function($ch, $data) use (&$buf, $onLine) {
                $buf .= $data;
                while (($pos = strpos($buf, "\n")) !== false) {
                    $line = trim(substr($buf, 0, $pos));
                    $buf = substr($buf, $pos + 1);
                    if ($line !== '') $onLine($line);
                }
                return strlen($data);
            }
        ]);
        curl_exec($ch);
        if ($buf = trim($buf)) $onLine($buf);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        if ($err) throw new \RuntimeException("Stream-Fehler: {$err}");
        if ($httpCode >= 400) throw new \RuntimeException("API HTTP {$httpCode}");
    }

    private function buildPrompt(string $agentKey, object $user, object $webapp, ?object $settings, bool $isAdmin = false): string
    {
        $agentName = ($settings && !empty($settings->agent_name)) ? $settings->agent_name : 'KI-Coach';
        $persona = ($settings && !empty($settings->agent_persona)) ? $settings->agent_persona : '';
        $parts = ["Du bist {$agentName}. {$persona}"];
        if ($settings && !empty($settings->base_prompt)) $parts[] = $settings->base_prompt;
        $skills = SkillPromptHelper::forAgent($webapp->id);
        if ($skills) $parts[] = $skills;

        // FIX: Korrektes Balance je nach Rolle
        $balance = $isAdmin
            ? $this->credits->getWebappBalance($webapp->id)
            : $this->credits->getBalance($user->sub, $webapp->id);
        $parts[] = "USER-CREDITS: {$balance} Credits verfuegbar.";

        $uname = $this->db->queryOne("SELECT name, first_name FROM users WHERE id=?", [$user->sub]);
        $dn = ($uname->first_name ?: $uname->name) ?: 'User';
        $parts[] = "USER-INFO:\n- Name: {$dn}\n- Sprich den User mit Namen an. Du/dein.";
        $intent = $this->db->queryOne("SELECT niche, experience_level, intent FROM user_intent_profiles WHERE user_id=?", [$user->sub]);
        if ($intent && $intent->niche) $parts[] = "USER-PROFIL: Nische={$intent->niche}, Level={$intent->experience_level}, Intent={$intent->intent}";

        if (in_array($agentKey, ['coach', 'support'])) {
            try {
                $refSvc = new ReferralAutomationService();
                $refCtx = $refSvc->getReferralContext($user->sub, $webapp->id);
                if ($refCtx && $refCtx['enabled']) {
                    $refBlock = "EMPFEHLUNGSPROGRAMM: Aktiv. {$refCtx['reward_credits']} Credits + {$refCtx['reward_xp']} XP pro Empfehlung.";
                    if ($refCtx['is_participating']) {
                        $refBlock .= " Member nimmt teil (Link: {$refCtx['referral_link']}, {$refCtx['stats']['sales']} Empfehlungen, {$refCtx['stats']['earned']} Credits verdient).";
                        $refBlock .= " Motiviere bei Erfolgen, biete Tipps zum Teilen.";
                    } else {
                        $refBlock .= " Member nimmt noch NICHT teil. Empfehle bei passender Gelegenheit (Erfolge, Zufriedenheit). Menüpunkt: Empfehlungen.";
                    }
                    $parts[] = $refBlock;
                }
            } catch (\Throwable $e) {}
        }

        $rules = match($agentKey) {
            'support' => "SUPPORT: Freundlich, Schritt fuer Schritt.",
            'sales' => "SALES: Beduerfnis zuerst, dann Empfehlung.",
            default => "COACHING: Fragen statt nur Antworten. Kleine Siege feiern."
        };
        $parts[] = "STIL: Deutsch, warm, empathisch, du/dein. 200-400 Woerter. Markdown.\n{$rules}";
        return implode("\n\n---\n\n", $parts);
    }

    private function sse(string $event, string $data): void
    {
        echo "event: {$event}\ndata: {$data}\n\n";
        if (ob_get_level()) ob_flush();
        flush();
    }

    private function sseError(string $msg): void
    {
        header('Content-Type: text/event-stream');
        header('Cache-Control: no-cache');
        $this->sse('error', json_encode(['error' => $msg]));
        exit;
    }
}
