=== Custom Facet Filter ===
Contributors: web-steps
Tags: headless, facet, filter, rest api, smart counts, indexing
Requires at least: 5.8
Tested up to: 6.7
Requires PHP: 7.4
Stable tag: 1.6.1
License: GPLv2 or later

Плагин фасетной фильтрации на WP REST API с плоской таблицей индексации и подключением кастомной верстки через data-атрибуты.

== REST и MCP ==

Плагин отдаёт настройку фильтра, переиндексацию и справочник HTML-атрибутов через закрытый REST и WordPress Abilities для MCP-клиентов.

Публичный фильтр не требует авторизации: POST /wp-json/custom-facets/v1/filter и POST /wp-json/custom-facets/v1/render. Новые маршруты настройки требуют право manage_options.

= REST =

* GET /wp-json/custom-facets/v1/status — версия, индекс, движок шаблонов
* GET|POST /wp-json/custom-facets/v1/facets и GET|PUT|PATCH|DELETE /wp-json/custom-facets/v1/facets/{slug} — чтение и правка фасетов
* GET /wp-json/custom-facets/v1/sources — таксономии, поля ACF и WooCommerce
* GET|POST /wp-json/custom-facets/v1/settings — движок twig или php
* POST /wp-json/custom-facets/v1/reindex — пересборка индекса
* GET /wp-json/custom-facets/v1/markup — атрибуты data-cff-*, slug фасетов, URL-параметры и готовые HTML-фрагменты

= Abilities =

Категория custom-facet-filter. У abilities включены флаги public, show_in_rest и mcp.public. MCP-клиенты WordPress находят их через Abilities API. Вызов через Abilities REST: GET или POST /wp-json/wp-abilities/v1/abilities/{name}/run.

* custom-facet-filter/get-status
* custom-facet-filter/list-facets
* custom-facet-filter/get-facet
* custom-facet-filter/save-facet
* custom-facet-filter/delete-facet
* custom-facet-filter/list-sources
* custom-facet-filter/get-settings
* custom-facet-filter/save-settings
* custom-facet-filter/reindex
* custom-facet-filter/get-markup

get-markup возвращает справочник атрибутов и HTML под текущие фасеты: например для price это data-cff-options="price" и поля data-cff-bound="min|max". После сохранения фасета в ответе есть reindex_required: true. Если переиндексация не успела закончиться, повторите вызов с reset=false и offset=next_offset.

== Frontend ==

JavaScript подключается плагином. На странице темы добавьте корневой элемент с типом записей, а data-cff-results="шаблон" укажите на контейнере результатов: значение задаёт шаблон, сам элемент служит местом вставки карточек. В режиме Twig (Timber) укажите имя шаблона из templates/parts; в режиме PHP — путь к PHP-шаблону относительно корня активной темы.

<section data-cff-post-type="product" data-cff-per-page="12">
  <form>
    <div data-cff-options="product_cat">
      <label><input type="checkbox"> <span data-cff-label></span> (<span data-cff-count></span>)</label>
    </div>
    <div data-cff-options="price">
      <label>От <input type="number" data-cff-bound="min"></label>
      <label>До <input type="number" data-cff-bound="max"></label>
    </div>
  </form>
  <p data-cff-status><span data-cff-total></span></p>
  <div data-cff-results="product-card.twig"></div>
  <nav class="pagination" aria-label="Страницы каталога" data-cff-pagination>
    <a href="#" data-cff-prev>←</a>
    <span class="pagination-pages" data-cff-pages>
      <a class="current" href="#" aria-current="page"><span>1</span></a>
    </span>
    <a href="#" data-cff-next>→</a>
  </nav>
</section>

data-cff-options="slug" связывает контролы с настройкой фасета. Контролы размещаются внутри соответствующего контейнера; первый дочерний элемент используется как шаблон пункта списка. Пустой контейнер не создаёт контролы автоматически. Тип checkbox или radio задаётся в input шаблона. Для radio- и select-фасетов подпись варианта без выбора настраивается в поле «Подпись пустого значения» (по умолчанию «Все»). Поле диапазона определяется атрибутом data-cff-bound="min" или "max"; укажите его вместе с data-cff-options на каждом числовом поле. Кастомный select определяется наличием data-cff-select внутри data-cff-options; его первый дочерний элемент клонируется как пункт, а data-cff-select-label выводит текущую подпись. Для ручного применения добавьте кнопке data-cff-show — тогда изменение значений и submit формы не запускают фильтрацию до клика по ней. Для общего количества найденных записей используйте data-cff-total.

Twig-шаблон получает массив Timber-записей в переменной posts. В PHP-режиме значение data-cff-results указывает файл с расширением .php внутри активной темы (например, product-card.php или template-parts/product-card.php). PHP-шаблон получает $query (WP_Query), $posts (массив WP_Post) и $empty_message. Пути за пределы темы запрещены.

Фильтр и номер страницы хранятся в URL в формате FacetWP: `_<slug>=value1%2Cvalue2`, диапазон — `_<slug>=min%2Cmax`, страница — `_paged=2`. Например, несколько значений: `?_category=marshruty&_post_tag=vdohnovenie%2Cladoga`. Значения, содержащие не-ASCII или небезопасные символы, представляются MD5-хэшем, как в FacetWP. Имя параметра — slug фасета в нижнем регистре с начальным `_`; дефисы в slug преобразуются в подчёркивания. Старый формат намеренно не поддерживается. Режим пагинации определяется разметкой: data-cff-pagination включает страницы, data-cff-load-more — кнопку дозагрузки. Для собственной разметки пагинации добавьте data-cff-pages на список страниц, вложите в него один элемент-ссылку как шаблон и при необходимости отметьте ссылки data-cff-prev/data-cff-next. Элемент пагинации должен оставаться в DOM: видимостью управляет JavaScript. Фасет UI Type «Сортировка» использует репитер: в каждой строке задаются поле (дата, имя записи или числовое meta-поле), направление ASC/DESC и необязательная подпись. При переключении на сортировку автоматически добавляются четыре отдельные строки: дата ASC/DESC и имя записи ASC/DESC. В режиме сортировки общий источник скрыт — поле задаётся в каждой строке репитера. При первой активации список фасетов пуст.


== Установка и обновления ==

Скачайте установочный ZIP из https://github.com/antonvyukov/custom-facet-filter/releases/latest и загрузите его через «Плагины → Добавить новый → Загрузить плагин». После активации откройте «Инструменты → Фильтр записей», настройте фасеты и пересоберите индекс. Для интеграции темы используйте встроенную документацию.

С версии 1.6.1 обновления доступны из GitHub Releases в штатном интерфейсе WordPress. При переходе с более старой версии однократно замените плагин установочным ZIP вручную. Для работы механизма нужны исходящие HTTPS-запросы к GitHub; API-ключ не нужен.

== Changelog ==

= 1.6.1 =
* Проверка стабильных релизов и штатное обновление через GitHub.
* Документация, сборка установочного ZIP и автоматическая публикация по тегу.
