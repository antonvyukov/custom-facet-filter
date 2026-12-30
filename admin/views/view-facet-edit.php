<?php
defined('ABSPATH') || exit;

$is_new = empty($facet);
$title  = $is_new ? __('Добавить новый фасет', 'custom-facet-filter') : sprintf(__('Редактировать фасет: %s', 'custom-facet-filter'), esc_html($facet['label'] ?? ''));

$label    = $facet['label'] ?? '';
$slug     = $facet['slug'] ?? '';
$source   = $facet['source'] ?? '';
$source_type = str_starts_with($source, 'tax:') ? 'taxonomy' : 'meta';
$ui_type  = $facet['ui_type'] ?? 'checkbox';
$operator = $facet['operator'] ?? 'or';
$all_label = $facet['all_label'] ?? '';
$all_label = $all_label !== '' ? $all_label : 'Все';

$error_msg = isset($_GET['error_msg']) ? urldecode(sanitize_text_field($_GET['error_msg'])) : '';
$is_sort = $ui_type === 'sort';
$sort_options = $is_sort ? $this->settings->get_sort_options($facet ?? []) : [];
?>
<div class="wrap cff-wrap">
    <h1><?php echo esc_html($title); ?></h1>
    <a href="<?php echo esc_url(admin_url('admin.php?page=custom-facets')); ?>" class="page-title-action cff-back-link">
        <span class="cff-back-arrow" aria-hidden="true">&larr;</span>
        <?php _e('Вернуться к списку', 'custom-facet-filter'); ?>
    </a>

    <hr class="wp-header-end">

    <?php if (!empty($error_msg)) : ?>
        <div class="notice notice-error is-dismissible">
            <p><?php echo esc_html($error_msg); ?></p>
        </div>
    <?php endif; ?>

    <form method="post" action="<?php echo esc_url(admin_url('admin.php?page=custom-facets')); ?>" id="cff-facet-form">
        <?php wp_nonce_field('cff_save_facet_nonce'); ?>
        <input type="hidden" name="action" value="save_facet" />

        <table class="form-table" role="presentation">
            <tbody>
                <!-- 1. Label -->
                <tr>
                    <th scope="row">
                        <label for="cff_label"><?php _e('Заголовок (Label)', 'custom-facet-filter'); ?> <span class="description">(обязательно)</span></label>
                    </th>
                    <td>
                        <input name="label" type="text" id="cff_label" value="<?php echo esc_attr($label); ?>" class="regular-text" required placeholder="<?php esc_attr_e('Например: Цвет или Категория', 'custom-facet-filter'); ?>" />
                        <p class="description"><?php _e('Человекочитаемое название фасета для отображения в админке.', 'custom-facet-filter'); ?></p>
                    </td>
                </tr>

                <!-- 2. Slug -->
                <tr>
                    <th scope="row">
                        <label for="cff_slug"><?php _e('Ключ фасета (Slug)', 'custom-facet-filter'); ?> <span class="description">(обязательно)</span></label>
                    </th>
                    <td>
                        <input name="slug" type="text" id="cff_slug" value="<?php echo esc_attr($slug); ?>" class="regular-text" required <?php echo (!$is_new) ? 'readonly' : ''; ?> placeholder="<?php esc_attr_e('color, product_cat, price', 'custom-facet-filter'); ?>" />
                        <p class="description">
                            <?php _e('Уникальный идентификатор фасета. Используется в REST API запросах (active_filters[slug]). Допустимы строчные латинские буквы, цифры и дефис.', 'custom-facet-filter'); ?>
                        </p>
                    </td>
                </tr>

                <!-- 3. UI Type -->
                <tr>
                    <th scope="row">
                        <label for="cff_ui_type"><?php _e('Тип элемента (UI Type)', 'custom-facet-filter'); ?></label>
                    </th>
                    <td>
                        <select name="ui_type" id="cff_ui_type" class="regular-text">
                            <option value="checkbox" <?php selected($ui_type, 'checkbox'); ?>><?php _e('Чекбоксы (Checkbox)', 'custom-facet-filter'); ?></option>
                            <option value="radio" <?php selected($ui_type, 'radio'); ?>><?php _e('Радиокнопки (Radio)', 'custom-facet-filter'); ?></option>
                            <option value="select" <?php selected($ui_type, 'select'); ?>><?php _e('Выпадающий список (Select)', 'custom-facet-filter'); ?></option>
                            <option value="slider" <?php selected($ui_type, 'slider'); ?>><?php _e('Слайдер диапазона (Slider / Min-Max)', 'custom-facet-filter'); ?></option>
                            <option value="sort" <?php selected($ui_type, 'sort'); ?>><?php _e('Сортировка (несколько вариантов)', 'custom-facet-filter'); ?></option>
                        </select>
                        <p class="description"><?php _e('Определяет способ отображения и математику расчета фильтра во фронтенде.', 'custom-facet-filter'); ?></p>
                    </td>
                </tr>

                <!-- 4. Source -->
                <tr id="cff_source_row" <?php echo $is_sort ? 'style="display:none"' : ''; ?>>
                    <th scope="row">
                        <label for="cff_source_search"><?php _e('Источник данных (Source)', 'custom-facet-filter'); ?></label>
                    </th>
                    <td>
                        <select id="cff_source_type" class="regular-text">
                            <option value="taxonomy" <?php selected($source_type, 'taxonomy'); ?>><?php esc_html_e('Таксономия', 'custom-facet-filter'); ?></option>
                            <option value="meta" <?php selected($source_type, 'meta'); ?>><?php esc_html_e('Произвольное поле', 'custom-facet-filter'); ?></option>
                        </select>
                        <input type="hidden" name="source" id="cff_source" value="<?php echo esc_attr($source); ?>" />
                        <div class="cff-source-picker">
                            <input type="search" id="cff_source_search" class="regular-text" value="<?php echo esc_attr($source_type === 'meta' ? $source_value : $this->settings->get_source_label($source)); ?>" autocomplete="off" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="cff_source_results" placeholder="<?php esc_attr_e('Выберите из подсказок или введите ключ поля…', 'custom-facet-filter'); ?>" />
                            <div id="cff_source_results" class="cff-source-results" role="listbox" hidden></div>
                        </div>
                        <p class="description"><?php _e('Выберите таксономию или укажите произвольное поле. Для произвольного поля можно выбрать поле верхнего уровня из групп ACF или ввести его meta key вручную. Группы, повторители и их вложенные поля не предлагаются.', 'custom-facet-filter'); ?></p>
                    </td>
                </tr>

                <!-- 5. Operator -->
                <tr id="cff_operator_row">
                    <th scope="row">
                        <label for="cff_operator"><?php _e('Внутренний оператор (Operator)', 'custom-facet-filter'); ?></label>
                    </th>
                    <td>
                        <select name="operator" id="cff_operator" class="regular-text">
            <option value="or" <?php selected($operator, 'or'); ?>><?php _e('Логическое ИЛИ (OR) — выбор нескольких опций расширяет выборку', 'custom-facet-filter'); ?></option>
                            <option value="and" <?php selected($operator, 'and'); ?>><?php _e('Логическое И (AND) — пост должен строго содержать ВСЕ выбранные опции', 'custom-facet-filter'); ?></option>
                        </select>
                        <p class="description" id="cff-operator-desc">
                            <?php _e('Активен только для чекбоксов. Для остальных типов используется одно выбранное значение.', 'custom-facet-filter'); ?>
                        </p>
                    </td>
                </tr>
                <tr id="cff_all_label_row" <?php echo in_array($ui_type, ['radio', 'select'], true) ? '' : 'style="display:none"'; ?>>
                    <th scope="row"><label for="cff_all_label"><?php esc_html_e('Подпись пустого значения (All label)', 'custom-facet-filter'); ?></label></th>
                    <td>
                        <input name="all_label" type="text" id="cff_all_label" class="regular-text" value="<?php echo esc_attr($all_label); ?>" />
                        <p class="description"><?php esc_html_e('Текст первого пункта для варианта без выбора.', 'custom-facet-filter'); ?></p>
                    </td>
                </tr>
                <tr id="cff_sort_options_row" <?php echo $is_sort ? '' : 'style="display:none"'; ?>>
                    <th scope="row"><label><?php _e('Варианты сортировки', 'custom-facet-filter'); ?></label></th>
                    <td>
                        <div id="cff-sort-repeater">
                            <?php
                            $rows = $sort_options;
                            foreach ($rows as $index => $row) :
                                $field = (string) ($row['field'] ?? 'post_date');
                                $meta_key = str_starts_with($field, 'meta:') ? substr($field, 5) : '';
                                $field_type = $meta_key !== '' ? 'meta' : $field;
                                ?>
                                <div class="cff-sort-row">
                                    <select name="sort_options[<?php echo esc_attr($index); ?>][field_type]" class="cff-sort-field-type">
                                        <option value="post_date" <?php selected($field_type, 'post_date'); ?>><?php esc_html_e('Дата создания', 'custom-facet-filter'); ?></option>
                                        <option value="post_title" <?php selected($field_type, 'post_title'); ?>><?php esc_html_e('Имя записи', 'custom-facet-filter'); ?></option>
                                        <option value="meta" <?php selected($field_type, 'meta'); ?>><?php esc_html_e('Числовое произвольное поле', 'custom-facet-filter'); ?></option>
                                    </select>
                                    <input type="text" name="sort_options[<?php echo esc_attr($index); ?>][meta_key]" class="regular-text cff-sort-meta-key" value="<?php echo esc_attr($meta_key); ?>" placeholder="<?php esc_attr_e('Ключ meta-поля', 'custom-facet-filter'); ?>" <?php echo $field_type === 'meta' ? '' : 'style="display:none"'; ?>>
                                    <select name="sort_options[<?php echo esc_attr($index); ?>][direction]">
                                        <option value="ASC" <?php selected($row['direction'] ?? 'DESC', 'ASC'); ?>>ASC</option>
                                        <option value="DESC" <?php selected($row['direction'] ?? 'DESC', 'DESC'); ?>>DESC</option>
                                    </select>
                                    <input type="text" name="sort_options[<?php echo esc_attr($index); ?>][label]" class="regular-text" value="<?php echo esc_attr($row['label'] ?? ''); ?>" placeholder="<?php esc_attr_e('Подпись в списке (необязательно)', 'custom-facet-filter'); ?>">
                                    <button type="button" class="button cff-sort-remove"><?php esc_html_e('Удалить', 'custom-facet-filter'); ?></button>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <button type="button" class="button" id="cff-sort-add"><?php esc_html_e('Добавить вариант', 'custom-facet-filter'); ?></button>
                        <p class="description"><?php _e('Каждая строка — отдельная опция селекта. При выборе типа «Сортировка» автоматически добавляются дата DESC и имя записи ASC; варианты можно менять и удалять. Meta-поля должны содержать числа.', 'custom-facet-filter'); ?></p>
                        <template id="cff-sort-row-template">
                            <div class="cff-sort-row">
                                <select data-name="field_type" class="cff-sort-field-type">
                                    <option value="post_date"><?php esc_html_e('Дата создания', 'custom-facet-filter'); ?></option>
                                    <option value="post_title"><?php esc_html_e('Имя записи', 'custom-facet-filter'); ?></option>
                                    <option value="meta"><?php esc_html_e('Числовое произвольное поле', 'custom-facet-filter'); ?></option>
                                </select>
                                <input type="text" data-name="meta_key" class="regular-text cff-sort-meta-key" placeholder="<?php esc_attr_e('Ключ meta-поля', 'custom-facet-filter'); ?>" style="display:none">
                                <select data-name="direction"><option value="ASC">ASC</option><option value="DESC">DESC</option></select>
                                <input type="text" data-name="label" class="regular-text" placeholder="<?php esc_attr_e('Подпись в списке (необязательно)', 'custom-facet-filter'); ?>">
                                <button type="button" class="button cff-sort-remove"><?php esc_html_e('Удалить', 'custom-facet-filter'); ?></button>
                            </div>
                        </template>
                    </td>
                </tr>
            </tbody>
        </table>

        <?php submit_button(__('Сохранить фасет', 'custom-facet-filter'), 'primary', 'submit', true); ?>
    </form>
</div>
