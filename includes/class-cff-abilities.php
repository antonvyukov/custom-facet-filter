<?php
defined('ABSPATH') || exit;

/**
 * WordPress Abilities for MCP clients and the Abilities REST API.
 */
class CFF_Abilities {

    public const CATEGORY = 'custom-facet-filter';

    private CFF_Settings $settings;
    private CFF_Indexer $indexer;
    private CFF_Markup $markup;
    private CFF_Admin_REST $admin_rest;

    public function __construct(CFF_Settings $settings, CFF_Indexer $indexer, CFF_Markup $markup, CFF_Admin_REST $admin_rest) {
        $this->settings   = $settings;
        $this->indexer    = $indexer;
        $this->markup     = $markup;
        $this->admin_rest = $admin_rest;

        if (!function_exists('wp_register_ability')) {
            return;
        }

        add_action('wp_abilities_api_categories_init', [$this, 'register_category']);
        add_action('wp_abilities_api_init', [$this, 'register_abilities']);
    }

    public function register_category(): void {
        if (!function_exists('wp_register_ability_category')) {
            return;
        }

        if (function_exists('wp_has_ability_category') && wp_has_ability_category(self::CATEGORY)) {
            return;
        }

        wp_register_ability_category(self::CATEGORY, [
            'label'       => __('Custom Facet Filter', 'custom-facet-filter'),
            'description' => __('Настройка фасетов, переиндексация и атрибуты HTML-разметки фильтра.', 'custom-facet-filter'),
        ]);
    }

    public function register_abilities(): void {
        $empty = $this->object_schema();
        $slug = [
            'type' => 'string',
            'minLength' => 1,
            'description' => 'Facet slug, for example price or tip-obekta.',
        ];

        $this->register(
            'custom-facet-filter/get-status',
            'Get filter status',
            'Return plugin version, index statistics, render engine, and REST endpoints.',
            $empty,
            fn() => $this->admin_rest->status_payload(),
            true
        );

        $this->register(
            'custom-facet-filter/list-facets',
            'List facets',
            'List configured facets with slug, source, UI type, URL parameter, and sort options.',
            $empty,
            function () {
                $facets = [];
                foreach ($this->settings->get_facets() as $facet) {
                    $facets[] = $this->settings->export_facet($facet);
                }
                return ['facets' => $facets];
            },
            true
        );

        $this->register(
            'custom-facet-filter/get-facet',
            'Get facet',
            'Get one configured facet by slug.',
            $this->object_schema(['slug' => $slug], ['slug']),
            function (array $input) {
                $facet = $this->settings->get_facet(sanitize_key((string) ($input['slug'] ?? '')));
                if (!$facet) {
                    return new WP_Error('facet_not_found', __('Фасет не найден.', 'custom-facet-filter'), ['status' => 404]);
                }
                return ['facet' => $this->settings->export_facet($facet)];
            },
            true
        );

        $this->register(
            'custom-facet-filter/save-facet',
            'Save facet',
            'Create a facet or update an existing one. Omitted fields stay unchanged. After changing source or UI type, run reindex.',
            $this->object_schema([
                'label' => ['type' => 'string', 'description' => 'Human-readable facet label.'],
                'slug' => ['type' => 'string', 'description' => 'Unique facet slug used in HTML as data-cff-options.'],
                'source' => ['type' => 'string', 'description' => 'Data source: tax:{taxonomy} or meta:{meta_key}. Ignored for sort facets.'],
                'ui_type' => ['type' => 'string', 'enum' => ['checkbox', 'radio', 'select', 'slider', 'sort']],
                'operator' => ['type' => 'string', 'enum' => ['and', 'or'], 'description' => 'Used only by checkbox facets.'],
                'all_label' => ['type' => 'string', 'description' => 'Empty-value label for radio and select facets.'],
                'values' => ['type' => 'array', 'items' => ['type' => 'string']],
                'sort_options' => [
                    'type' => 'array',
                    'description' => 'Sort choices. Each item has field (post_date, post_title, or meta:key), direction ASC|DESC, and optional label.',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'field' => ['type' => 'string'],
                            'direction' => ['type' => 'string', 'enum' => ['ASC', 'DESC']],
                            'label' => ['type' => 'string'],
                        ],
                    ],
                ],
            ]),
            function (array $input) {
                $saved = $this->settings->upsert_facet($input);
                if (is_wp_error($saved)) {
                    return $saved;
                }
                return [
                    'saved' => true,
                    'facet' => $saved,
                    'reindex_required' => true,
                ];
            },
            false,
            false,
            true
        );

        $this->register(
            'custom-facet-filter/delete-facet',
            'Delete facet',
            'Delete a facet by slug and remove its index rows.',
            $this->object_schema(['slug' => $slug], ['slug']),
            function (array $input) {
                $facet_slug = sanitize_key((string) ($input['slug'] ?? ''));
                if (!$this->settings->delete_facet($facet_slug)) {
                    return new WP_Error('facet_not_found', __('Фасет не найден.', 'custom-facet-filter'), ['status' => 404]);
                }
                return ['deleted' => true, 'slug' => $facet_slug];
            },
            false,
            true,
            true
        );

        $this->register(
            'custom-facet-filter/list-sources',
            'List facet sources',
            'List taxonomies, ACF fields, and WooCommerce fields that can be used as facet sources.',
            $empty,
            fn() => $this->admin_rest->sources_payload(),
            true
        );

        $this->register(
            'custom-facet-filter/get-settings',
            'Get filter settings',
            'Return the global template engine and index statistics.',
            $empty,
            fn() => $this->admin_rest->settings_payload(),
            true
        );

        $this->register(
            'custom-facet-filter/save-settings',
            'Save filter settings',
            'Set the global template engine to twig or php.',
            $this->object_schema([
                'engine' => ['type' => 'string', 'enum' => ['twig', 'php'], 'description' => 'Template engine for data-cff-results.'],
            ], ['engine']),
            function (array $input) {
                $engine = sanitize_key((string) ($input['engine'] ?? ''));
                if (!in_array($engine, ['twig', 'php'], true)) {
                    return new WP_Error('invalid_engine', __('Укажите engine: twig или php.', 'custom-facet-filter'), ['status' => 400]);
                }
                $this->settings->save_render_settings($engine);
                return $this->admin_rest->settings_payload();
            },
            false,
            false,
            true
        );

        $this->register(
            'custom-facet-filter/reindex',
            'Reindex facets',
            'Rebuild the facet index. By default truncates the table and processes posts until finished or the time budget ends. Resume with reset=false and the returned next_offset.',
            $this->object_schema([
                'reset' => ['type' => 'boolean', 'description' => 'Truncate the index before processing. Default true when offset is 0.'],
                'complete' => ['type' => 'boolean', 'description' => 'Keep processing batches until finished or time_budget is reached. Default true.'],
                'offset' => ['type' => 'integer', 'minimum' => 0],
                'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 200],
                'time_budget' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Seconds to spend when complete is true. Default 20.'],
            ]),
            fn(array $input) => $this->indexer->reindex($input),
            false,
            true,
            false
        );

        $this->register(
            'custom-facet-filter/get-markup',
            'Get filter markup',
            'Return data-cff-* attributes, current facet slugs, URL parameters, and HTML snippets for connecting the filter to a theme.',
            $this->object_schema([
                'post_type' => ['type' => 'string', 'description' => 'Post type for the root data-cff-post-type attribute. Default product.'],
                'template' => ['type' => 'string', 'description' => 'Value for data-cff-results. Defaults to the current render engine.'],
                'per_page' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100],
                'facets' => ['type' => 'string', 'description' => 'Optional comma-separated facet slugs to include in the snippet.'],
            ]),
            fn(array $input) => $this->markup->get_catalog($input),
            true
        );
    }

    /**
     * @param array<string, mixed> $schema Input schema.
     * @param callable(array<string, mixed>): mixed $execute Execute callback.
     */
    private function register(
        string $name,
        string $label,
        string $description,
        array $schema,
        callable $execute,
        bool $readonly,
        bool $destructive = false,
        bool $idempotent = false
    ): void {
        wp_register_ability($name, [
            'label' => $label,
            'description' => $description,
            'category' => self::CATEGORY,
            'input_schema' => $schema,
            'output_schema' => [
                'type' => 'object',
                'additionalProperties' => true,
            ],
            'required_capabilities' => ['manage_options'],
            'permission_callback' => static function () {
                return current_user_can('manage_options');
            },
            'execute_callback' => static function ($input = null) use ($execute) {
                return $execute(is_array($input) ? $input : []);
            },
            'meta' => [
                'public' => true,
                'show_in_rest' => true,
                'mcp' => [
                    'public' => true,
                    'type' => 'tool',
                ],
                'annotations' => [
                    'readonly' => $readonly,
                    'destructive' => $destructive,
                    'idempotent' => $idempotent || $readonly,
                ],
            ],
        ]);
    }

    /**
     * @param array<string, mixed> $properties Schema properties.
     * @param string[] $required Required keys.
     * @return array<string, mixed>
     */
    private function object_schema(array $properties = [], array $required = []): array {
        $schema = [
            'type' => 'object',
            'properties' => $properties === [] ? new stdClass() : $properties,
            'additionalProperties' => $properties === [],
        ];

        if ($properties === []) {
            $schema['default'] = [];
        }

        if ($required !== []) {
            $schema['required'] = $required;
        }

        return $schema;
    }
}
