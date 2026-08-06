<?php
/**
 * Glulando WP-Plugin License Boilerplate v1.2 (06.08.2026)
 *
 * Fuer jedes WordPress-Plugin, das ueber Glulando/DS24 verkauft wird.
 * Diese Klasse einfach kopieren, Konstanten anpassen, im Plugin-Hauptfile laden.
 *
 * v1.2 — JAHRESLIZENZ:
 *  - Jede Lizenz laeuft 12 Monate. Der Server liefert expires_at mit; das
 *    Datum wird lokal gespeichert (OPTION_EXPIRES) und in is_valid() geprueft.
 *    Damit greift der Ablauf auch, wenn der Verify-Server nicht erreichbar
 *    ist (z. B. per hosts-Datei geblockt) — Soft-Fail laeuft nicht ewig.
 *  - Status 'expired' -> Plugin gesperrt. Der Kunde muss die Lizenz neu
 *    kaufen; der DS24-Kauf verlaengert serverseitig denselben Key. Danach
 *    "Jetzt erneut pruefen" (oder max. 24 h warten) -> wieder aktiv.
 *  - Neu: RENEW_URL (DS24-Checkout) + Verlaengern-Button in Notice & Seite.
 *
 * v1.1 — Domain-Pinning gegen Installations-Klon:
 *  - Bei gueltigem Check wird die gepruefte Domain lokal gepinnt (OPTION_DOMAIN).
 *  - is_valid() vergleicht gepinnte Domain mit aktueller Site-Domain.
 *
 * Server-Endpoint: POST https://glulando.de/api/v1/wp-plugin/verify
 * Lizenz-Format:   GLPL-XXXX-XXXX-XXXX-XXXX
 */

if (!defined('ABSPATH')) exit;

class Glulando_License_Check
{
    // ── ANPASSEN PRO PLUGIN ─────────────────────────────────────────
    const PLUGIN_SLUG    = 'mein-plugin-slug';      // muss zu wp_plugins.slug passen
    const PLUGIN_NAME    = 'Mein Plugin';
    const PLUGIN_VERSION = '1.0.0';
    // DS24-Checkout fuer die Verlaengerung. Leer lassen -> Fallback Landingpage.
    const RENEW_URL      = '';                       // z. B. https://www.digistore24.com/product/123456

    // ── FIX (NICHT AENDERN) ────────────────────────────────────────
    const VERIFY_URL     = 'https://glulando.de/api/v1/wp-plugin/verify';
    const OPTION_KEY     = 'glulando_license_key';
    const OPTION_STATUS  = 'glulando_license_status';
    const OPTION_LASTCHK = 'glulando_license_last_check';
    const OPTION_DOMAIN  = 'glulando_license_domain';  // v1.1: gepinnte Domain
    const OPTION_EXPIRES = 'glulando_license_expires';  // v1.2: Ablauf (Unix-TS)
    const CHECK_INTERVAL = 86400;   // 24 h
    const GRACE_SECONDS  = 172800;  // 48 h Kulanz gegen Zeitzonen-/Uhr-Abweichung

    public static function init()
    {
        add_action('admin_menu',       [__CLASS__, 'add_menu']);
        add_action('admin_init',       [__CLASS__, 'register_settings']);
        add_action('admin_notices',    [__CLASS__, 'show_admin_notice']);
        add_action('admin_post_glulando_verify_now', [__CLASS__, 'verify_now_handler']);

        // Daily Check via wp-cron
        if (!wp_next_scheduled('glulando_license_daily_check')) {
            wp_schedule_event(time() + 3600, 'daily', 'glulando_license_daily_check');
        }
        add_action('glulando_license_daily_check', [__CLASS__, 'verify_remote']);
    }

    /**
     * Helper: Im Plugin nutzen um Features hinter Lizenz zu sperren.
     * Prueft: Status aktiv + Domain-Pin + lokales Ablaufdatum (v1.2).
     */
    public static function is_valid()
    {
        if (get_option(self::OPTION_STATUS, '') !== 'active') return false;

        // v1.2: Lokale Ablauf-Pruefung — greift auch ohne Server-Antwort.
        $exp = (int)get_option(self::OPTION_EXPIRES, 0);
        if ($exp > 0 && time() > ($exp + self::GRACE_SECONDS)) return false;

        $pinned = (string)get_option(self::OPTION_DOMAIN, '');
        // Kein Pin gesetzt (Altbestand vor v1.1) -> beim naechsten Check wird er gesetzt.
        if ($pinned === '') return true;

        return $pinned === self::get_site_domain();
    }

    /** v1.2: Zielseite fuer die Verlaengerung. */
    public static function renew_url()
    {
        $url = trim((string)self::RENEW_URL);
        if ($url !== '') return $url;
        return 'https://glulando.de/plugin/' . rawurlencode(self::PLUGIN_SLUG);
    }

    public static function add_menu()
    {
        add_options_page(
            self::PLUGIN_NAME . ' Lizenz',
            self::PLUGIN_NAME . ' Lizenz',
            'manage_options',
            'glulando-license',
            [__CLASS__, 'render_page']
        );
    }

    public static function register_settings()
    {
        register_setting('glulando_license_group', self::OPTION_KEY, [
            'sanitize_callback' => [__CLASS__, 'sanitize_key'],
        ]);
    }

    public static function sanitize_key($val)
    {
        $val = strtoupper(trim((string)$val));
        // Bei Aenderung sofort neu pruefen
        if ($val !== get_option(self::OPTION_KEY)) {
            update_option(self::OPTION_KEY, $val);
            // Pin + Ablauf zuruecksetzen, damit der neue Key frisch bindet
            update_option(self::OPTION_DOMAIN, '');
            update_option(self::OPTION_EXPIRES, 0);
            self::verify_remote();
        }
        return $val;
    }

    /** v1.2: Effektiver Status inkl. lokalem Ablauf + Domain-Mismatch. */
    private static function effective_status()
    {
        $status = (string)get_option(self::OPTION_STATUS, '');
        if ($status !== 'active') return $status;

        $exp = (int)get_option(self::OPTION_EXPIRES, 0);
        if ($exp > 0 && time() > ($exp + self::GRACE_SECONDS)) return 'expired';

        $pinned = (string)get_option(self::OPTION_DOMAIN, '');
        if ($pinned !== '' && $pinned !== self::get_site_domain()) return 'domain_mismatch';

        return 'active';
    }

    public static function render_page()
    {
        if (!current_user_can('manage_options')) return;
        $key     = get_option(self::OPTION_KEY, '');
        $last    = (int)get_option(self::OPTION_LASTCHK, 0);
        $lastTxt = $last ? human_time_diff($last) . ' her' : 'noch nie';

        $pinned    = (string)get_option(self::OPTION_DOMAIN, '');
        $current   = self::get_site_domain();
        $effective = self::effective_status();
        $mismatch  = ($effective === 'domain_mismatch');
        $expired   = ($effective === 'expired');

        $exp    = (int)get_option(self::OPTION_EXPIRES, 0);
        $expTxt = $exp > 0 ? date_i18n('d.m.Y', $exp) : '—';

        $badgeStyle = ($effective === 'active')
            ? 'background:#d4edda;color:#155724;'
            : 'background:#f8d7da;color:#721c24;';
        ?>
        <div class="wrap">
            <h1><?php echo esc_html(self::PLUGIN_NAME); ?> - Lizenz</h1>

            <div style="margin:16px 0;padding:12px 16px;border-radius:6px;<?php echo $badgeStyle; ?>">
                <strong>Status:</strong> <?php echo esc_html($effective); ?>
                &nbsp;|&nbsp; <strong>Gültig bis:</strong> <?php echo esc_html($expTxt); ?>
                &nbsp;|&nbsp; <strong>Letzter Check:</strong> <?php echo esc_html($lastTxt); ?>
            </div>

            <?php if ($expired): ?>
            <div style="margin:0 0 16px;padding:14px 16px;border-radius:6px;background:#fff3cd;color:#856404;">
                <p style="margin:0 0 10px">
                    Deine Jahreslizenz ist abgelaufen — die Premium-Funktionen sind gesperrt.
                    Nach der Verlängerung bleibt <strong>dein bisheriger Lizenz-Key gültig</strong>,
                    du musst hier nichts neu eintragen.
                </p>
                <a href="<?php echo esc_url(self::renew_url()); ?>" target="_blank" rel="noopener"
                   class="button button-primary">Lizenz jetzt verlängern &rarr;</a>
            </div>
            <?php endif; ?>

            <?php if ($mismatch): ?>
            <div style="margin:0 0 16px;padding:12px 16px;border-radius:6px;background:#fff3cd;color:#856404;">
                Diese Lizenz ist auf <strong><?php echo esc_html($pinned); ?></strong> registriert,
                läuft aber auf <strong><?php echo esc_html($current); ?></strong>. Bitte alte Domain
                im Glulando-Dashboard entfernen oder eine Lizenz für diese Domain verwenden.
            </div>
            <?php endif; ?>

            <form method="post" action="options.php">
                <?php settings_fields('glulando_license_group'); ?>
                <table class="form-table">
                    <tr>
                        <th><label for="<?php echo esc_attr(self::OPTION_KEY); ?>">Lizenz-Key</label></th>
                        <td>
                            <input type="text" id="<?php echo esc_attr(self::OPTION_KEY); ?>"
                                   name="<?php echo esc_attr(self::OPTION_KEY); ?>"
                                   value="<?php echo esc_attr($key); ?>"
                                   class="regular-text"
                                   placeholder="GLPL-XXXX-XXXX-XXXX-XXXX"
                                   style="font-family:monospace;letter-spacing:1px;max-width:100%;">
                            <p class="description">Den Key findest du in der Bestätigungs-E-Mail von Glulando.</p>
                        </td>
                    </tr>
                </table>
                <?php submit_button('Speichern &amp; prüfen'); ?>
            </form>

            <hr>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="margin-top:20px">
                <input type="hidden" name="action" value="glulando_verify_now">
                <?php wp_nonce_field('glulando_verify_now'); ?>
                <button type="submit" class="button">Jetzt erneut prüfen</button>
                <p class="description" style="margin-top:8px">
                    Nach einer Verlängerung hier klicken — dann ist das Plugin sofort wieder freigeschaltet.
                </p>
            </form>
        </div>
        <?php
    }

    public static function verify_now_handler()
    {
        check_admin_referer('glulando_verify_now');
        if (!current_user_can('manage_options')) wp_die('No permission.');
        self::verify_remote();
        wp_safe_redirect(admin_url('options-general.php?page=glulando-license&checked=1'));
        exit;
    }

    /**
     * Ruft den Verify-Endpoint auf und persistiert Status, last_check,
     * Domain-Pin und Ablaufdatum.
     */
    public static function verify_remote()
    {
        $key = trim((string)get_option(self::OPTION_KEY, ''));
        if ($key === '') {
            update_option(self::OPTION_STATUS, 'no_key');
            update_option(self::OPTION_DOMAIN, '');
            update_option(self::OPTION_EXPIRES, 0);
            update_option(self::OPTION_LASTCHK, time());
            return;
        }

        $domain = self::get_site_domain();

        $body = wp_json_encode([
            'license_key'    => $key,
            'domain'         => $domain,
            'plugin_slug'    => self::PLUGIN_SLUG,
            'plugin_version' => self::PLUGIN_VERSION,
        ]);

        $resp = wp_remote_post(self::VERIFY_URL, [
            'timeout' => 15,
            'headers' => [
                'Content-Type' => 'application/json',
                'Accept'       => 'application/json',
            ],
            'body' => $body,
        ]);

        update_option(self::OPTION_LASTCHK, time());

        if (is_wp_error($resp)) {
            // Soft-Fail: alten Status halten. Domain-Pin und lokales
            // Ablaufdatum greifen trotzdem (siehe is_valid()).
            $pinned = (string)get_option(self::OPTION_DOMAIN, '');
            if ($pinned !== '' && $pinned !== $domain) {
                update_option(self::OPTION_STATUS, 'domain_mismatch');
            }
            return;
        }

        $code = wp_remote_retrieve_response_code($resp);
        $raw  = wp_remote_retrieve_body($resp);
        $data = json_decode($raw, true);

        if ($code !== 200 || !is_array($data)) {
            update_option(self::OPTION_STATUS, 'error');
            return;
        }

        // Glulando-API liefert {data:{valid, status, expires_at, ...}}
        $payload = isset($data['data']) ? $data['data'] : $data;
        $valid   = !empty($payload['valid']);
        $status  = $valid ? 'active' : (string)($payload['status'] ?? 'invalid');

        update_option(self::OPTION_STATUS, $status);

        // v1.2: Ablaufdatum spiegeln (auch bei ungueltiger Lizenz nuetzlich).
        $expRaw = isset($payload['expires_at']) ? (string)$payload['expires_at'] : '';
        $expTs  = $expRaw !== '' ? strtotime($expRaw) : 0;
        update_option(self::OPTION_EXPIRES, $expTs ? (int)$expTs : 0);

        // v1.1: Bei gueltiger Lizenz Domain pinnen, sonst Pin loeschen.
        if ($valid) {
            update_option(self::OPTION_DOMAIN, $domain);
        } else {
            update_option(self::OPTION_DOMAIN, '');
        }
    }

    public static function show_admin_notice()
    {
        if (!current_user_can('manage_options')) return;

        $status = self::effective_status();
        if ($status === 'active' || $status === '') return;

        $url = admin_url('options-general.php?page=glulando-license');
        $msg = [
            'no_key'          => 'Bitte hinterlege deinen Lizenz-Key für ' . self::PLUGIN_NAME . '.',
            'invalid'         => 'Dein Lizenz-Key für ' . self::PLUGIN_NAME . ' ist ungültig.',
            'expired'         => 'Deine Jahreslizenz für ' . self::PLUGIN_NAME . ' ist abgelaufen — die Funktionen sind gesperrt.',
            'refunded'        => 'Deine Lizenz für ' . self::PLUGIN_NAME . ' wurde storniert.',
            'suspended'       => 'Deine Lizenz für ' . self::PLUGIN_NAME . ' wurde ausgesetzt.',
            'domain_limit'    => 'Die Lizenz für ' . self::PLUGIN_NAME . ' hat das Domain-Limit erreicht.',
            'domain_mismatch' => 'Die Lizenz für ' . self::PLUGIN_NAME . ' ist auf eine andere Domain registriert.',
            'error'           => 'Lizenz-Check für ' . self::PLUGIN_NAME . ' fehlgeschlagen.',
        ];
        $text = isset($msg[$status]) ? $msg[$status] : ('Lizenz-Status: ' . $status);
        ?>
        <div class="notice notice-error">
            <p style="line-height:1.7">
                <strong><?php echo esc_html($text); ?></strong><br>
                <?php if ($status === 'expired'): ?>
                    <a href="<?php echo esc_url(self::renew_url()); ?>" target="_blank" rel="noopener"
                       class="button button-primary" style="margin-top:6px">Jetzt verlängern &rarr;</a>
                    <a href="<?php echo esc_url($url); ?>" class="button" style="margin-top:6px">Lizenz verwalten</a>
                <?php else: ?>
                    <a href="<?php echo esc_url($url); ?>">Jetzt verwalten &rarr;</a>
                <?php endif; ?>
            </p>
        </div>
        <?php
    }

    private static function get_site_domain()
    {
        $url  = get_site_url();
        $host = wp_parse_url($url, PHP_URL_HOST);
        if (!$host) $host = isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : '';
        return preg_replace('/^www\./i', '', strtolower((string)$host));
    }

    /** Beim Plugin-Deactivate aufrufen — Cron-Eintrag aufraeumen. */
    public static function on_deactivate()
    {
        $ts = wp_next_scheduled('glulando_license_daily_check');
        if ($ts) wp_unschedule_event($ts, 'glulando_license_daily_check');
    }
}

// ── EINBINDEN IM HAUPT-PLUGINFILE ─────────────────────────────────
// require_once __DIR__ . '/includes/class-glulando-license-check.php';
// add_action('init', ['Glulando_License_Check', 'init']);
// register_deactivation_hook(__FILE__, ['Glulando_License_Check', 'on_deactivate']);
//
// ── FEATURE-GATE BEISPIEL ─────────────────────────────────────────
// if (!Glulando_License_Check::is_valid()) {
//     return; // Premium-Feature gesperrt — Notice weist auf Verlaengerung hin
// }
