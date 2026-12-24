import { fetchSearch } from './api.js';
import { formatArea } from './detail.js';
import { getLandTypeColor } from './map.js';

export function createSearch(containerEl, { onSelect, getFilters }) {
    const inputEl = containerEl.querySelector('#search-input');
    const clearBtn = containerEl.querySelector('#search-clear');
    const resultsEl = containerEl.querySelector('#search-results');

    let debounceTimer = null;
    let activeAbort = null;
    let items = [];
    let lastQuery = '';
    let highlightedIndex = -1;

    function closeList() {
        resultsEl.hidden = true;
        inputEl.setAttribute('aria-expanded', 'false');
        highlightedIndex = -1;
    }

    function openList() {
        resultsEl.hidden = false;
        inputEl.setAttribute('aria-expanded', 'true');
    }

    function showMessage(text, isError = false) {
        items = [];
        highlightedIndex = -1;
        const msg = document.createElement('li');
        msg.className = isError ? 'search-empty search-error' : 'search-empty';
        msg.textContent = text;
        resultsEl.replaceChildren(msg);
        openList();
    }

    function updateHighlight(nextIndex) {
        const buttons = resultsEl.querySelectorAll('.search-item');
        if (buttons.length === 0) {
            highlightedIndex = -1;
            return;
        }
        highlightedIndex = ((nextIndex % buttons.length) + buttons.length) % buttons.length;
        buttons.forEach((btn, idx) => {
            const active = idx === highlightedIndex;
            btn.classList.toggle('is-active', active);
            btn.setAttribute('aria-selected', String(active));
            if (active) {
                btn.scrollIntoView({ block: 'nearest' });
            }
        });
    }

    function selectItem(item) {
        closeList();
        onSelect?.(item);
    }

    function renderResults(results) {
        items = results;
        highlightedIndex = -1;

        if (results.length === 0) {
            showMessage('Žádná parcela nenalezena.');
            return;
        }

        const fragment = document.createDocumentFragment();
        results.forEach((item, index) => {
            const li = document.createElement('li');
            li.setAttribute('role', 'presentation');

            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'search-item';
            btn.setAttribute('role', 'option');
            btn.setAttribute('aria-selected', 'false');

            const top = document.createElement('span');
            top.className = 'search-item-top';

            const left = document.createElement('span');
            left.className = 'search-item-number';

            const swatch = document.createElement('span');
            swatch.className = 'legend-swatch';
            swatch.style.backgroundColor = getLandTypeColor(item.land_type);

            const num = document.createElement('strong');
            num.textContent = item.number;

            left.append(swatch, num);

            const area = document.createElement('span');
            area.className = 'search-item-area';
            area.textContent = formatArea(item.area);

            top.append(left, area);

            const sub = document.createElement('span');
            sub.className = 'search-item-sub';
            sub.textContent = `${item.ku_name} · ${item.land_type_name || ''}`;

            btn.append(top, sub);
            btn.addEventListener('click', () => selectItem(item));
            btn.addEventListener('mouseenter', () => updateHighlight(index));

            li.append(btn);
            fragment.append(li);
        });

        resultsEl.replaceChildren(fragment);
        openList();
    }

    async function runSearch(queryText) {
        activeAbort?.abort();

        const trimmed = queryText.trim();
        const filters = getFilters?.() || {};
        const hasFilters = Boolean(filters.ku || filters.land_type || filters.min_area);

        if (trimmed === '' && !hasFilters) {
            closeList();
            items = [];
            return;
        }

        const controller = new AbortController();
        activeAbort = controller;
        showMessage('Hledám…');

        try {
            const results = await fetchSearch({
                q: trimmed || undefined,
                ku: filters.ku,
                land_type: filters.land_type,
                min_area: filters.min_area,
                limit: 15,
            }, controller.signal);

            if (activeAbort !== controller) {
                return;
            }
            lastQuery = trimmed;
            renderResults(results);
        } catch (error) {
            if (error.name === 'AbortError' || activeAbort !== controller) {
                return;
            }
            showMessage(error.message || 'Vyhledávání selhalo.', true);
        }
    }

    function scheduleSearch() {
        clearTimeout(debounceTimer);
        const value = inputEl.value;
        clearBtn.hidden = value.length === 0;

        if (value.trim() === '') {
            activeAbort?.abort();
            closeList();
            items = [];
            return;
        }

        debounceTimer = setTimeout(() => runSearch(value), 250);
    }

    inputEl.addEventListener('input', scheduleSearch);

    inputEl.addEventListener('focus', () => {
        if (items.length > 0 && inputEl.value.trim() !== '') {
            openList();
        }
    });

    inputEl.addEventListener('keydown', (event) => {
        if (event.key === 'ArrowDown') {
            if (items.length > 0) {
                event.preventDefault();
                openList();
                updateHighlight(highlightedIndex + 1);
            }
        } else if (event.key === 'ArrowUp') {
            if (items.length > 0) {
                event.preventDefault();
                openList();
                updateHighlight(highlightedIndex <= 0 ? items.length - 1 : highlightedIndex - 1);
            }
        } else if (event.key === 'Enter') {
            const current = inputEl.value.trim();
            if (!resultsEl.hidden && items.length > 0 && current === lastQuery) {
                event.preventDefault();
                selectItem(items[highlightedIndex >= 0 ? highlightedIndex : 0]);
            } else if (current !== '') {
                event.preventDefault();
                clearTimeout(debounceTimer);
                runSearch(inputEl.value);
            }
        } else if (event.key === 'Escape') {
            if (!resultsEl.hidden) {
                event.stopPropagation();
                closeList();
            }
        }
    });

    clearBtn.addEventListener('click', () => {
        clearTimeout(debounceTimer);
        activeAbort?.abort();
        inputEl.value = '';
        clearBtn.hidden = true;
        items = [];
        closeList();
        inputEl.focus();
    });

    document.addEventListener('click', (event) => {
        if (!containerEl.contains(event.target)) {
            closeList();
        }
    });

    return {
        refresh() {
            if (inputEl.value.trim() !== '') {
                runSearch(inputEl.value);
            }
        },
        close: closeList,
    };
}
