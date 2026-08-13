<?php
/**
 * glulando.de — Course Checkout Service v1.5
 * v1.5: DS24-Checkout laeuft jetzt ueber DigistoreCheckoutHelper — damit wird
 *       die dauerhaft am User verankerte referral_digistore_id (Partnerprogramm)
 *       auch bei spaeteren Kurskaeufen als ?affiliate= mitgegeben. Vorher ging
 *       die Partner-Zuordnung bei jedem Kurskauf verloren.
 * v1.4: + Digistore24 Tier-basierte Checkout-URL (custom=course_{id})
 * v1.3: Webhook triggert Tool-Generation on-demand
 * v1.2: 9 Preisstufen inkl. Platin + Diamond
 */

namespace Glulando\Services;

use Glulando\Core\Database;
use Glulando\Helpers\DigistoreCheckoutHelper;

class CourseCheckoutService
{
    private Database $db;
    private int $webappId;

    public function __construct(int $webappId)
    {
        $this->db = Database::getInstance();
        $this->webappId = $webappId;
    }

    public function getTiers(): array
    {
        return $this->db->query("SELECT * FROM course_price_tiers WHERE webapp_id = ? AND active = 1 ORDER BY price_eur ASC", [$this->webappId]) ?: [];
    }

    public function createTier(string $name, float $price, string $desc = '', ?string $dsProductId = null): ?int
    {
        $sk = $this->getStripeKey(); $spId = null; $prId = null;
        if ($sk) {
            $p = $this->stripeReq('products', ['name'=>$name,'description'=>$desc?:$name], $sk);
            $spId = $p['id'] ?? null;
            if ($spId) {
                $pr = $this->stripeReq('prices', ['product'=>$spId,'unit_amount'=>(int)($price*100),'currency'=>'eur'], $sk);
                $prId = $pr['id'] ?? null;
            }
        }
        return $this->db->insert(
            "INSERT INTO course_price_tiers (webapp_id, name, price_eur, stripe_product_id, stripe_price_id, digistore_product_id, description, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, NOW())",
            [$this->webappId, $name, $price, $spId, $prId, $dsProductId, $desc]
        );
    }

    public function assignTier(int $cid, int $tid): bool
    {
        $t = $this->db->queryOne("SELECT id, price_eur FROM course_price_tiers WHERE id = ? AND webapp_id = ?", [$tid, $this->webappId]);
        if (!$t) return false;
        $this->db->execute("UPDATE courses SET price_tier_id = ?, price = ? WHERE id = ? AND webapp_id = ?", [$tid, $t->price_eur, $cid, $this->webappId]);
        return true;
    }

    public function autoAssignTiers(): int
    {
        $tiers = $this->getTiers(); if (empty($tiers)) return 0;
        $courses = $this->db->query("SELECT c.id, (SELECT COUNT(*) FROM course_videos cv WHERE cv.course_id = c.id) as vc FROM courses c WHERE c.webapp_id = ? AND c.price_tier_id IS NULL AND c.status = 'published'", [$this->webappId]);
        $th = [3, 4, 6, 10, 15, 22, 30, 40, 9999]; $a = 0;
        foreach ($courses ?: [] as $c) {
            $v = (int)$c->vc; $i = 0;
            foreach ($th as $x => $m) { if ($v <= $m) { $i = $x; break; } }
            $i = min($i, count($tiers)-1);
            $this->assignTier((int)$c->id, (int)$tiers[$i]->id); $a++;
        }
        return $a;
    }

    /**
     * Checkout-URL generieren: Stripe bevorzugt, Digistore24 als Fallback
     */
    public function generateCheckoutUrl(int $courseId, int $userId, ?string $email = null): ?string
    {
        $c = $this->db->queryOne(
            "SELECT c.*, cpt.stripe_price_id, cpt.digistore_product_id as tier_ds_id, cpt.price_eur as tp FROM courses c LEFT JOIN course_price_tiers cpt ON cpt.id = c.price_tier_id WHERE c.id = ? AND c.webapp_id = ?",
            [$courseId, $this->webappId]
        );
        if (!$c || $c->access_level === 'free') return null;
        if ($this->db->queryOne("SELECT id FROM course_enrollments WHERE user_id = ? AND course_id = ?", [$userId, $courseId])) return null;

        $price = (float)($c->tp ?: $c->price ?: 0);
        if ($price <= 0) return null;

        // 1. Stripe bevorzugt
        $sk = $this->getStripeKey();
        if ($sk && !empty($c->stripe_price_id)) {
            return $this->buildStripeUrl($c, $courseId, $userId, $email, $sk);
        }

        // 2. Digistore24 Tier-basiert (Fallback)
        $dsProductId = $c->tier_ds_id ?: ($c->digistore_product_id ?? null);
        if (!empty($dsProductId)) {
            return $this->buildDigistoreUrl($dsProductId, $courseId, $userId);
        }

        // 3. Stripe mit dynamischem Preis (kein Price-Objekt)
        if ($sk) {
            return $this->buildStripeUrl($c, $courseId, $userId, $email, $sk);
        }

        return null;
    }

    /**
     * Digistore24 Checkout-URL mit custom=course_{id}.
     * v1.5: ?affiliate= wird vom DigistoreCheckoutHelper ergaenzt, sofern am
     * User eine referral_digistore_id verankert ist (Partnerprogramm).
     */
    private function buildDigistoreUrl(string $dsProductId, int $courseId, int $userId): string
    {
        $base = "https://www.digistore24.com/product/{$dsProductId}";
        return DigistoreCheckoutHelper::buildUrl($base, $userId, "course_{$courseId}");
    }

    /**
     * Stripe Checkout Session erstellen
     */
    private function buildStripeUrl(object $c, int $courseId, int $userId, ?string $email, string $sk): ?string
    {
        if (!$email) {
            $u = $this->db->queryOne("SELECT email FROM users WHERE id = ?", [$userId]);
            $email = $u->email ?? null;
        }
        $wa = $this->db->queryOne("SELECT subdomain FROM webapps WHERE id = ?", [$this->webappId]);
        $tn = $this->db->queryOne("SELECT subdomain FROM tenants WHERE id = (SELECT tenant_id FROM webapps WHERE id = ?)", [$this->webappId]);
        $sub = $tn->subdomain ?? $wa->subdomain ?? 'app';
        $base = "https://{$sub}.glulando.de";
        $price = (float)($c->tp ?: $c->price ?: 0);

        $sd = [
            'mode' => 'payment',
            'success_url' => "{$base}/dashboard?course_purchased={$courseId}&checkout=success",
            'cancel_url' => "{$base}/dashboard?checkout=cancelled",
            'customer_creation' => 'always',
            'metadata[course_id]' => $courseId,
            'metadata[user_id]' => $userId,
            'metadata[webapp_id]' => $this->webappId,
            'metadata[type]' => 'course_purchase',
        ];
        if ($email) $sd['customer_email'] = $email;

        if (!empty($c->stripe_price_id)) {
            $sd['line_items[0][price]'] = $c->stripe_price_id;
            $sd['line_items[0][quantity]'] = 1;
        } else {
            $sd['line_items[0][quantity]'] = 1;
            $sd['line_items[0][price_data][currency]'] = 'eur';
            $sd['line_items[0][price_data][unit_amount]'] = (int)($price * 100);
            $sd['line_items[0][price_data][product_data][name]'] = $c->title;
        }

        $sess = $this->stripeReq('checkout/sessions', $sd, $sk);
        return $sess['url'] ?? null;
    }

    /**
     * v1.3: Webhook — Kurs freischalten + Tools on-demand generieren
     */
    public static function handleWebhook(array $session): bool
    {
        $m = $session['metadata'] ?? [];
        if (($m['type'] ?? '') !== 'course_purchase') return false;

        $cid = (int)($m['course_id'] ?? 0);
        $uid = (int)($m['user_id'] ?? 0);
        $wid = (int)($m['webapp_id'] ?? 0);
        if (!$cid || !$uid || !$wid) return false;

        $db = Database::getInstance();
        if ($db->queryOne("SELECT id FROM course_enrollments WHERE user_id = ? AND course_id = ?", [$uid, $cid])) return true;

        $oid = $session['id'] ?? $session['payment_intent'] ?? '';
        $db->insert("INSERT INTO course_enrollments (user_id, course_id, webapp_id, source, status, order_id, enrolled_at) VALUES (?, ?, ?, 'stripe', 'active', ?, NOW())", [$uid, $cid, $wid, $oid]);

        try { SalesEscalationService::trackSignal($wid, $uid, $cid, 'enrolled', ['source' => 'stripe', 'amount' => ($session['amount_total'] ?? 0) / 100]); } catch (\Throwable $e) {}

        $toolsExist = $db->queryOne("SELECT COUNT(*) as cnt FROM course_tools WHERE course_id = ? AND code_status = 'ready'", [$cid]);
        if (!$toolsExist || (int)$toolsExist->cnt === 0) {
            $db->insert(
                "INSERT INTO course_generation_queue (webapp_id, task_type, payload, priority, status) VALUES (?, 'tools', ?, 15, 'pending')",
                [$wid, json_encode(['course_id' => $cid, 'user_id' => $uid])]
            );
            error_log("[CourseCheckout] Tool-Generation queued: Course {$cid}, User {$uid}");
        }

        return true;
    }

    private function stripeReq(string $ep, array $d, string $k): array
    {
        $ch = curl_init("https://api.stripe.com/v1/{$ep}");
        curl_setopt_array($ch, [CURLOPT_POST=>true, CURLOPT_POSTFIELDS=>http_build_query($d), CURLOPT_RETURNTRANSFER=>true, CURLOPT_HTTPHEADER=>["Authorization: Bearer {$k}"], CURLOPT_TIMEOUT=>30]);
        $b = curl_exec($ch); curl_close($ch);
        return json_decode($b, true) ?: [];
    }

    private function getStripeKey(): string
    {
        $c = $this->db->queryOne("SELECT stripe_secret_key FROM webapp_api_configs WHERE webapp_id = ?", [$this->webappId]);
        if ($c && !empty($c->stripe_secret_key)) { $d = EncryptionService::getInstance()->decryptSafe($c->stripe_secret_key); if ($d) return $d; }
        $ps = $this->db->queryOne("SELECT `value` FROM platform_settings WHERE `key` = 'stripe_secret_key'");
        if ($ps && !empty($ps->value)) return $ps->value;
        return getenv('STRIPE_SECRET_KEY') ?: '';
    }
}
