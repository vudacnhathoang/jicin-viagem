import { fetchMeta, fetchParcel } from './api.js';
import { createDetailPanel } from './detail.js';
import { createMap, formatSourceDate, getLandTypeColor } from './map.js';
import { createSearch } from './search.js';

const summaryEl = document.getElementById('meta-summary');
const statusEl = document.getElementById('status-banner');
const searchBoxEl = document.getElementById('search-box');
const legendEl = document.getElementById('legend');
const legendListEl = document.getElementById('legend-list');
const legendBodyEl = document.getElementById('legend-body');
const legendToggleEl = document.getElementById('legend-toggle');
const detailPanelEl = document.getElementById('detail-panel');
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
        const mapController = createMap('map', meta);

        let activeParcelId = null;
        let parcelAbort = null;

        const detail = createDetailPanel(detailPanelEl, {
            onClose() {
                parcelAbort?.abort();
                parcelAbort = null;
                activeParcelId = null;
                mapController.setActiveParcel(null);
            },
            onRetry(id) {
                openParcel(id);
            },
        });

        async function openParcel(id) {
            const parcelId = String(id);
            parcelAbort?.abort();
            const controller = new AbortController();
            parcelAbort = controller;
            activeParcelId = parcelId;

            mapController.setActiveParcel(parcelId);
            detail.showLoading(parcelId);

            try {
                const parcel = await fetchParcel(parcelId, controller.signal);
                if (activeParcelId !== parcelId) {
                    return;
                }
                detail.showParcel(parcel);
            } catch (error) {
                if (error.name === 'AbortError' || activeParcelId !== parcelId) {
                    return;
                }
                detail.showError(parcelId, error.message || 'Detail parcely se nepodařilo načíst.');
            }
        }

        createSearch(searchBoxEl, {
            onSelect(item) {
                mapController.flyToParcel(item.longitude, item.latitude);
                openParcel(item.id);
            },
        });

        mapController.bindInteractions({
            onParcelClick(id) {
                openParcel(id);
            },
            onEmptyClick() {
                detail.close();
            },
        });
    } catch (error) {
        summaryEl.textContent = 'Data se nepodařilo načíst';
        showError(error.message || 'Nepodařilo se spojit se serverem.');
    }
}

init();
