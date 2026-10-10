<?php
/**
 * Plugin Name: Custom Headless Facet Filter
 * Plugin URI: https://github.com/example/custom-facet-filter
 * Description: Headless-ориентированный плагин фасетной фильтрации на WP REST API с плоской таблицей индексации, нативной админкой и Smart Counts.
 * Version: 1.5.8
 * Author: Senior WordPress Architect
 * Author URI: https://example.com
 * Text Domain: custom-facet-filter
 * Domain Path: /languages
 * License: GPL-2.0+
 * Requires at least: 5.8
 * Requires PHP: 7.4
 */

defined('ABSPATH') || exit;

// Plugin Constants
define('CFF_VERSION', '1.5.8');
define('CFF_PLUGIN_FILE', __FILE__);
define('CFF_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('CFF_PLUGIN_URL', plugin_dir_url(__FILE__));
define('CFF_TABLE_NAME', 'custom_facet_index');

// Autoload/Require Core Classes
require_once CFF_PLUGIN_DIR . 'includes/class-cff-db.php';
require_once CFF_PLUGIN_DIR . 'includes/class-cff-settings.php';
require_once CFF_PLUGIN_DIR . 'includes/class-cff-indexer.php';
require_once CFF_PLUGIN_DIR . 'includes/class-cff-rest-api.php';
require_once CFF_PLUGIN_DIR . 'includes/class-cff-products.php';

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
