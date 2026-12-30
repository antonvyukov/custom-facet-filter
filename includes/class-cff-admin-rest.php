<?php
defined('ABSPATH') || exit;

/**
 * Authenticated REST API for facet configuration, reindex, and markup.
 */
class CFF_Admin_REST {

    public const REST_NAMESPACE = 'custom-facets/v1';

    private CFF_DB $db;
    private CFF_Settings $settings;
    private CFF_Indexer $indexer;
    private CFF_Markup $markup;

    public function __construct(CFF_DB $db, CFF_Settings $settings, CFF_Indexer $indexer, CFF_Markup $markup) {
        $this->db       = $db;
        $this->settings = $settings;
        $this->indexer  = $indexer;
        $this->markup   = $markup;

        add_action('rest_api_init', [$this, 'register_routes']);
    }

    public function register_routes(): void {
        register_rest_route(self::REST_NAMESPACE, '/status', [
            'methods'             => WP_REST_Server::READABLE,
            'callback'            => [$this, 'get_status'],
            'permission_callback' => [$this, 'can_manage'],
        ]);

        register_rest_route(self::REST_NAMESPACE, '/facets', [
            [
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => [$this, 'list_facets'],
                'permission_callback' => [$this, 'can_manage'],
            ],
            [
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => [$this, 'save_facet'],
                'permission_callback' => [$this, 'can_manage'],
            ],
        ]);

        register_rest_route(self::REST_NAMESPACE, '/facets/(?P<slug>[a-z0-9_-]+)', [
            [
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => [$this, 'get_facet'],
                'permission_callback' => [$this, 'can_manage'],
            ],
            [
                'methods'             => WP_REST_Server::EDITABLE,
                'callback'            => [$this, 'save_facet'],
                'permission_callback' => [$this, 'can_manage'],
            ],
            [
                'methods'             => WP_REST_Server::DELETABLE,
                'callback'            => [$this, 'delete_facet'],
                'permission_callback' => [$this, 'can_manage'],
            ],
        ]);

        register_rest_route(self::REST_NAMESPACE, '/sources', [
            'methods'             => WP_REST_Server::READABLE,
            'callback'            => [$this, 'list_sources'],
            'permission_callback' => [$this, 'can_manage'],
        ]);

        register_rest_route(self::REST_NAMESPACE, '/settings', [
            [
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => [$this, 'get_settings'],
                'permission_callback' => [$this, 'can_manage'],
            ],
            [
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => [$this, 'save_settings'],
                'permission_callback' => [$this, 'can_manage'],
            ],
        ]);

        register_rest_route(self::REST_NAMESPACE, '/reindex', [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'reindex'],
            'permission_callback' => [$this, 'can_manage'],
            'args'                => [
                'reset' => ['type' => 'boolean', 'default' => true],
                'complete' => ['type' => 'boolean', 'default' => true],
                'offset' => ['type' => 'integer', 'default' => 0, 'sanitize_callback' => 'absint'],
                'limit' => ['type' => 'integer', 'default' => 50, 'sanitize_callback' => 'absint'],
                'time_budget' => ['type' => 'integer', 'default' => 20, 'sanitize_callback' => 'absint'],
            ],
        ]);

        register_rest_route(self::REST_NAMESPACE, '/markup', [
            'methods'             => WP_REST_Server::READABLE,
            'callback'            => [$this, 'get_markup'],
            'permission_callback' => [$this, 'can_manage'],
            'args'                => [
                'post_type' => ['type' => 'string', 'required' => false, 'sanitize_callback' => 'sanitize_key'],
                'template' => ['type' => 'string', 'required' => false, 'sanitize_callback' => 'sanitize_text_field'],
                'per_page' => ['type' => 'integer', 'required' => false, 'sanitize_callback' => 'absint'],
                'facets' => ['type' => 'string', 'required' => false, 'sanitize_callback' => 'sanitize_text_field'],
            ],
        ]);
    }

    public function can_manage(): bool {
        return current_user_can('manage_options');
    }

    public function get_status(): WP_REST_Response {
        return new WP_REST_Response($this->status_payload(), 200);
    }

    public function list_facets(): WP_REST_Response {
        $facets = [];
        foreach ($this->settings->get_facets() as $facet) {
            $facets[] = $this->settings->export_facet($facet);
        }

        return new WP_REST_Response(['facets' => $facets], 200);
    }

    public function get_facet(WP_REST_Request $request) {
        $facet = $this->settings->get_facet(sanitize_key((string) $request['slug']));
        if (!$facet) {
            return new WP_Error('facet_not_found', __('Фасет не найден.', 'custom-facet-filter'), ['status' => 404]);
        }

        return new WP_REST_Response(['facet' => $this->settings->export_facet($facet)], 200);
    }

    public function save_facet(WP_REST_Request $request) {
        $data = $request->get_json_params();
        if (!is_array($data) || !$data) {
            $data = $request->get_params();
        }

        $route_slug = sanitize_key((string) $request->get_param('slug'));
        if ($route_slug !== '') {
            $data['slug'] = $route_slug;
        }

        $saved = $this->settings->upsert_facet(is_array($data) ? $data : []);
        if (is_wp_error($saved)) {
            $saved->add_data(['status' => 400]);
            return $saved;
        }

        return new WP_REST_Response([
            'saved' => true,
            'facet' => $saved,
            'reindex_required' => true,
        ], 200);
    }

    public function delete_facet(WP_REST_Request $request) {
        $slug = sanitize_key((string) $request['slug']);
        if (!$this->settings->delete_facet($slug)) {
            return new WP_Error('facet_not_found', __('Фасет не найден.', 'custom-facet-filter'), ['status' => 404]);
        }

        return new WP_REST_Response(['deleted' => true, 'slug' => $slug], 200);
    }

    public function list_sources(): WP_REST_Response {
        return new WP_REST_Response($this->sources_payload(), 200);
    }

    public function get_settings(): WP_REST_Response {
        return new WP_REST_Response($this->settings_payload(), 200);
    }

    public function save_settings(WP_REST_Request $request) {
        $engine = sanitize_key((string) ($request->get_param('engine') ?: $request->get_param('render_engine') ?: ''));
        if (!in_array($engine, ['twig', 'php'], true)) {
            return new WP_Error('invalid_engine', __('Укажите engine: twig или php.', 'custom-facet-filter'), ['status' => 400]);
        }

        $this->settings->save_render_settings($engine);
        return new WP_REST_Response($this->settings_payload(), 200);
    }

    public function reindex(WP_REST_Request $request): WP_REST_Response {
        return new WP_REST_Response($this->indexer->reindex([
            'reset' => $request->get_param('reset'),
            'complete' => $request->get_param('complete'),
            'offset' => $request->get_param('offset'),
            'limit' => $request->get_param('limit'),
            'time_budget' => $request->get_param('time_budget'),
        ]), 200);
    }

    public function get_markup(WP_REST_Request $request): WP_REST_Response {
        return new WP_REST_Response($this->markup->get_catalog([
            'post_type' => $request->get_param('post_type'),
            'template' => $request->get_param('template'),
            'per_page' => $request->get_param('per_page'),
            'facets' => $request->get_param('facets'),
        ]), 200);
    }

    /**
     * @return array<string, mixed>
     */
    public function status_payload(): array {
        return [
            'version' => CFF_VERSION,
            'index' => $this->db->get_stats(),
            'indexable_posts' => $this->indexer->count_indexable_posts(),
            'facets_count' => count($this->settings->get_facets()),
            'settings' => $this->settings->get_render_settings(),
            'endpoints' => [
                'filter' => rest_url(self::REST_NAMESPACE . '/filter'),
                'render' => rest_url(self::REST_NAMESPACE . '/render'),
                'status' => rest_url(self::REST_NAMESPACE . '/status'),
                'facets' => rest_url(self::REST_NAMESPACE . '/facets'),
                'sources' => rest_url(self::REST_NAMESPACE . '/sources'),
                'settings' => rest_url(self::REST_NAMESPACE . '/settings'),
                'reindex' => rest_url(self::REST_NAMESPACE . '/reindex'),
                'markup' => rest_url(self::REST_NAMESPACE . '/markup'),
                'abilities' => rest_url('wp-abilities/v1/abilities'),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function sources_payload(): array {
        $sources = $this->settings->get_available_sources();
        return [
            'taxonomies' => $sources['taxonomies'],
            'acf_fields' => $this->settings->get_acf_field_groups(),
            'woocommerce_fields' => $this->settings->get_woocommerce_fields(),
            'source_format' => [
                'taxonomy' => 'tax:{taxonomy}',
                'meta' => 'meta:{meta_key}',
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function settings_payload(): array {
        return [
            'render' => $this->settings->get_render_settings(),
            'index' => $this->db->get_stats(),
        ];
    }
}
