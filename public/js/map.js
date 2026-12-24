export const PARCELS_SOURCE = 'parcels';
export const PARCELS_FILL_LAYER = 'parcels-fill';
export const PARCELS_OUTLINE_LAYER = 'parcels-outline';

export const LAND_TYPE_COLORS = {
    2: '#e5b85b',
    4: '#9b5de5',
    5: '#8bc34a',
    6: '#52b788',
    7: '#a7c957',
    10: '#2d6a4f',
    11: '#3b82f6',
    13: '#d95d39',
    14: '#8c969e',
};

export const FALLBACK_LAND_TYPE_COLOR = '#94a3b8';

export function getLandTypeColor(code) {
    return LAND_TYPE_COLORS[Number(code)] ?? FALLBACK_LAND_TYPE_COLOR;
}

export function formatSourceDate(isoDate) {
    if (!isoDate || !/^\d{4}-\d{2}-\d{2}$/.test(isoDate)) {
        return isoDate || 'neznámé datum';
    }
    const [year, month, day] = isoDate.split('-');
    return `${Number(day)}. ${Number(month)}. ${year}`;
}

function buildFillColorExpression(landTypes) {
    const expr = ['match', ['get', 'land_type']];
    for (const code of Object.keys(landTypes)) {
        expr.push(Number(code), getLandTypeColor(code));
    }
    expr.push(FALLBACK_LAND_TYPE_COLOR);
    return expr;
}

export function createMap(container, meta) {
    const sourceDate = formatSourceDate(meta.source_date);
    const cuzkAttribution = `© <a href="https://www.cuzk.gov.cz/" target="_blank" rel="noopener noreferrer">ČÚZK</a> – RÚIAN (stav k ${sourceDate})`;
    const tileUrl = `${window.location.origin}${meta.tiles.url}`;
    const sourceLayer = meta.tiles.layer || 'parcels';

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
                [PARCELS_SOURCE]: {
                    type: 'vector',
                    tiles: [tileUrl],
                    minzoom: meta.tiles.minzoom,
                    maxzoom: meta.tiles.maxzoom,
                    bounds: meta.tiles.bounds,
                    scheme: meta.tiles.scheme || 'xyz',
                },
            },
            layers: [
                {
                    id: 'osm-basemap',
                    type: 'raster',
                    source: 'osm',
                    paint: {
                        'raster-saturation': -0.25,
                    },
                },
                {
                    id: PARCELS_FILL_LAYER,
                    type: 'fill',
                    source: PARCELS_SOURCE,
                    'source-layer': sourceLayer,
                    paint: {
                        'fill-color': buildFillColorExpression(meta.land_types || {}),
                        'fill-opacity': [
                            'interpolate', ['linear'], ['zoom'],
                            8, 0.56,
                            13, 0.46,
                            16, 0.42,
                        ],
                    },
                },
                {
                    id: PARCELS_OUTLINE_LAYER,
                    type: 'line',
                    source: PARCELS_SOURCE,
                    'source-layer': sourceLayer,
                    minzoom: 12,
                    paint: {
                        'line-color': '#1e293b',
                        'line-width': [
                            'interpolate', ['linear'], ['zoom'],
                            12, 0.4,
                            15, 0.9,
                            17, 1.4,
                        ],
                        'line-opacity': [
                            'interpolate', ['linear'], ['zoom'],
                            12, 0.25,
                            14, 0.55,
                            16, 0.72,
                        ],
                    },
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
