export class ApiError extends Error {
    constructor(message, status) {
        super(message);
        this.name = 'ApiError';
        this.status = status;
    }
}

export async function fetchJson(url, { signal } = {}) {
    const response = await fetch(url, {
        headers: { Accept: 'application/json' },
        signal,
    });

    let payload = null;
    try {
        payload = await response.json();
    } catch {
        payload = null;
    }

    if (!response.ok) {
        const message = payload?.error || `Požadavek selhal (HTTP ${response.status}).`;
        throw new ApiError(message, response.status);
    }

    return payload;
}

export function fetchMeta(signal) {
    return fetchJson('/api/meta', { signal });
}

export function fetchParcel(id, signal) {
    return fetchJson(`/api/parcels/${encodeURIComponent(String(id))}`, { signal });
}

export function fetchSearch(params, signal) {
    const query = new URLSearchParams();
    for (const [key, value] of Object.entries(params)) {
        if (value !== undefined && value !== null && value !== '') {
            query.set(key, String(value));
        }
    }
    return fetchJson(`/api/search?${query.toString()}`, { signal });
}
