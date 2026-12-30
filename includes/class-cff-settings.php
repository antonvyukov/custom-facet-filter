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
            'all_label'   => sanitize_text_field($data['all_label'] ?? '') ?: 'Все',
            'values'      => is_array($data['values'] ?? null) ? array_map('sanitize_text_field', $data['values']) : [],
            'sort_options' => $sort_options,
            'created_at'  => $data['created_at'] ?? current_time('mysql'),
            'updated_at'  => current_time('mysql'),
        ];

        $facets = $this->get_facets();
        $facets[$slug] = $facet;

        update_option(self::OPTION_KEY, $facets);
        delete_transient('cff_smart_counts_cache');
        $this->bump_cache();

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
            $this->bump_cache();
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
                'label' => sprintf(__('%s (%s)', 'custom-facet-filter'), $tax->labels->name ?: $tax->label, $slug),
                'type'  => 'taxonomy',
                'name'  => $slug,
            ];
        }

        return [
            'taxonomies' => $tax_options,
            'meta'       => [],
        ];
    }

    public function get_acf_field_groups(): array {
        if (!function_exists('acf_get_field_groups') || !function_exists('acf_get_fields')) {
            return [];
        }

        $groups = [];
        foreach (acf_get_field_groups() as $field_group) {
            $fields = acf_get_fields($field_group);
            if (!is_array($fields)) continue;

            $group_fields = [];
            foreach ($fields as $field) {
                if (!is_array($field) || in_array($field['type'] ?? '', ['group', 'repeater', 'flexible_content', 'clone', 'tab', 'accordion', 'message'], true)) continue;
                if (!empty($field['sub_fields']) || !empty($field['layouts'])) continue;
                $name = sanitize_text_field($field['name'] ?? '');
                if ($name === '') continue;
                $group_fields[] = [
                    'name' => $name,
                    'label' => sanitize_text_field($field['label'] ?? $name),
                ];
            }

            if ($group_fields) {
                $groups[] = [
                    'label' => sanitize_text_field($field_group['title'] ?? __('Без названия', 'custom-facet-filter')),
                    'fields' => $group_fields,
                ];
            }
        }

        return $groups;
    }

    public function get_woocommerce_fields(): array {
        return [
            ['name' => '_price', 'label' => __('Цена', 'custom-facet-filter')],
            ['name' => '_regular_price', 'label' => __('Обычная цена', 'custom-facet-filter')],
            ['name' => '_sale_price', 'label' => __('Цена со скидкой', 'custom-facet-filter')],
            ['name' => '_stock_status', 'label' => __('Наличие', 'custom-facet-filter')],
            ['name' => '_stock', 'label' => __('Количество на складе', 'custom-facet-filter')],
            ['name' => '_sku', 'label' => __('Артикул (SKU)', 'custom-facet-filter')],
            ['name' => '_weight', 'label' => __('Вес', 'custom-facet-filter')],
            ['name' => '_length', 'label' => __('Длина', 'custom-facet-filter')],
            ['name' => '_width', 'label' => __('Ширина', 'custom-facet-filter')],
            ['name' => '_height', 'label' => __('Высота', 'custom-facet-filter')],
        ];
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

        if (str_starts_with($source, 'meta:')) {
            $meta_key = substr($source, 5);
            foreach ($this->get_acf_field_groups() as $group) {
                foreach ($group['fields'] as $field) {
                    if ($field['name'] === $meta_key) {
                        return sprintf('%s — %s (%s)', $group['label'], $field['label'], $meta_key);
                    }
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

    public function get_cache_generation(): int {
        return max(1, (int) get_option('cff_cache_generation', 1));
    }

    public function bump_cache(): void {
        update_option('cff_cache_generation', $this->get_cache_generation() + 1, false);
    }

    /**
     * Normalize a facet payload for REST, abilities, and admin clients.
     *
     * @param array<string, mixed> $facet Stored facet.
     * @return array<string, mixed>
     */
    public function export_facet(array $facet): array {
        $slug = sanitize_key($facet['slug'] ?? '');

        return [
            'label'        => (string) ($facet['label'] ?? ''),
            'slug'         => $slug,
            'source'       => (string) ($facet['source'] ?? ''),
            'source_label' => $this->get_source_label((string) ($facet['source'] ?? '')),
            'ui_type'      => (string) ($facet['ui_type'] ?? 'checkbox'),
            'operator'     => (string) ($facet['operator'] ?? 'or'),
            'all_label'    => !empty($facet['all_label']) ? (string) $facet['all_label'] : 'Все',
            'values'       => is_array($facet['values'] ?? null) ? array_values($facet['values']) : [],
            'sort_options' => (($facet['ui_type'] ?? '') === 'sort') ? $this->get_sort_options($facet) : [],
            'url_param'    => '_' . strtolower(str_replace('-', '_', $slug)),
            'created_at'   => (string) ($facet['created_at'] ?? ''),
            'updated_at'   => (string) ($facet['updated_at'] ?? ''),
        ];
    }

    /**
     * Create or update a facet, keeping omitted fields on update.
     *
     * @param array<string, mixed> $data Incoming facet fields.
     * @return array<string, mixed>|WP_Error
     */
    public function upsert_facet(array $data) {
        $slug = sanitize_key($data['slug'] ?? '');
        $existing = $slug !== '' ? $this->get_facet($slug) : null;

        if ($existing) {
            $data = array_merge($existing, $data);
            $data['created_at'] = $existing['created_at'] ?? current_time('mysql');
        }

        $saved = $this->save_facet($data);
        if (is_wp_error($saved)) {
            return $saved;
        }

        $slug = sanitize_key($data['slug'] ?? '') ?: sanitize_title((string) ($data['label'] ?? ''));
        $facet = $this->get_facet($slug);
        if (!$facet) {
            return new WP_Error('facet_not_saved', __('Не удалось сохранить фасет.', 'custom-facet-filter'), ['status' => 500]);
        }

        return $this->export_facet($facet);
    }
}
