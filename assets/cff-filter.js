(() => {
    const element = (tag, className) => {
        const node = document.createElement(tag);
        if (className) node.className = className;
        return node;
    };

    document.querySelectorAll('[data-cff-post-type]').forEach(root => {
        const postType = root.dataset.cffPostType;
        const template = root.dataset.cffTemplate;
        const allowedFacets = root.dataset.cffFacets?.split(',').map(value => value.trim()).filter(Boolean);
        const results = root.querySelector('[data-cff-results]');
        const status = root.querySelector('[data-cff-status]');
        if (!results || !window.cffFilter) return;

        let requestId = 0;
        let currentPage = Math.max(1, Number(new URLSearchParams(location.search).get('_cff_page')) || 1);
        const perPage = Math.min(100, Math.max(1, Number(root.dataset.cffPerPage) || 6));
        const paginationMode = root.dataset.cffPaginationMode || (root.querySelector('[data-cff-load-more]') ? 'load-more' : 'pages');

        function activeFilters() {
            const active = {};
            const params = new URLSearchParams(location.search);
            for (const [key, value] of params) {
                const match = key.match(/^_cff\[([^\]]+)\](?:\[([^\]]+)\])?(?:\[\])?$/);
                if (!match) continue;
                const [, slug, bound] = match;
                if (bound === 'min' || bound === 'max') (active[slug] ||= {})[bound] = Number(value);
                else (active[slug] ||= []).push(value);
            }
            const handled = new Set();
            for (const control of root.querySelectorAll('[data-cff-facet]')) {
                const slug = control.dataset.cffFacet;
                if (!handled.has(slug)) {
                    if (control.type === 'checkbox' || control.type === 'radio' || control.tagName === 'SELECT' || control.dataset.cffType === 'range') delete active[slug];
                    handled.add(slug);
                }
                const value = control.type === 'checkbox' || control.type === 'radio'
                    ? (control.checked ? control.value : '')
                    : control.value;
                if (control.dataset.cffType === 'range') {
                    (active[slug] ||= {})[control.dataset.cffBound] = value === '' ? null : Number(value);
                } else if (control.tagName === 'SELECT' && !control.multiple) {
                    if (value !== '') active[slug] = value;
                } else if (value !== '') {
                    (active[slug] ||= []).push(value);
                }
            }
            return active;
        }

        function updateUrl(push = true) {
            const url = new URL(location.href);
            [...url.searchParams.keys()].filter(key => key.startsWith('_cff[') || key === '_cff_page').forEach(key => url.searchParams.delete(key));
            for (const [slug, values] of Object.entries(activeFilters())) {
                if (values && typeof values === 'object' && !Array.isArray(values)) {
                    for (const [bound, value] of Object.entries(values)) if (value !== null) url.searchParams.set(`_cff[${slug}][${bound}]`, value);
                } else {
                    for (const value of (Array.isArray(values) ? values : [values])) url.searchParams.append(`_cff[${slug}][]`, value);
                }
            }
            if (currentPage > 1) url.searchParams.set('_cff_page', currentPage);
            if (url.href !== location.href) history[push ? 'pushState' : 'replaceState']({}, '', url);
        }

        function unwrapResultsHtml(html) {
            const templateNode = document.createElement('template');
            templateNode.innerHTML = String(html || '').trim();
            const first = templateNode.content.firstElementChild;
            return first?.matches('[data-cff-results]')
                ? first.innerHTML
                : templateNode.innerHTML;
        }

        function refreshSmoothScrollBounds() {
            // Lenis may keep the old document height after AJAX inserts content.
            // In this theme the instance is a top-level `let lenis`, not window.lenis.
            requestAnimationFrame(() => requestAnimationFrame(() => {
                let instance = window.lenis;
                try {
                    if (!instance && typeof lenis !== 'undefined') instance = lenis;
                } catch (error) {
                    // The page may not use Lenis or expose a global instance.
                }
                if (instance && typeof instance.resize === 'function') instance.resize();
            }));
        }

        async function update({push = true, append = false} = {}) {
            const currentRequest = ++requestId;
            if (status) status.textContent = 'Загрузка…';
            updateUrl(push);
            try {
                const response = await fetch(cffFilter.filterUrl, {
                    method: 'POST',
                    headers: {'Content-Type': 'application/json'},
                    body: JSON.stringify({post_type: postType, active_filters: activeFilters(), page: currentPage, per_page: perPage})
                });
                if (!response.ok) throw new Error('Не удалось применить фильтры.');
                const payload = await response.json();
                if (!payload.success) throw new Error(payload.error || 'Ошибка фильтрации.');

                if (currentRequest !== requestId) return;
                renderControls(payload.data.facets_data, payload.data.facets_config);
                const rendered = await fetch(cffFilter.renderUrl, {
                    method: 'POST',
                    headers: {'Content-Type': 'application/json'},
                    body: JSON.stringify({post_type: postType, ids: payload.data.matched_post_ids, page: currentPage, total_pages: payload.data.total_pages, template: template || '', page_url: location.href, active_filters: activeFilters()})
                });
                if (!rendered.ok) throw new Error('Не удалось загрузить каталог.');
                const output = await rendered.json();
                if (currentRequest !== requestId) return;
                const renderedHtml = unwrapResultsHtml(output.html);
                if (append) results.insertAdjacentHTML('beforeend', renderedHtml);
                else results.innerHTML = renderedHtml;
                const pagination = root.querySelector('[data-cff-pagination]');
                if (pagination) {
                    pagination.innerHTML = output.pagination_html || '';
                    pagination.hidden = paginationMode !== 'pages' || !payload.data.has_more;
                }
                const loadMore = root.querySelector('[data-cff-load-more]');
                if (loadMore) {
                    const shouldShowLoadMore = paginationMode === 'load-more' && payload.data.has_more;
                    loadMore.hidden = !shouldShowLoadMore;
                    // Theme styles can set display:flex on the anchor and override
                    // the browser's default [hidden] rule. Explicitly hide it then.
                    if (shouldShowLoadMore) loadMore.style.removeProperty('display');
                    else loadMore.style.setProperty('display', 'none', 'important');
                }
                if (status) status.textContent = `Найдено: ${payload.data.total_found}`;
                if (append) updateUrl(false);
                refreshSmoothScrollBounds();
            } catch (error) {
                if (currentRequest === requestId && status) status.textContent = error.message;
            }
        }

        function renderControls(data, config) {
            for (const container of root.querySelectorAll('[data-cff-options]')) {
                const slug = container.dataset.cffOptions;
                if (allowedFacets && !allowedFacets.includes(slug)) continue;
                const facet = config[slug];
                const values = data[slug];

                // Existing native selects can be used directly as option containers.
                if (container instanceof HTMLSelectElement) {
                    container.dataset.cffFacet = slug;
                    if (facet?.ui_type === 'sort') container.dataset.cffSort = '';
                    if (values && !container.hasAttribute('data-cff-manual')) {
                        renderOptions(container, slug, values, facet);
                    }
                } else if (values && !container.hasAttribute('data-cff-manual')) {
                    renderOptions(container, slug, values, facet);
                }
            }

            for (const control of root.querySelectorAll('[data-cff-facet]')) {
                const slug = control.dataset.cffFacet;
                if (allowedFacets && !allowedFacets.includes(slug)) continue;
                const options = data[slug];
                const option = control.closest('[data-cff-option]');
                if (option && options && control.value in options) {
                    const count = options[control.value].count;
                    const countNode = option.querySelector('[data-cff-count]');
                    if (countNode) countNode.textContent = count;
                    option.hidden = count === 0 && !control.checked;
                    control.disabled = count === 0 && !control.checked;
                    continue;
                }

                if (control.dataset.cffType === 'range' && options) {
                    const bound = control.dataset.cffBound;
                    control.min = options.min;
                    control.max = options.max;
                    control.placeholder = bound === 'min' ? options.min : options.max;
                }
            }
        }

        function restoreControlsFromUrl() {
            const params = new URLSearchParams(location.search);
            const filters = {};
            for (const [key, value] of params) {
                const match = key.match(/^_cff\[([^\]]+)\](?:\[([^\]]*)\])?$/);
                if (!match) continue;
                const [, slug, child] = match;
                if (child === 'min' || child === 'max') (filters[slug] ||= {})[child] = value;
                else (filters[slug] ||= []).push(value);
            }
            for (const control of root.querySelectorAll('[data-cff-facet]')) {
                const slug = control.dataset.cffFacet;
                const raw = filters[slug];
                const values = Array.isArray(raw) ? raw : raw ? [] : [];
                if (control.type === 'checkbox' || control.type === 'radio') control.checked = values.includes(control.value);
                else if (control.dataset.cffType === 'range') control.value = raw?.[control.dataset.cffBound] || '';
                else control.value = values[0] || '';
            }
        }

        function renderOptions(container, slug, data, facet) {
            const current = activeFilters()[slug];
            const selected = new Set(Array.isArray(current) ? current.flat() : current ? [current] : []);

            if (container instanceof HTMLSelectElement) {
                const oldPlaceholder = [...container.options].find(option => option.value === '');
                const placeholder = element('option');
                placeholder.value = '';
                placeholder.textContent = oldPlaceholder?.textContent || (facet?.ui_type === 'sort' ? 'По умолчанию' : 'Выберите…');
                container.replaceChildren(placeholder);
                container.dataset.cffFacet = slug;
                container.name = container.name || `_cff[${slug}][]`;
                if (facet?.ui_type === 'sort') container.dataset.cffSort = '';
                else delete container.dataset.cffSort;

                for (const [value, option] of Object.entries(data)) {
                    const item = element('option');
                    item.value = value;
                    item.textContent = facet?.ui_type === 'sort'
                        ? option.label
                        : `${option.label} (${option.count})`;
                    container.append(item);
                }
                container.value = selected.values().next().value || '';
                return;
            }

            container.replaceChildren();

            if (facet?.ui_type === 'sort') {
                const select = element('select');
                select.dataset.cffFacet = slug;
                select.dataset.cffSort = '';
                select.name = `_cff[${slug}][]`;
                const placeholder = element('option');
                placeholder.value = '';
                placeholder.textContent = 'По умолчанию';
                select.append(placeholder);
                for (const [value, option] of Object.entries(data)) {
                    const item = element('option');
                    item.value = value;
                    item.textContent = option.label;
                    select.append(item);
                }
                select.value = selected.values().next().value || '';
                container.append(select);
                return;
            }

            if (facet?.ui_type === 'slider' || (!Array.isArray(data) && 'min' in data)) {
                const bounds = facet?.values?.min !== undefined ? facet.values : data;
                for (const bound of ['min', 'max']) {
                    const label = element('label', 'cff-filter__range-label');
                    label.append(document.createTextNode(bound === 'min' ? 'От ' : 'До '));
                    const input = element('input');
                    input.type = 'number';
                    input.dataset.cffFacet = slug;
                    input.dataset.cffType = 'range';
                    input.dataset.cffBound = bound;
                    input.min = bounds?.min ?? data.min;
                    input.max = bounds?.max ?? data.max;
                    input.placeholder = bound === 'min' ? input.min : input.max;
                    input.value = activeFilters()[slug]?.[bound] ?? '';
                    label.append(input);
                    container.append(label);
                }
                return;
            }

            if (facet?.ui_type === 'select') {
                const select = element('select');
                select.dataset.cffFacet = slug;
                const placeholder = element('option');
                placeholder.value = '';
                placeholder.textContent = 'Выберите…';
                select.append(placeholder);
                for (const [value, option] of Object.entries(data)) {
                    const item = element('option');
                    item.value = value;
                    item.textContent = `${option.label} (${option.count})`;
                    select.append(item);
                }
                select.value = selected.values().next().value || '';
                container.append(select);
                return;
            }

            for (const [value, option] of Object.entries(data)) {
                const label = element('label', 'cff-filter__option');
                const input = element('input');
                input.type = facet?.ui_type === 'radio' ? 'radio' : 'checkbox';
                input.value = value;
                input.dataset.cffFacet = slug;
                input.name = `_cff[${slug}][]`;
                input.checked = selected.has(value);
                label.append(input, document.createTextNode(` ${option.label} (`));
                const count = element('span');
                count.dataset.cffCount = '';
                count.textContent = option.count;
                label.append(count, document.createTextNode(')'));
                label.dataset.cffOption = '';
                container.append(label);
            }
        }

        root.addEventListener('submit', event => {
            if (event.target.matches('[data-cff-form]')) {
                event.preventDefault();
                currentPage = 1;
                update();
            }
        });
        root.addEventListener('change', event => {
            if (event.target.matches('[data-cff-facet]') && event.target.dataset.cffType !== 'range') {
                if (event.target.matches('[data-cff-facet][data-cff-sort]') && event.target.value) {
                    root.querySelectorAll('[data-cff-facet][data-cff-sort]').forEach(control => { if (control !== event.target) control.value = ''; });
                }
                currentPage = 1;
                update();
            }
        });
        root.addEventListener('input', event => {
            if (event.target.matches('[data-cff-facet][data-cff-type="range"]')) { currentPage = 1; update(); }
        });
        root.addEventListener('click', event => {
            const reset = event.target.closest('[data-cff-reset]');
            const link = event.target.closest('[data-cff-pagination] a');
            if (reset) {
                event.preventDefault();
                for (const control of root.querySelectorAll('[data-cff-facet]')) {
                    if (control.type === 'checkbox' || control.type === 'radio') control.checked = false;
                    else control.value = '';
                }
                currentPage = 1;
                const url = new URL(location.href);
                [...url.searchParams.keys()].filter(key => key.startsWith('_cff[') || key === '_cff_page').forEach(key => url.searchParams.delete(key));
                history.replaceState({}, '', url);
                update();
            } else if (link) {
                const page = Number(new URL(link.href).searchParams.get('_cff_page')) || 1;
                event.preventDefault();
                currentPage = page;
                update();
            } else if (event.target.closest('[data-cff-load-more]')) {
                event.preventDefault();
                currentPage++;
                update({append: true});
            }
        });
        window.addEventListener('popstate', () => {
            currentPage = Math.max(1, Number(new URLSearchParams(location.search).get('_cff_page')) || 1);
            restoreControlsFromUrl();
            update({push: false});
        });
        restoreControlsFromUrl();
        update({push: false});
    });
})();
