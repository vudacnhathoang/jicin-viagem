import { fetchMeta } from './api.js';
import { createMap, formatSourceDate, getLandTypeColor } from './map.js';

const summaryEl = document.getElementById('meta-summary');
const statusEl = document.getElementById('status-banner');
const legendEl = document.getElementById('legend');
const legendListEl = document.getElementById('legend-list');
const legendBodyEl = document.getElementById('legend-body');
const legendToggleEl = document.getElementById('legend-toggle');
const numberFormat = new Intl.NumberFormat('cs-CZ');

function showError(message) {
    statusEl.textContent = message;
    statusEl.hidden = false;
}

function renderLegend(meta) {
    const landTypes = meta.land_types || {};
    const counts = meta.land_type_counts || {};
    const entries = Object.entries(landTypes).sort((a, b) => {
        return (counts[b[0]] || 0) - (counts[a[0]] || 0);
    });

    const fragment = document.createDocumentFragment();
    for (const [code, label] of entries) {
        const li = document.createElement('li');
        li.className = 'legend-item';

        const left = document.createElement('span');
        left.className = 'legend-label';

        const swatch = document.createElement('span');
        swatch.className = 'legend-swatch';
        swatch.style.backgroundColor = getLandTypeColor(code);

        const name = document.createElement('span');
        name.className = 'legend-name';
        name.textContent = label;
        name.title = label;

        left.append(swatch, name);

        const count = document.createElement('span');
        count.className = 'legend-count';
        count.textContent = numberFormat.format(counts[code] || 0);

        li.append(left, count);
        fragment.append(li);
    }

    legendListEl.replaceChildren(fragment);
    legendEl.hidden = false;

    const isNarrow = window.matchMedia('(max-width: 640px)').matches;
    if (isNarrow) {
        legendBodyEl.hidden = true;
        legendToggleEl.setAttribute('aria-expanded', 'false');
        legendToggleEl.textContent = 'Zobrazit';
    }

    legendToggleEl.addEventListener('click', () => {
        const expanded = legendToggleEl.getAttribute('aria-expanded') === 'true';
        legendBodyEl.hidden = expanded;
        legendToggleEl.setAttribute('aria-expanded', String(!expanded));
        legendToggleEl.textContent = expanded ? 'Zobrazit' : 'Skrýt';
    });
}

async function init() {
    try {
        const meta = await fetchMeta();
        summaryEl.textContent =
            `${numberFormat.format(meta.parcel_count)} parcel · ` +
            `${numberFormat.format(meta.ku_count)} KÚ · ` +
            `stav k ${formatSourceDate(meta.source_date)}`;

        renderLegend(meta);
        createMap('map', meta);
    } catch (error) {
        summaryEl.textContent = 'Data se nepodařilo načíst';
        showError(error.message || 'Nepodařilo se spojit se serverem.');
    }
}

init();
