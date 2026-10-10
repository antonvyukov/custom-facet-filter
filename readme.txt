=== Custom Headless Facet Filter ===
Contributors: seniorarchitect
Tags: headless, facet, filter, rest api, smart counts, indexing
Requires at least: 5.8
Tested up to: 6.7
Requires PHP: 7.4
Stable tag: 1.5.8
License: GPLv2 or later

Фасетная фильтрация WordPress через REST API с индексированием значений и AJAX.

== Frontend ==

JavaScript подключается плагином. На странице темы добавьте корневой элемент с типом записей и атрибутом data-cff-template. В режиме Twig (Timber) укажите имя шаблона из templates/parts; в режиме PHP — путь к PHP-шаблону относительно корня активной темы.

<section data-cff-post-type="product" data-cff-template="product-card.twig" data-cff-per-page="12" data-cff-pagination-mode="pages">
  <form data-cff-form>
    <div data-cff-options="product_cat"></div>
    <div data-cff-options="price"></div>
  </form>
  <p data-cff-status></p>
  <div data-cff-results></div>
  <div data-cff-pagination></div>
  <button type="button" data-cff-load-more hidden>Показать ещё</button>
</section>

data-cff-options автоматически строит контролы по настройкам фасетов. Для своей разметки укажите перечисленные фасеты в data-cff-facets и используйте input с data-cff-facet="slug". Диапазон дополнительно требует data-cff-type="range" и data-cff-bound="min" или "max". Для счётчиков значений можно указать data-cff-option на контейнере и data-cff-count на элементе счётчика.

Twig-шаблон получает массив Timber-записей в переменной posts. В PHP-режиме атрибут data-cff-template указывает произвольный файл с расширением .php внутри активной темы (например, product-card.php или template-parts/product-card.php). PHP-шаблон получает $query (WP_Query), $posts (массив WP_Post) и $empty_message. Пути за пределы темы запрещены.

Фильтр и номер страницы хранятся в URL (`_cff`, `_cff_page`), поэтому доступны обычные перезагружаемые ссылки. Пагинация: `data-cff-pagination-mode="pages"` или `data-cff-pagination-mode="load-more"`. Фасет UI Type «Сортировка» использует репитер: в каждой строке задаются поле (дата, имя записи или числовое meta-поле), направление ASC/DESC и необязательная подпись. При переключении на сортировку автоматически добавляются четыре отдельные строки: дата ASC/DESC и имя записи ASC/DESC. В режиме сортировки общий источник скрыт — поле задаётся в каждой строке репитера. При первой активации список фасетов пуст.
