<?php
/**
 * Leadtabo — TenantService
 * Path: public/leadtabo/lib/tenant.php
 *
 * Legt nach DOI-Bestätigung einen Tenant (Sandbox) an:
 *   - eindeutigen Slug aus Firmenname erzeugen
 *   - sicheres Initial-Passwort generieren (gehasht speichern)
 *   - Founder-Daten vom Lead übernehmen
 *   - Plan = 'sandbox', status = 'sandbox'
 *
 * Idempotent: existiert für die owner_email bereits ein Tenant,
 * wird dieser zurückgegeben (kein Duplikat, kein neues Passwort).
 *
 * Version: 1.0
 */

namespace Leadtabo;

require_once __DIR__ . '/db.php';

if (!class_exists('Leadtabo\\TenantService')) {

final class TenantService
{
    /**
     * Erstellt (oder findet) einen Tenant aus einem verifizierten Lead.
     *
     * @return array{tenant_id:int, slug:string, plain_password:?string, created:bool}|null
     *         plain_password nur beim ERSTEN Anlegen gesetzt (für Mail).
     */
    public static function createFromLead(object $lead): ?array
    {
        $email = strtolower(trim((string)($lead->email ?? '')));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return null;
        }

        // ── Idempotenz: existiert schon ein Tenant? ─────────────────
        $existing = Db::queryOne(
            'SELECT id, slug FROM leadtabo_tenants WHERE owner_email = ? LIMIT 1',
            [$email]
        );
        if ($existing) {
            return [
                'tenant_id'      => (int)$existing->id,
                'slug'           => (string)$existing->slug,
                'plain_password' => null,
                'created'        => false,
            ];
        }

        $company = trim((string)($lead->company_name ?? 'Mein Unternehmen'));
        $niche   = trim((string)($lead->niche ?? ''));
        $website = trim((string)($lead->website_url ?? ''));
        $leadId  = (int)($lead->id ?? 0);

        $slug          = self::uniqueSlug($company);
        $plainPassword = self::generatePassword();
        $passwordHash  = password_hash($plainPassword, PASSWORD_DEFAULT);

        // Founder-Plan, falls Lead einen Slot hat
        $isFounder = !empty($lead->founder_slot);
        $plan      = $isFounder ? 'founder' : 'sandbox';

        try {
            Db::beginTransaction();

            $tenantId = Db::insert(
                'INSERT INTO leadtabo_tenants
                    (lead_id, slug, company_name, niche, website_url,
                     owner_email, owner_password_hash, plan, status)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, "sandbox")',
                [$leadId ?: null, $slug, $company, $niche, $website,
                 $email, $passwordHash, $plan]
            );

            // Founder-Slot mit Tenant verknüpfen (falls vorhanden)
            if ($isFounder) {
                Db::execute(
                    'UPDATE leadtabo_founder_slots SET tenant_id = ?
                     WHERE lead_id = ? AND tenant_id IS NULL',
                    [$tenantId, $leadId]
                );
            }

            // Lead-Status fortschreiben
            if ($leadId > 0) {
                Db::execute(
                    "UPDATE leadtabo_leads SET status = 'tenant_created' WHERE id = ?",
                    [$leadId]
                );
            }

            Db::commit();
        } catch (\Throwable $e) {
            if (Db::pdo()->inTransaction()) Db::rollBack();
            error_log('[Leadtabo TenantService] create: ' . $e->getMessage());
            return null;
        }

        Db::audit('tenant.created', [
            'slug'  => $slug,
            'plan'  => $plan,
            'niche' => $niche,
        ], $tenantId, $leadId);

        return [
            'tenant_id'      => $tenantId,
            'slug'           => $slug,
            'plain_password' => $plainPassword,
            'created'        => true,
        ];
    }

    /**
     * Erzeugt einen eindeutigen, subdomain-tauglichen Slug.
     * "Müller Immobilien" → "mueller-immobilien" (ggf. -2, -3 …)
     */
    public static function uniqueSlug(string $company): string
    {
        $base = self::slugify($company);
        if ($base === '') $base = 'tenant';
        $base = substr($base, 0, 50);

        $slug = $base;
        $i = 1;
        // Kollisionen vermeiden (max 50 Versuche, dann Random-Suffix)
        while (self::slugExists($slug)) {
            $i++;
            if ($i > 50) {
                $slug = substr($base, 0, 42) . '-' . bin2hex(random_bytes(3));
                break;
            }
            $slug = $base . '-' . $i;
        }
        return $slug;
    }

    private static function slugExists(string $slug): bool
    {
        $row = Db::queryOne(
            'SELECT 1 AS x FROM leadtabo_tenants WHERE slug = ? LIMIT 1',
            [$slug]
        );
        return $row !== null;
    }

    /**
     * Umlaut-bewusste Slugify-Funktion (DACH-Markt).
     */
    public static function slugify(string $text): string
    {
        $text = mb_strtolower(trim($text), 'UTF-8');
        $map = [
            'ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss',
            'á' => 'a', 'à' => 'a', 'â' => 'a', 'é' => 'e', 'è' => 'e',
            'ê' => 'e', 'í' => 'i', 'ó' => 'o', 'ô' => 'o', 'ú' => 'u', 'ñ' => 'n',
        ];
        $text = strtr($text, $map);
        $text = preg_replace('/[^a-z0-9]+/', '-', $text);
        return trim((string)$text, '-');
    }

    /**
     * Sicheres, lesbares Initial-Passwort (12 Zeichen, ohne 0/O/1/l/I).
     */
    public static function generatePassword(int $length = 12): string
    {
        $alphabet = 'abcdefghijkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $max = strlen($alphabet) - 1;
        $out = '';
        for ($i = 0; $i < $length; $i++) {
            $out .= $alphabet[random_int(0, $max)];
        }
        return $out;
    }
}

} // class_exists guard
