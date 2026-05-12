<?php
/**
 * glulando.de — Course AI Assist Controller v1.1 (Mai 2026)
 *
 * KI-gestütztes Generieren von Verkaufstext + Bullets im Kurs-Modal.
 *
 * Endpoint: POST /api/v1/admin/courses/ai-generate
 * Body:
 *   - field: 'description' | 'bullets'
 *   - title: string                (Pflicht — Anker für KI)
 *   - headline?: string            (optional)
 *   - current_description?: string (optional, als Kontext)
 *   - current_bullets?: array      (optional, als Kontext)
 *
 * Antwort:
 *   - text   (bei field='description')
 *   - bullets (bei field='bullets', max 5 Strings)
 *
 * v1.1 FIX: Smart-Quotes in trim() durch UTF-8-Hex ersetzt
 *           (verhinderte PHP-Parse-Error bei manchen Editor-Encodings).
 *
 * Nutzt AiService (Tenant-Key zuerst, dann Plattform-Fallback).
 * Gating: nur Admins mit video_courses Add-On.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiService;
use Glulando\Services\FeatureService;

class CourseAiAssistController
{
    private Database $db;
    private FeatureService $features;
    private AiService $ai;
    private const FEATURE_KEY = 'video_courses';

    public function __construct()
    {
        $this->db       = Database::getInstance();
        $this->features = new FeatureService();
        $this->ai       = new AiService();
    }

    public function generate(array $params): void
    {
        $this->requireFeature();
        $wid = $this->wid();
        $in  = json_decode(file_get_contents('php://input'), true) ?: [];

        $field    = (string)($in['field'] ?? '');
        $title    = trim((string)($in['title'] ?? ''));
        $headline = trim((string)($in['headline'] ?? ''));
        $curDesc  = trim((string)($in['current_description'] ?? ''));
        $curBul   = is_array($in['current_bullets'] ?? null) ? $in['current_bullets'] : [];

        if ($title === '') {
            Response::error('Titel erforderlich fuer KI-Generierung', 422);
            return;
        }
        if (!in_array($field, ['description', 'bullets'], true)) {
            Response::error('Ungueltiges field (description|bullets)', 422);
            return;
        }

        try {
            if ($field === 'description') {
                $text = $this->generateDescription($wid, $title, $headline, $curBul);
                Response::success(['text' => $text]);
            } else {
                $bullets = $this->generateBullets($wid, $title, $headline, $curDesc);
                Response::success(['bullets' => $bullets]);
            }
        } catch (\Throwable $e) {
            error_log('[CourseAiAssist] ' . $e->getMessage());
            Response::error('KI-Generierung fehlgeschlagen: ' . $e->getMessage(), 500);
        }
    }

    private function generateDescription(int $wid, string $title, string $headline, array $bullets): string
    {
        $context = "Kurs-Titel: {$title}";
        if ($headline !== '') $context .= "\nVerkaufs-Headline: {$headline}";
        if (!empty($bullets)) {
            $context .= "\nWas der Kunde lernt:\n- " . implode("\n- ", array_slice($bullets, 0, 8));
        }

        $system = "Du bist ein Top-Copywriter fuer deutsche Online-Kurse mit Fokus auf hohe Conversion.\n"
                . "Schreibe knackige, emotionale Verkaufstexte fuer Videokurse - ohne Marketing-Phrasen, ohne Uebertreibung.\n"
                . "Klar, direkt, mit konkretem Nutzen. Sprich den Leser mit 'du' an.\n"
                . "Sprache: Deutsch. Stil: persoenlich, vertrauensvoll, kein Buzzword-Bingo.";

        $user = "Schreibe einen Verkaufstext (3-5 Absaetze, max. 800 Zeichen) fuer folgenden Online-Kurs:\n\n"
              . $context . "\n\n"
              . "Struktur:\n"
              . "1. Hook: das Problem oder die Sehnsucht des Lesers in 1-2 Saetzen\n"
              . "2. Loesung: was der Kurs konkret bietet\n"
              . "3. Outcome: was der Leser nach dem Kurs anders macht oder erreicht\n"
              . "4. Kurzer Call-to-Action am Ende\n\n"
              . "WICHTIG: Nur den Verkaufstext zurueckgeben, keine Ueberschrift, keine Anfuehrungszeichen, kein Vorspann.";

        $model = $this->ai->resolveModel($wid, 'coaching');
        $res = $this->ai->chat($system, [['role' => 'user', 'content' => $user]], $model, $wid, 0.75, 800);
        return trim((string)$res['content']);
    }

    private function generateBullets(int $wid, string $title, string $headline, string $description): array
    {
        $context = "Kurs-Titel: {$title}";
        if ($headline !== '') $context .= "\nVerkaufs-Headline: {$headline}";
        if ($description !== '') $context .= "\nBeschreibung: " . mb_substr($description, 0, 600);

        $system = "Du bist Copywriter fuer deutsche Online-Kurse. "
                . "Du erstellst klare Lern-Outcomes fuer Verkaufsseiten. Sprache: Deutsch.";

        $user = "Erstelle 5 praegnante Bullet-Points fuer die Frage 'Was lernt der Kunde?' fuer diesen Kurs:\n\n"
              . $context . "\n\n"
              . "Regeln:\n"
              . "- Jeder Bullet beginnt mit einem starken Verb (z.B. 'Verstehe...', 'Baue...', 'Lerne...')\n"
              . "- Max. 80 Zeichen pro Bullet\n"
              . "- Konkretes Ergebnis statt vager Begriffe\n"
              . "- Du-Form\n\n"
              . "Antworte AUSSCHLIESSLICH mit den 5 Bullets, einer pro Zeile, ohne Nummerierung, ohne '-', ohne Anfuehrungszeichen.";

        $model = $this->ai->resolveModel($wid, 'coaching');
        $res = $this->ai->chat($system, [['role' => 'user', 'content' => $user]], $model, $wid, 0.7, 400);

        $lines = preg_split('/\r?\n/', trim((string)$res['content']));
        $bullets = [];
        // Smart-Quotes via UTF-8-Hex (sicherer als Inline-Unicode):
        // \xE2\x80\x9E = U+201E (German low quote „)
        // \xE2\x80\x9C = U+201C (German left quote " )
        // \xE2\x80\x9D = U+201D (German right quote " )
        $stripChars = " \t\"'" . "\xE2\x80\x9E\xE2\x80\x9C\xE2\x80\x9D";
        foreach ($lines as $l) {
            $clean = trim($l);
            $clean = preg_replace('/^[\-\*\x{2022}\x{25AA}\x{25A0}\x{25BA}\x{25CF}]\s*/u', '', $clean);
            $clean = preg_replace('/^\d+[\.\)]\s*/u', '', $clean);
            $clean = trim($clean, $stripChars);
            if ($clean !== '' && mb_strlen($clean) <= 150) {
                $bullets[] = $clean;
            }
            if (count($bullets) >= 5) break;
        }
        return $bullets;
    }

    private function requireFeature(): void
    {
        if (!$this->features->hasPurchased($this->tid(), self::FEATURE_KEY)) {
            Response::error('Videokurs-Modul nicht aktiviert', 402);
            exit;
        }
    }

    private function wid(): int
    {
        $w = (int)($GLOBALS['webapp_id'] ?? 0);
        if ($w <= 0) { Response::error('Webapp-Kontext fehlt', 400); exit; }
        return $w;
    }

    private function tid(): int
    {
        $wid = $this->wid();
        $r = $this->db->queryOne("SELECT tenant_id FROM webapps WHERE id = ?", [$wid]);
        $t = (int)($r->tenant_id ?? 0);
        if ($t <= 0) { Response::error('Tenant-Kontext fehlt', 400); exit; }
        return $t;
    }
}
