<?php
/**
 * glulando.de - Transformation Access Service v1.2 (27.07.2026)
 *
 * Ergaenzt den bestehenden Kauf-Flow (CoursePaymentService) um das,
 * was dort fehlt: Zugangsstufe, Laufzeit, VIP-Spaces und befristete Kurse.
 *
 * Der Kurs-Teil (User anlegen, Enrollments, Login-Token, Mail) bleibt
 * komplett beim CoursePaymentService - hier wird NICHTS davon dupliziert.
 *
 * v1.2: joinSpace() traegt jetzt in ALLE Spaces mit dieser Produkt-ID ein
 *       (vorher LIMIT 1). Ein Programm braucht in der Regel zwei Spaces:
 *       einen vom Typ 'feed' fuer den Austausch und einen vom Typ 'event'
 *       fuer die Live-Calls - der Termin-Composer erscheint nur in
 *       space_type='event'. Mit LIMIT 1 waere die Kaeuferin in einem der
 *       beiden gelandet und im anderen nicht.
 * v1.1: + course_enrollments.expires_at wird auf dasselbe Datum gesetzt wie
 *       users.paid_access_until - aber NUR fuer die Enrollments dieser
 *       Bestellung (Filter auf order_id). Dauerhaft gekaufte Kurse desselben
 *       Users bleiben dadurch garantiert unbefristet. Der Ablauf-Cron
 *       entzieht spaeter exakt die befristeten Enrollments.
 *
 * Quelle der Regeln: digistore_product_mappings (SuperAdmin -> Billing).
 *   access_level  -> users.access_level (nur Upstufung, nie Abstufung)
 *   access_weeks  -> users.paid_access_until (ADDITIV, daher funktionieren
 *                    Upgrade 12->24 und Verlaengerung mit derselben Logik)
 *   NULL/0 Wochen -> unbefristet, nichts wird befristet
 *
 * Fail-silent: Jeder Fehler wird geloggt, aber nie nach oben geworfen.
 * Ein Problem hier darf einen bezahlten Kauf niemals platzen lassen.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class TransformationAccessService
{
    /** Rangfolge fuer die Upstufungs-Pruefung */
    private const RANK = ['free' => 0, 'member' => 1, 'premium' => 2];
    private const MAX_WEEKS = 520;

    /** Aktive Mapping-Regel zu einer DS24-Produkt-ID (oder null). */
    public static function mappingFor(string $productId): ?object
    {
        if ($productId === '') return null;
        try {
            $row = Database::getInstance()->queryOne(
                "SELECT id, access_level, access_weeks, label
                 FROM digistore_product_mappings
                 WHERE digistore_product_id = ? AND active = 1
                 LIMIT 1",
                [$productId]
            );
            return $row ?: null;
        } catch (\Throwable $e) {
            error_log('[TransformAccess] mappingFor: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Soll die Welcome-Mail in die Community statt in den Mitgliederbereich
     * zeigen? Ja, sobald das Produkt eine befristete Laufzeit hat - dann ist
     * die Community (Spaces, Q&A, KI) Teil des Produkts.
     */
    public static function isCommunityProduct(string $productId): bool
    {
        $m = self::mappingFor($productId);
        return $m !== null && (int)($m->access_weeks ?? 0) > 0;
    }

    /**
     * Wendet Stufe + Laufzeit + Kursbefristung + Spaces an.
     * Returns true, wenn eine Regel gegriffen hat.
     */
    public static function grant(int $userId, string $productId, string $orderId): bool
    {
        if ($userId <= 0) return false;

        $m = self::mappingFor($productId);
        if (!$m) return false;

        try {
            $db = Database::getInstance();

            $weeks = (int)($m->access_weeks ?? 0);
            if ($weeks < 0 || $weeks > self::MAX_WEEKS) $weeks = 0;

            // ── Laufzeit additiv verlaengern ────────────────────────
            // Laeuft der Zugang noch, wird ab dem alten Ende gerechnet,
            // sonst ab jetzt. So addieren sich Upgrade + Verlaengerung
            // korrekt, ohne dass Restlaufzeit verloren geht.
            if ($weeks > 0) {
                $db->execute(
                    "UPDATE users
                     SET paid_access_until = DATE_ADD(
                            GREATEST(COALESCE(paid_access_until, NOW()), NOW()),
                            INTERVAL {$weeks} WEEK)
                     WHERE id = ?",
                    [$userId]
                );
            }

            $row   = $db->queryOne("SELECT paid_access_until FROM users WHERE id = ?", [$userId]);
            $until = ($weeks > 0 && !empty($row->paid_access_until)) ? (string)$row->paid_access_until : null;

            // ── Stufe nur anheben, nie senken ───────────────────────
            $newLevel = (string)($m->access_level ?? 'member');
            if (isset(self::RANK[$newLevel])) {
                $cur = $db->queryOne("SELECT access_level FROM users WHERE id = ?", [$userId]);
                $curLevel = (string)($cur->access_level ?? 'free');
                $curRank  = self::RANK[$curLevel] ?? 0;
                if (self::RANK[$newLevel] > $curRank) {
                    $db->execute("UPDATE users SET access_level = ? WHERE id = ?", [$newLevel, $userId]);
                }
            }

            // ── Kurse dieser Bestellung befristen ───────────────────
            self::expireEnrollments($userId, $orderId, $until);

            // ── Alle Spaces dieser Produkt-ID ───────────────────────
            $spaces = self::joinSpaces($userId, $productId, $orderId, $until);

            error_log("[TransformAccess] User {$userId} \u{2192} {$newLevel}, +{$weeks}W, bis "
                . ($until ?: 'unbefristet') . ", {$spaces} Space(s) (Order {$orderId})");

            return true;
        } catch (\Throwable $e) {
            error_log('[TransformAccess] grant: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Refund/Chargeback: Laufzeit sofort beenden und Spaces sperren.
     * Enrollments werden bereits vom CoursePaymentService entzogen.
     */
    public static function revoke(string $orderId): bool
    {
        if ($orderId === '') return false;
        try {
            $db = Database::getInstance();
            // Trifft ALLE Space-Mitgliedschaften dieser Bestellung.
            $db->execute(
                "UPDATE community_space_members
                 SET payment_status = 'cancelled', expires_at = NOW()
                 WHERE digistore_order_id = ?",
                [$orderId]
            );
            $row = $db->queryOne(
                "SELECT user_id FROM community_space_members WHERE digistore_order_id = ? LIMIT 1",
                [$orderId]
            );
            if ($row) {
                $db->execute(
                    "UPDATE users SET paid_access_until = NOW() WHERE id = ? AND paid_access_until > NOW()",
                    [(int)$row->user_id]
                );
            }
            error_log("[TransformAccess] Revoke Order {$orderId}");
            return true;
        } catch (\Throwable $e) {
            error_log('[TransformAccess] revoke: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Setzt das Ablaufdatum auf den Enrollments GENAU DIESER Bestellung.
     * Ohne Laufzeit ($until = null) passiert nichts - der Kurs bleibt dauerhaft.
     */
    private static function expireEnrollments(int $userId, string $orderId, ?string $until): void
    {
        if ($until === null || $orderId === '') return;

        Database::getInstance()->execute(
            "UPDATE course_enrollments
             SET expires_at = ?
             WHERE user_id = ? AND order_id = ? AND status = 'active'",
            [$until, $userId, $orderId]
        );
    }

    /**
     * v1.2: Traegt den User in ALLE aktiven Spaces mit dieser Produkt-ID ein.
     * Typischer Fall: ein 'feed'-Space fuer den Austausch + ein 'event'-Space
     * fuer die Live-Calls. Ohne passenden Space passiert nichts (kein Fehler).
     * Returns: Anzahl der eingetragenen Spaces.
     */
    private static function joinSpaces(int $userId, string $productId, string $orderId, ?string $until): int
    {
        $db = Database::getInstance();

        $spaces = $db->query(
            "SELECT id FROM community_spaces
             WHERE digistore_product_id = ? AND status = 'active'",
            [$productId]
        );
        if (empty($spaces)) return 0;

        $count = 0;
        foreach ($spaces as $space) {
            $spaceId = (int)$space->id;

            $existing = $db->queryOne(
                "SELECT id FROM community_space_members WHERE space_id = ? AND user_id = ?",
                [$spaceId, $userId]
            );

            if ($existing) {
                $db->execute(
                    "UPDATE community_space_members
                     SET payment_status = 'active', payment_type = 'once',
                         digistore_order_id = ?, digistore_product_id = ?, expires_at = ?
                     WHERE id = ?",
                    [$orderId, $productId, $until, (int)$existing->id]
                );
            } else {
                $db->insert(
                    "INSERT INTO community_space_members
                        (space_id, user_id, role, payment_status, payment_type,
                         digistore_order_id, digistore_product_id, expires_at, joined_at)
                     VALUES (?, ?, 'member', 'active', 'once', ?, ?, ?, NOW())",
                    [$spaceId, $userId, $orderId, $productId, $until]
                );
            }
            $count++;
        }

        error_log("[TransformAccess] {$count} Space(s) \u{2192} User {$userId} (bis " . ($until ?: 'unbefristet') . ')');
        return $count;
    }
}
