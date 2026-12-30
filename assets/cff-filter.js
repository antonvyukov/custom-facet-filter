(() => {
    const element = (tag, className) => {
        const node = document.createElement(tag);
        if (className) node.className = className;
        return node;
    };

    document.querySelectorAll('[data-cff-post-type]').forEach(root => {
        const postType = root.dataset.cffPostType;
        const results = root.querySelector('[data-cff-results]');
        const template = results?.dataset.cffResults;
        const allowedFacets = root.dataset.cffFacets?.split(',').map(value => value.trim()).filter(Boolean);
        const status = root.querySelector('[data-cff-status]');
        if (!results || !window.cffFilter) return;
        const showButton = root.querySelector('[data-cff-show]');
        const showOnClick = Boolean(showButton);

        let requestId = 0;
        let rangeFilterTimer;
        let initialLoad = true;
        let filtersDirty = false;
        let currentPage = Math.max(1, Number(new URLSearchParams(location.search).get('_paged')) || 1);
        const perPage = Math.min(100, Math.max(1, Number(root.dataset.cffPerPage) || 6));
        const pagination = root.querySelector('[data-cff-pagination]');
        const paginationPages = pagination?.querySelector('[data-cff-pages]');
        const paginationTemplate = paginationPages?.firstElementChild?.cloneNode(true);
        const customPagination = Boolean(paginationPages && paginationTemplate);
        const paginationMode = pagination ? 'pages' : 'load-more';
        const knownFacets = new Set([
            ...(window.cffFilter.facets || []),
            ...(allowedFacets || []),
            ...[...root.querySelectorAll('[data-cff-options]')].map(facetSlug)
        ]);
        const rangeFacets = new Set([
            ...(window.cffFilter.rangeFacets || []),
            ...[...root.querySelectorAll('[data-cff-bound="min"], [data-cff-bound="max"]')].map(facetSlug)
        ]);
        const facetNames = window.cffFilter.facetNames || {};
        const urlChoiceMap = {};
        const customSelections = {};
        const optionTemplates = new WeakMap();
        const templateModeContainers = new WeakSet();
        let facetConfig = {};

        for (const container of root.querySelectorAll('[data-cff-options]')) {
            const firstInput = container.firstElementChild?.matches('input')
                ? container.firstElementChild
                : container.firstElementChild?.querySelector('input');
            if (!(container instanceof HTMLSelectElement) && firstInput
                && ['checkbox', 'radio'].includes(firstInput.type)
                && !firstInput.hasAttribute('value')
                && !container.querySelector(':scope > select, [data-cff-bound="min"], [data-cff-bound="max"]')) {
                templateModeContainers.add(container);
            }
        }

        function isTemplateMode(container) {
            return templateModeContainers.has(container);
        }

        function facetSlug(control) {
            return control.dataset.cffOptions
                || control.closest('[data-cff-options]')?.dataset.cffOptions
                || '';
        }

        function isRangeControl(control) {
            return control.dataset.cffBound === 'min' || control.dataset.cffBound === 'max';
        }

        function isCustomSelect(container) {
            return Boolean(container.querySelector('[data-cff-select]'));
        }

        function facetControls() {
            const controls = new Set();
            for (const container of root.querySelectorAll('[data-cff-options]')) {
                if (container.matches('input, select')) controls.add(container);
                container.querySelectorAll('input, select').forEach(control => controls.add(control));
            }
            return [...controls].filter(control => facetSlug(control));
        }

        function isSortControl(control) {
            return facetConfig[facetSlug(control)]?.ui_type === 'sort';
        }

        function urlValue(value) {
            // Keep existing FacetWP hashes intact when restoring a URL. Hashing
            // a hash here would make bookmarked selections impossible to resolve.
            if (/^[a-f0-9]{32}$/i.test(value)) return value;
            return /[^a-z0-9_-]/i.test(value) ? md5(value) : value;
        }

        function md5(value) {
            // FacetWP hashes choices that are not URL-safe using a 128-bit MD5.
            const bytes = new TextEncoder().encode(value);
            const words = [];
            for (let i = 0; i < bytes.length; i++) words[i >> 2] = (words[i >> 2] || 0) | (bytes[i] << ((i % 4) * 8));
            words[bytes.length >> 2] = (words[bytes.length >> 2] || 0) | (0x80 << ((bytes.length % 4) * 8));
            words[(((bytes.length + 8) >> 6) + 1) * 16 - 2] = bytes.length * 8;
            let a = 0x67452301, b = 0xefcdab89, c = 0x98badcfe, d = 0x10325476;
            const shifts = [7,12,17,22,5,9,14,20,4,11,16,23,6,10,15,21];
            const constants = Array.from({length: 64}, (_, i) => Math.floor(Math.abs(Math.sin(i + 1)) * 4294967296) | 0);
            for (let offset = 0; offset < words.length; offset += 16) {
                const state = [a,b,c,d];
                for (let i = 0; i < 64; i++) {
                    let f, g, group;
                    if (i < 16) { f = (b & c) | (~b & d); g = i; group = 0; }
                    else if (i < 32) { f = (d & b) | (~d & c); g = (5 * i + 1) % 16; group = 1; }
                    else if (i < 48) { f = b ^ c ^ d; g = (3 * i + 5) % 16; group = 2; }
                    else { f = c ^ (b | ~d); g = (7 * i) % 16; group = 3; }
                    const shift = shifts[group * 4 + (i % 4)];
                    const x = (a + f + constants[i] + (words[offset + g] || 0)) | 0;
                    const rotated = (x << shift) | (x >>> (32 - shift));
                    a = d; d = c; c = b; b = (b + rotated) | 0;
                }
                a = (a + state[0]) | 0; b = (b + state[1]) | 0; c = (c + state[2]) | 0; d = (d + state[3]) | 0;
            }
            return [a,b,c,d].map(word => [0,8,16,24].map(shift => ((word >>> shift) & 255).toString(16).padStart(2, '0')).join('')).join('');
        }

        function filtersFromUrl() {
            const filters = {};
            for (const [key, value] of new URLSearchParams(location.search)) {
                if (!key.startsWith('_') || key === '_paged') continue;
                const urlName = key.slice(1);
                const slug = Object.keys(facetNames).find(name => facetNames[name] === urlName) || urlName;
                if (!knownFacets.has(urlName) && !knownFacets.has(slug)) continue;
                if (rangeFacets.has(urlName) || rangeFacets.has(slug)) {
                    const [min = '', max = ''] = value.split(',');
                    filters[slug] = {min: min === '' ? null : Number(min), max: max === '' ? null : Number(max)};
                } else filters[slug] = value === '' ? [] : value.split(',').map(choice => urlChoiceMap[slug]?.[choice] || choice);
            }
            return filters;
        }

        function activeFilters() {
            const active = filtersFromUrl();
            if (initialLoad) return active;
            for (const [slug, value] of Object.entries(customSelections)) {
                if (value) active[slug] = [value];
                else delete active[slug];
            }
            const handled = new Set();
            for (const control of facetControls()) {
                const slug = facetSlug(control);
                if (!handled.has(slug)) {
                    if (control.type === 'checkbox' || control.type === 'radio' || control.tagName === 'SELECT' || isRangeControl(control)) delete active[slug];
                    handled.add(slug);
                }
                const value = control.type === 'checkbox' || control.type === 'radio'
                    ? (control.checked ? control.value : '')
                    : control.value;
                if (isRangeControl(control)) {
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
            for (const [slug, urlName] of Object.entries(facetNames)) url.searchParams.delete(`_${urlName}`);
            for (const slug of knownFacets) url.searchParams.delete(`_${slug}`);
            url.searchParams.delete('_paged');
            for (const [slug, values] of Object.entries(activeFilters())) {
                if (values && typeof values === 'object' && !Array.isArray(values)) {
                    const min = values.min ?? '';
                    const max = values.max ?? '';
                    if (min !== '' || max !== '') url.searchParams.set(`_${facetNames[slug] || slug}`, `${min},${max}`);
                } else {
                    const choices = (Array.isArray(values) ? values : [values]).map(value => urlValue(String(value)));
                    if (choices.length) url.searchParams.set(`_${facetNames[slug] || slug}`, choices.join(','));
                }
            }
            if (currentPage > 1) url.searchParams.set('_paged', currentPage);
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

        function setVisible(node, visible) {
            if (!node) return;
            node.hidden = !visible;
            if (visible) node.style.removeProperty('display');
            else node.style.setProperty('display', 'none', 'important');
        }

        function updateCustomPagination(html, totalPages) {
            const parsed = document.createElement('template');
            parsed.innerHTML = html || '';
            const source = parsed.content;
            const previous = source.querySelector('a.prev');
            const next = source.querySelector('a.next');
            const pageItems = [...source.querySelectorAll('li > a.page-numbers, li > span.page-numbers[aria-current]')]
                .filter(item => !item.matches('.prev, .next'));
            const previousControl = pagination.querySelector('[data-cff-prev]');
            const nextControl = pagination.querySelector('[data-cff-next]');
            const setLink = (control, link) => {
                if (!control) return;
                if (link) control.href = link.href;
                setVisible(control, Boolean(link));
            };

            setLink(previousControl, previous);
            setLink(nextControl, next);
            paginationPages.replaceChildren(...pageItems.map(item => {
                const link = paginationTemplate.cloneNode(true);
                const label = item.textContent.trim();
                const textNode = link.querySelector('span') || link;
                textNode.textContent = label;
                if (item.matches('[aria-current="page"], .current')) {
                    link.classList.add('current');
                    link.setAttribute('aria-current', 'page');
                    link.href = '#';
                } else {
                    link.classList.remove('current');
                    link.removeAttribute('aria-current');
                    link.href = item.href;
                }
                return link;
            }));
            setVisible(pagination, totalPages > 1);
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
            clearTimeout(rangeFilterTimer);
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
                filtersDirty = false;
                facetConfig = payload.data.facets_config || facetConfig;
                for (const [slug, options] of Object.entries(payload.data.facets_data || {})) {
                    if (!options || Array.isArray(options) || !Object.keys(options).length) continue;
                    urlChoiceMap[slug] ||= {};
                    for (const value of Object.keys(options)) urlChoiceMap[slug][md5(value)] = value;
                }
                for (const [slug, values] of Object.entries(payload.data.active_filters || {})) {
                    if (Array.isArray(values)) {
                        urlChoiceMap[slug] ||= {};
                        for (const value of values) urlChoiceMap[slug][md5(String(value))] = String(value);
                    }
                }
                updateTotalCount(payload.data.total_found);
                initialLoad = false;
                restoreControlsFromUrl();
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
                if (pagination) {
                    if (customPagination) updateCustomPagination(output.pagination_html, payload.data.total_pages);
                    else {
                        pagination.innerHTML = output.pagination_html || '';
                        setVisible(pagination, paginationMode === 'pages' && payload.data.has_more);
                    }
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
                if (status && !status.querySelector('[data-cff-total]')) status.textContent = `Найдено: ${payload.data.total_found}`;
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

                const nativeSelect = container instanceof HTMLSelectElement ? container : container.querySelector(':scope > select');
                if (nativeSelect) {
                    if (values) renderOptions(nativeSelect, slug, values, facet);
                    continue;
                }
                if (values && (isTemplateMode(container) || isCustomSelect(container))) {
                    renderTemplateOptions(container, slug, values, facet);
                }
            }

            for (const control of facetControls()) {
                const slug = facetSlug(control);
                if (allowedFacets && !allowedFacets.includes(slug)) continue;
                const options = data[slug];
                const optionContainer = control.closest('[data-cff-options]');
                const option = (control.type === 'checkbox' || control.type === 'radio' ? control.closest('label') : null)
                    || (optionContainer && isTemplateMode(optionContainer) ? directOptionChild(control, optionContainer) : null);
                if (option && options && control.value in options) {
                    const count = options[control.value].count;
                    const countNode = option.querySelector('[data-cff-count]');
                    if (countNode) countNode.textContent = count;
                    option.classList.toggle(optionContainer?.dataset.cffActiveClass || 'active', Boolean(control.checked));
                    option.hidden = count === 0 && !control.checked;
                    control.disabled = count === 0 && !control.checked;
                    continue;
                }

                if (isRangeControl(control) && options) {
                    const bound = control.dataset.cffBound;
                    control.min = options.min;
                    control.max = options.max;
                    control.placeholder = bound === 'min' ? options.min : options.max;
                }
            }

            updateTemplateOptionStates(data, config);
        }

        function directOptionChild(control, container) {
            let option = control;
            while (option.parentElement && option.parentElement !== container) option = option.parentElement;
            return option.parentElement === container ? option : null;
        }

        function templateFor(container, target) {
            if (!optionTemplates.has(container)) {
                const template = target.firstElementChild;
                if (template) optionTemplates.set(container, template.cloneNode(true));
            }
            return optionTemplates.get(container);
        }

        function renderTemplateOptions(container, slug, data, facet) {
            const customSelect = isCustomSelect(container);
            const target = customSelect ? container.querySelector('[data-cff-select]') : container;
            if (!target) return;
            const template = templateFor(container, target);
            if (!template) return;

            const activeClass = container.dataset.cffActiveClass || 'active';
            const current = filtersFromUrl()[slug];
            const selectedValues = new Set(Array.isArray(current) ? current.map(String) : []);
            if (customSelect && customSelections[slug] === undefined) {
                customSelections[slug] = selectedValues.values().next().value || '';
            }
            const selected = customSelect ? customSelections[slug] : '';
            const rendered = [];
            const entries = Object.entries(data || {});
            const templateInput = template.matches('input') ? template : template.querySelector('input');
            const hasAllOption = !customSelect && templateInput?.type === 'radio';
            const hasSelectPlaceholder = customSelect && facet?.ui_type === 'select';
            if (hasAllOption || hasSelectPlaceholder) entries.unshift(['', {label: facet?.all_label || 'Все', count: 0}]);

            for (const [value, option] of entries) {
                const clone = template.cloneNode(true);
                if (customSelect) clone.dataset.cffOptionValue = value;
                else delete clone.dataset.cffOptionValue;
                const isAllOption = (hasAllOption || hasSelectPlaceholder) && value === '';
                if (isAllOption) clone.dataset.cffAllOption = '';
                clone.classList.toggle(activeClass, customSelect && value === selected);

                if (customSelect) {
                    const label = clone.matches('[data-cff-label]') ? clone : clone.querySelector('[data-cff-label]');
                    if (label) label.textContent = isAllOption ? (facet?.all_label || 'Все') : (option.label ?? value);
                    const count = clone.querySelector('[data-cff-count]');
                    if (count) {
                        count.textContent = facet?.ui_type === 'sort' || isAllOption ? '' : (option.count ?? '');
                        count.hidden = facet?.ui_type === 'sort' || isAllOption;
                    }
                } else {
                    const input = clone.matches('input')
                        ? clone
                        : clone.querySelector('input');
                    if (!input) continue;
                    input.value = value;
                    input.name = `_${facetNames[slug] || slug}`;
                    input.checked = selectedValues.has(String(value)) || (isAllOption && selectedValues.size === 0);
                    clone.classList.toggle(activeClass, input.checked);
                    const label = clone.matches('[data-cff-label]') ? clone : clone.querySelector('[data-cff-label]');
                    if (label) label.textContent = isAllOption ? (facet?.all_label || 'Все') : (option.label ?? value);
                    const count = clone.querySelector('[data-cff-count]');
                    if (count) {
                        count.textContent = isAllOption ? '' : (option.count ?? '');
                        count.hidden = isAllOption;
                    }
                }
                rendered.push(clone);
            }
            target.replaceChildren(...rendered);
            if (customSelect) updateCustomSelectLabel(container, slug, data);
        }

        function updateTemplateOptionStates(data, config) {
            const filters = activeFilters();
            for (const container of root.querySelectorAll('[data-cff-options]')) {
                const templateMode = isTemplateMode(container);
                const customSelect = isCustomSelect(container);
                if (!templateMode && !customSelect) continue;
                const slug = container.dataset.cffOptions;
                const options = data[slug];
                if (!options || Array.isArray(options)) continue;
                const selected = new Set(Array.isArray(filters[slug]) ? filters[slug].map(String) : []);
                if (customSelect && customSelections[slug]) selected.add(String(customSelections[slug]));
                const activeClass = container.dataset.cffActiveClass || 'active';
                const optionRoot = customSelect ? container.querySelector('[data-cff-select]') : container;
                const optionNodes = customSelect
                    ? optionRoot?.querySelectorAll('[data-cff-option-value]')
                    : templateMode
                        ? optionRoot?.children
                        : [];
                for (const option of optionNodes || []) {
                    const input = option.matches('input') ? option : option.querySelector('input[type="checkbox"], input[type="radio"]');
                    const value = customSelect ? option.dataset.cffOptionValue : input?.value;
                    if (value === undefined) continue;
                    const isAllOption = option.hasAttribute('data-cff-all-option');
                    const isActive = selected.has(value) || (isAllOption && selected.size === 0);
                    const count = Number(options[value]?.count ?? 0);
                    option.classList.toggle(activeClass, isActive);
                    option.hidden = isAllOption || config[slug]?.ui_type === 'sort' ? false : count === 0 && !isActive;
                    if (input) {
                        input.checked = isActive;
                        input.disabled = !isAllOption && count === 0 && !isActive;
                    }
                }
            }
        }

        function updateCustomSelectLabel(container, slug, data) {
            const selected = customSelections[slug];
            const label = container.querySelector('[data-cff-select-label]');
            if (label && selected && data?.[selected]) label.textContent = data[selected].label ?? selected;
            else if (label && !selected) label.textContent = facetConfig[slug]?.all_label || label.dataset.cffPlaceholder || 'Все';
        }

        function updateTotalCount(total) {
            for (const node of root.querySelectorAll('[data-cff-total]')) node.textContent = total;
        }

        function restoreControlsFromUrl() {
            const filters = filtersFromUrl();
            for (const container of root.querySelectorAll('[data-cff-options]')) {
                if (!isCustomSelect(container)) continue;
                const raw = filters[container.dataset.cffOptions];
                customSelections[container.dataset.cffOptions] = Array.isArray(raw) ? (raw[0] || '') : '';
                const label = container.querySelector('[data-cff-select-label]');
                const selection = customSelections[container.dataset.cffOptions];
                const selectedLabel = selection
                    ? container.querySelector(`[data-cff-select] [data-cff-option-value="${CSS.escape(selection)}"] [data-cff-label]`)
                    : null;
                if (label && selectedLabel) label.textContent = selectedLabel.textContent;
                else if (label && !selection) label.textContent = label.dataset.cffPlaceholder || label.textContent;
            }
            for (const control of facetControls()) {
                const slug = facetSlug(control);
                const raw = filters[slug];
                const values = Array.isArray(raw) ? raw : raw ? [] : [];
                if (control.type === 'checkbox' || control.type === 'radio') control.checked = values.includes(control.value);
                else if (isRangeControl(control)) control.value = raw?.[control.dataset.cffBound] || '';
                else control.value = values[0] || '';
            }
        }

        function renderOptions(container, slug, data, facet) {
            const current = activeFilters()[slug] ?? filtersFromUrl()[slug];
            const selected = new Set(Array.isArray(current) ? current.flat() : current ? [current] : []);

            if (container instanceof HTMLSelectElement) {
                const oldPlaceholder = [...container.options].find(option => option.value === '');
                const placeholder = element('option');
                placeholder.value = '';
                placeholder.textContent = facet?.ui_type === 'sort' ? 'По умолчанию' : (facet?.all_label || oldPlaceholder?.textContent || 'Все');
                container.replaceChildren(placeholder);
                container.name = container.name || `_${facetNames[slug] || slug}`;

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
                select.name = `_${facetNames[slug] || slug}`;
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
                const placeholder = element('option');
                placeholder.value = '';
                placeholder.textContent = facet?.all_label || 'Все';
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
                input.name = `_${facetNames[slug] || slug}`;
                input.checked = selected.has(value);
                label.append(input, document.createTextNode(` ${option.label} (`));
                const count = element('span');
                count.dataset.cffCount = '';
                count.textContent = option.count;
                label.append(count, document.createTextNode(')'));
                container.append(label);
            }
        }

        const filterForm = root.querySelector('form');
        filterForm?.querySelectorAll('[data-cff-reset]').forEach(button => button.type = 'button');
        filterForm?.addEventListener('submit', event => {
            if (event.target === filterForm) {
                event.preventDefault();
                if (showOnClick) return;
                currentPage = 1;
                update();
            }
        });
        root.addEventListener('change', event => {
            if (facetSlug(event.target) && !isRangeControl(event.target)) {
                if (isSortControl(event.target) && event.target.value) {
                    facetControls().filter(isSortControl).forEach(control => { if (control !== event.target) control.value = ''; });
                }
                if (showOnClick) {
                    filtersDirty = true;
                    return;
                }
                currentPage = 1;
                update();
            }
        });
        root.addEventListener('click', event => {
            const toggle = event.target.closest('[data-cff-select-toggle]');
            if (toggle && root.contains(toggle)) {
                const select = toggle.closest('[data-cff-options]');
                const dropdown = select?.querySelector('[data-cff-select]');
                if (dropdown) {
                    const opening = dropdown.hidden;
                    dropdown.hidden = !opening;
                    toggle.setAttribute('aria-expanded', String(opening));
                }
                return;
            }
            const option = event.target.closest('[data-cff-option-value]');
            if (!option) return;
            const container = option.closest('[data-cff-options]');
            if (!container || !isCustomSelect(container)) return;
            event.preventDefault();
            const slug = container.dataset.cffOptions;
            const value = option.dataset.cffOptionValue;
            customSelections[slug] = customSelections[slug] === value ? '' : value;
            const dropdown = container.querySelector('[data-cff-select]');
            dropdown.hidden = true;
            container.querySelector('[data-cff-select-toggle]')?.setAttribute('aria-expanded', 'false');
            if (showOnClick) {
                filtersDirty = true;
                const selected = customSelections[slug];
                const label = container.querySelector('[data-cff-select-label]');
                const selectedOption = [...dropdown.querySelectorAll('[data-cff-option-value]')]
                    .find(item => item.dataset.cffOptionValue === selected);
                if (label) label.textContent = selectedOption?.querySelector('[data-cff-label]')?.textContent
                    || facetConfig[slug]?.all_label || label.dataset.cffPlaceholder || 'Все';
                for (const item of dropdown.querySelectorAll('[data-cff-option-value]')) {
                    item.classList.toggle(container.dataset.cffActiveClass || 'active', item === selectedOption);
                }
                return;
            }
            currentPage = 1;
            update();
        });
        document.addEventListener('click', event => {
            for (const select of root.querySelectorAll('[data-cff-options]')) {
                if (!isCustomSelect(select)) continue;
                if (select.contains(event.target)) continue;
                const dropdown = select.querySelector('[data-cff-select]');
                if (dropdown) dropdown.hidden = true;
                select.querySelector('[data-cff-select-toggle]')?.setAttribute('aria-expanded', 'false');
            }
        });
        root.addEventListener('keydown', event => {
            if (event.key !== 'Escape') return;
            const select = event.target.closest('[data-cff-options]');
            if (!select || !isCustomSelect(select)) return;
            const dropdown = select.querySelector('[data-cff-select]');
            if (dropdown) dropdown.hidden = true;
            select.querySelector('[data-cff-select-toggle]')?.setAttribute('aria-expanded', 'false');
            select.querySelector('[data-cff-select-toggle]')?.focus();
        });
        root.addEventListener('input', event => {
            if (facetSlug(event.target) && isRangeControl(event.target)) {
                if (showOnClick) {
                    filtersDirty = true;
                    return;
                }
                clearTimeout(rangeFilterTimer);
                rangeFilterTimer = setTimeout(() => {
                    currentPage = 1;
                    update();
                }, 500);
            }
        });
        root.addEventListener('click', event => {
            const show = event.target.closest('[data-cff-show]');
            const reset = event.target.closest('[data-cff-reset]');
            const link = event.target.closest('[data-cff-pagination] a');
            if (show && root.contains(show)) {
                event.preventDefault();
                currentPage = 1;
                filtersDirty = false;
                update();
            } else if (reset) {
                event.preventDefault();
                for (const control of facetControls()) {
                    if (control.type === 'checkbox' || control.type === 'radio') control.checked = false;
                    else control.value = '';
                }
                for (const slug of Object.keys(customSelections)) {
                    customSelections[slug] = '';
                    const container = root.querySelector(`[data-cff-options="${CSS.escape(slug)}"]`);
                    const label = container?.querySelector('[data-cff-select-label]');
                    if (label) label.textContent = facetConfig[slug]?.all_label || label.dataset.cffPlaceholder || 'Все';
                    container?.querySelectorAll('[data-cff-option-value]').forEach(option => {
                        option.classList.remove(container.dataset.cffActiveClass || 'active');
                    });
                }
                currentPage = 1;
                if (showOnClick) {
                    filtersDirty = true;
                } else {
                    const url = new URL(location.href);
                    for (const urlName of Object.values(facetNames)) url.searchParams.delete(`_${urlName}`);
                    for (const slug of knownFacets) url.searchParams.delete(`_${slug}`);
                    url.searchParams.delete('_paged');
                    history.replaceState({}, '', url);
                    update();
                }
            } else if (link) {
                if (link.matches('[aria-current="page"], .current')) {
                    event.preventDefault();
                    return;
                }
                if (showOnClick && filtersDirty) {
                    event.preventDefault();
                    return;
                }
                const linkParams = new URL(link.href).searchParams;
                const page = Number(linkParams.get('_paged')) || 1;
                event.preventDefault();
                currentPage = page;
                update();
            } else if (event.target.closest('[data-cff-load-more]')) {
                event.preventDefault();
                if (showOnClick && filtersDirty) return;
                currentPage++;
                update({append: true});
            }
        });
        window.addEventListener('popstate', () => {
            const params = new URLSearchParams(location.search);
            currentPage = Math.max(1, Number(params.get('_paged')) || 1);
            restoreControlsFromUrl();
            update({push: false});
        });
        restoreControlsFromUrl();
        update({push: false});
    });
})();
