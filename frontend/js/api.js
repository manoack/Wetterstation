/**
 * api.js – Wrapper für alle API-Aufrufe
 */

const Api = (() => {

    async function request(path) {
        const res = await fetch(CONFIG.apiUrl + path, {
            headers: { 'X-API-Key': CONFIG.apiKey },
        });
        if (!res.ok) {
            const err = await res.json().catch(() => ({}));
            throw new Error(err.message ?? `HTTP ${res.status}`);
        }
        return res.json();
    }

    /** Stationsdetails inkl. Sensor-Liste */
    function getStation(stationId) {
        return request(`/stations/${stationId}`);
    }

    /**
     * Messwerte für einen Sensor abrufen.
     * @param {number} stationId
     * @param {string} type       Sensor-Slug
     * @param {string} period     raw | 15min | day | month
     * @param {Date}   from
     * @param {Date}   to
     * @param {string} [sort]     asc | desc
     */
    function getMeasurements(stationId, type, period, from, to, sort = 'asc') {
        const params = new URLSearchParams({
            station_id: stationId,
            type,
            period,
            from:  toIso(from),
            to:    toIso(to),
            limit: 1500,
            sort,
        });
        return request(`/measurements?${params}`);
    }

    /**
     * Letzten bekannten Messwert eines Sensors abrufen.
     * Sucht im Zeitfenster der letzten 2 Stunden.
     */
    async function getLatestValue(stationId, type) {
        const to   = new Date();
        const from = new Date(to - 2 * 60 * 60 * 1000);
        const res  = await getMeasurements(stationId, type, 'raw', from, to, 'desc');
        return res.data?.[0] ?? null;
    }

    // -- Hilfsfunktionen ------------------------------------------------

    function toIso(date) {
        return date.toISOString().slice(0, 19);
    }

    return { getStation, getMeasurements, getLatestValue };
})();
