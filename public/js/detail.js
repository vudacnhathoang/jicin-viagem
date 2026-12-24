import { getLandTypeColor } from './map.js';

const numberFormat = new Intl.NumberFormat('cs-CZ');
const haFormat = new Intl.NumberFormat('cs-CZ', {
    minimumFractionDigits: 4,
    maximumFractionDigits: 4,
});

export function formatArea(squareMeters) {
    return `${numberFormat.format(squareMeters)} m²`;
}

export function formatHectares(squareMeters) {
    return `${haFormat.format(squareMeters / 10000)} ha`;
}

function createRow(label, value) {
    const dt = document.createElement('dt');
    dt.textContent = label;
    const dd = document.createElement('dd');
    if (typeof value === 'string') {
        dd.textContent = value;
    } else {
        dd.append(value);
    }
    return [dt, dd];
}

export function createDetailPanel(panelEl, { onClose, onRetry }) {
    const titleEl = panelEl.querySelector('#detail-title');
    const subtitleEl = panelEl.querySelector('#detail-subtitle');
    const bodyEl = panelEl.querySelector('#detail-body');
    const closeBtn = panelEl.querySelector('#detail-close');

    let lastId = null;

    function close() {
        if (panelEl.hidden) {
            return;
        }
        panelEl.hidden = true;
        lastId = null;
        onClose?.();
    }

    closeBtn.addEventListener('click', close);
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && !panelEl.hidden) {
            close();
        }
    });

    function showLoading(id) {
        lastId = String(id);
        panelEl.hidden = false;
        titleEl.textContent = 'Načítání parcely…';
        subtitleEl.textContent = `ID ${lastId}`;
        bodyEl.innerHTML = '<p class="detail-state">Načítám údaje z katastru…</p>';
    }

    function showError(id, message) {
        lastId = String(id);
        panelEl.hidden = false;
        titleEl.textContent = 'Detail se nepodařilo načíst';
        subtitleEl.textContent = `ID ${lastId}`;

        const wrap = document.createElement('div');
        wrap.className = 'detail-error';

        const text = document.createElement('p');
        text.textContent = message;

        const retryBtn = document.createElement('button');
        retryBtn.type = 'button';
        retryBtn.className = 'btn btn-secondary';
        retryBtn.textContent = 'Zkusit znovu';
        retryBtn.addEventListener('click', () => {
            if (lastId) {
                onRetry?.(lastId);
            }
        });

        wrap.append(text, retryBtn);
        bodyEl.replaceChildren(wrap);
    }

    function showParcel(parcel) {
        lastId = String(parcel.id);
        panelEl.hidden = false;
        titleEl.textContent = `Parcela ${parcel.number}`;
        subtitleEl.textContent = `KÚ ${parcel.ku_name} · obec ${parcel.municipality_name}`;

        const fragment = document.createDocumentFragment();

        const metrics = document.createElement('div');
        metrics.className = 'detail-metrics';

        const areaCard = document.createElement('div');
        areaCard.className = 'metric-card';
        const areaLabel = document.createElement('span');
        areaLabel.className = 'metric-label';
        areaLabel.textContent = 'Výměra';
        const areaValue = document.createElement('strong');
        areaValue.className = 'metric-value';
        areaValue.textContent = formatArea(parcel.area);
        const areaSub = document.createElement('span');
        areaSub.className = 'metric-sub';
        areaSub.textContent = formatHectares(parcel.area);
        areaCard.append(areaLabel, areaValue, areaSub);

        const typeCard = document.createElement('div');
        typeCard.className = 'metric-card';
        const typeLabel = document.createElement('span');
        typeLabel.className = 'metric-label';
        typeLabel.textContent = 'Druh pozemku';
        const typeValue = document.createElement('div');
        typeValue.className = 'metric-type';
        const swatch = document.createElement('span');
        swatch.className = 'legend-swatch';
        swatch.style.backgroundColor = getLandTypeColor(parcel.land_type);
        const typeText = document.createElement('strong');
        typeText.textContent = parcel.land_type_name || `Kód ${parcel.land_type}`;
        typeValue.append(swatch, typeText);
        typeCard.append(typeLabel, typeValue);

        metrics.append(areaCard, typeCard);
        fragment.append(metrics);

        const list = document.createElement('dl');
        list.className = 'detail-list';

        list.append(...createRow('Druh číslování', parcel.numbering_type_name || 'Neuvedeno'));
        list.append(...createRow('Katastrální území', `${parcel.ku_name} (${parcel.ku_code})`));
        list.append(...createRow('Obec', parcel.municipality_name));
        list.append(...createRow('Způsob využití', parcel.land_use_name || 'Neuvedeno'));

        if (Array.isArray(parcel.protections) && parcel.protections.length > 0) {
            const protList = document.createElement('ul');
            protList.className = 'protection-list';
            for (const item of parcel.protections) {
                const li = document.createElement('li');
                li.className = 'protection-item';
                const name = document.createElement('span');
                name.textContent = item.name || `Kód ${item.code}`;
                li.append(name);
                if (item.type_name) {
                    const meta = document.createElement('span');
                    meta.className = 'protection-type';
                    meta.textContent = item.type_name;
                    li.append(meta);
                }
                protList.append(li);
            }
            list.append(...createRow('Ochrana pozemku', protList));
        } else {
            list.append(...createRow('Ochrana pozemku', 'Bez evidované ochrany'));
        }

        const idEl = document.createElement('code');
        idEl.className = 'detail-code';
        idEl.textContent = String(parcel.id);
        list.append(...createRow('ID RÚIAN', idEl));

        fragment.append(list);

        const links = document.createElement('div');
        links.className = 'detail-links';

        if (parcel.kn_url) {
            const kn = document.createElement('a');
            kn.className = 'btn btn-primary';
            kn.href = parcel.kn_url;
            kn.target = '_blank';
            kn.rel = 'noopener noreferrer';
            kn.textContent = 'Nahlížení do KN ↗';
            links.append(kn);
        }

        if (parcel.ruian_url) {
            const ruian = document.createElement('a');
            ruian.className = 'btn btn-secondary';
            ruian.href = parcel.ruian_url;
            ruian.target = '_blank';
            ruian.rel = 'noopener noreferrer';
            ruian.textContent = 'Detail v RÚIAN ↗';
            links.append(ruian);
        }

        fragment.append(links);
        bodyEl.replaceChildren(fragment);
    }

    return {
        showLoading,
        showError,
        showParcel,
        close,
    };
}
