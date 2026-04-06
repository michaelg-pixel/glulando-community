<?php
namespace Glulando\Services;

use PDO;

class RefundService
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    /**
     * Stufe 1: Member startet R\u{00fc}ckgabe-Anfrage
     */
    public function requestRefund(int $webappId, int $userId, int $courseId, string $reason = ''): array
    {
        // Enrollment pr\u{00fc}fen
        $stmt = $this->db->prepare("
            SELECT id, source, enrolled_at 
            FROM course_enrollments 
            WHERE webapp_id = ? AND user_id = ? AND course_id = ? AND status = 'active'
            LIMIT 1
        ");
        $stmt->execute([$webappId, $userId, $courseId]);
        $enrollment = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$enrollment) {
            return ['success' => false, 'error' => 'Keine aktive Einschreibung gefunden.'];
        }

        // Bereits offene Anfrage?
        $stmt = $this->db->prepare("
            SELECT id FROM refund_requests 
            WHERE webapp_id = ? AND user_id = ? AND course_id = ? 
            AND status IN ('requested','retention_offered','swap_offered')
            LIMIT 1
        ");
        $stmt->execute([$webappId, $userId, $courseId]);
        if ($stmt->fetch()) {
            return ['success' => false, 'error' => 'Es gibt bereits eine offene R\u{00fc}ckgabe-Anfrage.'];
        }

        // Kurspreis ermitteln f\u{00fc}r Credit-R\u{00fc}ckerstattung
        $stmt = $this->db->prepare("SELECT price, title FROM courses WHERE id = ? AND webapp_id = ?");
        $stmt->execute([$courseId, $webappId]);
        $course = $stmt->fetch(PDO::FETCH_ASSOC);
        $refundCredits = $course ? (int)$course['price'] : 0;

        // Anfrage erstellen
        $stmt = $this->db->prepare("
            INSERT INTO refund_requests (webapp_id, user_id, course_id, enrollment_id, status, reason, refund_credits)
            VALUES (?, ?, ?, ?, 'requested', ?, ?)
        ");
        $stmt->execute([$webappId, $userId, $courseId, $enrollment['id'], $reason, $refundCredits]);
        $requestId = (int)$this->db->lastInsertId();

        return [
            'success' => true,
            'request_id' => $requestId,
            'course_title' => $course['title'] ?? '',
            'refund_credits' => $refundCredits,
            'status' => 'requested',
            'stage' => 'retention'
        ];
    }

    /**
     * Stufe 2: Retention anbieten (KI entscheidet basierend auf Grund)
     */
    public function offerRetention(int $requestId, string $message): array
    {
        $request = $this->getRequest($requestId);
        if (!$request || $request['status'] !== 'requested') {
            return ['success' => false, 'error' => 'Ung\u{00fc}ltige Anfrage.'];
        }

        $stmt = $this->db->prepare("
            UPDATE refund_requests SET status = 'retention_offered', retention_message = ? WHERE id = ?
        ");
        $stmt->execute([$message, $requestId]);

        return ['success' => true, 'status' => 'retention_offered'];
    }

    /**
     * Stufe 2b: Swap/Upgrade anbieten
     */
    public function offerSwap(int $requestId, int $swapCourseId): array
    {
        $request = $this->getRequest($requestId);
        if (!$request || !in_array($request['status'], ['requested', 'retention_offered'])) {
            return ['success' => false, 'error' => 'Ung\u{00fc}ltige Anfrage.'];
        }

        // Swap-Kurs pr\u{00fc}fen
        $stmt = $this->db->prepare("SELECT id, title, price FROM courses WHERE id = ? AND webapp_id = ? AND status = 'published'");
        $stmt->execute([$swapCourseId, $request['webapp_id']]);
        $swapCourse = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$swapCourse) {
            return ['success' => false, 'error' => 'Swap-Kurs nicht gefunden.'];
        }

        $stmt = $this->db->prepare("
            UPDATE refund_requests SET status = 'swap_offered', swap_course_id = ? WHERE id = ?
        ");
        $stmt->execute([$swapCourseId, $requestId]);

        return [
            'success' => true,
            'status' => 'swap_offered',
            'swap_course' => $swapCourse
        ];
    }

    /**
     * Member akzeptiert Swap
     */
    public function acceptSwap(int $requestId): array
    {
        $request = $this->getRequest($requestId);
        if (!$request || $request['status'] !== 'swap_offered' || !$request['swap_course_id']) {
            return ['success' => false, 'error' => 'Kein Swap-Angebot vorhanden.'];
        }

        $this->db->beginTransaction();
        try {
            // Alten Kurs entziehen
            $this->revokeEnrollment($request['enrollment_id']);

            // Neuen Kurs einschreiben
            $stmt = $this->db->prepare("
                INSERT INTO course_enrollments (user_id, course_id, webapp_id, source, status)
                VALUES (?, ?, ?, 'manual', 'active')
            ");
            $stmt->execute([$request['user_id'], $request['swap_course_id'], $request['webapp_id']]);

            // Request schlie\u{00df}en
            $stmt = $this->db->prepare("
                UPDATE refund_requests 
                SET status = 'retained', resolved_by = 'user', resolution_note = 'Swap akzeptiert', resolved_at = NOW()
                WHERE id = ?
            ");
            $stmt->execute([$requestId]);

            $this->db->commit();
            return ['success' => true, 'status' => 'retained', 'action' => 'swapped'];
        } catch (\Exception $e) {
            $this->db->rollBack();
            return ['success' => false, 'error' => 'Swap fehlgeschlagen.'];
        }
    }

    /**
     * Member bleibt beim Kurs (Retention erfolgreich)
     */
    public function keepCourse(int $requestId): array
    {
        $request = $this->getRequest($requestId);
        if (!$request || in_array($request['status'], ['refunded', 'retained', 'cancelled'])) {
            return ['success' => false, 'error' => 'Anfrage bereits abgeschlossen.'];
        }

        $stmt = $this->db->prepare("
            UPDATE refund_requests 
            SET status = 'retained', resolved_by = 'user', resolution_note = 'Kurs behalten', resolved_at = NOW()
            WHERE id = ?
        ");
        $stmt->execute([$requestId]);

        return ['success' => true, 'status' => 'retained'];
    }

    /**
     * Stufe 3: Endg\u{00fc}ltige R\u{00fc}ckgabe durchf\u{00fc}hren
     */
    public function executeRefund(int $requestId, string $resolvedBy = 'user'): array
    {
        $request = $this->getRequest($requestId);
        if (!$request || $request['status'] === 'refunded') {
            return ['success' => false, 'error' => 'Bereits erstattet.'];
        }

        $this->db->beginTransaction();
        try {
            // 1. Enrollment entziehen
            $this->revokeEnrollment($request['enrollment_id']);

            // 2. Credits zur\u{00fc}ckbuchen
            if ($request['refund_credits'] > 0) {
                $this->refundCredits(
                    $request['webapp_id'],
                    $request['user_id'],
                    $request['refund_credits'],
                    $request['course_id']
                );
            }

            // 3. Request abschlie\u{00df}en
            $stmt = $this->db->prepare("
                UPDATE refund_requests 
                SET status = 'refunded', resolved_by = ?, resolved_at = NOW()
                WHERE id = ?
            ");
            $stmt->execute([$resolvedBy, $requestId]);

            $this->db->commit();

            return [
                'success' => true,
                'status' => 'refunded',
                'credits_returned' => $request['refund_credits']
            ];
        } catch (\Exception $e) {
            $this->db->rollBack();
            return ['success' => false, 'error' => 'R\u{00fc}ckgabe fehlgeschlagen.'];
        }
    }

    /**
     * Offene Anfrage eines Users f\u{00fc}r einen Kurs holen
     */
    public function getActiveRequest(int $webappId, int $userId, int $courseId): ?array
    {
        $stmt = $this->db->prepare("
            SELECT r.*, c.title as course_title, sc.title as swap_course_title
            FROM refund_requests r
            LEFT JOIN courses c ON c.id = r.course_id
            LEFT JOIN courses sc ON sc.id = r.swap_course_id
            WHERE r.webapp_id = ? AND r.user_id = ? AND r.course_id = ?
            AND r.status IN ('requested','retention_offered','swap_offered')
            ORDER BY r.created_at DESC LIMIT 1
        ");
        $stmt->execute([$webappId, $userId, $courseId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /**
     * Alternative Kurse f\u{00fc}r Swap finden
     */
    public function getSwapOptions(int $webappId, int $courseId, int $userId): array
    {
        $stmt = $this->db->prepare("
            SELECT c.id, c.title, c.description, c.thumbnail_url, c.price, c.category
            FROM courses c
            WHERE c.webapp_id = ? AND c.id != ? AND c.status = 'published'
            AND c.id NOT IN (
                SELECT course_id FROM course_enrollments 
                WHERE user_id = ? AND webapp_id = ? AND status = 'active'
            )
            ORDER BY c.sort_order ASC
            LIMIT 5
        ");
        $stmt->execute([$webappId, $courseId, $userId, $webappId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // --- Admin: Alle Anfragen einer Community ---
    public function listRequests(int $webappId, string $status = ''): array
    {
        $sql = "
            SELECT r.*, u.name as user_name, c.title as course_title
            FROM refund_requests r
            LEFT JOIN users u ON u.id = r.user_id
            LEFT JOIN courses c ON c.id = r.course_id
            WHERE r.webapp_id = ?
        ";
        $params = [$webappId];
        if ($status) {
            $sql .= " AND r.status = ?";
            $params[] = $status;
        }
        $sql .= " ORDER BY r.created_at DESC LIMIT 50";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // --- Private Helpers ---

    private function getRequest(int $id): ?array
    {
        $stmt = $this->db->prepare("SELECT * FROM refund_requests WHERE id = ?");
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    private function revokeEnrollment(int $enrollmentId): void
    {
        $stmt = $this->db->prepare("UPDATE course_enrollments SET status = 'revoked' WHERE id = ?");
        $stmt->execute([$enrollmentId]);
    }

    private function refundCredits(int $webappId, int $userId, int $amount, int $courseId): void
    {
        // Aktuelles Guthaben holen
        $stmt = $this->db->prepare("SELECT credits FROM user_credits WHERE webapp_id = ? AND user_id = ?");
        $stmt->execute([$webappId, $userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        $currentBalance = $row ? (int)$row['credits'] : 0;
        $newBalance = $currentBalance + $amount;

        // Credits gutschreiben
        if ($row) {
            $stmt = $this->db->prepare("UPDATE user_credits SET credits = ? WHERE webapp_id = ? AND user_id = ?");
            $stmt->execute([$newBalance, $webappId, $userId]);
        } else {
            $stmt = $this->db->prepare("INSERT INTO user_credits (webapp_id, user_id, credits) VALUES (?, ?, ?)");
            $stmt->execute([$webappId, $userId, $amount]);
        }

        // Transaktion loggen
        $stmt = $this->db->prepare("
            INSERT INTO credit_transactions (webapp_id, user_id, type, amount, feature_key, description, balance_after)
            VALUES (?, ?, 'refund', ?, 'course_refund', ?, ?)
        ");
        $desc = "R\u{00fc}ckerstattung Kurs #" . $courseId;
        $stmt->execute([$webappId, $userId, $amount, $desc, $newBalance]);
    }
}
