<?php
/**
 * glulando — PaidCommunityCheckService v1.1
 *
 * Single-Source-of-Truth fuer die Frage: "Ist diese Community kostenpflichtig
 * und wenn ja, welche Buy-URL/Preis/Provider?"
 *
 * v1.1 27.06.2026: buildPaidErrorPayload() Suffix kennt jetzt 'yearly' (/Jahr).
 *      Vorher fiel yearly in den else-Zweig und wurde als "/Monat" angezeigt.
 *
 * Liest BEIDE Quellen:
 *   1) webapps.visibility/digistore_product_id/join_price_eur/payment_type
 *      (neue Quelle, von CommunityListController gesetzt)
 *   2) webapp_access_settings.member_paid_enabled/member_digistore_product_id
 *      /member_price_monthly (alte Quelle, von Legacy-UIs gesetzt)
 *
 * Beide Quellen werden via CommunityListController::syncAccessSettings()
 * synchron gehalten — aber wenn ein anderer Update-Pfad nur eine Quelle setzt,
 * faengt dieser Service das ab.
 *
 * Genutzt von:
 *   - JoinController::show()           — Buy-Button + Danke-Seite
 *   - AuthController::register()       — Pay-First-Gate
 *   - CrossCommunityFunnelController   — Discover-Overlay
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class PaidCommunityCheckService
{
    /**
     * @return array{
     *     paid: bool,
     *     price_eur: float|null,
     *     payment_type: string,        // 'one_time' | 'recurring' | 'yearly'
     *     provider: string|null,       // 'digistore24' | 'stripe' | null
     *     digistore_product_id: string|null,
     *     stripe_price_id: string|null,
     *     buy_url: string,             // immer gesetzt (zur /join Sales-Seite)
     *     ipn_url: string,             // immer gesetzt (DS24 IPN endpoint)
     *     thank_you_url: string,       // immer gesetzt (/join?danke=1)
     *     subdomain: string,
     *     name: string,
     * }
     */
    public static function check(int $webappId): array
    {
        $db = Database::getInstance();
        $empty = [
            'paid' => false,
            'price_eur' => null,
            'payment_type' => 'one_time',
            'provider' => null,
            'digistore_product_id' => null,
            'stripe_price_id' => null,
            'buy_url' => '',
            'ipn_url' => '',
            'thank_you_url' => '',
            'subdomain' => '',
            'name' => '',
        ];

        if ($webappId <= 0) return $empty;

        $w = $db->queryOne(
            "SELECT subdomain, name, visibility, join_price_eur, digistore_product_id,
                    stripe_price_id, payment_type
             FROM webapps WHERE id = ?",
            [$webappId]
        );
        if (!$w) return $empty;

        $subdomain = (string)($w->subdomain ?? '');
        $baseHost = "https://{$subdomain}.glulando.de";

        $result = array_merge($empty, [
            'subdomain'     => $subdomain,
            'name'          => (string)($w->name ?? ''),
            'buy_url'       => "{$baseHost}/join",
            'ipn_url'       => "{$baseHost}/api/v1/webhooks/digistore24/member",
            'thank_you_url' => "{$baseHost}/join?danke=1",
            'payment_type'  => $w->payment_type ?? 'one_time',
        ]);

        // Quelle 1: webapps.* (primaer)
        if (($w->visibility ?? '') === 'paid' &&
            (!empty($w->digistore_product_id) || !empty($w->stripe_price_id))) {
            $result['paid'] = true;
            $result['price_eur'] = $w->join_price_eur !== null ? (float)$w->join_price_eur : null;
            $result['digistore_product_id'] = $w->digistore_product_id ?? null;
            $result['stripe_price_id'] = $w->stripe_price_id ?? null;
            $result['provider'] = !empty($w->digistore_product_id) ? 'digistore24' : 'stripe';
            return $result;
        }

        // Quelle 2: webapp_access_settings (Legacy-Fallback)
        $acc = $db->queryOne(
            "SELECT member_paid_enabled, member_price_monthly, member_payment_provider,
                    member_digistore_product_id, member_stripe_price_id
             FROM webapp_access_settings WHERE webapp_id = ?",
            [$webappId]
        );
        if ($acc && (int)$acc->member_paid_enabled === 1 &&
            (!empty($acc->member_digistore_product_id) || !empty($acc->member_stripe_price_id))) {
            $result['paid'] = true;
            $result['price_eur'] = $acc->member_price_monthly !== null ? (float)$acc->member_price_monthly : null;
            $result['digistore_product_id'] = $acc->member_digistore_product_id ?? null;
            $result['stripe_price_id'] = $acc->member_stripe_price_id ?? null;
            $result['provider'] = $acc->member_payment_provider ?? (!empty($acc->member_digistore_product_id) ? 'digistore24' : 'stripe');
            // Legacy hat kein payment_type — Default: recurring (alter Subscription-Flow)
            if (empty($w->payment_type)) $result['payment_type'] = 'recurring';
            return $result;
        }

        return $result;
    }

    /**
     * Komfort-Helper: liefert direkt nur den paid-Flag.
     */
    public static function isPaid(int $webappId): bool
    {
        return self::check($webappId)['paid'];
    }

    /**
     * Komfort-Helper: liefert eine formatierte Fehlermeldung fuer den User
     * wenn er versucht beizutreten.
     */
    public static function buildPaidErrorPayload(array $check, string $lang = 'de'): array
    {
        $priceStr = $check['price_eur'] !== null
            ? number_format($check['price_eur'], 2, ',', '')
            : null;
        // v1.1: yearly korrekt als "/Jahr" (vorher faelschlich "/Monat")
        $pt = $check['payment_type'] ?? 'recurring';
        $suffixDe = match ($pt) {
            'one_time' => 'einmalig',
            'yearly'   => '/Jahr',
            default    => '/Monat',
        };
        $suffixEn = match ($pt) {
            'one_time' => 'one-time',
            'yearly'   => '/year',
            default    => '/month',
        };

        if ($lang === 'en') {
            $msg = $priceStr
                ? "This community is paid (\u{20AC}{$priceStr} {$suffixEn}). Please complete your purchase first."
                : "This community is paid. Please complete your purchase first.";
        } else {
            $msg = $priceStr
                ? "Diese Community ist kostenpflichtig (\u{20AC}{$priceStr} {$suffixDe}). Bitte schlie\u{00DF}e zuerst deinen Kauf \u{00FC}ber Digistore24 ab. Dein Zugang wird automatisch nach Zahlungseingang freigeschaltet."
                : "Diese Community ist kostenpflichtig. Bitte schlie\u{00DF}e zuerst deinen Kauf \u{00FC}ber Digistore24 ab.";
        }

        return [
            'message'        => $msg,
            'paid_community' => true,
            'price_eur'      => $check['price_eur'],
            'price_monthly'  => $priceStr,
            'payment_type'   => $check['payment_type'],
            'buy_url'        => $check['buy_url'],
            'webapp_id'      => null, // wird vom Aufrufer gesetzt
            'name'           => $check['name'],
        ];
    }
}
