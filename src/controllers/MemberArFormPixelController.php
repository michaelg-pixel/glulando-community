<?php
/**
 * MemberArFormPixelController v1.0 (25.09.2026)
 *
 * Meta-Pixel und Conversions-API-Token je Anmeldeformular (= je Nische).
 *
 *   GET  /member/autoresponder/forms/pixels          Uebersicht aller Formulare
 *   POST /member/autoresponder/forms/{id}/pixel      speichern
 *   POST /member/autoresponder/forms/{id}/pixel/test Testereignis an Meta
 *
 * DER TOKEN IST NUR SCHREIBBAR. Er wird verschluesselt gespeichert
 * (EncryptionService, AES-256-GCM) und nie zurueckgegeben — die Antwort
 * sagt nur, OB einer hinterlegt ist. Leeres Feld beim Speichern = Token
 * bleibt; loeschen nur ausdruecklich ueber clear_token.
 */
namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\ArMetaService;
use Glulando\Services\AutoresponderAccountService;
use Glulando\Services\EncryptionService;

class MemberArFormPixelController
{
    /** GET /member/autoresponder/forms/pixels */
    public function index(array $params = []): void
    {
        $acc = $this->account();
        if (!$acc) return;
        Response::success(['forms' => $this->list((int)$acc->webapp_id)]);
    }

    /** POST /member/autoresponder/forms/{id}/pixel — Body: { pixel_id, token?, clear_token?, test_code? } */
    public function save(array $params = []): void
    {
        $acc = $this->account();
        if (!$acc) return;
        $wid = (int)$acc->webapp_id;
        $id  = (int)($params['id'] ?? 0);
        if (!$this->owned($id, $wid)) { Response::error('Formular nicht gefunden.', 404); return; }

        $d     = $this->json();
        $pixel = preg_replace('/\D/', '', (string)($d['pixel_id'] ?? ''));
        if ($pixel !== '' && !preg_match('/^\d{10,20}$/', $pixel)) {
            Response::error('Die Pixel-ID hat 10 bis 20 Ziffern.', 422);
            return;
        }
        $code = trim((string)($d['test_code'] ?? ''));
        if ($code !== '' && !preg_match('/^[A-Za-z0-9]{3,40}$/', $code)) {
            Response::error('Der Test-Code besteht nur aus Buchstaben und Ziffern.', 422);
            return;
        }

        $sets = ['meta_pixel_id = ?', 'meta_test_code = ?'];
        $vals = [$pixel !== '' ? $pixel : null, $code !== '' ? $code : null];

        $token = trim((string)($d['token'] ?? ''));
        if (!empty($d['clear_token']) || $pixel === '') {
            // Ohne Pixel ist ein Token wertlos — beides zusammen entfernen.
            $sets[] = 'meta_capi_token_enc = NULL';
        } elseif ($token !== '') {
            if (strlen($token) < 20 || strlen($token) > 400 || preg_match('/\s/', $token)) {
                Response::error('Der Conversions-API-Token sieht nicht gültig aus.', 422);
                return;
            }
            try {
                $sets[] = 'meta_capi_token_enc = ?';
                $vals[] = EncryptionService::getInstance()->encrypt($token);
            } catch (\Throwable $e) {
                error_log('[ArFormPixel] encrypt: ' . $e->getMessage());
                Response::error('Token konnte nicht sicher gespeichert werden.', 500);
                return;
            }
        }

        $vals[] = $id;
        $vals[] = $wid;
        Database::getInstance()->execute(
            "UPDATE ar_forms SET " . implode(', ', $sets) . ", updated_at = NOW() WHERE id = ? AND webapp_id = ?",
            $vals
        );
        Response::success(['forms' => $this->list($wid)], 'Gespeichert.');
    }

    /** POST /member/autoresponder/forms/{id}/pixel/test */
    public function test(array $params = []): void
    {
        $acc = $this->account();
        if (!$acc) return;
        $wid = (int)$acc->webapp_id;
        $id  = (int)($params['id'] ?? 0);
        if (!$this->owned($id, $wid)) { Response::error('Formular nicht gefunden.', 404); return; }

        $r = ArMetaService::test($id, $wid);
        if (!$r['ok']) { Response::error($r['msg'], 422); return; }
        Response::success([], $r['msg']);
    }

    // ────────────────────────────────────────────── intern

    private function list(int $wid): array
    {
        $rows = Database::getInstance()->query(
            "SELECT f.id, f.name, f.status, f.meta_pixel_id, f.meta_test_code,
                    (f.meta_capi_token_enc IS NOT NULL AND f.meta_capi_token_enc <> '') AS has_token,
                    (SELECT COUNT(*) FROM ar_lead_attribution a
                      WHERE a.form_id = f.id AND a.webapp_id = f.webapp_id
                        AND a.capi_status = 'sent') AS sent,
                    (SELECT COUNT(*) FROM ar_lead_attribution a
                      WHERE a.form_id = f.id AND a.webapp_id = f.webapp_id
                        AND a.capi_status = 'error') AS failed
               FROM ar_forms f WHERE f.webapp_id = ? ORDER BY f.updated_at DESC",
            [$wid]
        );
        $out = [];
        foreach ($rows as $r) {
            $out[] = [
                'id'        => (int)$r->id,
                'name'      => (string)$r->name,
                'status'    => (string)$r->status,
                'pixel_id'  => (string)($r->meta_pixel_id ?? ''),
                'test_code' => (string)($r->meta_test_code ?? ''),
                'has_token' => (int)$r->has_token === 1,
                'sent'      => (int)$r->sent,
                'failed'    => (int)$r->failed,
            ];
        }
        return $out;
    }

    private function owned(int $id, int $wid): bool
    {
        if ($id <= 0) return false;
        return (bool)Database::getInstance()->queryOne(
            "SELECT id FROM ar_forms WHERE id = ? AND webapp_id = ? LIMIT 1", [$id, $wid]
        );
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
