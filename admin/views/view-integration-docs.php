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

        <h2><?php esc_html_e('REST и MCP', 'custom-facet-filter'); ?></h2>
        <p><?php esc_html_e('Публичный фильтр по-прежнему работает через POST /wp-json/custom-facets/v1/filter. Настройка фасетов, переиндексация и справочник атрибутов доступны только пользователю с правом manage_options.', 'custom-facet-filter'); ?></p>
        <div class="cff-docs-table-wrap">
            <table class="widefat striped cff-docs-table">
                <thead><tr><th><?php esc_html_e('Маршрут', 'custom-facet-filter'); ?></th><th><?php esc_html_e('Ability', 'custom-facet-filter'); ?></th><th><?php esc_html_e('Назначение', 'custom-facet-filter'); ?></th></tr></thead>
                <tbody>
                    <tr><td><code>GET /custom-facets/v1/status</code></td><td><code>custom-facet-filter/get-status</code></td><td><?php esc_html_e('Версия, статистика индекса, движок шаблонов и список маршрутов.', 'custom-facet-filter'); ?></td></tr>
                    <tr><td><code>GET /custom-facets/v1/facets</code></td><td><code>custom-facet-filter/list-facets</code></td><td><?php esc_html_e('Список настроенных фасетов: slug, источник, тип, URL-параметр.', 'custom-facet-filter'); ?></td></tr>
                    <tr><td><code>GET /custom-facets/v1/facets/{slug}</code></td><td><code>custom-facet-filter/get-facet</code></td><td><?php esc_html_e('Один фасет по slug.', 'custom-facet-filter'); ?></td></tr>
                    <tr><td><code>POST /custom-facets/v1/facets</code></td><td><code>custom-facet-filter/save-facet</code></td><td><?php esc_html_e('Создать или обновить фасет. Пропущенные поля при обновлении сохраняются. После смены источника запустите переиндексацию.', 'custom-facet-filter'); ?></td></tr>
                    <tr><td><code>DELETE /custom-facets/v1/facets/{slug}</code></td><td><code>custom-facet-filter/delete-facet</code></td><td><?php esc_html_e('Удалить фасет и его строки индекса.', 'custom-facet-filter'); ?></td></tr>
                    <tr><td><code>GET /custom-facets/v1/sources</code></td><td><code>custom-facet-filter/list-sources</code></td><td><?php esc_html_e('Таксономии, поля ACF и WooCommerce для выбора source.', 'custom-facet-filter'); ?></td></tr>
                    <tr><td><code>GET|POST /custom-facets/v1/settings</code></td><td><code>custom-facet-filter/get-settings</code>, <code>save-settings</code></td><td><?php esc_html_e('Глобальный движок шаблонов: twig или php.', 'custom-facet-filter'); ?></td></tr>
                    <tr><td><code>POST /custom-facets/v1/reindex</code></td><td><code>custom-facet-filter/reindex</code></td><td><?php esc_html_e('Пересобрать индекс. По умолчанию очищает таблицу и обрабатывает записи пакетами. Если ответ is_finished=false, повторите запрос с reset=false и offset=next_offset.', 'custom-facet-filter'); ?></td></tr>
                    <tr><td><code>GET /custom-facets/v1/markup</code></td><td><code>custom-facet-filter/get-markup</code></td><td><?php esc_html_e('Справочник data-cff-* атрибутов, slug текущих фасетов и готовые HTML-фрагменты для вёрстки.', 'custom-facet-filter'); ?></td></tr>
                </tbody>
            </table>
        </div>
        <p><?php esc_html_e('Abilities открыты для REST и MCP: meta.public, show_in_rest и mcp.public. Вызов через Abilities REST: GET или POST /wp-json/wp-abilities/v1/abilities/{name}/run.', 'custom-facet-filter'); ?></p>

        <h2><?php esc_html_e('Как подключить фильтр', 'custom-facet-filter'); ?></h2>
        <p><?php esc_html_e('Скрипт плагина автоматически находит каждый корневой контейнер с data-cff-post-type.', 'custom-facet-filter'); ?></p>
        <p><?php esc_html_e('Добавьте внутрь контейнера элементы управления и область результатов.', 'custom-facet-filter'); ?></p>

        <p><?php esc_html_e('Можно использовать полностью собственные селекты: плагин подключит вашу HTML-разметку, будет управлять вариантами, выбранным значением и фильтрацией. Для этого используйте data-cff-options, data-cff-select, data-cff-select-toggle и data-cff-select-label.', 'custom-facet-filter'); ?></p>
        <p><?php esc_html_e('Укажите data-cff-results на блоке результатов и задайте ему имя Twig/PHP-шаблона: содержимое этого блока будет обновляться фильтром. Для шаблона пункта фасета отдельный атрибут не нужен: используется первый дочерний элемент контейнера data-cff-options.', 'custom-facet-filter'); ?></p>

        <h2><?php esc_html_e('Справочник атрибутов', 'custom-facet-filter'); ?></h2>
        <div class="cff-docs-table-wrap">
            <table class="widefat striped cff-docs-table">
                <thead><tr><th><?php esc_html_e('Атрибут / селектор', 'custom-facet-filter'); ?></th><th><?php esc_html_e('Где указывать', 'custom-facet-filter'); ?></th><th><?php esc_html_e('Назначение', 'custom-facet-filter'); ?></th></tr></thead>
                <tbody>
                    <tr class="cff-docs-section-row"><th colspan="3"><?php esc_html_e('Подключение и выдача результатов', 'custom-facet-filter'); ?></th></tr>
                    <tr><td><code>data-cff-post-type</code></td><td><?php esc_html_e('Корневой элемент', 'custom-facet-filter'); ?></td><td><?php esc_html_e('Обязательный. Тип записей WordPress для поиска, например product, post или page. Инициализирует фильтр; отдельный маркер data-cff не требуется.', 'custom-facet-filter'); ?></td></tr>
                    <tr><td><code>data-cff-results="шаблон.twig|путь.php"</code></td><td><?php esc_html_e('Блок результатов', 'custom-facet-filter'); ?></td><td><?php esc_html_e('Обязательный. Значение задаёт шаблон, а сам элемент — контейнер, внутрь которого загружаются карточки. Twig: имя .twig-файла в templates/parts/. PHP: относительный путь к .php-файлу внутри темы.', 'custom-facet-filter'); ?></td></tr>
                    <tr><td><code>data-cff-per-page</code></td><td><?php esc_html_e('Корневой элемент', 'custom-facet-filter'); ?></td><td><?php esc_html_e('Количество записей на страницу (от 1 до 100). По умолчанию 12.', 'custom-facet-filter'); ?></td></tr>
                    <tr><td><code>data-cff-facets="slug1,slug2"</code></td><td><?php esc_html_e('Корневой элемент', 'custom-facet-filter'); ?></td><td><?php esc_html_e('Необязательный список разрешённых slug фасетов через запятую. Без атрибута доступны все фасеты.', 'custom-facet-filter'); ?></td></tr>
                    <tr><td><?php esc_html_e('Первый form', 'custom-facet-filter'); ?></td><td><?php esc_html_e('Внутри корневого элемента', 'custom-facet-filter'); ?></td><td><?php esc_html_e('Необязателен. Его submit запускает AJAX-фильтрацию.', 'custom-facet-filter'); ?></td></tr>

                    <tr class="cff-docs-section-row"><th colspan="3"><?php esc_html_e('Фасеты и фильтрация', 'custom-facet-filter'); ?></th></tr>
                    <tr><td><code>data-cff-options="slug"</code></td><td><?php esc_html_e('Контейнер фасета', 'custom-facet-filter'); ?></td><td><?php esc_html_e('Идентифицирует фасет и связывает его с вложенными input/select. Если есть разметка опций, первый дочерний элемент контейнера (или списка data-cff-select) используется как шаблон. Поддерживает checkbox, radio, select, slider и sort.', 'custom-facet-filter'); ?></td></tr>
                    <tr><td><code>data-cff-bound="min|max"</code></td><td><?php esc_html_e('Поле числового диапазона', 'custom-facet-filter'); ?></td><td><?php esc_html_e('Сам по себе определяет поле диапазона: min — нижняя граница, max — верхняя. Укажите на обоих полях вместе с data-cff-options.', 'custom-facet-filter'); ?></td></tr>

                    <tr class="cff-docs-section-row"><th colspan="3"><?php esc_html_e('Кастомные checkbox/radio и шаблоны опций', 'custom-facet-filter'); ?></th></tr>
                    <tr><td><?php esc_html_e('Подпись пустого значения', 'custom-facet-filter'); ?></td><td><?php esc_html_e('Настройка radio- или select-фасета', 'custom-facet-filter'); ?></td><td><?php esc_html_e('Текст варианта без выбора: radio-опция сброса, пустая опция обычного select или начальная подпись кастомного select. По умолчанию «Все».', 'custom-facet-filter'); ?></td></tr>
                    <tr><td><?php esc_html_e('Первый дочерний элемент', 'custom-facet-filter'); ?></td><td><?php esc_html_e('Контейнер опций или списка data-cff-select', 'custom-facet-filter'); ?></td><td><?php esc_html_e('Шаблон пункта для значений фасета. Тип вложенного input (checkbox или radio) берётся из разметки. Для radio-шаблона добавляется опция сброса с подписью из настройки фасета.', 'custom-facet-filter'); ?></td></tr>
                    <tr><td><code>data-cff-label</code></td><td><?php esc_html_e('Элемент подписи в шаблоне', 'custom-facet-filter'); ?></td><td><?php esc_html_e('Необязательная точка для подстановки названия, когда текст нельзя записать в сам пункт. Если пункт целиком содержит только подпись, атрибут не нужен.', 'custom-facet-filter'); ?></td></tr>
                    <tr><td><code>data-cff-active-class="class-name"</code></td><td><?php esc_html_e('Контейнер опций', 'custom-facet-filter'); ?></td><td><?php esc_html_e('Необязательно переопределяет CSS-класс активного пункта. По умолчанию используется active, поэтому явно писать data-cff-active-class="active" не нужно.', 'custom-facet-filter'); ?></td></tr>

                    <tr class="cff-docs-section-row"><th colspan="3"><?php esc_html_e('Кастомный select', 'custom-facet-filter'); ?></th></tr>
                    <tr><td><code>data-cff-select</code></td><td><?php esc_html_e('Список пунктов внутри data-cff-options', 'custom-facet-filter'); ?></td><td><?php esc_html_e('Вместе с data-cff-options определяет кастомный select. Первый дочерний элемент используется как шаблон пункта.', 'custom-facet-filter'); ?></td></tr>
                    <tr><td><code>data-cff-select-toggle</code></td><td><?php esc_html_e('Кнопка открытия списка', 'custom-facet-filter'); ?></td><td><?php esc_html_e('Обязательный маркер кнопки. Скрипт обновляет aria-expanded и закрывает список по Escape или клику снаружи.', 'custom-facet-filter'); ?></td></tr>
                    <tr><td><code>data-cff-select-label</code></td><td><?php esc_html_e('Текущая подпись кастомного select', 'custom-facet-filter'); ?></td><td><?php esc_html_e('Показывает подпись выбранного пункта кастомного выпадающего списка.', 'custom-facet-filter'); ?></td></tr>
                    <tr><td><code>data-cff-placeholder="Текст"</code></td><td><?php esc_html_e('Подпись custom select', 'custom-facet-filter'); ?></td><td><?php esc_html_e('Необязательный текст для состояния без выбора. Без него сохраняется исходный текст внутри data-cff-select-label.', 'custom-facet-filter'); ?></td></tr>
                    <tr><td><code>data-cff-label</code></td><td><?php esc_html_e('Элемент подписи в шаблоне пункта', 'custom-facet-filter'); ?></td><td><?php esc_html_e('Необязательная точка для подстановки названия, если оно не является единственным текстом пункта.', 'custom-facet-filter'); ?></td></tr>

                    <tr class="cff-docs-section-row"><th colspan="3"><?php esc_html_e('Счётчики и состояние фильтра', 'custom-facet-filter'); ?></th></tr>
                    <tr><td><code>data-cff-count</code></td><td><?php esc_html_e('Элемент числа внутри варианта/шаблона', 'custom-facet-filter'); ?></td><td><?php esc_html_e('Показывает количество записей для этого значения фасета.', 'custom-facet-filter'); ?></td></tr>
                    <tr><td><code>data-cff-total</code></td><td><?php esc_html_e('Любой элемент внутри корня', 'custom-facet-filter'); ?></td><td><?php esc_html_e('Выводит общее количество найденных записей и обновляется после каждого фильтра. Счётчик может находиться вне элемента data-cff-status.', 'custom-facet-filter'); ?></td></tr>
                    <tr><td><code>data-cff-status</code></td><td><?php esc_html_e('Любой элемент внутри корня', 'custom-facet-filter'); ?></td><td><?php esc_html_e('Необязательный статус: число результатов, состояние загрузки или сообщение об ошибке.', 'custom-facet-filter'); ?></td></tr>

                    <tr class="cff-docs-section-row"><th colspan="3"><?php esc_html_e('Пагинация и сброс', 'custom-facet-filter'); ?></th></tr>
                    <tr><td><code>data-cff-pagination</code>, <code>data-cff-pages</code></td><td><?php esc_html_e('Контейнер пагинации и номеров страниц', 'custom-facet-filter'); ?></td><td><?php esc_html_e('Включает постраничную навигацию. Если внутри data-cff-pages есть первый элемент-ссылка, плагин клонирует его для номеров страниц и сохраняет вашу разметку; data-cff-prev и data-cff-next отмечают ссылки назад/вперёд. Контейнер должен оставаться в DOM — его видимостью управляет плагин. Без этих маркеров плагин выводит собственную пагинацию.', 'custom-facet-filter'); ?></td></tr>
                    <tr><td><code>data-cff-load-more</code></td><td><?php esc_html_e('Кнопка внутри корня', 'custom-facet-filter'); ?></td><td><?php esc_html_e('Включает режим загрузки следующей порции; определяется автоматически по наличию кнопки. Для режима только с кнопкой не добавляйте data-cff-pagination.', 'custom-facet-filter'); ?></td></tr>
                    <tr><td><code>data-cff-reset</code></td><td><?php esc_html_e('Кнопка внутри корня', 'custom-facet-filter'); ?></td><td><?php esc_html_e('Сбрасывает контролы фасетов, параметры фильтра в URL и страницу к исходному состоянию, затем повторно загружает результаты без фильтров.', 'custom-facet-filter'); ?></td></tr>
                    <tr><td><code>data-cff-show</code></td><td><?php esc_html_e('Кнопка внутри формы фасетов', 'custom-facet-filter'); ?></td><td><?php esc_html_e('Включает ручное применение: изменения фасетов не фильтруют автоматически, запрос выполняется по клику. При наличии этой кнопки submit формы тоже не применяет фильтр.', 'custom-facet-filter'); ?></td></tr>
                </tbody>
            </table>
        </div>

        <h2><?php esc_html_e('Примеры использования', 'custom-facet-filter'); ?></h2>
        <h3><?php esc_html_e('Полная разметка фильтра', 'custom-facet-filter'); ?></h3>
        <pre><code class="language-html">&lt;section data-cff-post-type="product" data-cff-per-page="12"&gt;
  &lt;form&gt;
    &lt;div data-cff-options="product_cat"&gt;
      &lt;label&gt;&lt;input type="checkbox"&gt; &lt;span data-cff-label&gt;&lt;/span&gt; (&lt;span data-cff-count&gt;&lt;/span&gt;)&lt;/label&gt;
    &lt;/div&gt;
    &lt;div data-cff-options="price"&gt;
      &lt;label&gt;От &lt;input type="number" data-cff-bound="min"&gt;&lt;/label&gt;
      &lt;label&gt;До &lt;input type="number" data-cff-bound="max"&gt;&lt;/label&gt;
    &lt;/div&gt;
    &lt;button type="button" data-cff-show&gt;Показать результаты&lt;/button&gt;
    &lt;button type="button" data-cff-reset&gt;Сбросить&lt;/button&gt;
  &lt;/form&gt;
  &lt;p data-cff-status aria-live="polite"&gt;Найдено: &lt;span data-cff-total&gt;&lt;/span&gt;&lt;/p&gt;
  &lt;div data-cff-results="<?php echo esc_html($render_settings['engine'] === 'php' ? 'template-parts/product-card.php' : 'product-card.twig'); ?>"&gt;&lt;/div&gt;
  &lt;nav class="pagination" aria-label="Страницы каталога" data-cff-pagination&gt;
    &lt;a href="#" data-cff-prev&gt;←&lt;/a&gt;
    &lt;span class="pagination-pages" data-cff-pages&gt;
      &lt;a class="current" href="#" aria-current="page"&gt;&lt;span&gt;1&lt;/span&gt;&lt;/a&gt;
    &lt;/span&gt;
    &lt;a href="#" data-cff-next&gt;→&lt;/a&gt;
  &lt;/nav&gt;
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
        <pre><code class="language-html">&lt;div data-cff-options="product_cat"&gt;
  &lt;label&gt;
    &lt;input type="checkbox" value="accessories"&gt;
    Аксессуары (&lt;span data-cff-count&gt;0&lt;/span&gt;)
  &lt;/label&gt;
&lt;/div&gt;</code></pre>

        <h3><?php esc_html_e('Кастомные checkbox/radio из шаблона', 'custom-facet-filter'); ?></h3>
        <pre><code class="language-html">&lt;div data-cff-options="product_cat"&gt;
  &lt;label class="filter-option"&gt;
    &lt;input type="checkbox"&gt;
    &lt;span data-cff-label&gt;&lt;/span&gt;
    &lt;span data-cff-count&gt;&lt;/span&gt;
  &lt;/label&gt;
&lt;/div&gt;</code></pre>
        <p><?php esc_html_e('Первый дочерний элемент контейнера используется как шаблон пункта, а остальные элементы заменяются сгенерированными значениями. Slug наследуется вложенными input от data-cff-options. Задайте тип checkbox или radio непосредственно в input шаблона. Активный вариант получает класс active.', 'custom-facet-filter'); ?></p>

        <h3><?php esc_html_e('Радио с опцией «Все»', 'custom-facet-filter'); ?></h3>
        <pre><code class="language-html">&lt;div data-cff-options="post_tag"&gt;
  &lt;label class="filter-option"&gt;
    &lt;input type="radio"&gt;
    &lt;span data-cff-label&gt;&lt;/span&gt;
  &lt;/label&gt;
&lt;/div&gt;</code></pre>
        <p><?php esc_html_e('Подпись опции сброса настраивается в редактировании radio-фасета. По умолчанию — «Все». Опция добавляется первой, выбрана при отсутствии фильтра и очищает фасет при выборе.', 'custom-facet-filter'); ?></p>

        <h3><?php esc_html_e('Кастомный select из div/a', 'custom-facet-filter'); ?></h3>
        <pre><code class="language-html">&lt;div data-cff-options="product_cat"&gt;
  &lt;button type="button" data-cff-select-toggle&gt;&lt;span data-cff-select-label&gt;Выберите…&lt;/span&gt;&lt;/button&gt;
  &lt;div data-cff-select&gt;
    &lt;div&gt;
      &lt;span data-cff-label&gt;&lt;/span&gt; (&lt;span data-cff-count&gt;&lt;/span&gt;)
    &lt;/div&gt;
  &lt;/div&gt;
&lt;/div&gt;</code></pre>
        <p><?php esc_html_e('Наличие data-cff-select внутри контейнера data-cff-options определяет кастомный select. Первый дочерний элемент списка используется как шаблон пункта. Для фасета типа «Select» начальная подпись и пустой вариант берутся из настройки подписи пустого значения (по умолчанию «Все»).', 'custom-facet-filter'); ?></p>

        <h3><?php esc_html_e('Числовой диапазон', 'custom-facet-filter'); ?></h3>
        <pre><code class="language-html">&lt;div data-cff-options="price"&gt;
  &lt;label&gt;От &lt;input type="number" data-cff-bound="min"&gt;&lt;/label&gt;
  &lt;label&gt;До &lt;input type="number" data-cff-bound="max"&gt;&lt;/label&gt;
&lt;/div&gt;</code></pre>

        <h3><?php esc_html_e('Сортировка', 'custom-facet-filter'); ?></h3>
        <pre><code class="language-html">&lt;div data-cff-options="sort"&gt;
  &lt;select name="_sort"&gt;
  &lt;option value=""&gt;По умолчанию&lt;/option&gt;
  &lt;option value="post_date|DESC"&gt;Сначала новые&lt;/option&gt;
  &lt;option value="post_title|ASC"&gt;По имени: А—Я&lt;/option&gt;
  &lt;/select&gt;
&lt;/div&gt;</code></pre>
        <p><?php esc_html_e('Значения вариантов и их подписи должны совпадать с настройками репитера сортировочного фасета.', 'custom-facet-filter'); ?></p>

        <h3><?php esc_html_e('Кнопка «Показать ещё»', 'custom-facet-filter'); ?></h3>
        <pre><code class="language-html">&lt;section data-cff-post-type="product"&gt;
  &lt;!-- форма и контролы --&gt;
  &lt;div data-cff-results="<?php echo esc_html($render_settings['engine'] === 'php' ? 'template-parts/product-card.php' : 'product-card.twig'); ?>"&gt;&lt;/div&gt;
  &lt;button type="button" data-cff-load-more hidden&gt;Показать ещё&lt;/button&gt;
&lt;/section&gt;</code></pre>

        <h2><?php esc_html_e('Поведение и требования', 'custom-facet-filter'); ?></h2>
        <ul>
            <li><?php esc_html_e('Фильтры используют формат FacetWP: _slug=value1%2Cvalue2; номер страницы — _paged. Поддерживаются AJAX и Back/Forward.', 'custom-facet-filter'); ?></li>
            <li><?php esc_html_e('Фасеты должны быть созданы в настройках плагина, а их slug в разметке должен совпадать с slug настройки.', 'custom-facet-filter'); ?></li>
            <li><?php esc_html_e('Для полностью своей разметки перечислите используемые фасеты в data-cff-facets корневого элемента. Все контролы должны находиться внутри соответствующего data-cff-options.', 'custom-facet-filter'); ?></li>
            <li><?php esc_html_e('Для вывода карточек обязательны data-cff-post-type и data-cff-results на контейнере результатов. Значение data-cff-results зависит от выбранного движка.', 'custom-facet-filter'); ?></li>
        </ul>
    </div>
</div>
