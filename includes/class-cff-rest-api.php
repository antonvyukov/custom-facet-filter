<?php
defined('ABSPATH') || exit;

/**
 * REST API Controller for Custom Facet Filter
 * Handles POST /wp-json/custom-facets/v1/filter
 */
class CFF_REST_API {

    public const REST_NAMESPACE = 'custom-facets/v1';
    public const REST_ROUTE     = '/filter';

    private CFF_DB $db;
    private CFF_Settings $settings;

    public function __construct(CFF_DB $db, CFF_Settings $settings) {
        $this->db       = $db;
        $this->settings = $settings;

        add_action('rest_api_init', [$this, 'register_routes']);
    }

    public function register_routes(): void {
        register_rest_route(self::REST_NAMESPACE, self::REST_ROUTE, [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'handle_filter_request'],
            'permission_callback' => '__return_true',
            'args'                => [
                'post_type' => [
                    'description'       => __('Post type or types to filter against.', 'custom-facet-filter'),
                    'type'              => ['string', 'array'],
                    'required'          => false,
                    'default'           => 'any',
                    'sanitize_callback' => [$this, 'sanitize_post_type'],
                ],
                'active_filters' => [
                    'description'       => __('Object of active facet filters.', 'custom-facet-filter'),
                    'type'              => 'object',
                    'required'          => false,
                    'default'           => [],
                    'validate_callback' => [$this, 'validate_active_filters'],
                    'sanitize_callback' => [$this, 'sanitize_active_filters'],
                ],
                'page' => ['type' => 'integer', 'default' => 1, 'sanitize_callback' => 'absint'],
                'per_page' => ['type' => 'integer', 'default' => 12, 'sanitize_callback' => 'absint'],
                'template' => ['type' => 'string', 'required' => false],
                'page_url' => ['type' => 'string', 'required' => false],
            ],
        ]);

        register_rest_route(self::REST_NAMESPACE, '/render', [
            'methods' => WP_REST_Server::CREATABLE,
            'callback' => [$this, 'render_results'],
            'permission_callback' => '__return_true',
            'args' => [
                'total_pages' => ['type' => 'integer', 'required' => false, 'sanitize_callback' => 'absint'],
                'page_url' => ['type' => 'string', 'required' => false],
                'post_type' => ['type' => 'string', 'required' => true, 'sanitize_callback' => 'sanitize_key'],
                'ids' => ['type' => 'array', 'required' => false, 'default' => []],
                'template' => ['type' => 'string', 'required' => false],
                'page' => ['type' => 'integer', 'required' => false, 'sanitize_callback' => 'absint'],
            ],
        ]);
    }

    public function render_results(WP_REST_Request $request): WP_REST_Response {
        $ids = array_slice(array_values(array_unique(array_filter(array_map('absint', (array) $request->get_param('ids'))))), 0, 100);
        $post_type = sanitize_key($request->get_param('post_type') ?: 'product');
        if (!post_type_exists($post_type) || !is_post_type_viewable($post_type)) {
            return new WP_REST_Response(['message' => __('Invalid post type.', 'custom-facet-filter')], 400);
        }

        $page = max(1, absint($request->get_param('page')));
        $total_pages = max(0, absint($request->get_param('total_pages')));
        try {
            $html = $this->render_template($ids, (string) $request->get_param('template'), $post_type);
        } catch (InvalidArgumentException $error) {
            return new WP_REST_Response(['message' => $error->getMessage()], 400);
        } catch (RuntimeException $error) {
            return new WP_REST_Response(['message' => $error->getMessage()], 500);
        }

        return new WP_REST_Response([
            'html' => $html,
            'pagination_html' => $total_pages > 1 ? $this->pagination_html(
                ['page' => $page, 'total_pages' => $total_pages],
                (string) $request->get_param('page_url'),
                $this->sanitize_active_filters($request->get_param('active_filters'))
            ) : '',
        ]);
    }

    public function render_catalog(array $filters, $post_type, int $page, int $per_page, string $template, string $page_url = ''): array {
        $result = $this->get_filter_results($filters, $post_type, $page, $per_page);
        $ids = $result['data']['matched_post_ids'];
        $result['data']['html'] = $this->render_template($ids, $template, $post_type);
        $result['data']['pagination_html'] = $this->pagination_html($result['data'], $page_url, $filters);
        unset($result['data']['matched_post_ids']);
        return $result;
    }

    public function get_catalog_context(array $filters, string $post_type, int $page, int $per_page, string $template, string $page_url = ''): array {
        return $this->render_catalog($filters, $post_type, $page, $per_page, $template, $page_url)['data'];
    }

    public function get_sort_facets(): array {
        $out = [];
        foreach ($this->settings->get_facets() as $slug => $facet) {
            if (($facet['ui_type'] ?? '') !== 'sort') continue;
            $options = [];
            foreach ($this->settings->get_sort_options($facet) as $option) {
                $options[] = [
                    'value' => $option['field'] . '|' . $option['direction'],
                    'label' => $option['label'] ?? $this->settings->get_sort_option_label($option),
                ];
            }
            $out[$slug] = ['label' => $facet['label'] ?? $slug, 'options' => $options];
        }
        return $out;
    }

    public function pagination_html(array $data, string $page_url = '', array $filters = []): string {
        $pages = (int) ($data['total_pages'] ?? 0);
        $current = (int) ($data['page'] ?? 1);
        if ($pages < 2) return '';
        if ($page_url === '') $page_url = home_url('/');
        $page_url = wp_validate_redirect($page_url, home_url('/'));
        if (wp_parse_url($page_url, PHP_URL_HOST) !== wp_parse_url(home_url('/'), PHP_URL_HOST)) $page_url = home_url('/');
        $existing_args = [];
        wp_parse_str((string) wp_parse_url($page_url, PHP_URL_QUERY), $existing_args);
        $remove_args = ['_paged'];
        foreach (array_keys($existing_args) as $key) {
            if (str_starts_with($key, '_') && in_array(substr($key, 1), array_map([$this, 'facet_url_name'], array_keys($this->settings->get_facets())), true)) $remove_args[] = $key;
        }
        $base = remove_query_arg($remove_args, $page_url);
        $base = add_query_arg($this->compact_filter_query_args($filters), $base);
        $base = add_query_arg('_paged', 999999999, $base);
        $links = paginate_links([
            'base' => str_replace('999999999', '%#%', esc_url($base)),
            'format' => '',
            'current' => $current,
            'total' => $pages,
            'type' => 'list',
            'prev_text' => __('Назад', 'custom-facet-filter'),
            'next_text' => __('Вперёд', 'custom-facet-filter'),
        ]);
        return '<nav data-cff-pagination aria-label="' . esc_attr__('Страницы результатов', 'custom-facet-filter') . '">' . $links . '</nav>';
    }

    /**
     * Convert filter state into FacetWP-style query variables.
     */
    private function compact_filter_query_args(array $filters): array {
        $args = [];
        foreach ($this->sanitize_active_filters($filters) as $slug => $values) {
            if (is_array($values) && (isset($values['min']) || isset($values['max']))) {
                $args['_' . $this->facet_url_name($slug)] = ($values['min'] ?? '') . ',' . ($values['max'] ?? '');
                continue;
            }
            $args['_' . $this->facet_url_name($slug)] = implode(',', array_map([$this, 'facetwp_url_value'], (array) $values));
        }
        return $args;
    }

    private function facetwp_url_value(string $value): string {
        // Values already encoded as FacetWP MD5s must survive pagination URL
        // generation unchanged; otherwise a hash is hashed for a second time.
        if (preg_match('/^[a-f0-9]{32}$/i', $value)) return $value;
        return preg_match('/^[a-z0-9_-]+$/i', $value) ? $value : md5($value);
    }

    private function facet_url_name(string $slug): string {
        return strtolower(str_replace('-', '_', $slug));
    }

    public function request_filters(): array {
        $filters = [];
        $query = wp_unslash($_GET);
        foreach ($this->settings->get_facets() as $slug => $facet) {
            $key = '_' . $this->facet_url_name($slug);
            if (!isset($query[$key]) || !is_scalar($query[$key])) continue;
            $value = (string) $query[$key];
            if (($facet['ui_type'] ?? '') === 'slider') {
                [$min, $max] = array_pad(explode(',', $value, 2), 2, '');
                $filters[$slug] = [
                    'min' => $min !== '' && is_numeric($min) ? (float) $min : null,
                    'max' => $max !== '' && is_numeric($max) ? (float) $max : null,
                ];
            } else {
                $filters[$slug] = $value === '' ? [] : explode(',', sanitize_text_field($value));
            }
        }
        return $this->sanitize_active_filters($filters);
    }

    public function sanitize_post_type($value) {
        if (is_array($value)) {
            return array_map('sanitize_key', $value);
        }
        $val = sanitize_key($value);
        return empty($val) ? 'any' : $val;
    }

    public function validate_active_filters($param, $request, $key): bool {
        return is_array($param);
    }

    public function sanitize_active_filters($filters) {
        if (!is_array($filters)) return [];

        $clean = [];
        foreach ($filters as $facet_key => $values) {
            $facet_key = sanitize_key($facet_key);

            if (is_array($values)) {
                if (isset($values['min']) || isset($values['max'])) {
                    $clean[$facet_key] = [
                        'min' => isset($values['min']) && is_numeric($values['min']) ? (float) $values['min'] : null,
                        'max' => isset($values['max']) && is_numeric($values['max']) ? (float) $values['max'] : null,
                    ];
                } else {
                    $clean[$facet_key] = array_values(array_filter(array_map(function($value) use ($facet_key) {
                        $value = sanitize_text_field($value);
                        return preg_match('/^[a-f0-9]{32}$/i', $value) ? $this->resolve_facetwp_hash($facet_key, $value) : $value;
                    }, $values), function($v) {
                        return $v !== '';
                    }));
                }
            } elseif (is_scalar($values) && (string) $values !== '') {
                $value = sanitize_text_field((string) $values);
                $clean[$facet_key] = [preg_match('/^[a-f0-9]{32}$/i', $value) ? $this->resolve_facetwp_hash($facet_key, $value) : $value];
            }
        }

        return $clean;
    }

    private function resolve_facetwp_hash(string $facet_slug, string $hash): string {
        $facet = $this->settings->get_facet($facet_slug);
        if (($facet['ui_type'] ?? '') === 'sort') {
            foreach ($this->settings->get_sort_options($facet) as $option) {
                $value = $option['field'] . '|' . $option['direction'];
                if (hash_equals(md5($value), strtolower($hash))) return $value;
            }
        }

        global $wpdb;
        $table = $this->db->get_table_name();
        $value = $wpdb->get_var($wpdb->prepare(
            "SELECT facet_value FROM {$table} WHERE facet_name = %s AND MD5(facet_value) = %s LIMIT 1",
            $facet_slug,
            strtolower($hash)
        ));
        return $value !== null ? (string) $value : $hash;
    }

    public function ensure_facet(array $data): bool {
        $slug = sanitize_key($data['slug'] ?? '');
        if ($slug === '') return false;
        $facets = $this->settings->get_facets();
        if (isset($facets[$slug])) return false;
        return $this->settings->save_facet($data) === true;
    }

    public function compact_filter_args(array $filters): array {
        return $this->compact_filter_query_args($filters);
    }

    public function handle_filter_request(WP_REST_Request $request): WP_REST_Response {
        $post_type      = $request->get_param('post_type');
        $post_type      = $this->sanitize_post_type($post_type ?: 'product');
        $active_filters = $this->sanitize_active_filters($request->get_param('active_filters'));
        $page = max(1, absint($request->get_param('page')));
        $per_page = min(100, max(1, absint($request->get_param('per_page') ?: 12)));

        if (is_array($post_type)) {
            foreach ($post_type as $type) if (!post_type_exists($type) || !is_post_type_viewable($type)) return new WP_REST_Response(['success' => false, 'error' => __('Invalid post type.', 'custom-facet-filter')], 400);
        } elseif ($post_type !== 'any' && (!post_type_exists($post_type) || !is_post_type_viewable($post_type))) {
            return new WP_REST_Response(['success' => false, 'error' => __('Invalid post type.', 'custom-facet-filter')], 400);
        }

        try {
            $result = $this->get_filter_results($active_filters, $post_type, $page, $per_page);
            $result['data']['active_filters'] = $active_filters;
            return new WP_REST_Response($result, 200);

        } catch (Throwable $e) {
            if (defined('WP_DEBUG') && WP_DEBUG) {
                error_log('[Custom Facet Filter Error] ' . $e->getMessage());
            }

        return new WP_REST_Response([
            'success' => false,
                'error'   => __('An error occurred while filtering facets.', 'custom-facet-filter'),
                'details' => (defined('WP_DEBUG') && WP_DEBUG) ? $e->getMessage() : null,
            ], 500);
        }
    }

    public function get_filter_results(array $active_filters, $post_type = 'any', int $page = 1, int $per_page = 12): array {
        $sort = $this->get_sort($active_filters);
        $facet_selection = $active_filters;
        foreach ($this->settings->get_facets() as $slug => $facet) {
            if (($facet['ui_type'] ?? '') === 'sort') unset($active_filters[$slug]);
        }
        // Change the namespace so cached responses from the previous facet
        // option query (which was not scoped by post type) are not reused.
        $cache_key = 'cff_filter_v2_' . md5(wp_json_encode([
            CFF_VERSION,
            $post_type,
            $facet_selection,
            $page,
            $per_page,
            $this->settings->get_facets(),
            $this->settings->get_cache_generation(),
        ]));
        $cached_response = get_transient($cache_key);
        if ($cached_response !== false && is_array($cached_response)) {
            return $cached_response;
        }

        $total_found = 0;
        $matched_post_ids = $this->query_matched_post_ids($active_filters, $post_type, $page, $per_page, $sort, $total_found);
        $total_pages = (int) ceil($total_found / $per_page);
        $page = min($page, max(1, $total_pages));
        $response = [
            'success' => true,
            'data' => [
                'matched_post_ids' => array_values($matched_post_ids),
                'total_found' => $total_found,
                'page' => $page,
                'per_page' => $per_page,
                'total_pages' => $total_pages,
                'has_more' => $page < $total_pages,
                'facets_data' => $this->compute_smart_counts($active_filters, $post_type),
                'facets_config' => array_map(fn($facet) => [
                    'label' => $facet['label'] ?? '',
                    'ui_type' => $facet['ui_type'] ?? 'checkbox',
                    'source' => $facet['source'] ?? '',
                    'operator' => $facet['operator'] ?? 'or',
                    'all_label' => !empty($facet['all_label']) ? $facet['all_label'] : 'Все',
                    'values' => $facet['values'] ?? [],
                    'sort_options' => $this->settings->get_sort_options($facet),
                ], $this->settings->get_facets()),
            ],
        ];
        set_transient($cache_key, $response, 10 * MINUTE_IN_SECONDS);
        return $response;
    }

    public function query_matched_post_ids(array $filters, $post_type = 'any', int $page = 1, int $per_page = 0, ?array $sort = null, ?int &$total_found = null): array {
        global $wpdb;
        $sql = $this->matched_ids_sql($filters, $post_type);
        $sort_join = '';
        $sort_match = [];
        if ($sort && preg_match('/^meta:([a-zA-Z0-9_-]+)$/', $sort['field'], $sort_match)) {
            $sort_join = $wpdb->prepare(
                " LEFT JOIN (SELECT post_id, MAX(CASE WHEN TRIM(meta_value) REGEXP '^-?[0-9]+(\\\\.[0-9]+)?$' THEN CAST(meta_value AS DECIMAL(20,6)) ELSE NULL END) AS meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s GROUP BY post_id) AS cff_sort_meta ON cff_sort_meta.post_id = p.ID",
                $sort_match[1]
            );
            $sql .= $sort_join;
        }
        $matched_sql = $this->matched_ids_sql($filters, $post_type);
        $total_found = (int) $wpdb->get_var("SELECT COUNT(*) FROM ({$matched_sql}) AS matching_posts");
        if ($sort && $sort['field'] === 'post_date') {
            $sql .= ' ORDER BY p.post_date ' . $sort['direction'] . ', p.ID DESC';
        } elseif ($sort && $sort['field'] === 'post_title') {
            $sql .= ' ORDER BY p.post_title ' . $sort['direction'] . ', p.ID DESC';
        } elseif ($sort && $sort_match) {
            $sql .= ' ORDER BY cff_sort_meta.meta_value ' . $sort['direction'] . ', p.ID DESC';
        } else {
            $sql .= ' ORDER BY p.post_date DESC, p.ID DESC';
        }
        if ($per_page > 0) {
            $page = min($page, max(1, (int) ceil($total_found / $per_page)));
            $sql .= $wpdb->prepare(' LIMIT %d OFFSET %d', $per_page, ($page - 1) * $per_page);
        }
        return array_map('intval', (array) $wpdb->get_col($sql));
    }

    private function matched_ids_sql(array $filters, $post_type): string {
        global $wpdb;
        $table = $this->db->get_table_name();
        $registered_facets = $this->settings->get_facets();

        $types = [];
        if ($post_type !== 'any') {
            $types = is_array($post_type) ? array_values(array_filter($post_type)) : [$post_type];
        }

        if (!empty($types)) {
            $type_placeholders = implode(', ', array_fill(0, count($types), '%s'));
            $base_post_sql = $wpdb->prepare(
                "SELECT ID, post_date, post_title FROM {$wpdb->posts} WHERE post_status = %s AND post_type IN ({$type_placeholders})",
                'publish',
                ...$types
            );
        } else {
            $base_post_sql = $wpdb->prepare("SELECT ID, post_date, post_title FROM {$wpdb->posts} WHERE post_status = %s", 'publish');
        }

        $facet_subqueries = [];

        foreach ($filters as $facet_slug => $filter_val) {
            $config = $registered_facets[$facet_slug] ?? null;
            if (!$config) continue;
            if (($config['ui_type'] ?? '') === 'sort') continue;

            $ui_type  = $config['ui_type'] ?? 'checkbox';
            $operator = strtolower($config['operator'] ?? 'or');

            if ($ui_type === 'slider' && is_array($filter_val) && (isset($filter_val['min']) || isset($filter_val['max']))) {
                $min = $filter_val['min'] ?? null;
                $max = $filter_val['max'] ?? null;

                if ($min !== null && $max !== null) {
                    $facet_subqueries[] = $wpdb->prepare(
                        "SELECT post_id FROM {$table} WHERE facet_name = %s AND CAST(facet_value AS DECIMAL(12,4)) BETWEEN %f AND %f",
                        $facet_slug, $min, $max
                    );
                } elseif ($min !== null) {
                    $facet_subqueries[] = $wpdb->prepare(
                        "SELECT post_id FROM {$table} WHERE facet_name = %s AND CAST(facet_value AS DECIMAL(12,4)) >= %f",
                        $facet_slug, $min
                    );
                } elseif ($max !== null) {
                    $facet_subqueries[] = $wpdb->prepare(
                        "SELECT post_id FROM {$table} WHERE facet_name = %s AND CAST(facet_value AS DECIMAL(12,4)) <= %f",
                        $facet_slug, $max
                    );
                }
                continue;
            }

            $selected_values = is_array($filter_val) ? $filter_val : [$filter_val];
            $selected_values = array_values(array_filter($selected_values, function($v) {
                return $v !== null && $v !== '';
            }));

            if (empty($selected_values)) continue;

            $val_count = count($selected_values);
            $placeholders = implode(', ', array_fill(0, $val_count, '%s'));

            if ($operator === 'and' && $ui_type === 'checkbox') {
                $params = array_merge([$facet_slug], $selected_values, [$val_count]);
                $facet_subqueries[] = $wpdb->prepare(
                    "SELECT post_id FROM {$table} WHERE facet_name = %s AND facet_value IN ({$placeholders}) GROUP BY post_id HAVING COUNT(DISTINCT facet_value) = %d",
                    ...$params
                );
            } else {
                $params = array_merge([$facet_slug], $selected_values);
                $facet_subqueries[] = $wpdb->prepare(
                    "SELECT DISTINCT post_id FROM {$table} WHERE facet_name = %s AND facet_value IN ({$placeholders})",
                    ...$params
                );
            }
        }

        $sql = "SELECT DISTINCT p.ID, p.post_date, p.post_title FROM ({$base_post_sql}) AS p";
        foreach ($facet_subqueries as $index => $subquery) {
            $alias = "f{$index}";
            $sql .= " INNER JOIN ({$subquery}) AS {$alias} ON p.ID = {$alias}.post_id";
        }
        return $sql;
    }

    private function get_sort(array $filters): ?array {
        foreach ($this->settings->get_facets() as $slug => $facet) {
            if (($facet['ui_type'] ?? '') !== 'sort' || empty($filters[$slug])) continue;
            $selected = is_array($filters[$slug]) ? (string) reset($filters[$slug]) : (string) $filters[$slug];
            if (preg_match('/^(post_date|post_title|meta:[a-zA-Z0-9_-]+)\|(ASC|DESC)$/', $selected, $matches)) {
                foreach ($this->settings->get_sort_options($facet) as $option) {
                    if ($option['field'] === $matches[1] && $option['direction'] === $matches[2]) {
                        return ['field' => $matches[1], 'direction' => $matches[2]];
                    }
                }
            }

            $legacy_field = substr((string) ($facet['source'] ?? ''), 5);
            if (in_array($legacy_field, ['post_date', 'post_title'], true) || preg_match('/^meta:[a-zA-Z0-9_-]+$/', $legacy_field)) {
                $legacy_direction = strtoupper($selected);
                if (in_array($legacy_direction, ['ASC', 'DESC'], true)) {
                    foreach ($this->settings->get_sort_options($facet) as $option) {
                        if ($option['field'] === $legacy_field && $option['direction'] === $legacy_direction) {
                            return ['field' => $legacy_field, 'direction' => $legacy_direction];
                        }
                    }
                }
            }
        }
        return null;
    }

    private function render_template(array $ids, string $template, $post_type): string {
        $render_settings = $this->settings->get_render_settings();
        $engine = $render_settings['engine'];
        $post_type = is_array($post_type) ? array_map('sanitize_key', $post_type) : sanitize_key($post_type ?: 'product');
        foreach ((array) $post_type as $type) {
            if (!post_type_exists($type) || !is_post_type_viewable($type)) {
                throw new InvalidArgumentException(__('Invalid post type.', 'custom-facet-filter'));
            }
        }
        $query = new WP_Query([
            'post_type' => $post_type,
            'post__in' => $ids ?: [0],
            'orderby' => 'post__in',
            'posts_per_page' => max(1, count($ids)),
            'no_found_rows' => true,
            'post_status' => 'publish',
            'ignore_sticky_posts' => true,
        ]);
        $posts = $query->posts;
        if ($engine === 'php') {
            $theme_dir = realpath(get_stylesheet_directory());
            $relative_path = trim(wp_normalize_path($template));
            if (!$theme_dir || $relative_path === '' || str_starts_with($relative_path, '/') || preg_match('/^[a-zA-Z]:\//', $relative_path) || preg_match('/(^|\/)\.\.(\/|$)/', $relative_path)) {
                throw new InvalidArgumentException(__('В значении data-cff-results укажите относительный путь к PHP-шаблону внутри активной темы.', 'custom-facet-filter'));
            }
            $file = realpath($theme_dir . DIRECTORY_SEPARATOR . $relative_path);
            if (!$file || !str_starts_with($file, $theme_dir . DIRECTORY_SEPARATOR) || !is_file($file) || strtolower(pathinfo($file, PATHINFO_EXTENSION)) !== 'php') {
                throw new InvalidArgumentException(__('PHP-шаблон из data-cff-results должен находиться внутри активной темы и иметь расширение .php.', 'custom-facet-filter'));
            }

            $post_type = is_array($post_type) ? reset($post_type) : $post_type;
            $empty_message = __('Записи не найдены.', 'custom-facet-filter');
            ob_start();
            try {
                include $file;
                return (string) ob_get_clean();
            } catch (Throwable $error) {
                ob_end_clean();
                throw new RuntimeException(__('Не удалось отобразить PHP-шаблон каталога.', 'custom-facet-filter'), 0, $error);
            } finally {
                wp_reset_postdata();
            }
        }

        $template = sanitize_file_name($template);
        $theme_dir = realpath(get_stylesheet_directory());
        $parts_dir = $theme_dir ? realpath($theme_dir . '/templates/parts') : false;
        $file = $parts_dir ? realpath($parts_dir . DIRECTORY_SEPARATOR . $template) : false;
        if (!$file || !str_starts_with($file, $parts_dir . DIRECTORY_SEPARATOR) || strtolower(pathinfo($file, PATHINFO_EXTENSION)) !== 'twig') {
            throw new InvalidArgumentException(__('В Twig-режиме укажите имя .twig-файла из templates/parts активной темы.', 'custom-facet-filter'));
        }
        if (!class_exists('Timber\\Timber')) {
            throw new RuntimeException(__('Для Twig-режима требуется Timber. Чтобы использовать обычные PHP-шаблоны, выберите PHP в настройках интеграции.', 'custom-facet-filter'));
        }
        $posts = $ids ? \Timber\Timber::get_posts($query) : [];
        return \Timber\Timber::compile('parts/' . $template, [
            'posts' => $posts,
            'post_type' => $post_type,
            'empty_message' => __('Товары не найдены.', 'custom-facet-filter'),
        ]);
    }

    public function compute_smart_counts(array $active_filters, $post_type = 'any'): array {
        global $wpdb;
        $table = $this->db->get_table_name();
        $registered_facets = $this->settings->get_facets();

        $output = [];

        foreach ($registered_facets as $facet_slug => $facet_config) {
            $ui_type = $facet_config['ui_type'] ?? 'checkbox';

            if ($ui_type === 'sort') {
                $output[$facet_slug] = [];
                foreach ($this->settings->get_sort_options($facet_config) as $option) {
                    $value = $option['field'] . '|' . $option['direction'];
                    $output[$facet_slug][$value] = [
                        'label' => $option['label'] ?? $this->settings->get_sort_option_label($option),
                        'count' => 0,
                    ];
                }
                continue;
            }

            $other_filters = $active_filters;
            unset($other_filters[$facet_slug]);

            $candidate_sql = $this->matched_ids_sql($other_filters, $post_type);

            if ($ui_type === 'slider') {
                $bounds = $wpdb->get_row($wpdb->prepare(
                        "SELECT MIN(CAST(i.facet_value AS DECIMAL(12,2))) as min_val, MAX(CAST(i.facet_value AS DECIMAL(12,2))) as max_val FROM {$table} i INNER JOIN ({$candidate_sql}) matching ON matching.ID = i.post_id WHERE i.facet_name = %s",
                        $facet_slug
                    ));

                $output[$facet_slug] = [
                    'min' => $bounds && $bounds->min_val !== null ? (float) $bounds->min_val : 0,
                    'max' => $bounds && $bounds->max_val !== null ? (float) $bounds->max_val : 0,
                ];
                continue;
            }

            // Only show values indexed for published posts of the requested
            // post type(s). The candidate query already applies that scope.
            $facet_posts_sql = $this->matched_ids_sql([], $post_type);
            $all_options_query = $wpdb->prepare(
                "SELECT DISTINCT i.facet_value, i.facet_display_value FROM {$table} AS i INNER JOIN ({$facet_posts_sql}) AS matching ON matching.ID = i.post_id WHERE i.facet_name = %s ORDER BY i.facet_display_value ASC",
                $facet_slug
            );
            $all_options = $wpdb->get_results($all_options_query);

            $facet_counts = [];
            foreach ($all_options as $opt) {
                $facet_counts[$opt->facet_value] = [
                    'label' => $opt->facet_display_value ?: $opt->facet_value,
                    'count' => 0,
                ];
            }

            if (!empty($facet_counts)) {
                $count_query = $wpdb->prepare(
                    "SELECT i.facet_value, COUNT(DISTINCT i.post_id) as total_count FROM {$table} i INNER JOIN ({$candidate_sql}) matching ON matching.ID = i.post_id WHERE i.facet_name = %s GROUP BY i.facet_value",
                    $facet_slug
                );
                $counted_rows = $wpdb->get_results($count_query);

                foreach ($counted_rows as $row) {
                    if (isset($facet_counts[$row->facet_value])) {
                        $facet_counts[$row->facet_value]['count'] = (int) $row->total_count;
                    }
                }
            }

            $output[$facet_slug] = $facet_counts;
        }

        return $output;
    }
}
