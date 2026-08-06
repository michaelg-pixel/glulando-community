<?php
/**
 * Glulando WP-Plugin Updater v1.0 (06.08.2026)
 *
 * Haengt die Glulando-Plugins in den nativen WordPress-Update-Mechanismus.
 * Der Kunde sieht Updates dort, wo er sie erwartet: WordPress → Plugins →
 * "Jetzt aktualisieren". Kein manueller ZIP-Download mehr.
 *
 * Zusammenspiel mit license-check.php:
 *  - Der Lizenz-Key wird aus derselben Option gelesen
 *    (glulando_license_key_{slug}) — keine zweite Eingabe noetig.
 *  - Ohne gueltige Lizenz meldet der Server bewusst KEIN Update. Sonst
 *    liefe der Kunde in eine Endlosschleife aus fehlschlagenden Downloads.
 *
 * Registry-Muster wie beim License-Check: eine Klasse, beliebig viele
 * Plugins, class_exists-Guard gegen Mehrfach-Deklaration.
 *
 * PHP 7.0+ kompatibel (keine 7.3+-Funktionen).
 *
 * Endpoint: POST https://glulando.de/api/v1/wp-plugin/update-check
 */

if (!defined('ABSPATH')) exit;

if (!class_exists('Glulando_Plugin_Updater')) {

class Glulando_Plugin_Updater
{
    const LIB_VERSION   = '1.0';
    const CHECK_URL     = 'https://glulando.de/api/v1/wp-plugin/update-check';
    const CACHE_HOURS   = 12;

    /** @var array plugin_basename => ['slug','version','name'] */
    private static $plugins = [];
    private static $booted  = false;

    /**
     * Im Plugin-Hauptfile aufrufen:
     *   Glulando_Plugin_Updater::register([
     *       'slug'        => 'memberpilot',
     *       'plugin_file' => __FILE__,
     *       'version'     => '1.0.0',
     *   ]);
     */
    public static function register(array $args)
    {
        $slug = strtolower(preg_replace('/[^a-z0-9_\-]/i', '',
            (string)(isset($args['slug']) ? $args['slug'] : '')));
        $file = (string)(isset($args['plugin_file']) ? $args['plugin_file'] : '');
        if ($slug === '' || $file === '') return;

        $basename = plugin_basename($file);

        self::$plugins[$basename] = [
            'slug'    => $slug,
            'version' => (string)(isset($args['version']) ? $args['version'] : '1.0.0'),
            'name'    => (string)(isset($args['name']) ? $args['name'] : $slug),
        ];

        self::boot();
    }

    private static function boot()
    {
        if (self::$booted) return;
        self::$booted = true;

        add_filter('pre_set_site_transient_update_plugins', [__CLASS__, 'inject_updates']);
        add_filter('plugins_api', [__CLASS__, 'plugin_details'], 10, 3);
        add_action('upgrader_process_complete', [__CLASS__, 'flush_cache'], 10, 0);
    }

    /** Lizenz-Key aus den Options des License-Checks (gleiche Namenskonvention). */
    private static function license_key($slug)
    {
        return trim((string)get_option(
            'glulando_license_' . 'key_' . str_replace('-', '_', $slug), ''
        ));
    }

    private static function cache_key($slug)
    {
        return 'glulando_upd_' . md5($slug);
    }

    /**
     * Holt die Update-Info vom Server — mit Transient-Cache, damit nicht
     * jeder Admin-Seitenaufruf einen HTTP-Request ausloest.
     *
     * @return array|null
     */
    private static function fetch($slug, $installedVersion, $force = false)
    {
        $cacheKey = self::cache_key($slug);

        if (!$force) {
            $cached = get_transient($cacheKey);
            if (is_array($cached)) return $cached;
        }

        $resp = wp_remote_post(self::CHECK_URL, [
            'timeout' => 12,
            'headers' => ['Content-Type' => 'application/json', 'Accept' => 'application/json'],
            'body'    => wp_json_encode([
                'plugin_slug'       => $slug,
                'installed_version' => $installedVersion,
                'license_key'       => self::license_key($slug),
                'domain'            => wp_parse_url(get_site_url(), PHP_URL_HOST),
            ]),
        ]);

        if (is_wp_error($resp) || (int)wp_remote_retrieve_response_code($resp) !== 200) {
            // Kurzer Negativ-Cache: kein Hammering bei Serverproblemen.
            set_transient($cacheKey, ['update_available' => false], HOUR_IN_SECONDS);
            return null;
        }

        $data = json_decode(wp_remote_retrieve_body($resp), true);
        if (!is_array($data)) return null;

        $payload = isset($data['data']) ? $data['data'] : $data;
        if (!is_array($payload)) return null;

        set_transient($cacheKey, $payload, self::CACHE_HOURS * HOUR_IN_SECONDS);
        return $payload;
    }

    /**
     * Haengt verfuegbare Updates in das WordPress-Update-Transient ein.
     */
    public static function inject_updates($transient)
    {
        if (!is_object($transient)) return $transient;
        if (empty(self::$plugins)) return $transient;

        foreach (self::$plugins as $basename => $p) {
            $info = self::fetch($p['slug'], $p['version']);
            if (!is_array($info) || empty($info['update_available'])) continue;
            if (empty($info['package']) || empty($info['version'])) continue;
            if (version_compare($p['version'], (string)$info['version'], '>=')) continue;

            $obj = new stdClass();
            $obj->slug        = $p['slug'];
            $obj->plugin      = $basename;
            $obj->new_version = (string)$info['version'];
            $obj->package     = (string)$info['package'];
            $obj->url         = isset($info['homepage']) ? (string)$info['homepage'] : '';
            $obj->tested      = isset($info['tested']) ? (string)$info['tested'] : '';
            $obj->requires    = isset($info['requires']) ? (string)$info['requires'] : '';
            $obj->requires_php = isset($info['requires_php']) ? (string)$info['requires_php'] : '';

            if (!isset($transient->response) || !is_array($transient->response)) {
                $transient->response = [];
            }
            $transient->response[$basename] = $obj;
        }

        return $transient;
    }

    /**
     * Fuellt das "Details anzeigen"-Popup im Plugin-Screen.
     */
    public static function plugin_details($result, $action, $args)
    {
        if ($action !== 'plugin_information') return $result;
        if (!isset($args->slug)) return $result;

        $slug  = (string)$args->slug;
        $match = null;
        foreach (self::$plugins as $p) {
            if ($p['slug'] === $slug) { $match = $p; break; }
        }
        if (!$match) return $result;

        $info = self::fetch($slug, $match['version']);
        if (!is_array($info) || empty($info['version'])) return $result;

        $res = new stdClass();
        $res->name          = isset($info['name']) ? (string)$info['name'] : $match['name'];
        $res->slug          = $slug;
        $res->version       = (string)$info['version'];
        $res->author        = '<a href="https://glulando.de">Glulando</a>';
        $res->homepage      = isset($info['homepage']) ? (string)$info['homepage'] : '';
        $res->requires      = isset($info['requires']) ? (string)$info['requires'] : '';
        $res->tested        = isset($info['tested']) ? (string)$info['tested'] : '';
        $res->requires_php  = isset($info['requires_php']) ? (string)$info['requires_php'] : '';
        $res->last_updated  = isset($info['last_updated']) ? (string)$info['last_updated'] : '';
        $res->download_link = isset($info['package']) ? (string)$info['package'] : '';
        $res->sections = [
            'description' => isset($info['description']) ? wpautop(wp_kses_post($info['description'])) : '',
            'changelog'   => isset($info['changelog']) ? wpautop(wp_kses_post($info['changelog'])) : '',
        ];

        return $res;
    }

    /** Nach jedem Update/Install den Cache leeren. */
    public static function flush_cache()
    {
        foreach (self::$plugins as $p) {
            delete_transient(self::cache_key($p['slug']));
        }
    }
}

} // class_exists

// ── EINBINDEN IM HAUPT-PLUGINFILE ─────────────────────────────────
// require_once __DIR__ . '/includes/class-glulando-updater.php';
// add_action('init', function () {
//     Glulando_Plugin_Updater::register([
//         'slug'        => 'memberpilot',
//         'plugin_file' => __FILE__,   // WICHTIG: Hauptfile des Plugins
//         'version'     => '1.0.0',    // identisch zum Version-Header
//         'name'        => 'MemberPilot',
//     ]);
// });
