/**
 * Custom Headless Facet Filter - WordPress Admin Script
 */
(function($) {
    'use strict';

    $(document).ready(function() {
        initSlugGenerator();
        initOperatorToggle();
        initSourcePicker();
        initReindexModal();
    });

    /**
     * 1. Automatic Slug Generation from Label
     */
    function initSlugGenerator() {
        const $label = $('#cff_label');
        const $slug  = $('#cff_slug');
        const $indicator = $('#cff-slug-auto-indicator');

        if (!$label.length || !$slug.length || $slug.prop('readonly')) {
            return;
        }

        let isManualEdit = false;

        $slug.on('input', function() {
            if ($(this).val().trim() !== '') {
                isManualEdit = true;
                if ($indicator.length) {
                    $indicator.text('(введено вручную)');
                }
            } else {
                isManualEdit = false;
                if ($indicator.length) {
                    $indicator.text('(генерируется автоматически из заголовка)');
                }
            }
        });

        $label.on('input', function() {
            if (isManualEdit) return;

            const text = $(this).val();
            const slug = slugify(text);
            $slug.val(slug);
        });
    }

    function slugify(text) {
        if (!text) return '';

        const cyrToLat = {
            'а': 'a', 'б': 'b', 'в': 'v', 'г': 'g', 'д': 'd', 'е': 'e', 'ё': 'yo',
            'ж': 'zh', 'з': 'z', 'и': 'i', 'й': 'y', 'к': 'k', 'л': 'l', 'м': 'm',
            'н': 'n', 'о': 'o', 'п': 'p', 'р': 'r', 'с': 's', 'т': 't', 'у': 'u',
            'ф': 'f', 'х': 'kh', 'ц': 'ts', 'ч': 'ch', 'ш': 'sh', 'щ': 'shch',
            'ъ': '', 'ы': 'y', 'ь': '', 'э': 'e', 'ю': 'yu', 'я': 'ya'
        };

        let result = text.toLowerCase();
        result = result.split('').map(function(ch) {
            return cyrToLat[ch] !== undefined ? cyrToLat[ch] : ch;
        }).join('');

        return result
            .replace(/[^a-z0-9\s_-]/g, '')
            .trim()
            .replace(/[\s_]+/g, '-')
            .replace(/-+/g, '-');
    }

    function initOperatorToggle() {
        const $uiType = $('#cff_ui_type');
        const $operatorRow = $('#cff_operator_row');
        const $operatorSelect = $('#cff_operator');
        const $sortOptionsRow = $('#cff_sort_options_row');
        const $sourceRow = $('#cff_source_row');
        const $repeater = $('#cff-sort-repeater');

        if (!$uiType.length || !$operatorRow.length) return;

        function addSortRow(fieldType, direction) {
            const template = document.getElementById('cff-sort-row-template');
            if (!template || !$repeater.length) return;

            const index = $repeater.children('.cff-sort-row').length
                ? Math.max(...$repeater.children('.cff-sort-row').map(function() {
                    const match = (this.querySelector('[name]')?.name || '').match(/sort_options\[(\d+)\]/);
                    return match ? Number(match[1]) : -1;
                }).get()) + 1
                : 0;
            const $row = $(template.content.cloneNode(true)).children('.cff-sort-row');
            $row.find('[data-name]').each(function() {
                this.name = `sort_options[${index}][${this.dataset.name}]`;
            });
            $row.find('[data-name="field_type"]').val(fieldType);
            $row.find('[data-name="direction"]').val(direction);
            $repeater.append($row);
            updateSortRow($row);
        }

        function addDefaultSortRows() {
            if ($repeater.children('.cff-sort-row').length) return;
            [
                ['post_date', 'ASC'],
                ['post_date', 'DESC'],
                ['post_title', 'ASC'],
                ['post_title', 'DESC']
            ].forEach(([field, direction]) => addSortRow(field, direction));
        }

        function updateSortRow($row) {
            const isMeta = $row.find('.cff-sort-field-type').val() === 'meta';
            $row.find('.cff-sort-meta-key').toggle(isMeta).prop('required', isMeta);
        }

        function updateState() {
            const val = $uiType.val();
            if (val === 'checkbox') {
                $operatorRow.show();
                $operatorSelect.prop('disabled', false);
            } else {
                $operatorRow.hide();
                $operatorSelect.prop('disabled', true).val('or');
            }
            $sortOptionsRow.toggle(val === 'sort');
            $sortOptionsRow.find(':input').prop('disabled', val !== 'sort');
            $sourceRow.toggle(val !== 'sort');
            if (val === 'sort') {
                $('#cff_source').val('sort:options');
                addDefaultSortRows();
            } else if ($('#cff_source').val().startsWith('sort:')) {
                $('#cff_source').val('');
                $('#cff_source_search').val('');
            }
        }

        $('#cff-sort-add').on('click', () => addSortRow('post_date', 'DESC'));
        $repeater.on('click', '.cff-sort-remove', function() {
            $(this).closest('.cff-sort-row').remove();
        });
        $repeater.on('change', '.cff-sort-field-type', function() {
            updateSortRow($(this).closest('.cff-sort-row'));
        });
        $repeater.children('.cff-sort-row').each(function() { updateSortRow($(this)); });
        $uiType.on('change', updateState);
        updateState();
    }

    function initSourcePicker() {
        const $input = $('#cff_source_search');
        const $source = $('#cff_source');
        const $results = $('#cff_source_results');
        if (!$input.length) return;

        let timer;
        let request;
        const suggestions = [
            ...cffAdmin.sources.taxonomies,
            ...cffAdmin.sources.popularMeta
        ];

        function show(items, heading) {
            $results.empty();
            if (heading) $results.append($('<strong class="cff-source-heading"></strong>').text(heading));
            items.forEach(function(item) {
                $('<button type="button" class="cff-source-option" role="option"></button>')
                    .text(item.label)
                    .attr('data-source', item.id)
                    .appendTo($results);
            });
            $results.prop('hidden', !items.length);
            $input.attr('aria-expanded', items.length ? 'true' : 'false');
        }

        $input.on('focus', function() {
            show(suggestions, 'Таксономии и популярные поля');
        }).on('input', function() {
            const term = this.value.trim();
            $source.val('');
            clearTimeout(timer);

            const matching = suggestions.filter(item => item.label.toLowerCase().includes(term.toLowerCase()) || item.id.toLowerCase().includes(term.toLowerCase()));
            if (term.length < 2) {
                show(matching, 'Таксономии и популярные поля');
                return;
            }

            show(matching, 'Таксономии и популярные поля');
            timer = setTimeout(function() {
                if (request) request.abort();
                request = $.get(cffAdmin.ajaxUrl, {
                    action: 'cff_search_meta_keys',
                    nonce: cffAdmin.sourceNonce,
                    term: term
                }).done(function(response) {
                    if (!response.success) return;
                    const meta = response.data.map(key => ({id: 'meta:' + key, label: 'Custom field: ' + key}));
                    const combined = [...matching, ...meta.filter(item => !matching.some(match => match.id === item.id))];
                    show(combined, 'Найденные поля');
                });
            }, 180);
        });

        $results.on('click', '.cff-source-option', function() {
            $source.val(this.dataset.source);
            $input.val($(this).text());
            $results.prop('hidden', true);
            $input.attr('aria-expanded', 'false');
        });

        $(document).on('click', function(event) {
            if (!$(event.target).closest('#cff_source_search, #cff_source_results').length) {
                $results.prop('hidden', true);
                $input.attr('aria-expanded', 'false');
            }
        });

        $('#cff-facet-form').on('submit', function(event) {
            if ($('#cff_ui_type').val() !== 'sort' && !$source.val()) {
                event.preventDefault();
                $input[0].setCustomValidity('Выберите источник данных из списка.');
                $input[0].reportValidity();
            }
        });
        $input.on('input', function() { this.setCustomValidity(''); });

        if ($source.val()) {
            $input.val(suggestions.find(item => item.id === $source.val())?.label || $input.val());
        }
    }

    function initReindexModal() {
        const $openBtn  = $('#cff-open-reindex-modal');
        const $modal    = $('#cff-reindex-modal');
        const $closeBtn = $('#cff-close-modal-btn');
        const $startBtn = $('#cff-start-reindex-btn');
        const $bar      = $('#cff-progress-bar');
        const $text     = $('#cff-progress-text');

        if (!$openBtn.length || !$modal.length) return;

        $openBtn.on('click', function() {
            $modal.fadeIn(150);
            $bar.css('width', '0%');
            $text.text('Готов к запуску...');
            $startBtn.prop('disabled', false).text('Начать индексацию');
        });

        $closeBtn.on('click', function() {
            $modal.fadeOut(150);
        });

        $modal.find('.cff-modal-overlay').on('click', function() {
            $modal.fadeOut(150);
        });

        $startBtn.on('click', function() {
            $startBtn.prop('disabled', true).text('Идет обработка...');
            $text.text('Инициализация базы и расчет записей...');
            $bar.css('width', '5%');

            $.ajax({
                url: cffAdmin.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'cff_reindex_batch',
                    step: 'init',
                    nonce: cffAdmin.nonce
                },
                success: function(resp) {
                    if (resp.success) {
                        const total = resp.data.total_posts;
                        if (total === 0) {
                            $bar.css('width', '100%');
                            $text.text('Опубликованных записей не найдено. Индекс пуст.');
                            $startBtn.prop('disabled', false).text('Готово');
                            return;
                        }
                        processBatch(0, total);
                    } else {
                        handleError(resp.data?.message || cffAdmin.i18n.error);
                    }
                },
                error: function() {
                    handleError(cffAdmin.i18n.error);
                }
            });
        });

        function processBatch(offset, total) {
            const batchLimit = 50;
            const pct = Math.min(98, Math.round((offset / total) * 100));
            $bar.css('width', pct + '%');
            $text.text('Индексация: ' + offset + ' из ' + total + ' записей (' + pct + '%)...');

            $.ajax({
                url: cffAdmin.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'cff_reindex_batch',
                    step: 'process',
                    offset: offset,
                    limit: batchLimit,
                    nonce: cffAdmin.nonce
                },
                success: function(resp) {
                    if (resp.success) {
                        if (resp.data.is_finished || resp.data.next_offset >= total) {
                            $bar.css('width', '100%');
                            $text.html('<strong style="color:#28a745;">' + cffAdmin.i18n.completed + '</strong> Обработано записей: ' + total);
                            $startBtn.prop('disabled', false).text('Обновить страницу').off('click').on('click', function() {
                                window.location.reload();
                            });
                        } else {
                            processBatch(resp.data.next_offset, total);
                        }
                    } else {
                        handleError(resp.data?.message || cffAdmin.i18n.error);
                    }
                },
                error: function() {
                    handleError(cffAdmin.i18n.error);
                }
            });
        }

        function handleError(msg) {
            $bar.css('background-color', '#dc3545');
            $text.html('<span style="color:#dc3545;">' + msg + '</span>');
            $startBtn.prop('disabled', false).text('Повторить');
        }
    }

})(jQuery);
