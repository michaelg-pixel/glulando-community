<?php
/**
 * MemberArFormsController v1.0 (26.08.2026)
 *
 * Anmeldeformulare im Kundenzugang: auflisten, oeffnen, speichern, loeschen.
 *
 * ABGRENZUNG zu MemberAutoresponderFormController: der liefert den fertigen
 * Einbettungscode fuer EIN schlichtes Standardformular und bleibt in
 * Betrieb. Dieser hier verwaltet die gestalteten Formulare aus dem Editor.
 * Beide Wege nebeneinander sind Absicht — wer nur ein Feld braucht, soll
 * nicht durch einen Editor muessen.
 *
 * DER KATALOG WIRD MITGELIEFERT statt im Frontend gepflegt: sonst laufen
 * erlaubte und angebotene Felder auseinander, und der Editor koennte etwas
 * anbieten, das beim Speichern still verworfen wird.
 *
 * SICHERHEIT: jedes Formular haengt an der user_id des Angemeldeten.
 * Fremde Ids liefern 404, nicht die Daten eines anderen Mandanten.
 */
namespace Glulando\Controllers;

use Glulando\Core\Response;
use Glulando\Services\ArFormCatalog;
use Glulando\Services\ArFormService;
use Glulando\Services\AutoresponderAccountService;
use Glulando\Services\TagService;

class MemberArFormsController
{
    /** GET /member/autoresponder/forms */
    public function index(array $params): void
    {
        $acc = $this->account();
        if (!$acc) return;

        $forms = [];
        foreach (ArFormService::all((int)$acc->user_id) as $f) {
            $forms[] = ArFormService::present($f, false);
        }

        Response::success([
            'forms'      => $forms,
            'catalog'    => ArFormCatalog::catalog(),
            'blocks'     => ArFormCatalog::blocks(),
            'design'     => ArFormCatalog::defaultDesign(),
            'settings'   => ArFormCatalog::defaultSettings(),
            'starter'    => ArFormCatalog::starter(),
            'tags'       => TagService::listTags((int)$acc->webapp_id),
            'base_url'   => $this->base(),
            'max_forms'  => ArFormService::MAX_FORMS,
            'max_fields' => ArFormService::MAX_FIELDS,
        ]);
    }

    /** GET /member/autoresponder/forms/{id} */
    public function show(array $params): void
    {
        $acc = $this->account();
        if (!$acc) return;

        $f = ArFormService::one((int)$acc->user_id, (int)($params['id'] ?? 0));
        if (!$f) { Response::error('Formular nicht gefunden.', 404); return; }

        Response::success([
            'form'      => ArFormService::present($f),
            'embed_url' => $this->base() . '/api/v1/ar/f/' . (int)$f->id,
        ]);
    }

    /**
     * POST /member/autoresponder/forms
     * Body: { id?, name, status, fields[], design{}, settings{} }
     *
     * Legt an oder aendert — je nachdem, ob `id` gesetzt ist. Bewusst kein
     * PATCH: der wird von Proxys und WAF-Schichten still geschluckt.
     */
    public function save(array $params): void
    {
        $acc = $this->account();
        if (!$acc) return;

        $in = $this->json();
        $id = (int)($in['id'] ?? 0);

        $res = ArFormService::save((int)$acc->user_id, (int)$acc->webapp_id, $id, $in);
        if (empty($res['ok'])) {
            Response::error($res['error'] ?? 'Formular konnte nicht gespeichert werden.', 422);
            return;
        }

        $fresh = ArFormService::one((int)$acc->user_id, (int)$res['id']);
        Response::success(
            [
                'form'      => $fresh ? ArFormService::present($fresh) : ['id' => (int)$res['id']],
                'embed_url' => $this->base() . '/api/v1/ar/f/' . (int)$res['id'],
            ],
            $id > 0 ? 'Formular gespeichert.' : 'Formular angelegt.'
        );
    }

    /** DELETE /member/autoresponder/forms/{id} */
    public function destroy(array $params): void
    {
        $acc = $this->account();
        if (!$acc) return;

        if (!ArFormService::remove((int)$acc->user_id, (int)($params['id'] ?? 0))) {
            Response::error('Formular nicht gefunden.', 404);
            return;
        }
        Response::success([], "Formular gel\u{00F6}scht.");
    }

    // ────────────────────────────────────────────── intern

    private function base(): string
    {
        return rtrim((string)(getenv('APP_URL') ?: 'https://glulando.de'), '/');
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
        return json_decode(file_get_contents('php://input'), true) ?: [];
    }
}
