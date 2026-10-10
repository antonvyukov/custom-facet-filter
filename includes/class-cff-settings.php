<?php
defined('ABSPATH') || exit;

/**
 * Manages configuration and persistence for custom facets
 */
class CFF_Settings {

    public const OPTION_KEY = 'cff_facets';
    public const RENDER_OPTION_KEY = 'cff_render_settings';

    public function get_render_settings(): array {
        $settings = get_option(self::RENDER_OPTION_KEY, []);
        $settings = is_array($settings) ? $settings : [];

        return [
            'engine' => ($settings['engine'] ?? 'twig') === 'php' ? 'php' : 'twig',
        ];
    }

    public function save_render_settings(string $engine): bool {
        $engine = $engine === 'php' ? 'php' : 'twig';
        update_option(self::RENDER_OPTION_KEY, ['engine' => $engine]);
        return true;
    }

    /**
     * Get all registered facets
     */
    public function get_facets(): array {
        $facets = get_option(self::OPTION_KEY, []);
        return is_array($facets) ? $facets : [];
    }

    /**
     * Get a single facet by slug
     */
    public function get_facet(string $slug): ?array {
        $facets = $this->get_facets();
        return $facets[$slug] ?? null;
    }

    public function get_sort_options(array $facet): array {
        $options = $facet['sort_options'] ?? null;
        if (!is_array($options) || !$options) {
            $options = [
                ['field' => 'post_date', 'direction' => 'ASC'],
                ['field' => 'post_date', 'direction' => 'DESC'],
                ['field' => 'post_title', 'direction' => 'ASC'],
                ['field' => 'post_title', 'direction' => 'DESC'],
            ];
            if (preg_match('/^sort:(meta:[a-zA-Z0-9_-]+)$/', (string) ($facet['source'] ?? ''), $matches)) {
                $options[] = ['field' => $matches[1], 'direction' => 'ASC'];
                $options[] = ['field' => $matches[1], 'direction' => 'DESC'];
            }
        }

        $normalized = [];
        foreach ($options as $option) {
            if (is_string($option) && preg_match('/^(.+)\|(ASC|DESC)$/', $option, $matches)) {
                $option = ['field' => $matches[1], 'direction' => $matches[2]];
            }
            if (!is_array($option)) continue;
            $field = sanitize_text_field((string) ($option['field'] ?? ''));
            $direction = strtoupper((string) ($option['direction'] ?? ''));
            if (!in_array($field, ['post_date', 'post_title'], true) && !preg_match('/^meta:[a-zA-Z0-9_-]+$/', $field)) continue;
            if (!in_array($direction, ['ASC', 'DESC'], true)) continue;
            $label = sanitize_text_field((string) ($option['label'] ?? ''));
            $normalized[] = [
                'field' => $field,
                'direction' => $direction,
                'label' => $label !== '' ? $label : $this->get_sort_option_label(['field' => $field, 'direction' => $direction]),
            ];
        }
        return $normalized;
    }

    public function get_sort_option_label(array $option): string {
        $field = (string) ($option['field'] ?? '');
        $direction = strtoupper((string) ($option['direction'] ?? 'DESC'));
        if ($field === 'post_date') {
            $field_label = __('Дата создания', 'custom-facet-filter');
        } elseif ($field === 'post_title') {
            $field_label = __('Имя записи', 'custom-facet-filter');
        } elseif (str_starts_with($field, 'meta:')) {
            $field_label = sprintf(__('Поле %s', 'custom-facet-filter'), substr($field, 5));
        } else {
            $field_label = '';
        }
        $direction_label = $direction === 'ASC' ? __('по возрастанию', 'custom-facet-filter') : __('по убыванию', 'custom-facet-filter');
        $custom_label = sanitize_text_field((string) ($option['label'] ?? ''));
        return $custom_label !== '' ? $custom_label : trim($field_label . ': ' . $direction_label, ': ');
    }

    /**
     * Save (add or update) a facet
     */
    public function save_facet(array $data) {
        $label = sanitize_text_field($data['label'] ?? '');
        $slug  = sanitize_key($data['slug'] ?? '');

        if (empty($label)) {
            return new WP_Error('empty_label', __('Label cannot be empty.', 'custom-facet-filter'));
        }

        if (empty($slug)) {
            $slug = sanitize_title($label);
        }

        if (empty($slug)) {
            return new WP_Error('empty_slug', __('Slug cannot be empty.', 'custom-facet-filter'));
        }

        $source   = sanitize_text_field($data['source'] ?? '');
        $ui_type  = in_array($data['ui_type'] ?? '', ['checkbox', 'radio', 'select', 'slider', 'sort'], true) ? $data['ui_type'] : 'checkbox';
        $operator = in_array(strtolower($data['operator'] ?? ''), ['and', 'or'], true) ? strtolower($data['operator']) : 'or';

        if ($ui_type === 'sort') {
            $source = 'sort:options';
        } elseif (str_starts_with($source, 'sort:')) {
            return new WP_Error('invalid_facet_source', __('Источник сортировки доступен только фасету типа «Сортировка».', 'custom-facet-filter'));
        }

        if ($ui_type !== 'checkbox') {
            $operator = 'or';
        }

        $sort_options = [];
        if ($ui_type === 'sort') {
            $submitted_options = $data['sort_options'] ?? null;
            if ($submitted_options === null) {
                $submitted_options = [
                    ['field' => 'post_date', 'direction' => 'ASC'],
                    ['field' => 'post_date', 'direction' => 'DESC'],
                    ['field' => 'post_title', 'direction' => 'ASC'],
                    ['field' => 'post_title', 'direction' => 'DESC'],
                ];
            }
            foreach ((array) $submitted_options as $option) {
                if (!is_array($option)) {
                    $option = sanitize_text_field((string) $option);
                    if (!preg_match('/^(post_date|post_title|meta:[a-zA-Z0-9_-]+)\|(ASC|DESC)$/', $option, $matches)) continue;
                    $option = ['field' => $matches[1], 'direction' => $matches[2]];
                }

                $field = sanitize_text_field((string) ($option['field'] ?? ''));
                $direction = strtoupper(sanitize_text_field((string) ($option['direction'] ?? '')));
                if (!in_array($field, ['post_date', 'post_title'], true) && !preg_match('/^meta:[a-zA-Z0-9_-]+$/', $field)) continue;
                if (!in_array($direction, ['ASC', 'DESC'], true)) continue;
                if (str_starts_with($field, 'meta:') && !$this->is_numeric_meta_key(substr($field, 5))) {
                    return new WP_Error('invalid_sort_meta', sprintf(__('Поле %s не содержит числовых значений и не может использоваться для сортировки.', 'custom-facet-filter'), substr($field, 5)));
                }

                $option_key = $field . '|' . $direction;
                $existing_keys = array_map(static function ($saved_option) {
                    return ($saved_option['field'] ?? '') . '|' . ($saved_option['direction'] ?? '');
                }, $sort_options);
                if (in_array($option_key, $existing_keys, true)) continue;

                $sort_options[] = [
                    'field' => $field,
                    'direction' => $direction,
                    'label' => sanitize_text_field((string) ($option['label'] ?? '')),
                ];
            }
            if (!$sort_options) {
                return new WP_Error('empty_sort_options', __('Выберите хотя бы один вариант сортировки.', 'custom-facet-filter'));
            }
        }

        $facet = [
            'label'       => $label,
            'slug'        => $slug,
            'source'      => $source,
            'ui_type'     => $ui_type,
            'operator'    => $operator,
            'values'      => is_array($data['values'] ?? null) ? array_map('sanitize_text_field', $data['values']) : [],
            'sort_options' => $sort_options,
            'created_at'  => $data['created_at'] ?? current_time('mysql'),
            'updated_at'  => current_time('mysql'),
        ];

        $facets = $this->get_facets();
        $facets[$slug] = $facet;

        update_option(self::OPTION_KEY, $facets);
        delete_transient('cff_smart_counts_cache');

        return true;
    }

    /**
     * Delete a facet by slug
     */
    public function delete_facet(string $slug): bool {
        $facets = $this->get_facets();
        if (isset($facets[$slug])) {
            unset($facets[$slug]);
            update_option(self::OPTION_KEY, $facets);

            global $wpdb;
            $table = $wpdb->prefix . CFF_TABLE_NAME;
            $wpdb->delete($table, ['facet_name' => $slug], ['%s']);

            delete_transient('cff_smart_counts_cache');
            return true;
        }
        return false;
    }

    /**
     * Get available data sources for admin UI select
     */
    public function get_available_sources(): array {
        $taxonomies = get_taxonomies(['public' => true], 'objects');
        $tax_options = [];

        foreach ($taxonomies as $slug => $tax) {
            $tax_options[] = [
                'id'    => 'tax:' . $slug,
                'label' => sprintf(__('Taxonomy: %s (%s)', 'custom-facet-filter'), $tax->labels->name ?: $tax->label, $slug),
                'type'  => 'taxonomy',
                'name'  => $slug,
            ];
        }

        $meta_suggestions = [
            '_thumbnail_id'              => __('WordPress: Featured image (_thumbnail_id)', 'custom-facet-filter'),
            '_wp_page_template'          => __('WordPress: Page template (_wp_page_template)', 'custom-facet-filter'),
            '_wp_attachment_image_alt'   => __('WordPress: Image alt text (_wp_attachment_image_alt)', 'custom-facet-filter'),
            '_price'                     => __('WooCommerce: Price (_price)', 'custom-facet-filter'),
            '_regular_price'             => __('WooCommerce: Regular price (_regular_price)', 'custom-facet-filter'),
            '_sale_price'                => __('WooCommerce: Sale price (_sale_price)', 'custom-facet-filter'),
            '_sku'                       => __('WooCommerce: SKU (_sku)', 'custom-facet-filter'),
            '_stock'                     => __('WooCommerce: Stock (_stock)', 'custom-facet-filter'),
            '_stock_status'              => __('WooCommerce: Stock status (_stock_status)', 'custom-facet-filter'),
            'price'                      => __('ACF / Custom field: price', 'custom-facet-filter'),
            'brand'                      => __('Custom field: brand', 'custom-facet-filter'),
            'rating'                     => __('Custom field: rating', 'custom-facet-filter'),
            'color'                      => __('Custom field: color', 'custom-facet-filter'),
            'size'                       => __('Custom field: size', 'custom-facet-filter'),
            'in_stock'                   => __('Custom field: in_stock', 'custom-facet-filter'),
        ];

        $meta_options = [];
        foreach ($meta_suggestions as $key => $title) {
            $meta_options[] = [
                'id'    => 'meta:' . $key,
                'label' => $title,
                'type'  => 'meta',
                'name'  => $key,
            ];
        }

        return [
            'taxonomies' => $tax_options,
            'meta'       => $meta_options,
        ];
    }

    public function search_meta_keys(string $search): array {
        global $wpdb;

        $like = '%' . $wpdb->esc_like($search) . '%';
        return $wpdb->get_col($wpdb->prepare(
            "SELECT meta_key FROM {$wpdb->postmeta} WHERE meta_key LIKE %s GROUP BY meta_key ORDER BY COUNT(*) DESC, meta_key ASC LIMIT 50",
            $like
        ));
    }

    private function is_numeric_meta_key(string $meta_key): bool {
        global $wpdb;
        if (!preg_match('/^[a-zA-Z0-9_-]+$/', $meta_key)) return false;
        return (bool) $wpdb->get_var($wpdb->prepare(
            "SELECT 1 FROM {$wpdb->postmeta} WHERE meta_key = %s AND TRIM(meta_value) REGEXP '^-?[0-9]+([.][0-9]+)?$' LIMIT 1",
            $meta_key
        ));
    }

    public function get_source_label(string $source): string {
        if (str_starts_with($source, 'sort:')) {
            $source = substr($source, 5);
            if ($source === 'options') return __('Сортировка: варианты даты и имени записи', 'custom-facet-filter');
            if (str_starts_with($source, 'meta:')) {
                return sprintf(__('Сортировка по числовому полю: %s', 'custom-facet-filter'), substr($source, 5));
            }
            if ($source === 'post_title') return __('Сортировка по имени записи', 'custom-facet-filter');
            return __('Сортировка по дате создания записи', 'custom-facet-filter');
        }

        foreach ($this->get_available_sources() as $group) {
            foreach ($group as $option) {
                if ($option['id'] === $source) {
                    return $option['label'];
                }
            }
        }

        return str_starts_with($source, 'meta:')
            ? 'Custom field: ' . substr($source, 5)
            : $source;
    }

    /**
     * Initialize an empty facet registry on first activation.
     */
    public function init_defaults(): void {
        add_option(self::OPTION_KEY, []);
    }
}
