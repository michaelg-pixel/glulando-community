<?php
/**
 * KiEditorCopilotController v1.1
 * KI kann Landing Pages direkt bearbeiten mit Vorher/Nachher + Undo
 * v1.1: Scope-spezifische Credit-Keys
 */
namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiService;
use Glulando\Services\CreditService;

class KiEditorCopilotController
{
    private Database $db;
    private const FEATURE_KEYS = [
        'element' => 'ki_editor_element',
        'section' => 'ki_editor_section',
        'page'    => 'ki_editor_page',
    ];

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /** GET /admin/pages/{id}/ki-context */
    public function getContext(array $params = []): void
    {
        $wid = $GLOBALS['webapp_id'] ?? null;
        if (!$wid) { Response::error('Nicht autorisiert.', 401); return; }
        $pageId = (int)($params['id'] ?? 0);
        $page = $this->db->queryOne(
            "SELECT id, title, page_type, page_data FROM landing_pages WHERE id = ? AND webapp_id = ?",
            [$pageId, $wid]
        );
        if (!$page) { Response::error('Seite nicht gefunden.', 404); return; }
        $data = json_decode($page->page_data, true);
        $elements = $this->extractEditableElements($data['sections'] ?? []);
        Response::success([
            'page_id' => $page->id, 'title' => $page->title,
            'page_type' => $page->page_type, 'elements' => $elements,
            'element_count' => count($elements),
        ]);
    }

    /** POST /admin/pages/{id}/ki-edit */
    public function generateEdit(array $params = []): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        $wid = $GLOBALS['webapp_id'] ?? null;
        if (!$user || !$wid) { Response::error('Nicht autorisiert.', 401); return; }

        $pageId = (int)($params['id'] ?? 0);
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $scope = $input['scope'] ?? 'page';
        $elementId = $input['element_id'] ?? null;
        $instruction = trim($input['instruction'] ?? '');
        if (empty($instruction)) { Response::error('Anweisung fehlt.', 422); return; }

        $page = $this->db->queryOne(
            "SELECT id, title, page_type, page_data FROM landing_pages WHERE id = ? AND webapp_id = ?",
            [$pageId, $wid]
        );
        if (!$page) { Response::error('Seite nicht gefunden.', 404); return; }

        $featureKey = self::FEATURE_KEYS[$scope] ?? 'ki_editor_page';
        $credits = new CreditService();
        $cost = $credits->getCost($featureKey, $wid);
        $balance = $credits->getBalance($user->sub, $wid);
        if ($balance < $cost) { Response::error('Nicht genug Credits (' . $cost . ' benoetigt).', 402); return; }

        $data = json_decode($page->page_data, true);
        $elements = $this->extractEditableElements($data['sections'] ?? []);
        if ($scope === 'element' && $elementId) {
            $elements = array_values(array_filter($elements, fn($e) => $e['id'] === $elementId));
        }
        if (empty($elements)) { Response::error('Keine editierbaren Elemente.', 422); return; }

        $undoKey = bin2hex(random_bytes(16));
        $this->db->insert(
            "INSERT INTO ki_edit_history (page_id, webapp_id, user_id, undo_key, previous_data, changes_summary) VALUES (?,?,?,?,?,?)",
            [$pageId, $wid, $user->sub, $undoKey, $page->page_data, $instruction]
        );
        $this->db->execute(
            "DELETE FROM ki_edit_history WHERE page_id = ? AND webapp_id = ? AND id NOT IN (SELECT id FROM (SELECT id FROM ki_edit_history WHERE page_id = ? AND webapp_id = ? ORDER BY id DESC LIMIT 10) sub)",
            [$pageId, $wid, $pageId, $wid]
        );

        $variants = $this->callAi($wid, $page, $elements, $instruction, $scope);
        if (!$variants) { Response::error('KI-Generierung fehlgeschlagen.', 502); return; }

        $credits->deduct($user->sub, $wid, $featureKey, "KI-Editor: {$scope} - {$instruction}");

        Response::success([
            'variants' => $variants, 'undo_key' => $undoKey,
            'credits_used' => $cost, 'page_id' => $pageId,
        ]);
    }

    /** POST /admin/pages/{id}/ki-apply */
    public function applyEdit(array $params = []): void
    {
        $wid = $GLOBALS['webapp_id'] ?? null;
        if (!$wid) { Response::error('Nicht autorisiert.', 401); return; }
        $pageId = (int)($params['id'] ?? 0);
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $changes = $input['changes'] ?? [];
        if (empty($changes)) { Response::error('Keine Aenderungen.', 422); return; }

        $page = $this->db->queryOne("SELECT id, page_data FROM landing_pages WHERE id = ? AND webapp_id = ?", [$pageId, $wid]);
        if (!$page) { Response::error('Seite nicht gefunden.', 404); return; }

        $data = json_decode($page->page_data, true);
        $applied = 0;
        foreach ($changes as $ch) {
            if ($this->applyChange($data['sections'], $ch['element_id'] ?? '', $ch['field'] ?? '', $ch['new'] ?? '')) $applied++;
        }
        if ($applied === 0) { Response::error('Keine Aenderungen angewendet.', 422); return; }

        $this->db->execute(
            "UPDATE landing_pages SET page_data = ?, updated_at = NOW() WHERE id = ? AND webapp_id = ?",
            [json_encode($data, JSON_UNESCAPED_UNICODE), $pageId, $wid]
        );
        Response::success(['applied' => $applied, 'page_id' => $pageId]);
    }

    /** POST /admin/pages/{id}/ki-undo */
    public function undoEdit(array $params = []): void
    {
        $wid = $GLOBALS['webapp_id'] ?? null;
        if (!$wid) { Response::error('Nicht autorisiert.', 401); return; }
        $pageId = (int)($params['id'] ?? 0);
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $undoKey = $input['undo_key'] ?? '';

        $h = $this->db->queryOne("SELECT id, previous_data FROM ki_edit_history WHERE undo_key = ? AND page_id = ? AND webapp_id = ?", [$undoKey, $pageId, $wid]);
        if (!$h) { Response::error('Undo nicht gefunden.', 404); return; }

        $this->db->execute("UPDATE landing_pages SET page_data = ?, updated_at = NOW() WHERE id = ? AND webapp_id = ?", [$h->previous_data, $pageId, $wid]);
        $this->db->execute("DELETE FROM ki_edit_history WHERE id = ?", [$h->id]);
        Response::success(['restored' => true, 'page_id' => $pageId]);
    }

    private function extractEditableElements(array $sections): array
    {
        $out = [];
        foreach ($sections as $sec) {
            foreach ($sec['columns'] ?? [] as $col) {
                foreach ($col['elements'] ?? [] as $el) {
                    $t = $el['type'] ?? ''; $id = $el['id'] ?? ''; $c = $el['content'] ?? [];
                    if ($t === 'headline') $out[] = ['id'=>$id,'type'=>'headline','text'=>$c['text']??'','tag'=>$c['tag']??'h2'];
                    elseif ($t === 'text') $out[] = ['id'=>$id,'type'=>'text','html'=>$c['html']??''];
                    elseif ($t === 'button') $out[] = ['id'=>$id,'type'=>'button','text'=>$c['text']??'','subtext'=>$c['subtext']??''];
                    elseif ($t === 'list') $out[] = ['id'=>$id,'type'=>'list','items'=>$c['items']??[]];
                    elseif ($t === 'testimonial') $out[] = ['id'=>$id,'type'=>'testimonial','quote'=>$c['quote']??'','author'=>$c['author']??''];
                }
            }
        }
        return $out;
    }

    private function applyChange(array &$sections, string $eid, string $field, $value): bool
    {
        foreach ($sections as &$sec) {
            foreach ($sec['columns'] ?? [] as &$col) {
                foreach ($col['elements'] ?? [] as &$el) {
                    if (($el['id'] ?? '') !== $eid) continue;
                    if ($field === 'text') $el['content']['text'] = $value;
                    elseif ($field === 'html') $el['content']['html'] = $value;
                    elseif ($field === 'subtext') $el['content']['subtext'] = $value;
                    elseif ($field === 'quote') $el['content']['quote'] = $value;
                    elseif ($field === 'items' && is_array($value)) $el['content']['items'] = $value;
                    else return false;
                    return true;
                }
            }
        }
        return false;
    }

    private function callAi(int $wid, object $page, array $elements, string $instruction, string $scope): ?array
    {
        $ai = new AiService();
        $model = $ai->resolveModel($wid, 'content');
        $elemText = '';
        foreach ($elements as $el) {
            $val = $el['text'] ?? $el['html'] ?? $el['quote'] ?? implode(' | ', $el['items'] ?? []);
            $elemText .= "- [{$el['id']}] {$el['type']}: {$val}\n";
        }
        $system = "Du bist ein Conversion-Optimierungs-Experte. Generiere genau 2 Varianten fuer die angefragten Aenderungen.\n"
            . "Antworte NUR mit validem JSON ohne Markdown-Backticks.\n"
            . "Format: [{\"label\":\"Variante A: ...\",\"changes\":[{\"element_id\":\"e_xxx\",\"field\":\"text|html|subtext|quote|items\",\"old\":\"...\",\"new\":\"...\"}]}]\n"
            . "Regeln: Deutsch, verkaufspsychologisch stark, passend zum Seitentyp ({$page->page_type}).\n"
            . "Bei 'html': valides HTML (p, strong, em erlaubt). Bei 'items': JSON-Array mit Strings.";
        $userMsg = "Seite: {$page->title} (Typ: {$page->page_type})\nAnweisung: {$instruction}\nScope: {$scope}\n\nAktuelle Elemente:\n{$elemText}";
        try {
            $res = $ai->chat($system, [['role'=>'user','content'=>$userMsg]], $model, $wid, 0.8, 2000);
            $json = trim($res['content'] ?? '');
            $json = preg_replace('/^```json\s*/', '', $json);
            $json = preg_replace('/\s*```$/', '', $json);
            $variants = json_decode($json, true);
            return (is_array($variants) && !empty($variants)) ? array_slice($variants, 0, 3) : null;
        } catch (\Exception $e) {
            error_log("[KiEditor] AI error: " . $e->getMessage());
            return null;
        }
    }
}
