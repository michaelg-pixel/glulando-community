<?php
/**
 * glulando.de — Quiz Wizard Controller v1.0
 * Empathischer KI-Chat-Wizard fuer Quiz-Erstellung mit RAG
 * Multi-Kurs-Zuordnung via quiz_course_assignments
 * 
 * POST /api/v1/admin/quiz-wizard/chat   → Wizard-Nachricht
 * POST /api/v1/admin/quiz-wizard/create → Quiz + Fragen erstellen
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiService;
use Glulando\Services\RagService;
use Glulando\Services\IntegrationKeyHelper;

class QuizWizardController
{
    private Database $db;
    private AiService $ai;
    private RagService $rag;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->ai = new AiService();
        $this->rag = new RagService();
    }

    private function getRagContext(int $wid, array $s, string $extra = ''): string
    {
        $parts = array_filter([$s['topic'] ?? '', $s['difficulty'] ?? '', $extra]);
        if (empty($parts)) return '';
        try {
            $chunks = $this->rag->retrieve($wid, implode(' ', $parts));
            return empty($chunks) ? '' : $this->rag->buildContextBlock($chunks);
        } catch (\Throwable $e) { return ''; }
    }

    private function aiRespond(int $wid, string $ctx, string $msg, string $instr, array $s = []): string
    {
        $rag = $this->getRagContext($wid, $s, $msg);
        $system = "Du bist ein warmherziger Quiz-Assistent. Deutsch, Du-Form, ermutigend.
Regeln:
- Antworte KURZ (2-4 Saetze), natuerlich und empathisch
- Max 1-2 Emojis
- Nutze RAG-Wissen fuer bessere Vorschlaege, erwaehne es nicht
- Credits positiv framen: Wert betonen, nicht Kosten
{$instr}";
        $content = "Kontext: {$ctx}\nUser: \"{$msg}\"";
        if ($rag) $content .= "\n{$rag}";
        try {
            $r = $this->ai->chat($system, [['role' => 'user', 'content' => $content]], '', $wid, 0.8, 300);
            return trim($r['content'] ?? '');
        } catch (\Throwable $e) { return ''; }
    }

    public function chat(array $params): void
    {
        $this->getAuthUser();
        $wid = $GLOBALS['webapp_id'] ?? 0;
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $msg = trim($input['message'] ?? '');
        $phase = $input['phase'] ?? 'start';
        $s = $input['state'] ?? [];
        $action = $input['action'] ?? null;

        if ($phase === 'start' && empty($msg) && !$action) {
            Response::success($this->greet($wid));
            return;
        }

        $result = match ($phase) {
            'start'      => $this->handleStart($msg, $action, $s, $wid),
            'topic'      => $this->handleTopic($msg, $action, $s, $wid),
            'courses'    => $this->handleCourses($msg, $action, $s, $wid),
            'settings'   => $this->handleSettings($msg, $action, $s, $wid),
            'generate'   => $this->handleGenerate($msg, $action, $s, $wid),
            'review'     => $this->handleReview($msg, $action, $s, $wid),
            default      => ['reply' => 'Phase nicht erkannt.', 'phase' => 'start', 'state' => $s],
        };
        Response::success($result);
    }

    private function greet(int $wid): array
    {
        $courses = $this->db->query(
            "SELECT id, title FROM courses WHERE webapp_id = ? ORDER BY title", [$wid]);
        $hasCourses = !empty($courses);

        $reply = "Hey! Schoen, dass du ein Quiz erstellen moechtest 🧩\n\n";
        $reply .= $hasCourses
            ? "Ich helfe dir, ein Quiz fuer deine Kursteilnehmer zu erstellen — entweder per KI oder manuell, ganz wie du willst.\n\nWie moechtest du starten?"
            : "Bevor du ein Quiz erstellen kannst, brauchst du mindestens einen Kurs. Erstelle zuerst einen Kurs unter 'Kurse'.";

        if (!$hasCourses) {
            return ['reply' => $reply, 'phase' => 'start', 'state' => [],
                'buttons' => [['label' => '📚 Zu den Kursen', 'action' => 'go_courses']]];
        }

        return ['reply' => $reply, 'phase' => 'start', 'state' => ['courses_available' => array_map(fn($c) => ['id' => $c->id, 'title' => $c->title], $courses)],
            'buttons' => [
                ['label' => '🤖 Quiz mit KI erstellen (1 Credit)', 'action' => 'mode_ai', 'primary' => true],
                ['label' => '✏️ Quiz manuell erstellen', 'action' => 'mode_manual'],
            ]];
    }

    private function handleStart(string $msg, ?string $action, array $s, int $wid): array
    {
        if ($action === 'go_courses') {
            return ['reply' => 'Navigiere zu den Kursen...', 'phase' => 'start', 'state' => $s, 'navigate' => '/admin/courses'];
        }
        if ($action === 'mode_ai') {
            $s['mode'] = 'ai';
            $reply = $this->aiRespond($wid, 'User will Quiz mit KI erstellen.', 'KI-Quiz',
                'Frage freundlich nach dem Thema/Zweck des Quiz. Beispiel: Wissenscheck, Abschlusstest, oder Einstiegsquiz.', $s);
            if (!$reply) $reply = "Super Wahl! 🤖 Die KI erstellt dir in Sekunden ein professionelles Quiz.\n\nWorum soll es im Quiz gehen? Beschreib kurz das Thema oder den Zweck.";
            return ['reply' => $reply, 'phase' => 'topic', 'state' => $s,
                'buttons' => [
                    ['label' => '📝 Wissenscheck', 'action' => 'purpose:check'],
                    ['label' => '🎓 Abschlusstest', 'action' => 'purpose:final'],
                    ['label' => '🚀 Einstiegsquiz', 'action' => 'purpose:entry'],
                ]];
        }
        if ($action === 'mode_manual') {
            $s['mode'] = 'manual';
            return ['reply' => "Alles klar — manuelles Quiz! ✏️\n\nGib dem Quiz einen Titel:", 'phase' => 'topic', 'state' => $s];
        }
        return $this->greet($wid);
    }

    private function handleTopic(string $msg, ?string $action, array $s, int $wid): array
    {
        if ($action && str_starts_with($action, 'purpose:')) {
            $purposes = ['check' => 'Wissenscheck', 'final' => 'Abschlusstest', 'entry' => 'Einstiegsquiz'];
            $s['purpose'] = $purposes[substr($action, 8)] ?? 'Quiz';
            $reply = $this->aiRespond($wid, "Quiz-Typ: {$s['purpose']}", $s['purpose'],
                'Bestatige den Typ warmherzig. Frage nach einem konkreten Thema oder Titel.', $s);
            if (!$reply) $reply = "**{$s['purpose']}** — gute Wahl! 🎯\n\nWie soll das Quiz heissen? Oder beschreib das Thema und ich schlage dir einen Titel vor.";
            return ['reply' => $reply, 'phase' => 'topic', 'state' => $s];
        }

        if ($action && str_starts_with($action, 'select:')) $msg = substr($action, 7);
        if (empty($msg)) return ['reply' => 'Gib dem Quiz einen Titel oder beschreib das Thema.', 'phase' => 'topic', 'state' => $s];

        $s['topic'] = $msg;
        if (empty($s['purpose'])) $s['purpose'] = 'Quiz';

        // Kurse zur Auswahl anbieten
        $courses = $s['courses_available'] ?? [];
        $reply = $this->aiRespond($wid, "Quiz-Titel: \"{$msg}\"", $msg,
            'Bestatige den Titel. Frage dann, welchem Kurs (oder welchen Kursen) das Quiz zugeordnet werden soll.', $s);
        if (!$reply) $reply = "**{$msg}** — starker Titel! ✅\n\nWelchem Kurs soll das Quiz zugeordnet werden? Du kannst auch mehrere waehlen.";

        return ['reply' => $reply, 'phase' => 'courses', 'state' => $s,
            'course_select' => $courses];
    }

    private function handleCourses(string $msg, ?string $action, array $s, int $wid): array
    {
        if ($action === 'courses_selected') {
            $input = json_decode(file_get_contents('php://input'), true) ?: [];
            $s['selected_courses'] = $input['selected_courses'] ?? [];
        }

        if (empty($s['selected_courses'])) {
            return ['reply' => 'Bitte waehle mindestens einen Kurs aus.', 'phase' => 'courses', 'state' => $s,
                'course_select' => $s['courses_available'] ?? []];
        }

        $courseNames = [];
        foreach ($s['courses_available'] ?? [] as $c) {
            if (in_array($c['id'], $s['selected_courses'])) $courseNames[] = $c['title'];
        }
        $courseList = implode(', ', $courseNames);

        if (($s['mode'] ?? 'ai') === 'ai') {
            $reply = $this->aiRespond($wid, "Quiz \"{$s['topic']}\", Kurse: {$courseList}", 'Kurse gewaehlt',
                'Bestatige die Kurszuordnung. Frage nach Anzahl Fragen und Schwierigkeit. Erwaehne: 1 Credit fuer die KI-Generierung.', $s);
            if (!$reply) $reply = "Zugeordnet an: **{$courseList}** ✅\n\nWie viele Fragen soll die KI generieren? Und welche Schwierigkeit?";

            return ['reply' => $reply, 'phase' => 'settings', 'state' => $s,
                'buttons' => [
                    ['label' => '⚡ 5 Fragen · Leicht', 'action' => 'config:5:easy'],
                    ['label' => '📚 8 Fragen · Mittel (empf.)', 'action' => 'config:8:medium', 'primary' => true],
                    ['label' => '🎓 10 Fragen · Schwer', 'action' => 'config:10:hard'],
                    ['label' => '🏆 15 Fragen · Schwer', 'action' => 'config:15:hard'],
                ]];
        }

        // Manueller Modus: direkt erstellen
        $s['count'] = 0;
        $s['difficulty'] = 'medium';
        return ['reply' => "Zugeordnet an: **{$courseList}** ✅\n\nSoll ich das Quiz jetzt erstellen? Du kannst danach manuell Fragen hinzufuegen.",
            'phase' => 'review', 'state' => $s,
            'buttons' => [
                ['label' => '🚀 Quiz erstellen', 'action' => 'confirm_create', 'primary' => true],
                ['label' => '← Zurueck', 'action' => 'back_courses'],
            ]];
    }

    private function handleSettings(string $msg, ?string $action, array $s, int $wid): array
    {
        if ($action && str_starts_with($action, 'config:')) {
            $parts = explode(':', $action);
            $s['count'] = (int)($parts[1] ?? 8);
            $s['difficulty'] = $parts[2] ?? 'medium';
        } elseif ($action === 'settings_help') {
            $reply = $this->aiRespond($wid, "Quiz \"{$s['topic']}\"", 'Welche Einstellungen?',
                'Erklaere kurz die Optionen: 5 Fragen = schneller Check, 8 = solider Test, 10-15 = ausfuehrlich. Leicht = Grundwissen, Mittel = Verstaendnis, Schwer = Anwendung. Empfiehl 8 Fragen mittel als sweet spot.', $s);
            if (!$reply) $reply = "Hier eine Orientierung:\n\n• **5 Fragen** — schneller Wissenscheck\n• **8 Fragen** — solider Test (empfohlen)\n• **10-15 Fragen** — ausfuehrliche Pruefung\n\nSchwierigkeit: Leicht = Grundwissen, Mittel = Verstaendnis, Schwer = Transfer & Anwendung.";
            return ['reply' => $reply, 'phase' => 'settings', 'state' => $s,
                'buttons' => [
                    ['label' => '📚 8 Fragen · Mittel', 'action' => 'config:8:medium', 'primary' => true],
                    ['label' => '🎓 10 Fragen · Schwer', 'action' => 'config:10:hard'],
                ]];
        }

        if (empty($s['count'])) {
            return ['reply' => 'Wie viele Fragen und welche Schwierigkeit?', 'phase' => 'settings', 'state' => $s,
                'buttons' => [
                    ['label' => '📚 8 Fragen · Mittel', 'action' => 'config:8:medium'],
                    ['label' => '🤔 Hilf mir bei der Wahl', 'action' => 'settings_help'],
                ]];
        }

        $diffLabel = match ($s['difficulty']) { 'easy' => 'Leicht', 'hard' => 'Schwer', default => 'Mittel' };
        $courseNames = $this->getCourseNames($s);

        $reply = $this->aiRespond($wid, "Quiz \"{$s['topic']}\", {$s['count']} Fragen, {$diffLabel}", 'Einstellungen gewaehlt',
            "Zeige Zusammenfassung. Betone den Wert: Fuer nur 1 Credit bekommt der User {$s['count']} professionelle Pruefungsfragen. Frage ob er bereit ist.", $s);
        if (!$reply) $reply = "Perfekt! Hier die Zusammenfassung:\n\n🧩 **{$s['topic']}**\n📚 Kurse: {$courseNames}\n❓ {$s['count']} Fragen · {$diffLabel}\n💰 **1 Credit**\n\nFuer 1 Credit bekommst du {$s['count']} professionelle Pruefungsfragen — fertig zum Veroeffentlichen.\n\nSoll ich loslegen?";

        return ['reply' => $reply, 'phase' => 'generate', 'state' => $s,
            'buttons' => [
                ['label' => '🤖 Fragen generieren!', 'action' => 'do_generate', 'primary' => true],
                ['label' => '← Einstellungen aendern', 'action' => 'back_settings'],
            ]];
    }

    private function handleGenerate(string $msg, ?string $action, array $s, int $wid): array
    {
        if ($action === 'back_settings') {
            return ['reply' => 'Klar! Wie viele Fragen und welche Schwierigkeit?', 'phase' => 'settings', 'state' => $s,
                'buttons' => [
                    ['label' => '⚡ 5 · Leicht', 'action' => 'config:5:easy'],
                    ['label' => '📚 8 · Mittel', 'action' => 'config:8:medium'],
                    ['label' => '🎓 10 · Schwer', 'action' => 'config:10:hard'],
                ]];
        }

        if ($action !== 'do_generate') {
            return ['reply' => 'Bereit? Klick auf Generieren!', 'phase' => 'generate', 'state' => $s,
                'buttons' => [['label' => '🤖 Fragen generieren!', 'action' => 'do_generate', 'primary' => true]]];
        }

        // KI-Generierung mit RAG
        $questions = $this->generateQuestions($s, $wid);
        if (empty($questions)) {
            return ['reply' => '❌ Die KI konnte keine Fragen generieren. Bitte versuch es nochmal oder pruefe deinen API-Key.',
                'phase' => 'generate', 'state' => $s,
                'buttons' => [['label' => '🔄 Nochmal versuchen', 'action' => 'do_generate']]];
        }

        $s['generated_questions'] = $questions;
        $count = count($questions);

        return ['reply' => "**{$count} Fragen generiert!** 🎉\n\nSchau sie dir an und erstelle das Quiz wenn alles passt.",
            'phase' => 'review', 'state' => $s, 'generated_questions' => $questions,
            'buttons' => [
                ['label' => '🚀 Quiz erstellen!', 'action' => 'confirm_create', 'primary' => true],
                ['label' => '🔄 Neu generieren', 'action' => 'do_generate'],
            ]];
    }

    private function handleReview(string $msg, ?string $action, array $s, int $wid): array
    {
        if ($action === 'back_courses') {
            return ['reply' => 'Welchen Kursen soll das Quiz zugeordnet werden?', 'phase' => 'courses', 'state' => $s,
                'course_select' => $s['courses_available'] ?? []];
        }
        if ($action === 'confirm_create') {
            return ['reply' => 'Quiz wird erstellt... 🚀', 'phase' => 'creating', 'state' => $s, 'trigger_create' => true];
        }
        return ['reply' => 'Soll ich das Quiz jetzt erstellen?', 'phase' => 'review', 'state' => $s,
            'buttons' => [['label' => '🚀 Erstellen!', 'action' => 'confirm_create', 'primary' => true]]];
    }

    public function create(array $params): void
    {
        $user = $this->getAuthUser();
        $wid = $GLOBALS['webapp_id'] ?? 0;
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $s = $input['state'] ?? [];

        if (empty($s['topic']) || empty($s['selected_courses'])) {
            Response::error('Daten unvollstaendig.', 422);
            return;
        }

        $primaryCourse = (int)$s['selected_courses'][0];
        $quizId = $this->db->insert(
            "INSERT INTO quizzes (webapp_id, course_id, title, description, pass_percentage, shuffle_questions, shuffle_answers, show_correct_answers, is_gate, status, generated_by, question_count, created_by) VALUES (?, ?, ?, ?, 70, 1, 1, 1, 0, 'draft', ?, 0, ?)",
            [$wid, $primaryCourse, $s['topic'], $s['purpose'] ?? '', ($s['mode'] ?? 'ai') === 'ai' ? 'ai' : 'manual', $user->sub]
        );

        // Multi-Kurs-Zuordnung
        foreach ($s['selected_courses'] as $cid) {
            $this->db->insert("INSERT IGNORE INTO quiz_course_assignments (quiz_id, course_id) VALUES (?, ?)", [$quizId, (int)$cid]);
        }

        // Generierte Fragen importieren
        $imported = 0;
        foreach (($s['generated_questions'] ?? []) as $i => $q) {
            $qId = $this->db->insert(
                "INSERT INTO quiz_questions (quiz_id, type, question_text, explanation, sort_order, points) VALUES (?, ?, ?, ?, ?, 1)",
                [$quizId, $q['type'] ?? 'single_choice', $q['question_text'] ?? '', $q['explanation'] ?? null, $i + 1]
            );
            foreach (($q['answers'] ?? []) as $j => $a) {
                $this->db->insert("INSERT INTO quiz_answers (question_id, answer_text, is_correct, sort_order) VALUES (?, ?, ?, ?)",
                    [$qId, $a['text'] ?? '', (bool)($a['is_correct'] ?? false) ? 1 : 0, $j]);
            }
            $imported++;
        }

        $this->db->execute("UPDATE quizzes SET question_count = ? WHERE id = ?", [$imported, $quizId]);

        Response::success(['quiz_id' => $quizId, 'questions_imported' => $imported]);
    }

    // ═══════════════════════════════════════════════════════════
    // KI-GENERIERUNG MIT RAG
    // ═══════════════════════════════════════════════════════════

    private function generateQuestions(array $s, int $wid): array
    {
        $count = min((int)($s['count'] ?? 8), 15);
        $difficulty = $s['difficulty'] ?? 'medium';
        $topic = $s['topic'] ?? '';
        $rag = $this->getRagContext($wid, $s, "Quiz {$topic} Pruefungsfragen");

        // Kurskontext sammeln
        $courseCtx = '';
        foreach ($s['selected_courses'] ?? [] as $cid) {
            $c = $this->db->queryOne("SELECT title, video_ids FROM courses WHERE id = ? AND webapp_id = ?", [(int)$cid, $wid]);
            if ($c) $courseCtx .= "Kurs: {$c->title}\n";
        }

        $prompt = "Erstelle {$count} Quiz-Fragen auf Deutsch.\n\nQUIZ: {$topic}\nKONTEXT:\n{$courseCtx}\nSCHWIERIGKEIT: {$difficulty}\n\nREGELN:\n- ca. 50% single_choice, 25% true_false, 25% multiple_choice\n- single_choice/multiple_choice: genau 4 Antworten\n- true_false: genau 2 (Wahr, Falsch)\n- Jede Frage hat eine kurze Erklaerung (explanation)\n- Fragen sollen das Verstaendnis testen, nicht nur Fakten abfragen\n\nAntworte NUR als JSON-Array:\n[{\"type\":\"single_choice\",\"question_text\":\"...\",\"explanation\":\"...\",\"answers\":[{\"text\":\"...\",\"is_correct\":false}]}]";

        $system = 'Du bist ein Quiz-Experte fuer Online-Kurse. Antworte NUR mit validem JSON.';
        if ($rag) {
            $system .= "\n\nNutze das Fachwissen des Users fuer praezisere, relevantere Fragen.";
            $prompt .= "\n{$rag}";
        }

        try {
            $r = $this->ai->chat($system, [['role' => 'user', 'content' => $prompt]], '', $wid);
            $parsed = $this->parseJson($r['content'] ?? '');
            if (is_array($parsed) && count($parsed) > 0) {
                // Credit abbuchen
                $this->deductCredit($wid);
                return $parsed;
            }
        } catch (\Throwable $e) {
            error_log("QuizWizard generate error: " . $e->getMessage());
        }
        return [];
    }

    private function deductCredit(int $wid): void
    {
        $cost = 1;
        $this->db->execute("UPDATE webapp_credits SET balance = balance - ?, total_used = total_used + ? WHERE webapp_id = ?", [$cost, $cost, $wid]);
        $bal = $this->db->queryOne("SELECT balance FROM webapp_credits WHERE webapp_id = ?", [$wid]);
        $this->db->insert(
            "INSERT INTO credit_transactions (webapp_id, user_id, type, amount, feature_key, description, balance_after, created_at) VALUES (?, ?, 'usage', ?, 'course_quiz_generate', 'Quiz KI-Generierung (Wizard)', ?, NOW())",
            [$wid, $GLOBALS['auth_user']->sub ?? 0, -$cost, (int)($bal->balance ?? 0)]);
    }

    private function getCourseNames(array $s): string
    {
        $names = [];
        foreach ($s['courses_available'] ?? [] as $c) {
            if (in_array($c['id'], $s['selected_courses'] ?? [])) $names[] = $c['title'];
        }
        return implode(', ', $names) ?: 'Keine';
    }

    private function parseJson(string $content): ?array
    {
        $clean = preg_replace('/^```(?:json)?\s*/m', '', $content);
        $clean = preg_replace('/\s*```$/m', '', trim($clean));
        $parsed = json_decode($clean, true);
        if (!$parsed && preg_match('/[\[\{][\s\S]*[\]\}]/m', $clean, $m)) $parsed = json_decode($m[0], true);
        return $parsed;
    }

    private function getAuthUser(): object
    {
        $u = $GLOBALS['auth_user'] ?? null;
        if (!$u) { Response::error('Nicht autorisiert', 401); exit; }
        return $u;
    }
}
