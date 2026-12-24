import { fetchMeta } from './api.js';
import { createMap, formatSourceDate } from './map.js';

const summaryEl = document.getElementById('meta-summary');
const statusEl = document.getElementById('status-banner');
const numberFormat = new Intl.NumberFormat('cs-CZ');

function showError(message) {
    statusEl.textContent = message;
    statusEl.hidden = false;
}

async function init() {
    try {
        const meta = await fetchMeta();
        summaryEl.textContent =
            `${numberFormat.format(meta.parcel_count)} parcel · ` +
            `${numberFormat.format(meta.ku_count)} KÚ · ` +
            `stav k ${formatSourceDate(meta.source_date)}`;

        createMap('map', meta);
    } catch (error) {
        summaryEl.textContent = 'Data se nepodařilo načíst';
        showError(error.message || 'Nepodařilo se spojit se serverem.');
    }
}

init();
