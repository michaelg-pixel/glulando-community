<?php
/**
 * MemberArStyleController v1.0 (03.09.2026)
 *
 * Schreibstil des Autoresponders lesen/speichern (Framework + Tonalitaet).
 * Gilt fuer ALLE KI-Texter: Einzelmails in Kampagnen, Sequenz-Schritte,
 * ganze Serien. Gleiche Bauart wie MemberArDoiController (Konto-Lookup
 * ueber AutoresponderAccountService::forUser).
 *
 *   GET  /member/autoresponder/style
 *   POST /member/autoresponder/style   Body: { framework, tone }
 */
namespace Glulando\Controllers;

use Glulando\Core\Response;
use Glulando\Services\ArStyleService;
use Glulando\Services\AutoresponderAccountService;

class MemberArStyleController
{
    /** GET /member/autoresponder/style */
    public function show(array $params): void
    {
        $acc = $this->account();
        if (!$acc) return;
        Response::success($this->state((int)$acc->webapp_id));
    }

    /** POST /member/autoresponder/style */
    public function save(array $params): void
    {
        $acc = $this->account();
        if (!$acc) return;

        $in = json_decode(file_get_contents('php://input'), true) ?: [];
        $fw = (string)($in['framework'] ?? '');
        $tone = (string)($in['tone'] ?? '');

        if ($fw !== '' && !isset(ArStyleService::FRAMEWORKS[$fw])) {
            Response::error('Unbekanntes Framework.', 422);
            return;
        }
        if (!ArStyleService::save((int)$acc->user_id, $fw, $tone)) {
            Response::error('Der Stil konnte nicht gespeichert werden.', 500);
            return;
        }
        Response::success($this->state((int)$acc->webapp_id), 'Schreibstil gespeichert.');
    }

    // ────────────────────────────────────────────── intern

    private function state(int $wid): array
    {
        $frameworks = [];
        foreach (ArStyleService::FRAMEWORKS as $key => $f) {
            $frameworks[] = ['key' => $key, 'label' => $f['label'], 'desc' => $f['desc']];
        }
        return [
            'style'      => ArStyleService::get($wid),
            'frameworks' => $frameworks,
        ];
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
}
