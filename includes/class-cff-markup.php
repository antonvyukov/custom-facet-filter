<?php
defined('ABSPATH') || exit;

/**
 * Markup catalog and HTML snippets for connecting the filter to a theme.
 */
class CFF_Markup {

    private CFF_Settings $settings;

    public function __construct(CFF_Settings $settings) {
        $this->settings = $settings;
    }

    /**
     * Return attributes, current facets, and ready-to-paste HTML.
     *
     * @param array<string, mixed> $args Optional post_type, template, per_page, facets.
     * @return array<string, mixed>
     */
    public function get_catalog(array $args = []): array {
        $render = $this->settings->get_render_settings();
        $post_type = sanitize_key((string) ($args['post_type'] ?? 'product')) ?: 'product';
        $per_page = min(100, max(1, absint($args['per_page'] ?? 12)));
        $template = sanitize_text_field((string) ($args['template'] ?? ''));
        if ($template === '') {
            $template = $render['engine'] === 'php' ? 'template-parts/product-card.php' : 'product-card.twig';
        }

        $requested = $args['facets'] ?? [];
        if (is_string($requested) && $requested !== '') {
            $requested = array_map('trim', explode(',', $requested));
        }
        $requested = is_array($requested) ? array_values(array_filter(array_map('sanitize_key', $requested))) : [];

        $facets = [];
        foreach ($this->settings->get_facets() as $slug => $facet) {
            if ($requested && !in_array($slug, $requested, true)) {
                continue;
            }
            $exported = $this->settings->export_facet($facet);
            $exported['html'] = $this->facet_html($exported);
            $exported['attributes'] = $this->facet_attributes($exported);
            $facets[] = $exported;
        }

        $facet_slugs = array_map(static function ($facet) {
            return $facet['slug'];
        }, $facets);

        return [
            'engine' => $render['engine'],
            'post_type' => $post_type,
            'per_page' => $per_page,
            'template' => $template,
            'script' => [
                'handle' => 'cff-filter',
                'filter_url' => rest_url(CFF_REST_API::REST_NAMESPACE . CFF_REST_API::REST_ROUTE),
                'render_url' => rest_url(CFF_REST_API::REST_NAMESPACE . '/render'),
                'auto_init' => 'Плагин сам находит каждый корневой элемент с data-cff-post-type.',
            ],
            'url' => [
                'format' => 'FacetWP: _slug=value1,value2; диапазон _slug=min,max; страница _paged=2.',
                'slug_rule' => 'Имя параметра — slug фасета в нижнем регистре с начальным _; дефисы заменяются на подчёркивания.',
            ],
            'root' => [
                'required' => ['data-cff-post-type', 'data-cff-results'],
                'optional' => ['data-cff-per-page', 'data-cff-facets'],
                'html' => $this->root_html($post_type, $per_page, $template, $facet_slugs, $facets),
            ],
            'attributes' => $this->attributes(),
            'facets' => $facets,
        ];
    }

    /**
     * @return array<int, array<string, string>>
     */
    public function attributes(): array {
        return [
            ['attribute' => 'data-cff-post-type', 'placement' => 'Корневой элемент', 'purpose' => 'Обязательный. Тип записей WordPress, например product, post или page. Инициализирует фильтр.'],
            ['attribute' => 'data-cff-results', 'placement' => 'Блок результатов', 'purpose' => 'Обязательный. Имя Twig-шаблона из templates/parts или относительный путь к PHP-шаблону темы. Сюда загружаются карточки.'],
            ['attribute' => 'data-cff-per-page', 'placement' => 'Корневой элемент', 'purpose' => 'Количество записей на страницу от 1 до 100. По умолчанию 12.'],
            ['attribute' => 'data-cff-facets', 'placement' => 'Корневой элемент', 'purpose' => 'Необязательный список slug фасетов через запятую. Без атрибута доступны все фасеты.'],
            ['attribute' => 'data-cff-options', 'placement' => 'Контейнер фасета', 'purpose' => 'Slug фасета. Связывает контейнер с вложенными контролами. Первый дочерний элемент используется как шаблон пункта.'],
            ['attribute' => 'data-cff-bound', 'placement' => 'Поле диапазона', 'purpose' => 'min или max. Укажите вместе с data-cff-options на каждом числовом поле.'],
            ['attribute' => 'data-cff-label', 'placement' => 'Шаблон пункта', 'purpose' => 'Необязательная точка подстановки названия значения фасета.'],
            ['attribute' => 'data-cff-count', 'placement' => 'Шаблон пункта', 'purpose' => 'Количество записей для этого значения фасета.'],
            ['attribute' => 'data-cff-active-class', 'placement' => 'Контейнер опций', 'purpose' => 'CSS-класс активного пункта. По умолчанию active.'],
            ['attribute' => 'data-cff-select', 'placement' => 'Список внутри data-cff-options', 'purpose' => 'Включает кастомный select. Первый дочерний элемент — шаблон пункта.'],
            ['attribute' => 'data-cff-select-toggle', 'placement' => 'Кнопка списка', 'purpose' => 'Обязательный маркер кнопки кастомного select.'],
            ['attribute' => 'data-cff-select-label', 'placement' => 'Подпись select', 'purpose' => 'Текущая подпись выбранного пункта кастомного select.'],
            ['attribute' => 'data-cff-placeholder', 'placement' => 'Подпись custom select', 'purpose' => 'Текст состояния без выбора.'],
            ['attribute' => 'data-cff-total', 'placement' => 'Любой элемент внутри корня', 'purpose' => 'Общее количество найденных записей.'],
            ['attribute' => 'data-cff-status', 'placement' => 'Любой элемент внутри корня', 'purpose' => 'Статус: число результатов, загрузка или ошибка.'],
            ['attribute' => 'data-cff-pagination', 'placement' => 'Контейнер пагинации', 'purpose' => 'Включает постраничную навигацию.'],
            ['attribute' => 'data-cff-pages', 'placement' => 'Список номеров страниц', 'purpose' => 'Контейнер номеров. Первый элемент-ссылка клонируется как шаблон.'],
            ['attribute' => 'data-cff-prev', 'placement' => 'Ссылка пагинации', 'purpose' => 'Кнопка предыдущей страницы.'],
            ['attribute' => 'data-cff-next', 'placement' => 'Ссылка пагинации', 'purpose' => 'Кнопка следующей страницы.'],
            ['attribute' => 'data-cff-load-more', 'placement' => 'Кнопка внутри корня', 'purpose' => 'Режим дозагрузки следующей порции. Не сочетайте с data-cff-pagination.'],
            ['attribute' => 'data-cff-reset', 'placement' => 'Кнопка внутри корня', 'purpose' => 'Сбрасывает фасеты, URL и страницу.'],
            ['attribute' => 'data-cff-show', 'placement' => 'Кнопка внутри формы', 'purpose' => 'Ручное применение фильтра по клику.'],
        ];
    }

    /**
     * @param array<string, mixed> $facet Exported facet.
     * @return string[]
     */
    private function facet_attributes(array $facet): array {
        $ui_type = $facet['ui_type'] ?? 'checkbox';
        if ($ui_type === 'slider') {
            return ['data-cff-options', 'data-cff-bound'];
        }
        if ($ui_type === 'sort') {
            return ['data-cff-options'];
        }
        return ['data-cff-options', 'data-cff-label', 'data-cff-count'];
    }

    /**
     * @param array<string, mixed> $facet Exported facet.
     */
    private function facet_html(array $facet): string {
        $slug = esc_attr((string) $facet['slug']);
        $label = esc_html((string) $facet['label']);
        $ui_type = $facet['ui_type'] ?? 'checkbox';
        $all_label = esc_html((string) ($facet['all_label'] ?? 'Все'));

        if ($ui_type === 'slider') {
            return '<div data-cff-options="' . $slug . '">' . "\n"
                . '  <label>От <input type="number" data-cff-bound="min"></label>' . "\n"
                . '  <label>До <input type="number" data-cff-bound="max"></label>' . "\n"
                . '</div>';
        }

        if ($ui_type === 'sort') {
            $options = '  <option value="">По умолчанию</option>' . "\n";
            foreach ($facet['sort_options'] as $option) {
                $value = esc_attr(($option['field'] ?? '') . '|' . ($option['direction'] ?? ''));
                $option_label = esc_html((string) ($option['label'] ?? $value));
                $options .= '  <option value="' . $value . '">' . $option_label . '</option>' . "\n";
            }
            return '<div data-cff-options="' . $slug . '">' . "\n"
                . '  <select>' . "\n"
                . $options
                . '  </select>' . "\n"
                . '</div>';
        }

        if ($ui_type === 'select') {
            return '<div data-cff-options="' . $slug . '">' . "\n"
                . '  <select>' . "\n"
                . '    <option value="">' . $all_label . '</option>' . "\n"
                . '  </select>' . "\n"
                . '</div>';
        }

        $input_type = $ui_type === 'radio' ? 'radio' : 'checkbox';
        return '<div data-cff-options="' . $slug . '">' . "\n"
            . '  <label>' . "\n"
            . '    <input type="' . $input_type . '">' . "\n"
            . '    <span data-cff-label>' . $label . '</span>' . "\n"
            . '    (<span data-cff-count></span>)' . "\n"
            . '  </label>' . "\n"
            . '</div>';
    }

    /**
     * @param string[] $facet_slugs Facet slugs included in the snippet.
     * @param array<int, array<string, mixed>> $facets Exported facets with HTML.
     */
    private function root_html(string $post_type, int $per_page, string $template, array $facet_slugs, array $facets): string {
        $facets_attr = $facet_slugs ? ' data-cff-facets="' . esc_attr(implode(',', $facet_slugs)) . '"' : '';
        $controls = '';
        foreach ($facets as $facet) {
            $controls .= '    ' . str_replace("\n", "\n    ", (string) $facet['html']) . "\n";
        }

        return '<section data-cff-post-type="' . esc_attr($post_type) . '" data-cff-per-page="' . esc_attr((string) $per_page) . '"' . $facets_attr . '>' . "\n"
            . '  <form>' . "\n"
            . $controls
            . '    <button type="button" data-cff-reset>Сбросить</button>' . "\n"
            . '  </form>' . "\n"
            . '  <p data-cff-status>Найдено: <span data-cff-total></span></p>' . "\n"
            . '  <div data-cff-results="' . esc_attr($template) . '"></div>' . "\n"
            . '  <nav data-cff-pagination>' . "\n"
            . '    <a href="#" data-cff-prev>←</a>' . "\n"
            . '    <span data-cff-pages><a href="#"><span>1</span></a></span>' . "\n"
            . '    <a href="#" data-cff-next>→</a>' . "\n"
            . '  </nav>' . "\n"
            . '</section>';
    }
}
