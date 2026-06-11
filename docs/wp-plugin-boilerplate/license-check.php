<?php
/**
 * Glulando WP-Plugin License Boilerplate v1.1 (11.06.2026)
 *
 * Fuer jedes WordPress-Plugin, das ueber Glulando/DS24 verkauft wird.
 * Diese Klasse einfach kopieren, Konstanten anpassen, im Plugin-Hauptfile laden.
 *
 * v1.1 — Domain-Pinning gegen Installations-Klon:
 *  - Bei gueltigem Check wird die gepruefte Domain lokal gepinnt (OPTION_DOMAIN).
 *  - is_valid() vergleicht gepinnte Domain mit aktueller Site-Domain. Wird ein
 *    Plugin-Verzeichnis inkl. wp_options auf eine andere Domain kopiert, faellt
 *    is_valid() sofort auf false — auch ohne Server-Antwort (kein 24h-Fenster).
 *  - Soft-Fail bei Netzwerkfehler greift nur, solange die gepinnte Domain noch
 *    zur aktuellen Site-Domain passt.
 *
 * Was sie macht:
 *  - Admin-Einstellungsseite mit Lizenz-Key-Feld
 *  - Periodischer Check (1x taeglich via wp-cron)
 *  - Admin-Notice wenn Lizenz ungueltig
 *  - Helper: Glulando_License_Check::is_valid() fuer Feature-Gates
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

    // ── FIX (NICHT AENDERN) ────────────────────────────────────────
    const VERIFY_URL     = 'https://glulando.de/api/v1/wp-plugin/verify';
    const OPTION_KEY     = 'glulando_license_key';
    const OPTION_STATUS  = 'glulando_license_status';
    const OPTION_LASTCHK = 'glulando_license_last_check';
    const OPTION_DOMAIN  = 'glulando_license_domain'; // v1.1: gepinnte Domain
    const CHECK_INTERVAL = 86400; // 24 h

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
     * v1.1: zusaetzlich Domain-Pin pruefen — verhindert, dass ein kopiertes
     * Plugin-Verzeichnis (inkl. wp_options) auf einer anderen Domain als gueltig gilt.
     */
    public static function is_valid()
    {
        if (get_option(self::OPTION_STATUS, '') !== 'active') return false;

        $pinned = (string)get_option(self::OPTION_DOMAIN, '');
        // Kein Pin gesetzt (Altbestand vor v1.1) -> beim naechsten Check wird er gesetzt.
        if ($pinned === '') return true;

        return $pinned === self::get_site_domain();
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
            // Pin zuruecksetzen, damit neuer Key seine Domain frisch bindet
            update_option(self::OPTION_DOMAIN, '');
            self::verify_remote();
        }
        return $val;
    }

    public static function render_page()
    {
        if (!current_user_can('manage_options')) return;
        $key    = get_option(self::OPTION_KEY, '');
        $status = get_option(self::OPTION_STATUS, 'unknown');
        $last   = get_option(self::OPTION_LASTCHK, 0);
        $lastTxt = $last ? human_time_diff($last) . ' ago' : 'noch nie';

        // v1.1: Domain-Mismatch sichtbar machen
        $pinned   = (string)get_option(self::OPTION_DOMAIN, '');
        $current  = self::get_site_domain();
        $mismatch = ($status === 'active' && $pinned !== '' && $pinned !== $current);

        $effective = $mismatch ? 'domain_mismatch' : $status;
        $badgeStyle = ($effective === 'active')
            ? 'background:#d4edda;color:#155724;'
            : 'background:#f8d7da;color:#721c24;';
        ?>
        <div class="wrap">
            <h1><?php echo esc_html(self::PLUGIN_NAME); ?> - Lizenz</h1>

            <div style="margin:16px 0;padding:12px 16px;border-radius:6px;<?php echo $badgeStyle; ?>">
                <strong>Status:</strong> <?php echo esc_html($effective); ?>
                &nbsp;|&nbsp; <strong>Letzter Check:</strong> <?php echo esc_html($lastTxt); ?>
            </div>

            <?php if ($mismatch): ?>
            <div style="margin:0 0 16px;padding:12px 16px;border-radius:6px;background:#fff3cd;color:#856404;">
                Diese Lizenz ist auf <strong><?php echo esc_html($pinned); ?></strong> registriert,
                laeuft aber auf <strong><?php echo esc_html($current); ?></strong>. Bitte alte Domain
                im Glulando-Dashboard entfernen oder eine Lizenz fuer diese Domain verwenden.
            </div>
            <?php endif; ?>

            <form method="post" action="options.php">
                <?php settings_fields('glulando_license_group'); ?>
                <table class="form-table">
                    <tr>
                        <th><label for="<?php echo self::OPTION_KEY; ?>">Lizenz-Key</label></th>
                        <td>
                            <input type="text" id="<?php echo self::OPTION_KEY; ?>"
                                   name="<?php echo self::OPTION_KEY; ?>"
                                   value="<?php echo esc_attr($key); ?>"
                                   class="regular-text"
                                   placeholder="GLPL-XXXX-XXXX-XXXX-XXXX"
                                   style="font-family:monospace;letter-spacing:1px;">
                            <p class="description">Den Key findest du in der Bestaetigungs-E-Mail von Glulando.</p>
                        </td>
                    </tr>
                </table>
                <?php submit_button('Speichern &amp; pruefen'); ?>
            </form>

            <hr>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="margin-top:20px">
                <input type="hidden" name="action" value="glulando_verify_now">
                <?php wp_nonce_field('glulando_verify_now'); ?>
                <button type="submit" class="button">Jetzt erneut pruefen</button>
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
     * Ruft den Verify-Endpoint auf und persistiert Status + last_check + Domain-Pin.
     */
    public static function verify_remote()
    {
        $key = trim((string)get_option(self::OPTION_KEY, ''));
        if ($key === '') {
            update_option(self::OPTION_STATUS, 'no_key');
            update_option(self::OPTION_DOMAIN, '');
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
            // Soft-Fail: alten Status nur halten, solange der Pin zur Domain passt.
            // Wurde die Installation auf eine andere Domain kopiert, faellt is_valid()
            // ohnehin durch — hier zusaetzlich aktiv entkoppeln.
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

        // Glulando-API liefert {data:{valid, status, ...}}
        $payload = isset($data['data']) ? $data['data'] : $data;
        $valid   = !empty($payload['valid']);
        $status  = $valid ? 'active' : (string)($payload['status'] ?? 'invalid');

        update_option(self::OPTION_STATUS, $status);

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
        $status = get_option(self::OPTION_STATUS, '');

        // v1.1: Domain-Mismatch auch dann melden, wenn Status noch 'active' ist
        $pinned  = (string)get_option(self::OPTION_DOMAIN, '');
        if ($status === 'active' && $pinned !== '' && $pinned !== self::get_site_domain()) {
            $status = 'domain_mismatch';
        }

        if ($status === 'active' || $status === '') return;

        $url = admin_url('options-general.php?page=glulando-license');
        $msg = [
            'no_key'         => 'Bitte hinterlege deinen Lizenz-Key fuer ' . self::PLUGIN_NAME . '.',
            'invalid'        => 'Dein Lizenz-Key fuer ' . self::PLUGIN_NAME . ' ist ungueltig.',
            'expired'        => 'Deine Lizenz fuer ' . self::PLUGIN_NAME . ' ist abgelaufen.',
            'refunded'       => 'Deine Lizenz fuer ' . self::PLUGIN_NAME . ' wurde storniert.',
            'suspended'      => 'Deine Lizenz fuer ' . self::PLUGIN_NAME . ' wurde ausgesetzt.',
            'domain_limit'   => 'Die Lizenz fuer ' . self::PLUGIN_NAME . ' hat das Domain-Limit erreicht.',
            'domain_mismatch'=> 'Die Lizenz fuer ' . self::PLUGIN_NAME . ' ist auf eine andere Domain registriert.',
            'error'          => 'Lizenz-Check fuer ' . self::PLUGIN_NAME . ' fehlgeschlagen.',
        ];
        $text = $msg[$status] ?? ('Lizenz-Status: ' . $status);
        ?>
        <div class="notice notice-error">
            <p><strong><?php echo esc_html($text); ?></strong>
               <a href="<?php echo esc_url($url); ?>">Jetzt verwalten &rarr;</a></p>
        </div>
        <?php
    }

    private static function get_site_domain()
    {
        $url  = get_site_url();
        $host = wp_parse_url($url, PHP_URL_HOST);
        if (!$host) $host = $_SERVER['HTTP_HOST'] ?? '';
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
//     wp_die('Keine gueltige Lizenz.');
// }
