<?php
/**
 * glulando.de — AgentDocumentController v1.0
 * Öffentlicher Token-basierter Download von Agent-generierten Dokumenten.
 * GET /api/agent-documents/{token} → Styled HTML (Browser druckt als PDF)
 * GET /api/agent-documents/comment/{commentId} → Prüft ob Dokument existiert
 */
namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class AgentDocumentController
{
    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    /**
     * GET /api/agent-documents/{token}
     * Öffentlich zugänglich — Token ist die Sicherheitsschranke.
     * Liefert eine druckoptimierte HTML-Seite.
     */
    public function download(array $params = []): void
    {
        $token = trim($params['token'] ?? '');
        if (empty($token)) { http_response_code(404); echo 'Dokument nicht gefunden.'; exit; }

        $doc = $this->db->queryOne(
            "SELECT d.*, w.name as community_name, w.bubble_coach_name
             FROM agent_documents d
             JOIN webapps w ON w.id = d.webapp_id
             WHERE d.download_token = ?",
            [$token]
        );
        if (!$doc) { http_response_code(404); echo 'Dokument nicht gefunden oder abgelaufen.'; exit; }

        // Download-Counter erhöhen
        $this->db->execute("UPDATE agent_documents SET download_count = download_count + 1 WHERE download_token = ?", [$token]);

        $html = $this->renderDocument($doc);
        header('Content-Type: text/html; charset=UTF-8');
        header('X-Frame-Options: SAMEORIGIN');
        echo $html;
        exit;
    }

    /**
     * GET /api/agent-documents/comment/{commentId}
     * Gibt Token zurück wenn Dokument für diesen Comment existiert.
     */
    public function byComment(array $params = []): void
    {
        $commentId = (int)($params['commentId'] ?? 0);
        if (!$commentId) { Response::error('Invalid', 400); return; }

        $doc = $this->db->queryOne(
            "SELECT download_token, title, task_type, created_at FROM agent_documents WHERE comment_id = ? LIMIT 1",
            [$commentId]
        );

        if (!$doc) { Response::success(['exists' => false]); return; }

        Response::success([
            'exists'         => true,
            'token'          => $doc->download_token,
            'title'          => $doc->title,
            'task_type'      => $doc->task_type,
            'download_url'   => "/api/agent-documents/{$doc->download_token}",
        ]);
    }

    /** HTML-Dokument aus Content rendern */
    private function renderDocument(object $doc): string
    {
        $communityName = htmlspecialchars($doc->community_name ?? 'Community');
        $agentName     = htmlspecialchars($doc->agent_name);
        $title         = htmlspecialchars($doc->title);
        $date          = date('d.m.Y', strtotime($doc->created_at));
        $taskLabel     = $this->taskLabel($doc->task_type);
        $bodyHtml      = $this->markdownToHtml($doc->content);

        return <<<HTML
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>{$title}</title>
<style>
  * { box-sizing: border-box; margin: 0; padding: 0; }
  body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif; background: #f8f9fa; color: #1a1a1a; }
  .page { max-width: 720px; margin: 0 auto; background: #fff; min-height: 100vh; }
  .header { background: #1a1a1a; color: #fff; padding: 24px 32px; display: flex; justify-content: space-between; align-items: center; }
  .header-left .community { font-size: 12px; opacity: 0.6; text-transform: uppercase; letter-spacing: 0.08em; }
  .header-left .title { font-size: 20px; font-weight: 700; margin-top: 4px; }
  .header-right { text-align: right; font-size: 12px; opacity: 0.7; }
  .meta { padding: 16px 32px; background: #f0f0f0; border-bottom: 1px solid #e0e0e0; display: flex; gap: 24px; font-size: 13px; color: #555; flex-wrap: wrap; }
  .meta-item { display: flex; align-items: center; gap: 6px; }
  .badge { background: #1a1a1a; color: #fff; padding: 2px 8px; border-radius: 12px; font-size: 11px; font-weight: 600; }
  .body { padding: 32px; }
  .body h2, .body h3 { font-size: 16px; font-weight: 700; margin: 20px 0 8px; color: #1a1a1a; }
  .body p { line-height: 1.7; margin-bottom: 12px; font-size: 15px; }
  .body ul, .body ol { margin: 8px 0 16px 0; padding-left: 0; list-style: none; }
  .body li { display: flex; gap: 10px; align-items: flex-start; margin-bottom: 10px; font-size: 15px; line-height: 1.6; }
  .body li .icon { flex-shrink: 0; font-size: 16px; margin-top: 1px; }
  .body li .text { flex: 1; }
  .body strong { font-weight: 700; }
  .footer { padding: 20px 32px; border-top: 1px solid #e8e8e8; font-size: 12px; color: #999; display: flex; justify-content: space-between; align-items: center; }
  .footer .note { font-style: italic; }
  .print-btn { background: #1a1a1a; color: #fff; border: none; padding: 10px 20px; border-radius: 8px; font-size: 14px; font-weight: 600; cursor: pointer; display: flex; align-items: center; gap: 8px; }
  .print-btn:hover { opacity: 0.85; }
  @media print {
    body { background: #fff; }
    .print-btn { display: none !important; }
    .header { background: #1a1a1a !important; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    .badge { background: #1a1a1a !important; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    .page { box-shadow: none; }
  }
  @media (max-width: 600px) {
    .header { padding: 16px 20px; }
    .body { padding: 20px; }
    .meta { padding: 12px 20px; }
    .footer { padding: 16px 20px; flex-direction: column; gap: 12px; }
  }
</style>
</head>
<body>
<div class="page">
  <div class="header">
    <div class="header-left">
      <div class="community">{$communityName}</div>
      <div class="title">{$title}</div>
    </div>
    <div class="header-right">
      <div>{$date}</div>
      <div style="margin-top:4px">von KI-Experten erstellt</div>
    </div>
  </div>
  <div class="meta">
    <div class="meta-item">👤 <strong>{$agentName}</strong></div>
    <div class="meta-item"><span class="badge">{$taskLabel}</span></div>
    <div class="meta-item">📅 {$date}</div>
  </div>
  <div class="body">
    {$bodyHtml}
  </div>
  <div class="footer">
    <div class="note">Erstellt von {$agentName} · {$communityName} · {$date}</div>
    <button class="print-btn" onclick="window.print()">📄 Als PDF speichern</button>
  </div>
</div>
</body>
</html>
HTML;
    }

    /** Markdown-ähnlichen Content zu sauberem HTML konvertieren */
    private function markdownToHtml(string $content): string
    {
        $lines   = explode("\n", $content);
        $html    = '';
        $inList  = false;

        foreach ($lines as $line) {
            $line = trim($line);
            if (empty($line)) {
                if ($inList) { $html .= '</ul>'; $inList = false; }
                $html .= '<br>';
                continue;
            }

            // Fett: **text**
            $line = preg_replace('/\*\*(.+?)\*\*/', '<strong>$1</strong>', $line);

            // Überschriften: ## oder ###
            if (preg_match('/^#{2,3}\s+(.+)/', $line, $m)) {
                if ($inList) { $html .= '</ul>'; $inList = false; }
                $html .= '<h3>' . $m[1] . '</h3>';
                continue;
            }

            // Listen-Items mit ✅ 📌 🔢 ➡️ oder Zahl+Punkt
            if (preg_match('/^([✅📌📍➡️🔢🏃🥗💡⚠️🎯🔑📋🏆🔄💪🧠]|\d+\.) (.+)/', $line, $m)) {
                if (!$inList) { $html .= '<ul>'; $inList = true; }
                $icon = htmlspecialchars($m[1]);
                $text = $m[2];
                $html .= "<li><span class=\"icon\">{$icon}</span><span class=\"text\">{$text}</span></li>";
                continue;
            }

            // Normaler Absatz
            if ($inList) { $html .= '</ul>'; $inList = false; }
            $html .= '<p>' . $line . '</p>';
        }

        if ($inList) $html .= '</ul>';
        return $html;
    }

    private function taskLabel(string $taskType): string
    {
        return match ($taskType) {
            'create_plan'      => '📋 Plan',
            'create_checklist' => '✅ Checkliste',
            'analyze_request'  => '🔍 Analyse',
            'create_template'  => '📝 Vorlage',
            'explain_concept'  => '💡 Erklärung',
            'calculate'        => '🔢 Berechnung',
            default            => '📄 Dokument',
        };
    }
}
