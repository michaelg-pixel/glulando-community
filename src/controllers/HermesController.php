<?php
/**
 * HermesController v1.0 (26.08.2026)
 *
 * Endpunkte fuer den KI-Agenten Hermes im Mitgliederbereich.
 * Zustand/Aufgaben: HermesService. Fragenkatalog: HermesDiscovery.
 *
 * ZUGANG: Wer eine Zeile in member_agent_state hat, ist freigeschaltet.
 * feature_purchases traegt die Freischaltung NICHT - die Tabelle ist auf
 * webapp_id/tenant_id geschluesselt, nicht auf user_id. Hermes ist aber ein
 * Abo je Person. Bis das geklaert ist, schaltet ein Admin ueber enable()
 * frei; das reicht fuer den begleiteten Pilotbetrieb.
 *
 * Der Zustand wird deshalb hier NICHT automatisch angelegt - sonst haette
 * jedes eingeloggte Mitglied sofort Zugang.
 */
namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiServiceHelper;
use Glulando\Services\HermesContextService;
use Glulando\Services\HermesDiscovery;
use Glulando\Services\HermesService;

class HermesController
{
    /** Hinweis nach EU AI Act Art. 50 - steht vor der ersten Frage. */
    private const AI_NOTICE = 'Du schreibst hier mit einem KI-Assistenten.';

    /** GET /member/hermes/state */
    public function state(array $params = []): void
    {
        [$userId, $webappId] = $this->ctx();
        $state = $this->guard($userId, $webappId);
        if (!$state) return;

        $svc     = new HermesService();
        $profile = $svc->decode($state->profile_json ?? null);

        $out = [
            'ai_notice'      => self::AI_NOTICE,
            'phase'          => (string)$state->phase,
            'goal'           => (string)($state->goal_text ?? ''),
            'weekly_hours'   => $state->weekly_hours !== null ? (int)$state->weekly_hours : null,
            'discovery_done' => HermesDiscovery::isComplete($profile),
        ];

        if (!$out['discovery_done']) {
            $out['question'] = HermesDiscovery::nextQuestion($profile);
            Response::success($out);
            return;
        }

        $step = $svc->nextStep($userId, $webappId);
        $out['step'] = $step ? [
            'id'     => (int)$step->id,
            'title'  => (string)$step->title,
            'detail' => (string)($step->detail ?? ''),
            'due_at' => $step->due_at ?? null,
        ] : null;

        Response::success($out);
    }

    /**
     * POST /member/hermes/answer  Body: { key, value }
     * Speichert eine Interviewantwort und liefert die naechste Frage.
     */
    public function answer(array $params = []): void
    {
        [$userId, $webappId] = $this->ctx();
        if (!$this->guard($userId, $webappId)) return;

        $in    = $this->json();
        $key   = trim((string)($in['key'] ?? ''));
        $value = $in['value'] ?? '';

        if ($key === '' || !is_scalar($value)) {
            Response::error('Antwort unvollständig.', 422);
            return;
        }

        $allowed = array_column(HermesDiscovery::questions(), 'key');
        if (!in_array($key, $allowed, true)) {
            Response::error('Unbekannte Frage.', 422);
            return;
        }

        $svc = new HermesService();
        $svc->saveProfile($userId, $webappId, [$key => mb_substr((string)$value, 0, 400)]);

        $profile = $svc->decode($svc->state($userId, $webappId)?->profile_json ?? null);
        $next    = HermesDiscovery::nextQuestion($profile);

        Response::success([
            'question' => $next,
            'done'     => $next === null,
        ]);
    }

    /**
     * POST /member/hermes/finish
     * Wertet das Interview aus: eine Richtung, eine erste Aufgabe.
     */
    public function finish(array $params = []): void
    {
        [$userId, $webappId] = $this->ctx();
        if (!$this->guard($userId, $webappId)) return;

        $svc     = new HermesService();
        $profile = $svc->decode($svc->state($userId, $webappId)?->profile_json ?? null);

        if (!HermesDiscovery::isComplete($profile)) {
            Response::error('Das Gespräch ist noch nicht vollständig.', 422);
            return;
        }

        // Zweimal auswerten wuerde eine zweite Richtung erzeugen - das verwirrt.
        if ($svc->nextStep($userId, $webappId)) {
            Response::error('Es gibt bereits eine offene Aufgabe.', 409);
            return;
        }

        $prompt = HermesDiscovery::evaluationPrompt($profile);
        $res    = AiServiceHelper::callJson($webappId, $prompt, 'Werte das Gespräch aus.', 0.4);

        $titel = trim((string)($res['erster_schritt']['titel'] ?? ''));
        if (!$res || $titel === '') {
            Response::error('Die Auswertung hat nicht geklappt. Bitte kurz erneut versuchen.', 503);
            return;
        }

        $richtung = mb_substr(trim((string)($res['richtung'] ?? '')), 0, 60);
        $stunden  = (int)($profile['zeit'] ?? 0);
        if ($richtung !== '') {
            $svc->setGoal($userId, $webappId, $richtung, $stunden > 0 ? $stunden : null);
        }

        $phase = (string)($res['phase'] ?? 'setup');
        if (in_array($phase, HermesService::PHASES, true)) {
            $svc->setPhase($userId, $webappId, $phase);
        }

        // Verworfene Wege festhalten - darauf beruft sich Hermes spaeter.
        foreach ((array)($res['verworfen'] ?? []) as $i => $v) {
            if (!is_array($v) || empty($v['was'])) continue;
            $svc->recordDecision(
                $userId, $webappId,
                'verworfen_' . ($i + 1),
                (string)$v['was'],
                (string)($v['warum'] ?? '')
            );
        }

        $stepId = $svc->addStep($userId, $webappId, $titel, [
            'phase'    => $phase,
            'detail'   => (string)($res['erster_schritt']['detail'] ?? ''),
            'due_days' => 7,
        ]);

        Response::success([
            'richtung'    => $richtung,
            'begruendung' => (string)($res['begruendung'] ?? ''),
            'erwartung'   => (string)($res['erwartung'] ?? ''),
            'step'        => ['id' => $stepId, 'title' => $titel],
        ], 'Deine Richtung steht.');
    }

    /** POST /member/hermes/step/{id}/done */
    public function stepDone(array $params = []): void
    {
        [$userId, $webappId] = $this->ctx();
        if (!$this->guard($userId, $webappId)) return;

        $svc = new HermesService();
        if (!$svc->completeStep((int)($params['id'] ?? 0), $userId, $webappId)) {
            Response::error('Aufgabe nicht gefunden.', 404);
            return;
        }

        $next = $svc->nextStep($userId, $webappId);
        Response::success([
            'next' => $next ? ['id' => (int)$next->id, 'title' => (string)$next->title] : null,
        ], 'Erledigt.');
    }

    /** POST /member/hermes/step/{id}/block  Body: { reason } */
    public function stepBlock(array $params = []): void
    {
        [$userId, $webappId] = $this->ctx();
        if (!$this->guard($userId, $webappId)) return;

        $in     = $this->json();
        $reason = trim((string)($in['reason'] ?? ''));
        if ($reason === '') {
            Response::error('Bitte kurz angeben, was dich aufhält.', 422);
            return;
        }

        $svc = new HermesService();
        if (!$svc->blockStep((int)($params['id'] ?? 0), $userId, $webappId, $reason)) {
            Response::error('Aufgabe nicht gefunden.', 404);
            return;
        }

        Response::success([], 'Notiert. Wir machen die Aufgabe kleiner.');
    }

    /**
     * POST /member/hermes/enable  Body: { user_id }
     * Nur Admin. Schaltet ein Mitglied fuer den Pilotbetrieb frei.
     */
    public function enable(array $params = []): void
    {
        [$me, $webappId] = $this->ctx();
        if (!$this->isAdmin($me)) {
            Response::error('Nicht berechtigt.', 403);
            return;
        }

        $in     = $this->json();
        $target = (int)($in['user_id'] ?? 0);
        if ($target <= 0) {
            Response::error('user_id fehlt.', 422);
            return;
        }

        (new HermesService())->state($target, $webappId);
        Response::success([], 'Freigeschaltet.');
    }

    /** GET /member/hermes/context — Debug, nur Admin. */
    public function context(array $params = []): void
    {
        [$me, $webappId] = $this->ctx();
        if (!$this->isAdmin($me)) {
            Response::error('Nicht berechtigt.', 403);
            return;
        }

        $target = (int)($_GET['user_id'] ?? $me);
        Response::success(['context' => (new HermesContextService())->build($target, $webappId)]);
    }

    // ────────────────────────────────────────────── intern

    /**
     * Zugang nur mit vorhandenem Zustand. Legt bewusst nichts an.
     */
    private function guard(int $userId, int $webappId): ?object
    {
        $row = Database::getInstance()->queryOne(
            "SELECT * FROM member_agent_state
              WHERE webapp_id = ? AND user_id = ? AND status = 'active' LIMIT 1",
            [$webappId, $userId]
        );

        if (!$row) {
            Response::error('Hermes ist für dich noch nicht freigeschaltet.', 403);
            return null;
        }
        return $row;
    }

    private function isAdmin(int $userId): bool
    {
        $u = Database::getInstance()->queryOne(
            "SELECT role FROM users WHERE id = ? LIMIT 1",
            [$userId]
        );
        return in_array((string)($u->role ?? ''), ['admin', 'superadmin'], true);
    }

    /** @return array{0:int,1:int} */
    private function ctx(): array
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert', 401); exit; }

        $webappId = (int)($GLOBALS['webapp_id'] ?? 0);
        if ($webappId <= 0) { Response::error('Kein Community-Kontext', 400); exit; }

        return [(int)$user->sub, $webappId];
    }

    private function json(): array
    {
        return json_decode(file_get_contents('php://input'), true) ?: [];
    }
}
