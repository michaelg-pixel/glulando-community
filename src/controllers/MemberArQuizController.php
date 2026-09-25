<?php
/**
 * MemberArQuizController v1.1 (25.09.2026)
 *
 * v1.1: Landingpage — Kurz-URL (eindeutig ueber alle Konten), Pflichtangaben
 *       fuer Anzeigen: mit Kurz-URL braucht es Impressum und Datenschutz, mit
 *       Gewinnspiel zusaetzlich Veranstalter, Anschrift und E-Mail. Ohne sie
 *       wuerde Meta die Anzeige ablehnen — und eine Abmahnung waere moeglich.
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
            'raffles' => $this->raffles($wid),
            'base'    => rtrim((string)(getenv('APP_URL') ?: 'https://glulando.de'), '/') . '/q/',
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
        $err = $this->check($quiz, (int)$form->id, $wid);
        if ($err !== '') { Response::error($err, 422); return; }

        if (!ArQuizService::save((int)$form->id, $wid, $quiz)) {
            Response::error('Quiz konnte nicht gespeichert werden.', 500);
            return;
        }
        Response::success(['quiz' => $quiz, 'url' => ArQuizService::publicUrl($quiz)], 'Quiz gespeichert.');
    }

    /** Pflichtangaben fuer eine oeffentliche Quiz-Seite. Leer = in Ordnung. */
    private function check(array $q, int $formId, int $wid): string
    {
        $lg = $q['legal'];
        $raw = $this->json();
        if (trim((string)($raw['slug'] ?? '')) !== '' && $q['slug'] === '') {
            return 'Die Kurz-URL braucht mindestens 3 Zeichen (a–z, 0–9, Bindestrich).';
        }
        if ($q['slug'] !== '') {
            $taken = Database::getInstance()->queryOne(
                "SELECT id FROM ar_forms WHERE quiz_slug = ? AND id <> ? LIMIT 1", [$q['slug'], $formId]
            );
            if ($taken) return 'Diese Kurz-URL ist schon vergeben. Bitte eine andere wählen.';
            if ($lg['impressum_url'] === '' || $lg['privacy_url'] === '') {
                return 'Für die öffentliche Seite braucht es Links zu Impressum und Datenschutz (https://…).';
            }
        }
        if ($lg['raffle_id'] > 0) {
            if (!ArQuizService::raffle($lg['raffle_id'], $wid)) return 'Das gewählte Gewinnspiel gibt es nicht.';
            if ($lg['organizer'] === '' || $lg['address'] === '' || $lg['email'] === '') {
                return 'Für die Teilnahmebedingungen fehlen Veranstalter, Anschrift oder E-Mail.';
            }
            if ($q['slug'] === '') return 'Mit Gewinnspiel braucht das Quiz eine Kurz-URL — dort liegen die Teilnahmebedingungen.';
        }
        return '';
    }

    private function raffles(int $wid): array
    {
        $out = [];
        try {
            $rows = Database::getInstance()->query(
                "SELECT id, title, status, (status = 'open' AND ends_at > UTC_TIMESTAMP()) AS running
                   FROM ar_raffles WHERE webapp_id = ? ORDER BY id DESC LIMIT 50", [$wid]
            );
            foreach ($rows as $r) {
                $out[] = ['id' => (int)$r->id, 'title' => (string)$r->title, 'running' => (int)$r->running === 1];
            }
        } catch (\Throwable $e) {
            error_log('[ArQuizCtl] raffles: ' . $e->getMessage());
        }
        return $out;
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
