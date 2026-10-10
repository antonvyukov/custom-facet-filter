<?php
defined('ABSPATH') || exit;
?>
<div class="wrap cff-wrap cff-docs">
    <h1><?php esc_html_e('Фильтр записей — интеграция', 'custom-facet-filter'); ?></h1>
    <nav class="nav-tab-wrapper cff-tabs" aria-label="<?php esc_attr_e('Разделы плагина', 'custom-facet-filter'); ?>">
        <a href="<?php echo esc_url(admin_url('admin.php?page=custom-facets&tab=facets')); ?>" class="nav-tab"><?php esc_html_e('Фасеты', 'custom-facet-filter'); ?></a>
        <a href="<?php echo esc_url(admin_url('admin.php?page=custom-facets&tab=docs')); ?>" class="nav-tab nav-tab-active"><?php esc_html_e('Интеграция', 'custom-facet-filter'); ?></a>
    </nav>

    <div class="cff-docs-content">
        <?php if (sanitize_key(wp_unslash($_GET['message'] ?? '')) === 'integration_saved') : ?>
            <div class="notice notice-success is-dismissible"><p><?php esc_html_e('Настройки интеграции сохранены.', 'custom-facet-filter'); ?></p></div>
        <?php endif; ?>

        <h2><?php esc_html_e('Настройки рендеринга', 'custom-facet-filter'); ?></h2>
        <form method="post" action="<?php echo esc_url(admin_url('admin.php?page=custom-facets&tab=docs')); ?>" class="cff-render-settings-form">
            <?php wp_nonce_field('cff_save_integration_nonce'); ?>
            <input type="hidden" name="action" value="save_integration">
            <table class="form-table" role="presentation">
                <tr>
                    <th scope="row"><label for="cff-render-engine"><?php esc_html_e('Движок шаблонов', 'custom-facet-filter'); ?></label></th>
                    <td>
                        <select name="render_engine" id="cff-render-engine">
                            <option value="twig" <?php selected($render_settings['engine'], 'twig'); ?>><?php esc_html_e('Twig (Timber)', 'custom-facet-filter'); ?></option>
                            <option value="php" <?php selected($render_settings['engine'], 'php'); ?>><?php esc_html_e('PHP-шаблон темы', 'custom-facet-filter'); ?></option>
                        </select>
                        <p class="description"><?php esc_html_e('Настройка действует глобально для всех фильтров на сайте.', 'custom-facet-filter'); ?></p>
                    </td>
                </tr>
            </table>
            <?php submit_button(__('Сохранить настройки интеграции', 'custom-facet-filter')); ?>
        </form>

        <h2><?php esc_html_e('Как подключить фильтр', 'custom-facet-filter'); ?></h2>
        <p><?php esc_html_e('Скрипт плагина автоматически находит каждый корневой контейнер с data-cff-post-type.', 'custom-facet-filter'); ?></p>
        <p><?php esc_html_e('Добавьте внутрь контейнера элементы управления и область результатов.', 'custom-facet-filter'); ?></p>

        <p><?php esc_html_e('Замените product_cat и price на slug созданных фасетов. Фильтр можно подключить на странице-шаблоне темы или в разметке блока.', 'custom-facet-filter'); ?></p>
        <p><?php esc_html_e('Укажите data-cff-template на корневом элементе: в Twig-режиме это имя файла в templates/parts/, а в PHP-режиме — путь к файлу внутри темы, например product-card.php или template-parts/product-card.php.', 'custom-facet-filter'); ?></p>

        <h2><?php esc_html_e('Справочник атрибутов', 'custom-facet-filter'); ?></h2>
        <div class="cff-docs-table-wrap">
            <table class="widefat striped cff-docs-table">
                <thead><tr><th><?php esc_html_e('Атрибут / селектор', 'custom-facet-filter'); ?></th><th><?php esc_html_e('Где указывать', 'custom-facet-filter'); ?></th><th><?php esc_html_e('Назначение', 'custom-facet-filter'); ?></th></tr></thead>
                <tbody>
                    <tr><td><code>data-cff-post-type</code></td><td><?php esc_html_e('Корневой элемент', 'custom-facet-filter'); ?></td><td><?php esc_html_e('Обязательный. Тип записей WordPress для поиска, например product, post или page. По этому атрибуту скрипт находит и инициализирует фильтр.', 'custom-facet-filter'); ?></td></tr>
                    <tr><td><code>data-cff-template</code></td><td><?php esc_html_e('Корневой элемент', 'custom-facet-filter'); ?></td><td><?php esc_html_e('Обязательный атрибут, путь зависит от движка. Twig: имя .twig-файла в templates/parts/. PHP: относительный путь к .php-файлу внутри активной темы; разрешены корень темы и подпапки.', 'custom-facet-filter'); ?></td></tr>
                    <tr><td><code>data-cff-per-page</code></td><td><?php esc_html_e('Корневой элемент', 'custom-facet-filter'); ?></td><td><?php esc_html_e('Количество записей на страницу (от 1 до 100). По умолчанию 12.', 'custom-facet-filter'); ?></td></tr>
                    <tr><td><code>data-cff-pagination-mode</code></td><td><?php esc_html_e('Корневой элемент', 'custom-facet-filter'); ?></td><td><?php esc_html_e('Режим выдачи: pages — ссылки на страницы (по умолчанию); load-more — кнопка добавления следующей порции.', 'custom-facet-filter'); ?></td></tr>
                    <tr><td><code>data-cff-facets="slug1,slug2"</code></td><td><?php esc_html_e('Корневой элемент', 'custom-facet-filter'); ?></td><td><?php esc_html_e('Необязательный список разрешённых slug фасетов через запятую. Без атрибута доступны все фасеты.', 'custom-facet-filter'); ?></td></tr>
                    <tr><td><code>data-cff-form</code></td><td><?php esc_html_e('Форма фильтра', 'custom-facet-filter'); ?></td><td><?php esc_html_e('Помечает форму. Submit запускает AJAX-фильтрацию; без JavaScript обычная GET-форма также может отправить состояние фасетов в URL.', 'custom-facet-filter'); ?></td></tr>
                    <tr><td><code>data-cff-options="slug"</code></td><td><?php esc_html_e('Контейнер опций', 'custom-facet-filter'); ?></td><td><?php esc_html_e('Автоматически строит контрол фасета из его настроек и значений индекса. Поддерживает checkbox, radio, select, slider и sort.', 'custom-facet-filter'); ?></td></tr>
                    <tr><td><code>data-cff-manual</code></td><td><?php esc_html_e('Контейнер data-cff-options', 'custom-facet-filter'); ?></td><td><?php esc_html_e('Не строить содержимое автоматически. Удобно, когда контейнер нужен только для собственной разметки.', 'custom-facet-filter'); ?></td></tr>
                    <tr><td><code>data-cff-facet="slug"</code></td><td><?php esc_html_e('Поле ввода / select', 'custom-facet-filter'); ?></td><td><?php esc_html_e('Связывает пользовательский контрол со slug фасета. Значение передаётся в запросе и синхронизируется с URL.', 'custom-facet-filter'); ?></td></tr>
                    <tr><td><code>data-cff-sort</code></td><td><?php esc_html_e('Контрол сортировки', 'custom-facet-filter'); ?></td><td><?php esc_html_e('Необязательная отметка для пользовательских контролов сортировки. При выборе одного такого контрола остальные очищаются.', 'custom-facet-filter'); ?></td></tr>
                    <tr><td><code>data-cff-type="range"</code></td><td><?php esc_html_e('Поле диапазона', 'custom-facet-filter'); ?></td><td><?php esc_html_e('Включает обработку нижней/верхней границы числового фасета-слайдера.', 'custom-facet-filter'); ?></td></tr>
                    <tr><td><code>data-cff-bound="min|max"</code></td><td><?php esc_html_e('Поле диапазона', 'custom-facet-filter'); ?></td><td><?php esc_html_e('Определяет, какое значение диапазона вводит поле: min — от, max — до.', 'custom-facet-filter'); ?></td></tr>
                    <tr><td><code>data-cff-option</code></td><td><?php esc_html_e('Обёртка варианта', 'custom-facet-filter'); ?></td><td><?php esc_html_e('В пользовательской разметке оборачивает одну опцию; плагин обновляет её доступность по smart count.', 'custom-facet-filter'); ?></td></tr>
                    <tr><td><code>data-cff-count</code></td><td><?php esc_html_e('Элемент числа внутри варианта', 'custom-facet-filter'); ?></td><td><?php esc_html_e('Показывает количество записей для этой опции.', 'custom-facet-filter'); ?></td></tr>
                    <tr><td><code>data-cff-results</code></td><td><?php esc_html_e('Контейнер результатов', 'custom-facet-filter'); ?></td><td><?php esc_html_e('Обязательная область, в которую помещаются отрендеренные карточки.', 'custom-facet-filter'); ?></td></tr>
                    <tr><td><code>data-cff-status</code></td><td><?php esc_html_e('Любой элемент внутри корня', 'custom-facet-filter'); ?></td><td><?php esc_html_e('Необязательный статус: число результатов, состояние загрузки или сообщение об ошибке.', 'custom-facet-filter'); ?></td></tr>
                    <tr><td><code>data-cff-pagination</code></td><td><?php esc_html_e('Контейнер пагинации', 'custom-facet-filter'); ?></td><td><?php esc_html_e('Плагин вставляет сюда ссылки страниц. Для режима load-more кнопка страниц скрывается.', 'custom-facet-filter'); ?></td></tr>
                    <tr><td><code>data-cff-load-more</code></td><td><?php esc_html_e('Кнопка внутри корня', 'custom-facet-filter'); ?></td><td><?php esc_html_e('Показывает и обрабатывает кнопку добавления следующей порции. Используйте вместе с data-cff-pagination-mode="load-more".', 'custom-facet-filter'); ?></td></tr>
                    <tr><td><code>data-cff-reset</code></td><td><?php esc_html_e('Кнопка внутри корня', 'custom-facet-filter'); ?></td><td><?php esc_html_e('Сбрасывает контролы фасетов, параметры фильтра в URL и страницу к исходному состоянию, затем повторно загружает результаты без фильтров.', 'custom-facet-filter'); ?></td></tr>
                </tbody>
            </table>
        </div>

        <h2><?php esc_html_e('Примеры использования', 'custom-facet-filter'); ?></h2>
        <h3><?php esc_html_e('Полная разметка фильтра', 'custom-facet-filter'); ?></h3>
        <pre><code class="language-html">&lt;section data-cff-post-type="product"
         data-cff-template="<?php echo esc_html($render_settings['engine'] === 'php' ? 'template-parts/product-card.php' : 'product-card.twig'); ?>"
         data-cff-per-page="12"
         data-cff-pagination-mode="pages"&gt;
  &lt;form data-cff-form&gt;
    &lt;div data-cff-options="product_cat"&gt;&lt;/div&gt;
    &lt;div data-cff-options="price"&gt;&lt;/div&gt;
  &lt;button type="submit"&gt;Показать&lt;/button&gt;
  &lt;button type="button" data-cff-reset&gt;Сбросить&lt;/button&gt;
  &lt;/form&gt;
  &lt;p data-cff-status aria-live="polite"&gt;&lt;/p&gt;
  &lt;div data-cff-results&gt;&lt;/div&gt;
  &lt;div data-cff-pagination&gt;&lt;/div&gt;
&lt;/section&gt;</code></pre>
        <p><?php esc_html_e('В PHP-режиме укажите путь относительно корня активной темы. Допустимы файл в корне темы и файлы в подпапках; переход за пределы темы запрещён.', 'custom-facet-filter'); ?></p>

        <h3><?php esc_html_e('PHP-шаблон темы', 'custom-facet-filter'); ?></h3>
        <p><?php esc_html_e('В подключённом PHP-файле доступны $query (WP_Query), $posts (массив WP_Post) и $empty_message. Пример цикла:', 'custom-facet-filter'); ?></p>
        <pre><code class="language-php">&lt;?php if ($query-&gt;have_posts()) : ?&gt;
  &lt;div class="product-grid"&gt;
    &lt;?php while ($query-&gt;have_posts()) : $query-&gt;the_post(); ?&gt;
      &lt;article&gt;
        &lt;a href="&lt;?php the_permalink(); ?&gt;"&gt;
          &lt;?php the_post_thumbnail('medium'); ?&gt;
          &lt;h2&gt;&lt;?php the_title(); ?&gt;&lt;/h2&gt;
        &lt;/a&gt;
      &lt;/article&gt;
    &lt;?php endwhile; ?&gt;
  &lt;/div&gt;
&lt;?php else : ?&gt;
  &lt;p&gt;&lt;?php echo esc_html($empty_message); ?&gt;&lt;/p&gt;
&lt;?php endif; ?&gt;</code></pre>

        <h3><?php esc_html_e('Пользовательские контролы', 'custom-facet-filter'); ?></h3>
        <h3><?php esc_html_e('Checkbox с числом результатов', 'custom-facet-filter'); ?></h3>
        <pre><code class="language-html">&lt;label data-cff-option&gt;
  &lt;input type="checkbox" name="_cff[product_cat][]"
         value="accessories" data-cff-facet="product_cat"&gt;
  Аксессуары (&lt;span data-cff-count&gt;0&lt;/span&gt;)
&lt;/label&gt;</code></pre>

        <h3><?php esc_html_e('Числовой диапазон', 'custom-facet-filter'); ?></h3>
        <pre><code class="language-html">&lt;label&gt;От
  &lt;input type="number" name="_cff[price][min]"
         data-cff-facet="price" data-cff-type="range" data-cff-bound="min"&gt;
&lt;/label&gt;
&lt;label&gt;До
  &lt;input type="number" name="_cff[price][max]"
         data-cff-facet="price" data-cff-type="range" data-cff-bound="max"&gt;
&lt;/label&gt;</code></pre>

        <h3><?php esc_html_e('Сортировка', 'custom-facet-filter'); ?></h3>
        <pre><code class="language-html">&lt;select name="_cff[sort][]" data-cff-facet="sort" data-cff-sort&gt;
  &lt;option value=""&gt;По умолчанию&lt;/option&gt;
  &lt;option value="post_date|DESC"&gt;Сначала новые&lt;/option&gt;
  &lt;option value="post_title|ASC"&gt;По имени: А—Я&lt;/option&gt;
&lt;/select&gt;</code></pre>
        <p><?php esc_html_e('Значения вариантов и их подписи должны совпадать с настройками репитера сортировочного фасета.', 'custom-facet-filter'); ?></p>

        <h3><?php esc_html_e('Кнопка «Показать ещё»', 'custom-facet-filter'); ?></h3>
        <pre><code class="language-html">&lt;section data-cff-post-type="product"
         data-cff-template="<?php echo esc_html($render_settings['engine'] === 'php' ? 'template-parts/product-card.php' : 'product-card.twig'); ?>"
         data-cff-pagination-mode="load-more"&gt;
  &lt;!-- форма, контролы и data-cff-results --&gt;
  &lt;div data-cff-pagination&gt;&lt;/div&gt;
  &lt;button type="button" data-cff-load-more hidden&gt;Показать ещё&lt;/button&gt;
&lt;/section&gt;</code></pre>

        <h2><?php esc_html_e('Поведение и требования', 'custom-facet-filter'); ?></h2>
        <ul>
            <li><?php esc_html_e('Фильтры и страница хранятся в URL; поддерживаются AJAX, Back/Forward и серверный GET fallback.', 'custom-facet-filter'); ?></li>
            <li><?php esc_html_e('Фасеты должны быть созданы в настройках плагина, а их slug в разметке должен совпадать с slug настройки.', 'custom-facet-filter'); ?></li>
            <li><?php esc_html_e('Для полностью своей разметки перечислите используемые фасеты в data-cff-facets корневого элемента и добавьте data-cff-facet на каждый контрол.', 'custom-facet-filter'); ?></li>
            <li><?php esc_html_e('Атрибуты data-cff-results, data-cff-post-type и data-cff-template обязательны для вывода карточек. Формат data-cff-template зависит от выбранного движка.', 'custom-facet-filter'); ?></li>
        </ul>
    </div>
</div>
