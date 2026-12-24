export function formatSourceDate(isoDate) {
    if (!isoDate || !/^\d{4}-\d{2}-\d{2}$/.test(isoDate)) {
        return isoDate || 'neznámé datum';
    }
    const [year, month, day] = isoDate.split('-');
    return `${Number(day)}. ${Number(month)}. ${year}`;
}

export function createMap(container, meta) {
    const sourceDate = formatSourceDate(meta.source_date);
    const cuzkAttribution = `© <a href="https://www.cuzk.gov.cz/" target="_blank" rel="noopener noreferrer">ČÚZK</a> – RÚIAN (stav k ${sourceDate})`;

    const map = new maplibregl.Map({
        container,
        style: {
            version: 8,
            sources: {
                osm: {
                    type: 'raster',
                    tiles: ['https://tile.openstreetmap.org/{z}/{x}/{y}.png'],
                    tileSize: 256,
                    maxzoom: 19,
                    attribution: '© <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener noreferrer">přispěvatelé OpenStreetMap</a>',
                },
            },
            layers: [
                {
                    id: 'osm-basemap',
                    type: 'raster',
                    source: 'osm',
                },
            ],
        },
        bounds: meta.tiles.bounds,
        fitBoundsOptions: { padding: 32 },
        minZoom: 7,
        maxZoom: 19,
        attributionControl: false,
    });

    map.addControl(new maplibregl.NavigationControl({ showCompass: false }), 'top-right');
    map.addControl(new maplibregl.ScaleControl({ unit: 'metric' }), 'bottom-left');
    map.addControl(new maplibregl.AttributionControl({
        compact: false,
        customAttribution: cuzkAttribution,
    }), 'bottom-right');

    return map;
}
