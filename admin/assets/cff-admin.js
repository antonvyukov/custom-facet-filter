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
        if (!$label.length || !$slug.length || $slug.prop('readonly')) {
            return;
        }

        let isManualEdit = false;

        $slug.on('input', function() {
            isManualEdit = $(this).val().trim() !== '';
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
        const $allLabelRow = $('#cff_all_label_row');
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
            const hasAllLabel = val === 'radio' || val === 'select';
            $allLabelRow.toggle(hasAllLabel);
            $allLabelRow.find(':input').prop('disabled', !hasAllLabel);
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
        const $type = $('#cff_source_type');
        if (!$input.length || !$type.length) return;

        function showTaxonomies(term = '') {
            $results.empty();
            const items = cffAdmin.sources.taxonomies.filter(item =>
                item.label.toLowerCase().includes(term.toLowerCase()) || item.id.toLowerCase().includes(term.toLowerCase())
            );
            items.forEach(item => $('<button type="button" class="cff-source-option" role="option"></button>')
                .text(item.label).attr('data-source', item.id).appendTo($results));
            $results.prop('hidden', !items.length);
            $input.attr('aria-expanded', items.length ? 'true' : 'false');
        }

        function showAcfFields(term = '') {
            $results.empty();
            let count = 0;
            cffAdmin.sources.acfFields.forEach(group => {
                const fields = group.fields.filter(field =>
                    `${group.label} ${field.label} ${field.name}`.toLowerCase().includes(term.toLowerCase())
                );
                if (!fields.length) return;
                $('<strong class="cff-source-heading"></strong>').text(group.label).appendTo($results);
                fields.forEach(field => {
                    $('<button type="button" class="cff-source-option" role="option"></button>')
                        .text(`${field.label} (${field.name})`)
                        .addClass('cff-source-option-nested')
                        .attr('data-source', 'meta:' + field.name)
                        .appendTo($results);
                    count++;
                });
            });
            const matchingWooFields = cffAdmin.sources.woocommerceFields.filter(field =>
                `woocommerce ${field.label} ${field.name}`.toLowerCase().includes(term.toLowerCase())
            );
            if (matchingWooFields.length) {
                $('<strong class="cff-source-heading"></strong>').text('WooCommerce').appendTo($results);
                matchingWooFields.forEach(field => {
                    $('<button type="button" class="cff-source-option cff-source-option-nested" role="option"></button>')
                        .text(`${field.label} (${field.name})`)
                        .attr('data-source', 'meta:' + field.name)
                        .appendTo($results);
                    count++;
                });
            }
            $results.prop('hidden', !count);
            $input.attr('aria-expanded', count ? 'true' : 'false');
        }

        $input.on('focus', function() {
            if ($type.val() === 'taxonomy') showTaxonomies(this.value);
            else showAcfFields(this.value);
        }).on('input', function() {
            const term = this.value.trim();
            if ($type.val() === 'meta') {
                $source.val(term ? 'meta:' + term : '');
                showAcfFields(term);
            } else {
                $source.val('');
                showTaxonomies(term);
            }
        });

        $results.on('click', '.cff-source-option', function() {
            $source.val(this.dataset.source);
            $input.val($type.val() === 'meta' ? this.dataset.source.substring(5) : $(this).text());
            $results.prop('hidden', true);
            $input.attr('aria-expanded', 'false');
        });

        $type.on('change', function() {
            $input.val('');
            $source.val('');
            $results.prop('hidden', true);
        });

        $(document).on('click', function(event) {
            if (!$(event.target).closest('#cff_source_search, #cff_source_results').length) {
                $results.prop('hidden', true);
                $input.attr('aria-expanded', 'false');
            }
        });

        $('#cff-facet-form').on('submit', function(event) {
            if ($('#cff_ui_type').val() !== 'sort' && (!$source.val() || ($type.val() === 'meta' && $source.val() === 'meta:'))) {
                event.preventDefault();
                $input[0].setCustomValidity('Укажите ключ произвольного поля или выберите поле из подсказок.');
                $input[0].reportValidity();
            }
        });
        $input.on('input', function() { this.setCustomValidity(''); });

        if ($source.val().startsWith('meta:')) $input.val($source.val().substring(5));
        if ($type.val() === 'taxonomy' && $source.val()) {
            $input.val(cffAdmin.sources.taxonomies.find(item => item.id === $source.val())?.label || $source.val().substring(4));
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
