<?php
/**
 * glulando.de - Transformation Access Service v1.4 (29.07.2026)
 *
 * Ergaenzt den bestehenden Kauf-Flow (CoursePaymentService) um das,
 * was dort fehlt: Zugangsstufe, Laufzeit, Spaces und befristete Kurse.
 *
 * Der Kurs-Teil (User anlegen, Enrollments, Login-Token, Mail) bleibt
 * komplett beim CoursePaymentService - hier wird NICHTS davon dupliziert.
 *
 * v1.4: KURSE LAUFEN NICHT MEHR AB (Produktentscheidung 29.07.2026).
 *       Bisher setzte expireEnrollments() ein Ablaufdatum auf die
 *       Enrollments der Bestellung, sobald das Produkt eine Laufzeit hatte.
 *       Der Tages-Cron (user-access-expiry-runner v2.1, glAccessExpireEnrollments)
 *       hat diese Enrollments danach auf status='revoked' gesetzt - die
 *       Kaeuferin verlor also nach 12 bzw. 24 Wochen ihre Videokurse.
 *       Gewollt ist: Kurse bleiben dauerhaft, NUR die zeitgebundenen
 *       Leistungen enden (Live-Q&A-Space, KI-Kontingent ueber access_level).
 *       Deshalb wird auf den Enrollments kein expires_at mehr gesetzt.
 *       Der Cron bleibt unveraendert - ohne Ablaufdatum fasst er sie nicht an.
 *       Spaces laufen weiterhin ab (community_space_members.expires_at).
 *       Soll ein kuenftiges Produkt befristete Kurse haben, gehoert die
 *       Befristung wieder hierher - bewusst NICHT in den Cron.
 * v1.3: Spaces koennen jetzt AM MAPPING hinterlegt werden (space_ids).
 *       Grund: community_spaces.digistore_product_id ist ein einzelnes Feld -
 *       ein Space liesse sich damit nur EINEM Produkt zuordnen. Das
 *       12-Wochen- und das 6-Monats-Programm sollen sich aber dieselben
 *       Raeume teilen (die Teilnehmerinnen sollen sich begegnen).
 *       Beide Quellen werden vereinigt und dedupliziert:
 *         a) community_spaces.digistore_product_id = Produkt (Einzelverkauf
 *            eines Spaces - unveraendert)
 *         b) digistore_product_mappings.space_ids   = JSON-Liste
 * v1.2: joinSpaces() traegt in ALLE passenden Spaces ein (vorher LIMIT 1).
 * v1.1: + course_enrollments.expires_at nur fuer die Enrollments DIESER
 *       Bestellung (Filter auf order_id) - dauerhafte Kaeufe bleiben frei.
 *       (in v1.4 wieder entfernt, siehe oben)
 *
 * Quelle der Regeln: digistore_product_mappings (SuperAdmin -> Billing).
 *   access_level  -> users.access_level (nur Upstufung, nie Abstufung)
 *   access_weeks  -> users.paid_access_until (ADDITIV -> Upgrade und
 *                    Verlaengerung funktionieren mit derselben Logik)
 *   space_ids     -> community_space_members (mit Ablaufdatum)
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
                "SELECT id, access_level, access_weeks, space_ids, label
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
     * Wendet Stufe + Laufzeit + Spaces an.
     * v1.4: Kurse werden NICHT mehr befristet - sie bleiben dauerhaft.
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
            // sonst ab jetzt. So geht Restlaufzeit nie verloren.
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

            // ── Kurse: BEWUSST KEINE Befristung (v1.4) ──────────────
            // Videokurse bleiben der Kaeuferin dauerhaft erhalten. Ohne
            // gesetztes expires_at fasst der Tages-Cron sie nicht an.

            // ── Spaces (beide Quellen vereinigt) ────────────────────
            $spaces = self::joinSpaces($userId, $productId, $orderId, $until, $m);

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

    /** JSON-Liste aus mapping.space_ids -> saubere int-Liste. */
    public static function spaceIdsFromMapping(?object $mapping): array
    {
        if (!$mapping || empty($mapping->space_ids)) return [];
        $raw = json_decode((string)$mapping->space_ids, true);
        if (!is_array($raw)) return [];
        $ids = [];
        foreach ($raw as $v) {
            $i = (int)$v;
            if ($i > 0) $ids[] = $i;
        }
        return array_values(array_unique($ids));
    }

    /**
     * Traegt den User in alle Spaces ein, die zu diesem Produkt gehoeren:
     *   a) Spaces mit digistore_product_id = Produkt (Einzelverkauf)
     *   b) Spaces aus mapping.space_ids (mehrere Produkte, gleiche Raeume)
     * Doppelte werden entfernt, inaktive/geloeschte ignoriert.
     * Returns: Anzahl der eingetragenen Spaces.
     */
    private static function joinSpaces(
        int $userId, string $productId, string $orderId, ?string $until, ?object $mapping
    ): int {
        $db = Database::getInstance();
        $ids = [];

        $byProduct = $db->query(
            "SELECT id FROM community_spaces
             WHERE digistore_product_id = ? AND status = 'active'",
            [$productId]
        );
        foreach (($byProduct ?: []) as $s) { $ids[] = (int)$s->id; }

        foreach (self::spaceIdsFromMapping($mapping) as $id) { $ids[] = $id; }

        $ids = array_values(array_unique(array_filter($ids)));
        if (empty($ids)) return 0;

        $count = 0;
        foreach ($ids as $spaceId) {
            // Nur aktive Spaces - schuetzt vor Karteileichen im Mapping.
            $ok = $db->queryOne(
                "SELECT id FROM community_spaces WHERE id = ? AND status = 'active'",
                [$spaceId]
            );
            if (!$ok) continue;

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
