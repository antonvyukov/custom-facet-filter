<?php
defined('ABSPATH') || exit;

require_once CFF_PLUGIN_DIR . 'admin/class-cff-list-table.php';

/**
 * Handles WordPress Admin Menu, Form Submissions, and View Rendering
 */
class CFF_Admin {

    private CFF_Settings $settings;
    private CFF_Indexer $indexer;
    private string $hook_suffix = '';

    public function __construct(CFF_Settings $settings, CFF_Indexer $indexer) {
        $this->settings = $settings;
        $this->indexer  = $indexer;

        add_action('admin_menu', [$this, 'register_admin_menu']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_assets']);
        add_action('admin_init', [$this, 'handle_form_actions']);
        add_action('wp_ajax_cff_search_meta_keys', [$this, 'ajax_search_meta_keys']);
    }

    public function register_admin_menu(): void {
        $this->hook_suffix = add_management_page(
            __('Фильтр записей', 'custom-facet-filter'),
            __('Фильтр записей', 'custom-facet-filter'),
            'manage_options',
            'custom-facets',
            [$this, 'render_page'],
        );
    }

    public function enqueue_assets(string $hook): void {
        if ($hook !== $this->hook_suffix) return;

        wp_enqueue_style('cff-admin-css', CFF_PLUGIN_URL . 'admin/assets/cff-admin.css', [], CFF_VERSION);
        wp_enqueue_script('cff-admin-js', CFF_PLUGIN_URL . 'admin/assets/cff-admin.js', ['jquery'], CFF_VERSION, true);
        wp_enqueue_script('cff-docs-highlight', CFF_PLUGIN_URL . 'admin/assets/cff-docs-highlight.js', [], CFF_VERSION, true);

        wp_localize_script('cff-admin-js', 'cffAdmin', [
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce'   => wp_create_nonce('cff_admin_nonce'),
            'sourceNonce' => wp_create_nonce('cff_source_search_nonce'),
            'sources' => [
                'taxonomies' => $this->settings->get_available_sources()['taxonomies'],
                'popularMeta' => $this->settings->get_available_sources()['meta'],
            ],
            'i18n'    => [
                'reindexing' => __('Идет переиндексация...', 'custom-facet-filter'),
                'completed'  => __('Индексация успешно завершена!', 'custom-facet-filter'),
                'error'      => __('Ошибка при индексации данных.', 'custom-facet-filter'),
                'confirm'    => __('Переиндексировать всю базу записей?', 'custom-facet-filter'),
            ],
        ]);
    }

    public function ajax_search_meta_keys(): void {
        check_ajax_referer('cff_source_search_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => __('Unauthorized permission.', 'custom-facet-filter')], 403);
        }

        $search = sanitize_text_field(wp_unslash($_GET['term'] ?? ''));
        if (mb_strlen($search) < 2) {
            wp_send_json_success([]);
        }

        wp_send_json_success($this->settings->search_meta_keys($search));
    }

    public function handle_form_actions(): void {
        if (!isset($_GET['page']) || $_GET['page'] !== 'custom-facets') return;
        if (!current_user_can('manage_options')) return;

        $action = sanitize_text_field($_REQUEST['action'] ?? '');

        if ($action === 'save_facet' && $_SERVER['REQUEST_METHOD'] === 'POST') {
            check_admin_referer('cff_save_facet_nonce');

            $slug = sanitize_key($_POST['slug'] ?? '');
            $save_result = $this->settings->save_facet([
                'label'    => sanitize_text_field($_POST['label'] ?? ''),
                'slug'     => $slug,
                'source'   => sanitize_text_field(wp_unslash($_POST['source'] ?? '')),
                'ui_type'  => sanitize_text_field($_POST['ui_type'] ?? 'checkbox'),
                'operator' => sanitize_text_field($_POST['operator'] ?? 'or'),
                'values'   => array_map('sanitize_text_field', (array) ($_POST['values'] ?? [])),
                'sort_options' => $this->sanitize_sort_options($_POST['sort_options'] ?? []),
            ]);

            if (is_wp_error($save_result)) {
                $redirect = add_query_arg([
                    'page'      => 'custom-facets',
                    'action'    => 'edit',
                    'slug'      => $slug,
                    'message'   => 'error',
                    'error_msg' => urlencode($save_result->get_error_message()),
                ], admin_url('admin.php'));
            } else {
                $redirect = add_query_arg([
                    'page'    => 'custom-facets',
                    'message' => 'saved',
                ], admin_url('admin.php'));
            }

            wp_safe_redirect($redirect);
            exit;
        }

        if ($action === 'save_integration' && $_SERVER['REQUEST_METHOD'] === 'POST') {
            check_admin_referer('cff_save_integration_nonce');

            $save_result = $this->settings->save_render_settings(
                sanitize_key(wp_unslash($_POST['render_engine'] ?? 'twig'))
            );
            $redirect_args = [
                'page' => 'custom-facets',
                'tab' => 'docs',
                'message' => 'integration_saved',
            ];
            wp_safe_redirect(add_query_arg($redirect_args, admin_url('admin.php')));
            exit;
        }

        if ($action === 'delete' && isset($_GET['slug'])) {
            $slug = sanitize_key($_GET['slug']);
            check_admin_referer('cff_delete_facet_' . $slug);

            $this->settings->delete_facet($slug);

            wp_safe_redirect(add_query_arg([
                'page'    => 'custom-facets',
                'message' => 'deleted',
            ], admin_url('admin.php')));
            exit;
        }
    }

    private function sanitize_sort_options($options): array {
        if (!is_array($options)) return [];

        $clean = [];
        foreach ($options as $option) {
            if (!is_array($option)) continue;
            $field_type = sanitize_key(wp_unslash($option['field_type'] ?? ''));
            $meta_key = sanitize_text_field(wp_unslash($option['meta_key'] ?? ''));
            $field = $field_type === 'meta'
                ? 'meta:' . $meta_key
                : $field_type;
            $clean[] = [
                'field' => $field,
                'direction' => strtoupper(sanitize_text_field(wp_unslash($option['direction'] ?? ''))),
                'label' => sanitize_text_field(wp_unslash($option['label'] ?? '')),
            ];
        }
        return $clean;
    }

    private function facet_source(string $source): string {
        $source = sanitize_text_field(wp_unslash($source));
        return $source;
    }

    public function render_page(): void {
        $action = sanitize_text_field($_GET['action'] ?? 'list');
        $tab = sanitize_key($_GET['tab'] ?? 'facets');

        if ($action === 'edit' || $action === 'new') {
            $slug = sanitize_key($_GET['slug'] ?? '');
            $facet = $slug ? $this->settings->get_facet($slug) : null;
            $sources = $this->settings->get_available_sources();

            require_once CFF_PLUGIN_DIR . 'admin/views/view-facet-edit.php';
        } elseif ($tab === 'docs') {
            $render_settings = $this->settings->get_render_settings();
            require_once CFF_PLUGIN_DIR . 'admin/views/view-integration-docs.php';
        } else {
            $facets = $this->settings->get_facets();
            $list_table = new CFF_List_Table($facets);
            $list_table->prepare_items();

            require_once CFF_PLUGIN_DIR . 'admin/views/view-facet-list.php';
        }
    }
}
