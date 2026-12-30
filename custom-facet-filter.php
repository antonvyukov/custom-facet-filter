<?php
/**
 * Plugin Name: Custom Facet Filter
 * Description: Плагин фасетной фильтрации на WP REST API с плоской таблицей индексации и подключением кастомной верстки через data-атрибуты.
 * Version: 1.6.1
 * Author: Web-Steps - клуб веб-разработчиков на WordPress
 * Author URI: https://web-steps.ru/
 * Text Domain: custom-facet-filter
 * Domain Path: /languages
 * License: GPL-2.0+
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Plugin URI: https://github.com/antonvyukov/custom-facet-filter
 * Update URI: https://github.com/antonvyukov/custom-facet-filter
 * Requires at least: 5.8
 * Requires PHP: 7.4
 */

defined('ABSPATH') || exit;

// Plugin Constants
define('CFF_VERSION', '1.6.1');
define('CFF_PLUGIN_FILE', __FILE__);
define('CFF_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('CFF_PLUGIN_URL', plugin_dir_url(__FILE__));
define('CFF_TABLE_NAME', 'custom_facet_index');

// Autoload/Require Core Classes
require_once CFF_PLUGIN_DIR . 'includes/class-cff-db.php';
require_once CFF_PLUGIN_DIR . 'includes/class-cff-settings.php';
require_once CFF_PLUGIN_DIR . 'includes/class-cff-indexer.php';
require_once CFF_PLUGIN_DIR . 'includes/class-cff-rest-api.php';
require_once CFF_PLUGIN_DIR . 'includes/class-cff-markup.php';
require_once CFF_PLUGIN_DIR . 'includes/class-cff-admin-rest.php';
require_once CFF_PLUGIN_DIR . 'includes/class-cff-abilities.php';
require_once CFF_PLUGIN_DIR . 'includes/class-cff-products.php';
require_once CFF_PLUGIN_DIR . 'includes/class-cff-updater.php';

// Register independently of is_admin() so cron and WP-CLI can check updates.
(new CFF_Updater())->register_hooks();

add_filter('plugin_action_links_' . plugin_basename(__FILE__), 'cff_add_plugin_details_link');

function cff_add_plugin_details_link(array $links): array {
    if (!current_user_can('manage_options')) {
        return $links;
    }

    $details_url = add_query_arg(
        ['page' => 'custom-facets', 'tab' => 'docs'],
        admin_url('admin.php')
    );
    array_unshift(
        $links,
        '<a href="' . esc_url($details_url) . '">' . esc_html__('Настройки', 'custom-facet-filter') . '</a>'
    );

    return $links;
}

new CFF_Products();

if (is_admin()) {
    require_once CFF_PLUGIN_DIR . 'admin/class-cff-admin.php';
}

/**
 * Main Plugin Class (Singleton)
 */
final class Custom_Facet_Filter {

    private static ?Custom_Facet_Filter $instance = null;

    public CFF_DB $db;
    public CFF_Settings $settings;
    public CFF_Indexer $indexer;
    public CFF_REST_API $rest_api;
    public CFF_Markup $markup;
    public CFF_Admin_REST $admin_rest;
    public CFF_Abilities $abilities;
    public ?CFF_Admin $admin = null;

    public static function instance(): Custom_Facet_Filter {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        $this->db       = new CFF_DB();
        $this->settings = new CFF_Settings();
        $this->indexer  = new CFF_Indexer($this->db, $this->settings);
        $this->rest_api = new CFF_REST_API($this->db, $this->settings);
        $this->markup   = new CFF_Markup($this->settings);
        $this->admin_rest = new CFF_Admin_REST($this->db, $this->settings, $this->indexer, $this->markup);
        $this->abilities = new CFF_Abilities($this->settings, $this->indexer, $this->markup, $this->admin_rest);

        if (is_admin()) {
            $this->admin = new CFF_Admin($this->settings, $this->indexer);
        }

        $this->init_hooks();
    }

    private function init_hooks(): void {
        register_activation_hook(CFF_PLUGIN_FILE, [$this, 'activate']);
        register_deactivation_hook(CFF_PLUGIN_FILE, [$this, 'deactivate']);

        add_action('plugins_loaded', [$this, 'on_plugins_loaded']);
    }

    public function activate(): void {
        $this->db->create_tables();
        $this->settings->init_defaults();
        flush_rewrite_rules();
    }

    public function deactivate(): void {
        flush_rewrite_rules();
    }

    public function on_plugins_loaded(): void {
        load_plugin_textdomain('custom-facet-filter', false, dirname(plugin_basename(__FILE__)) . '/languages');
    }
}

/**
 * Global helper function to access the plugin singleton
 */
function cff(): Custom_Facet_Filter {
    return Custom_Facet_Filter::instance();
}

// Bootstrap
cff();
