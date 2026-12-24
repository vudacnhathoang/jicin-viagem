export const PARCELS_SOURCE = 'parcels';
export const PARCELS_FILL_LAYER = 'parcels-fill';
export const PARCELS_OUTLINE_LAYER = 'parcels-outline';
export const PARCELS_HIGHLIGHT_LAYER = 'parcels-highlight';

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
                            8, [
                                'case',
                                ['boolean', ['feature-state', 'active'], false], 0.78,
                                ['boolean', ['feature-state', 'hover'], false], 0.68,
                                0.56,
                            ],
                            13, [
                                'case',
                                ['boolean', ['feature-state', 'active'], false], 0.78,
                                ['boolean', ['feature-state', 'hover'], false], 0.68,
                                0.46,
                            ],
                            16, [
                                'case',
                                ['boolean', ['feature-state', 'active'], false], 0.78,
                                ['boolean', ['feature-state', 'hover'], false], 0.68,
                                0.42,
                            ],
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
                {
                    id: PARCELS_HIGHLIGHT_LAYER,
                    type: 'line',
                    source: PARCELS_SOURCE,
                    'source-layer': sourceLayer,
                    paint: {
                        'line-color': [
                            'case',
                            ['boolean', ['feature-state', 'active'], false], '#0f172a',
                            ['boolean', ['feature-state', 'hover'], false], '#1f6f54',
                            'rgba(0, 0, 0, 0)',
                        ],
                        'line-width': [
                            'case',
                            ['boolean', ['feature-state', 'active'], false], 3,
                            ['boolean', ['feature-state', 'hover'], false], 2,
                            0,
                        ],
                        'line-opacity': [
                            'case',
                            ['any',
                                ['boolean', ['feature-state', 'active'], false],
                                ['boolean', ['feature-state', 'hover'], false],
                            ], 1,
                            0,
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

    let hoveredId = null;
    let activeId = null;

    function updateFeatureState(id, patch) {
        if (id == null) {
            return;
        }
        const numericId = Number(id);
        if (!Number.isSafeInteger(numericId)) {
            return;
        }
        map.setFeatureState(
            { source: PARCELS_SOURCE, sourceLayer, id: numericId },
            patch,
        );
    }

    function setHoveredParcel(id) {
        const nextId = id == null ? null : String(id);
        if (nextId === hoveredId) {
            return;
        }
        if (hoveredId !== null) {
            updateFeatureState(hoveredId, { hover: false });
        }
        hoveredId = nextId;
        if (hoveredId !== null) {
            updateFeatureState(hoveredId, { hover: true });
        }
    }

    function setActiveParcel(id) {
        const nextId = id == null ? null : String(id);
        if (nextId === activeId) {
            return;
        }
        if (activeId !== null) {
            updateFeatureState(activeId, { active: false });
        }
        activeId = nextId;
        if (activeId !== null) {
            updateFeatureState(activeId, { active: true });
        }
    }

    function bindInteractions({ onParcelClick, onEmptyClick }) {
        map.on('mousemove', PARCELS_FILL_LAYER, (event) => {
            const feature = event.features?.[0];
            if (!feature || feature.id == null) {
                return;
            }
            map.getCanvas().style.cursor = 'pointer';
            setHoveredParcel(feature.id);
        });

        map.on('mouseleave', PARCELS_FILL_LAYER, () => {
            map.getCanvas().style.cursor = '';
            setHoveredParcel(null);
        });

        map.on('click', (event) => {
            const features = map.queryRenderedFeatures(event.point, {
                layers: [PARCELS_FILL_LAYER],
            });
            const feature = features[0];
            if (feature && feature.id != null) {
                onParcelClick?.(String(feature.id), feature);
            } else {
                onEmptyClick?.();
            }
        });
    }

    function flyToParcel(longitude, latitude, zoom = 16) {
        if (!Number.isFinite(longitude) || !Number.isFinite(latitude)) {
            return;
        }
        map.flyTo({
            center: [longitude, latitude],
            zoom: Math.max(map.getZoom(), zoom),
            duration: 900,
            essential: true,
        });
    }

    return {
        map,
        setActiveParcel,
        bindInteractions,
        flyToParcel,
    };
}
