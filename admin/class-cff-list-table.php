<?php
defined('ABSPATH') || exit;

if (!class_exists('WP_List_Table')) {
    require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * Custom WP_List_Table for displaying registered facets in classic WP style
 */
class CFF_List_Table extends WP_List_Table {

    private array $facets_data = [];
    private array $indexed_post_counts = [];

    public function __construct(array $facets, array $indexed_post_counts = []) {
        parent::__construct([
            'singular' => 'facet',
            'plural'   => 'facets',
            'ajax'     => false,
        ]);

        $this->facets_data = $facets;
        $this->indexed_post_counts = $indexed_post_counts;
    }

    public function get_columns(): array {
        return [
            'cb'       => '<input type="checkbox" />',
            'label'    => __('Название (Ярлык)', 'custom-facet-filter'),
            'slug'     => __('Уникальный ключ (Slug)', 'custom-facet-filter'),
            'source'   => __('Источник данных', 'custom-facet-filter'),
            'indexed_posts' => __('Записей в индексе', 'custom-facet-filter'),
            'ui_type'  => __('Тип элемента', 'custom-facet-filter'),
            'operator' => __('Внутренний оператор', 'custom-facet-filter'),
            'actions'  => __('Действия', 'custom-facet-filter'),
        ];
    }

    protected function column_cb($item): string {
        return sprintf('<input type="checkbox" name="facet_slugs[]" value="%s" />', esc_attr($item['slug']));
    }

    protected function column_label($item): string {
        $edit_url = admin_url('admin.php?page=custom-facets&action=edit&slug=' . urlencode($item['slug']));
        $delete_url = wp_nonce_url(
            admin_url('admin.php?page=custom-facets&action=delete&slug=' . urlencode($item['slug'])),
            'cff_delete_facet_' . $item['slug']
        );

        $actions = [
            'edit'   => sprintf('<a href="%s">%s</a>', esc_url($edit_url), __('Изменить', 'custom-facet-filter')),
            'delete' => sprintf('<a href="%s" class="delete" onclick="return confirm(\'%s\');">%s</a>',
                esc_url($delete_url),
                esc_attr__('Вы действительно хотите удалить этот фасет?', 'custom-facet-filter'),
                __('Удалить', 'custom-facet-filter')
            ),
        ];

        return sprintf(
            '<strong><a class="row-title" href="%s">%s</a></strong>%s',
            esc_url($edit_url),
            esc_html($item['label']),
            $this->row_actions($actions)
        );
    }

    protected function column_slug($item): string {
        return '<code>' . esc_html($item['slug']) . '</code>';
    }

    protected function column_source($item): string {
        $source = $item['source'] ?? '';
        if (str_starts_with($source, 'sort:')) {
            return '<span class="dashicons dashicons-sort"></span> <strong>' . __('Сортировка:', 'custom-facet-filter') . '</strong> ' . esc_html($this->settings_source_label($source));
        } elseif (str_starts_with($source, 'tax:')) {
            return '<span class="dashicons dashicons-category"></span> <strong>' . __('Таксономия:', 'custom-facet-filter') . '</strong> ' . esc_html(substr($source, 4));
        } elseif (str_starts_with($source, 'meta:')) {
            return '<span class="dashicons dashicons-admin-settings"></span> <strong>' . __('Метаполе:', 'custom-facet-filter') . '</strong> ' . esc_html(substr($source, 5));
        }
        return esc_html($source);
    }

    private function settings_source_label(string $source): string {
        return __('варианты из репитера', 'custom-facet-filter');
    }

    protected function column_ui_type($item): string {
        $types = [
            'checkbox' => __('Чекбоксы (Checkbox)', 'custom-facet-filter'),
            'radio'    => __('Радиокнопки (Radio)', 'custom-facet-filter'),
            'select'   => __('Выпадающий список (Select)', 'custom-facet-filter'),
            'slider'   => __('Слайдер диапазона (Slider)', 'custom-facet-filter'),
            'sort'     => __('Сортировка', 'custom-facet-filter'),
        ];
        return esc_html($types[$item['ui_type']] ?? $item['ui_type']);
    }

    protected function column_indexed_posts($item): string {
        return number_format_i18n((int) ($this->indexed_post_counts[$item['slug']] ?? 0));
    }

    protected function column_operator($item): string {
        if ($item['ui_type'] !== 'checkbox') {
            return '<span style="color:#888;">—</span>';
        }
        $op = strtoupper($item['operator'] ?? 'OR');
        $badge_color = ($op === 'AND') ? '#0073aa' : '#46b450';
        return sprintf('<span class="cff-badge" style="background:%s;color:#fff;padding:2px 8px;border-radius:3px;font-size:11px;font-weight:600;">%s</span>',
            esc_attr($badge_color),
            esc_html($op)
        );
    }

    protected function column_actions($item): string {
        $edit_url = admin_url('admin.php?page=custom-facets&action=edit&slug=' . urlencode($item['slug']));
        return sprintf('<a href="%s" class="button button-small">%s</a>', esc_url($edit_url), __('Настроить', 'custom-facet-filter'));
    }

    public function prepare_items(): void {
        $columns  = $this->get_columns();
        $hidden   = [];
        $sortable = [];

        $this->_column_headers = [$columns, $hidden, $sortable];

        $items = array_values($this->facets_data);
        $this->items = $items;

        $this->set_pagination_args([
            'total_items' => count($items),
            'per_page'    => 50,
            'total_pages' => 1,
        ]);
    }

    public function no_items(): void {
        _e('Фасеты пока не созданы. Нажмите «Добавить новый», чтобы настроить первый фильтр.', 'custom-facet-filter');
    }
}
