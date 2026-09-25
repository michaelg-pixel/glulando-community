<?php
/**
 * MemberArQuizController v1.0 (25.09.2026)
 *
 * Quiz je Anmeldeformular.
 *
 *   GET  /member/autoresponder/forms/{id}/quiz   Konfiguration + Themen + Auswertung
 *   POST /member/autoresponder/forms/{id}/quiz   speichern
 *
 * Logik in ArQuizService; hier nur Zugang, Besitzpruefung, Ein-/Ausgabe.
 */
namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\ArQuizService;
use Glulando\Services\AutoresponderAccountService;

class MemberArQuizController
{
    /** GET /member/autoresponder/forms/{id}/quiz */
    public function show(array $params = []): void
    {
        $acc = $this->account();
        if (!$acc) return;
        $wid  = (int)$acc->webapp_id;
        $form = $this->form((int)($params['id'] ?? 0), $wid);
        if (!$form) { Response::error('Formular nicht gefunden.', 404); return; }

        Response::success([
            'form'   => ['id' => (int)$form->id, 'name' => (string)$form->name, 'status' => (string)$form->status],
            'quiz'   => ArQuizService::decode($form->quiz ?? null),
            'themes' => $this->themes(),
            'stats'  => ArQuizService::stats((int)$form->id, $wid),
            'limits' => ['questions' => ArQuizService::MAX_Q, 'answers' => ArQuizService::MAX_A],
        ]);
    }

    /** POST /member/autoresponder/forms/{id}/quiz — Body: Quiz-Konfiguration */
    public function save(array $params = []): void
    {
        $acc = $this->account();
        if (!$acc) return;
        $wid  = (int)$acc->webapp_id;
        $form = $this->form((int)($params['id'] ?? 0), $wid);
        if (!$form) { Response::error('Formular nicht gefunden.', 404); return; }

        $quiz = ArQuizService::sanitize($this->json());
        if (!empty($this->json()['enabled']) && !$quiz['enabled']) {
            Response::error('Ein Quiz braucht mindestens eine Frage mit zwei Antworten.', 422);
            return;
        }
        if (!ArQuizService::save((int)$form->id, $wid, $quiz)) {
            Response::error('Quiz konnte nicht gespeichert werden.', 500);
            return;
        }
        Response::success(['quiz' => $quiz], 'Quiz gespeichert.');
    }

    // ────────────────────────────────────────────── intern

    private function themes(): array
    {
        $out = [];
        foreach (ArQuizService::THEMES as $k => $t) {
            $out[] = ['key' => $k, 'label' => $t['label'], 'bg' => $t['solid'], 'accent' => $t['accent'],
                      'text' => $t['text']];
        }
        return $out;
    }

    private function form(int $id, int $wid): ?object
    {
        if ($id <= 0) return null;
        return Database::getInstance()->queryOne(
            "SELECT id, name, status, quiz FROM ar_forms WHERE id = ? AND webapp_id = ? LIMIT 1", [$id, $wid]
        ) ?: null;
    }

    private function account(): ?object
    {
        $acc = AutoresponderAccountService::forUser($this->userId());
        if (!$acc) {
            Response::error('Kein Autoresponder-Zugang vorhanden.', 403);
            return null;
        }
        return $acc;
    }

    private function userId(): int
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert', 401); exit; }
        return (int)$user->sub;
    }

    private function json(): array
    {
        static $cache = null;
        if ($cache === null) $cache = json_decode(file_get_contents('php://input'), true) ?: [];
        return $cache;
    }
}
