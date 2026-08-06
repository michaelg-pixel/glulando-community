<?php
/**
 * Glulando WP-Plugin License Boilerplate v1.3.1 (06.08.2026)
 *
 * Fuer jedes WordPress-Plugin, das ueber Glulando/DS24 verkauft wird.
 * Datei unveraendert kopieren — pro Plugin wird NICHTS mehr in dieser Datei
 * angepasst. Die Plugin-Daten kommen ueber register() aus dem Hauptfile.
 *
 * ─────────────────────────────────────────────────────────────────────
 * v1.3.1 — PHP-Kompatibilitaet: array_key_first() (PHP 7.3+) durch
 *  array_keys() ersetzt. Die Zeile lief im Normalfall (genau ein Plugin
 *  installiert) und haette auf PHP-7.2-Hosts jeden Kunden fatal beendet.
 *  Mindestanforderung damit wieder PHP 7.0 — deckt jede WP-Installation ab.
 *
 * v1.3 — MEHRERE PLUGINS PARALLEL (kritischer Fix):
 *  Bis v1.2 hatte jedes Plugin eine eigene Kopie derselben Klasse mit
 *  denselben Option-Namen und derselben Menue-Slug. Sobald ein Kunde zwei
 *  Glulando-Plugins aktivierte (Pilot Suite!), passierte:
 *   1. Fatal Error — "Cannot redeclare class Glulando_License_Check"
 *   2. Key-Kollision — Plugin B ueberschrieb den Key von Plugin A
 *   3. Menue-Kollision — beide registrierten Slug 'glulando-license'
 *  Ab v1.3:
 *   - class_exists-Guard: die Klasse wird genau einmal geladen
 *   - Registry: jedes Plugin meldet sich per register() an
 *   - Options pro Slug:  glulando_license_key_{slug} usw.
 *   - EINE Sammel-Seite "Glulando Lizenzen" mit allen Plugins
 *   - Legacy-Migration: alter Einzel-Key wird einmalig uebernommen
 *
 * v1.2 — Jahreslizenz: expires_at lokal gespiegelt, is_valid() prueft den
 *  Ablauf auch ohne Server-Antwort. Verlaengern-Button bei 'expired'.
 * v1.1 — Domain-Pinning gegen Installations-Klon.
 *
 * WICHTIG: Alle ausgelieferten Plugins sollten dieselbe Boilerplate-Version
 * enthalten. Geladen wird die Kopie des zuerst initialisierten Plugins.
 *
 * Server-Endpoint: POST https://glulando.de/api/v1/wp-plugin/verify
 * Lizenz-Format:   GLPL-XXXX-XXXX-XXXX-XXXX
 */

if (!defined('ABSPATH')) exit;

if (!class_exists('Glulando_License_Check')) {

class Glulando_License_Check
{
    const LIB_VERSION    = '1.3.1';
    const VERIFY_URL     = 'https://glulando.de/api/v1/wp-plugin/verify';
    const MENU_SLUG      = 'glulando-license';
    const SETTINGS_GROUP = 'glulando_license_group';
    const GRACE_SECONDS  = 172800; // 48 h Kulanz gegen Zeitzonen-/Uhr-Abweichung

    /** @var array slug => ['name'=>..,'version'=>..,'renew_url'=>..] */
    private static $plugins = [];
    private static $booted  = false;

    // ── ANMELDUNG ──────────────────────────────────────────────────
    /**
     * Im Plugin-Hauptfile aufrufen:
     *   Glulando_License_Check::register([
     *       'slug'      => 'memberpilot',              // = wp_plugins.slug
     *       'name'      => 'MemberPilot',
     *       'version'   => '1.0.0',
     *       'renew_url' => 'https://www.digistore24.com/product/700807',
     *   ]);
     */
    public static function register(array $args)
    {
        $slug = self::clean_slug(isset($args['slug']) ? $args['slug'] : '');
        if ($slug === '') return;

        self::$plugins[$slug] = [
            'name'      => (string)(isset($args['name']) ? $args['name'] : $slug),
            'version'   => (string)(isset($args['version']) ? $args['version'] : '1.0.0'),
            'renew_url' => (string)(isset($args['renew_url']) ? $args['renew_url'] : ''),
        ];

        self::migrate_legacy($slug);
        self::boot();
    }

    private static function boot()
    {
        if (self::$booted) return;
        self::$booted = true;

        add_action('admin_menu',    [__CLASS__, 'add_menu']);
        add_action('admin_init',    [__CLASS__, 'register_settings']);
        add_action('admin_notices', [__CLASS__, 'show_admin_notices']);
        add_action('admin_post_glulando_verify_now', [__CLASS__, 'verify_now_handler']);

        if (!wp_next_scheduled('glulando_license_daily_check')) {
            wp_schedule_event(time() + 3600, 'daily', 'glulando_license_daily_check');
        }
        add_action('glulando_license_daily_check', [__CLASS__, 'verify_all']);
    }

    private static function clean_slug($slug)
    {
        return strtolower(preg_replace('/[^a-z0-9_\-]/i', '', (string)$slug));
    }

    /** Option-Name pro Plugin: glulando_license_key_memberpilot */
    private static function opt($slug, $field)
    {
        return 'glulando_license_' . $field . '_' . str_replace('-', '_', $slug);
    }

    /**
     * Uebernimmt einmalig die Options aus Boilerplate <= v1.2 (ohne Slug).
     * Nur das erste registrierte Plugin darf den Alt-Key beanspruchen —
     * sonst wuerde ein zweites Plugin denselben Key erben und scheitern.
     */
    private static function migrate_legacy($slug)
    {
        $legacyKey = trim((string)get_option('glulando_license_key', ''));
        if ($legacyKey === '') return;

        $claimed = (string)get_option('glulando_license_legacy_claimed', '');
        if ($claimed !== '' && $claimed !== $slug) return;
        if (get_option(self::opt($slug, 'key'), '') !== '') return;

        update_option(self::opt($slug, 'key'),     $legacyKey);
        update_option(self::opt($slug, 'status'),  get_option('glulando_license_status', ''));
        update_option(self::opt($slug, 'domain'),  get_option('glulando_license_domain', ''));
        update_option(self::opt($slug, 'expires'), (int)get_option('glulando_license_expires', 0));
        update_option('glulando_license_legacy_claimed', $slug);
    }

    // ── OEFFENTLICHE HELFER ────────────────────────────────────────
    /**
     * Feature-Gate. Slug angeben, wenn mehrere Plugins die Lib teilen:
     *   if (!Glulando_License_Check::is_valid('memberpilot')) return;
     */
    public static function is_valid($slug = '')
    {
        $slug = self::resolve_slug($slug);
        if ($slug === '') return false;
        return self::effective_status($slug) === 'active';
    }

    public static function renew_url($slug = '')
    {
        $slug = self::resolve_slug($slug);
        $url  = isset(self::$plugins[$slug]['renew_url'])
              ? trim((string)self::$plugins[$slug]['renew_url']) : '';
        if ($url !== '') return $url;
        return 'https://glulando.de/plugin/' . rawurlencode($slug);
    }

    /**
     * Ohne Argument eindeutig, wenn genau ein Plugin registriert ist.
     * v1.3.1: array_keys() statt array_key_first() — PHP-7.2-kompatibel.
     */
    private static function resolve_slug($slug)
    {
        $slug = self::clean_slug($slug);
        if ($slug !== '' && isset(self::$plugins[$slug])) return $slug;
        if ($slug === '' && count(self::$plugins) === 1) {
            $keys = array_keys(self::$plugins);
            return (string)$keys[0];
        }
        return $slug;
    }

    /** active | no_key | invalid | expired | domain_mismatch | ... */
    public static function effective_status($slug)
    {
        $status = (string)get_option(self::opt($slug, 'status'), '');
        if ($status !== 'active') return $status;

        $exp = (int)get_option(self::opt($slug, 'expires'), 0);
        if ($exp > 0 && time() > ($exp + self::GRACE_SECONDS)) return 'expired';

        $pinned = (string)get_option(self::opt($slug, 'domain'), '');
        if ($pinned !== '' && $pinned !== self::get_site_domain()) return 'domain_mismatch';

        return 'active';
    }

    // ── ADMIN-UI ───────────────────────────────────────────────────
    public static function add_menu()
    {
        add_options_page(
            'Glulando Lizenzen', 'Glulando Lizenzen',
            'manage_options', self::MENU_SLUG, [__CLASS__, 'render_page']
        );
    }

    public static function register_settings()
    {
        foreach (array_keys(self::$plugins) as $slug) {
            register_setting(self::SETTINGS_GROUP, self::opt($slug, 'key'), [
                'type'              => 'string',
                'sanitize_callback' => function ($val) use ($slug) {
                    return Glulando_License_Check::sanitize_key($slug, $val);
                },
            ]);
        }
    }

    public static function sanitize_key($slug, $val)
    {
        $val = strtoupper(trim((string)$val));
        if ($val !== (string)get_option(self::opt($slug, 'key'), '')) {
            update_option(self::opt($slug, 'key'), $val);
            update_option(self::opt($slug, 'domain'), '');   // Pin neu binden
            update_option(self::opt($slug, 'expires'), 0);
            self::verify_remote($slug);
        }
        return $val;
    }

    public static function render_page()
    {
        if (!current_user_can('manage_options')) return;
        ?>
        <div class="wrap">
            <h1>Glulando Lizenzen</h1>
            <p class="description" style="margin-bottom:18px">
                Die Keys findest du in den Bestätigungs-E-Mails von Glulando.
            </p>

            <form method="post" action="options.php">
                <?php settings_fields(self::SETTINGS_GROUP); ?>
                <?php foreach (self::$plugins as $slug => $p): ?>
                    <?php self::render_plugin_card($slug, $p); ?>
                <?php endforeach; ?>
                <?php submit_button('Speichern &amp; prüfen'); ?>
            </form>

            <hr>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="margin-top:20px">
                <input type="hidden" name="action" value="glulando_verify_now">
                <?php wp_nonce_field('glulando_verify_now'); ?>
                <button type="submit" class="button">Alle Lizenzen jetzt prüfen</button>
                <p class="description" style="margin-top:8px">
                    Nach einer Verlängerung hier klicken — dann ist das Plugin sofort wieder freigeschaltet.
                </p>
            </form>
        </div>
        <?php
    }

    private static function render_plugin_card($slug, array $p)
    {
        $status  = self::effective_status($slug);
        $key     = get_option(self::opt($slug, 'key'), '');
        $exp     = (int)get_option(self::opt($slug, 'expires'), 0);
        $expTxt  = $exp > 0 ? date_i18n('d.m.Y', $exp) : '—';
        $last    = (int)get_option(self::opt($slug, 'lastchk'), 0);
        $lastTxt = $last ? human_time_diff($last) . ' her' : 'noch nie';
        $pinned  = (string)get_option(self::opt($slug, 'domain'), '');
        $optName = self::opt($slug, 'key');

        $badge = ($status === 'active')
            ? 'background:#d4edda;color:#155724;'
            : 'background:#f8d7da;color:#721c24;';
        ?>
        <div style="background:#fff;border:1px solid #ccd0d4;border-radius:6px;padding:16px;margin:0 0 18px;max-width:760px">
            <h2 style="margin:0 0 10px;font-size:16px"><?php echo esc_html($p['name']); ?>
                <span style="font-weight:400;color:#787c82;font-size:12px">v<?php echo esc_html($p['version']); ?></span>
            </h2>

            <div style="padding:8px 12px;border-radius:4px;margin-bottom:12px;font-size:13px;<?php echo $badge; ?>">
                <strong>Status:</strong> <?php echo esc_html($status !== '' ? $status : 'unbekannt'); ?>
                &nbsp;|&nbsp; <strong>Gültig bis:</strong> <?php echo esc_html($expTxt); ?>
                &nbsp;|&nbsp; <strong>Check:</strong> <?php echo esc_html($lastTxt); ?>
            </div>

            <?php if ($status === 'expired'): ?>
            <div style="background:#fff3cd;color:#856404;padding:12px;border-radius:4px;margin-bottom:12px;font-size:13px">
                <p style="margin:0 0 8px">Jahreslizenz abgelaufen — Funktionen gesperrt.
                    Nach der Verlängerung bleibt <strong>dieser Key gültig</strong>.</p>
                <a href="<?php echo esc_url(self::renew_url($slug)); ?>" target="_blank" rel="noopener"
                   class="button button-primary">Jetzt verlängern &rarr;</a>
            </div>
            <?php elseif ($status === 'domain_mismatch'): ?>
            <div style="background:#fff3cd;color:#856404;padding:12px;border-radius:4px;margin-bottom:12px;font-size:13px">
                Lizenz ist auf <strong><?php echo esc_html($pinned); ?></strong> registriert,
                läuft aber auf <strong><?php echo esc_html(self::get_site_domain()); ?></strong>.
            </div>
            <?php endif; ?>

            <input type="text" name="<?php echo esc_attr($optName); ?>"
                   value="<?php echo esc_attr($key); ?>"
                   placeholder="GLPL-XXXX-XXXX-XXXX-XXXX"
                   style="width:100%;max-width:340px;font-family:monospace;letter-spacing:1px">
        </div>
        <?php
    }

    public static function verify_now_handler()
    {
        check_admin_referer('glulando_verify_now');
        if (!current_user_can('manage_options')) wp_die('No permission.');
        self::verify_all();
        wp_safe_redirect(admin_url('options-general.php?page=' . self::MENU_SLUG . '&checked=1'));
        exit;
    }

    public static function verify_all()
    {
        foreach (array_keys(self::$plugins) as $slug) self::verify_remote($slug);
    }

    // ── SERVER-CHECK ───────────────────────────────────────────────
    public static function verify_remote($slug)
    {
        $slug = self::resolve_slug($slug);
        if ($slug === '' || !isset(self::$plugins[$slug])) return;

        $key = trim((string)get_option(self::opt($slug, 'key'), ''));
        if ($key === '') {
            update_option(self::opt($slug, 'status'), 'no_key');
            update_option(self::opt($slug, 'domain'), '');
            update_option(self::opt($slug, 'expires'), 0);
            update_option(self::opt($slug, 'lastchk'), time());
            return;
        }

        $domain = self::get_site_domain();

        $resp = wp_remote_post(self::VERIFY_URL, [
            'timeout' => 15,
            'headers' => ['Content-Type' => 'application/json', 'Accept' => 'application/json'],
            'body'    => wp_json_encode([
                'license_key'    => $key,
                'domain'         => $domain,
                'plugin_slug'    => $slug,
                'plugin_version' => self::$plugins[$slug]['version'],
            ]),
        ]);

        update_option(self::opt($slug, 'lastchk'), time());

        if (is_wp_error($resp)) {
            // Soft-Fail: Status halten. Domain-Pin + lokaler Ablauf greifen weiter.
            $pinned = (string)get_option(self::opt($slug, 'domain'), '');
            if ($pinned !== '' && $pinned !== $domain) {
                update_option(self::opt($slug, 'status'), 'domain_mismatch');
            }
            return;
        }

        $code = wp_remote_retrieve_response_code($resp);
        $data = json_decode(wp_remote_retrieve_body($resp), true);

        if ($code !== 200 || !is_array($data)) {
            update_option(self::opt($slug, 'status'), 'error');
            return;
        }

        $payload = isset($data['data']) ? $data['data'] : $data;
        $valid   = !empty($payload['valid']);
        $status  = $valid ? 'active'
                 : (string)(isset($payload['status']) ? $payload['status'] : 'invalid');

        update_option(self::opt($slug, 'status'), $status);

        $expRaw = isset($payload['expires_at']) ? (string)$payload['expires_at'] : '';
        $expTs  = $expRaw !== '' ? strtotime($expRaw) : 0;
        update_option(self::opt($slug, 'expires'), $expTs ? (int)$expTs : 0);

        update_option(self::opt($slug, 'domain'), $valid ? $domain : '');
    }

    // ── NOTICES ────────────────────────────────────────────────────
    public static function show_admin_notices()
    {
        if (!current_user_can('manage_options')) return;
        $url = admin_url('options-general.php?page=' . self::MENU_SLUG);

        foreach (self::$plugins as $slug => $p) {
            $status = self::effective_status($slug);
            if ($status === 'active' || $status === '') continue;

            $name = $p['name'];
            $msg  = [
                'no_key'          => 'Bitte hinterlege deinen Lizenz-Key für ' . $name . '.',
                'invalid'         => 'Dein Lizenz-Key für ' . $name . ' ist ungültig.',
                'expired'         => 'Deine Jahreslizenz für ' . $name . ' ist abgelaufen — die Funktionen sind gesperrt.',
                'refunded'        => 'Deine Lizenz für ' . $name . ' wurde storniert.',
                'suspended'       => 'Deine Lizenz für ' . $name . ' wurde ausgesetzt.',
                'domain_limit'    => 'Die Lizenz für ' . $name . ' hat das Domain-Limit erreicht.',
                'domain_mismatch' => 'Die Lizenz für ' . $name . ' ist auf eine andere Domain registriert.',
                'error'           => 'Lizenz-Check für ' . $name . ' fehlgeschlagen.',
            ];
            $text = isset($msg[$status]) ? $msg[$status] : ($name . ' — Lizenz-Status: ' . $status);
            ?>
            <div class="notice notice-error">
                <p style="line-height:1.7"><strong><?php echo esc_html($text); ?></strong><br>
                <?php if ($status === 'expired'): ?>
                    <a href="<?php echo esc_url(self::renew_url($slug)); ?>" target="_blank" rel="noopener"
                       class="button button-primary" style="margin-top:6px">Jetzt verlängern &rarr;</a>
                    <a href="<?php echo esc_url($url); ?>" class="button" style="margin-top:6px">Lizenzen verwalten</a>
                <?php else: ?>
                    <a href="<?php echo esc_url($url); ?>">Jetzt verwalten &rarr;</a>
                <?php endif; ?>
                </p>
            </div>
            <?php
        }
    }

    private static function get_site_domain()
    {
        $host = wp_parse_url(get_site_url(), PHP_URL_HOST);
        if (!$host) $host = isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : '';
        return preg_replace('/^www\./i', '', strtolower((string)$host));
    }

    /**
     * Beim Plugin-Deactivate aufrufen. Der Cron-Event bleibt bewusst bestehen —
     * andere Glulando-Plugins koennen ihn noch brauchen. Sind keine mehr
     * registriert, laeuft verify_all() ins Leere (kein Fehler, keine Last).
     * Der Lizenz-Key wird NICHT geloescht, damit Reaktivierung ohne
     * Neueingabe funktioniert.
     */
    public static function on_deactivate() {}
}

} // class_exists

// ── EINBINDEN IM HAUPT-PLUGINFILE ─────────────────────────────────
// require_once __DIR__ . '/includes/class-glulando-license-check.php';
// add_action('init', function () {
//     Glulando_License_Check::register([
//         'slug'      => 'memberpilot',
//         'name'      => 'MemberPilot',
//         'version'   => '1.0.0',
//         'renew_url' => 'https://www.digistore24.com/product/700807',
//     ]);
// });
// register_deactivation_hook(__FILE__, ['Glulando_License_Check', 'on_deactivate']);
//
// ── FEATURE-GATE BEISPIEL ─────────────────────────────────────────
// if (!Glulando_License_Check::is_valid('memberpilot')) {
//     return; // Premium-Feature gesperrt — Notice weist auf Verlaengerung hin
// }
