/**
 * charts.js – Chart.js-Konfiguration im Dark-Theme
 */

// Globale Defaults für Dark-Theme
Chart.defaults.color          = '#94a3b8';
Chart.defaults.borderColor    = '#1e293b';
Chart.defaults.font.family    = 'system-ui, sans-serif';
Chart.defaults.font.size      = 13;
Chart.defaults.plugins.legend.display = false;

/** Sensor-Metadaten: Farbe und Icon */
const SENSOR_META = {
    temperature:        { color: '#f87171', icon: '🌡' },
    temperature_cpu:    { color: '#fb923c', icon: '🖥' },
    humidity:           { color: '#34d399', icon: '💧' },
    pressure:           { color: '#60a5fa', icon: '🔵' },
    wind_speed:         { color: '#a78bfa', icon: '💨' },
    wind_direction:     { color: '#c084fc', icon: '🧭' },
    rainfall:           { color: '#38bdf8', icon: '🌧' },
    solar_yield:        { color: '#facc15', icon: '☀️' },
    energy_consumption: { color: '#f472b6', icon: '⚡' },
    uv_index:           { color: '#e879f9', icon: '🌞' },
    light:              { color: '#fde68a', icon: '💡' },
    co2:                { color: '#86efac', icon: '🌿' },
};

const DEFAULT_META = { color: '#94a3b8', icon: '📊' };

function getSensorMeta(slug) {
    return SENSOR_META[slug] ?? DEFAULT_META;
}

/**
 * Erstellt oder aktualisiert ein Liniendiagramm (absolute Sensoren).
 * @param {string}    canvasId
 * @param {object}    sensor   { slug, label, unit }
 * @param {object[]}  data     [{ period_start|recorded_at, avg|value }]
 * @param {string}    period
 * @returns {Chart}
 */
function createOrUpdateLineChart(canvasId, sensor, data, period) {
    const meta  = getSensorMeta(sensor.slug);
    const color = meta.color;
    const isRaw = period === 'raw';

    const labels = data.map(d => formatAxisLabel(d.period_start ?? d.recorded_at, period));
    const values = data.map(d => d.avg ?? d.value);

    const existing = Chart.getChart(canvasId);
    if (existing) {
        existing.data.labels          = labels;
        existing.data.datasets[0].data = values;
        existing.update('none');
        return existing;
    }

    return new Chart(document.getElementById(canvasId), {
        type: 'line',
        data: {
            labels,
            datasets: [{
                data:            values,
                borderColor:     color,
                backgroundColor: hexToRgba(color, 0.12),
                borderWidth:     2,
                pointRadius:     isRaw ? 0 : 3,
                pointHoverRadius: 5,
                fill:            true,
                tension:         0.3,
            }],
        },
        options: lineOptions(sensor.unit),
    });
}

/**
 * Erstellt oder aktualisiert ein Balkendiagramm (kumulative Sensoren).
 */
function createOrUpdateBarChart(canvasId, sensor, data, period) {
    const meta   = getSensorMeta(sensor.slug);
    const color  = meta.color;
    const labels = data.map(d => formatAxisLabel(d.period_start ?? d.recorded_at, period));
    const values = data.map(d => d.sum ?? d.value);

    const existing = Chart.getChart(canvasId);
    if (existing) {
        existing.data.labels           = labels;
        existing.data.datasets[0].data = values;
        existing.update('none');
        return existing;
    }

    return new Chart(document.getElementById(canvasId), {
        type: 'bar',
        data: {
            labels,
            datasets: [{
                data:            values,
                backgroundColor: hexToRgba(color, 0.7),
                borderColor:     color,
                borderWidth:     1,
                borderRadius:    3,
            }],
        },
        options: barOptions(sensor.unit),
    });
}

// -- Chart-Options -------------------------------------------------------

function lineOptions(unit) {
    return {
        responsive:          true,
        maintainAspectRatio: false,
        animation:           false,
        interaction: { mode: 'index', intersect: false },
        scales: {
            x: {
                grid:  { color: '#1e293b' },
                ticks: { maxRotation: 0, maxTicksLimit: 8 },
            },
            y: {
                grid:  { color: '#1e293b' },
                ticks: { callback: v => v + ' ' + unit },
            },
        },
        plugins: {
            tooltip: {
                backgroundColor: '#1e293b',
                borderColor:     '#334155',
                borderWidth:     1,
                callbacks: {
                    label: ctx => ` ${ctx.parsed.y} ${unit}`,
                },
            },
        },
    };
}

function barOptions(unit) {
    return {
        responsive:          true,
        maintainAspectRatio: false,
        animation:           false,
        interaction: { mode: 'index', intersect: false },
        scales: {
            x: { grid: { display: false } },
            y: {
                beginAtZero: true,
                grid:  { color: '#1e293b' },
                ticks: { callback: v => v + ' ' + unit },
            },
        },
        plugins: {
            tooltip: {
                backgroundColor: '#1e293b',
                borderColor:     '#334155',
                borderWidth:     1,
                callbacks: {
                    label: ctx => ` ${ctx.parsed.y} ${unit}`,
                },
            },
        },
    };
}

// -- Hilfsfunktionen -----------------------------------------------------

function formatAxisLabel(isoString, period) {
    const d = new Date(isoString);
    if (period === 'raw' || period === '15min') {
        return d.toLocaleTimeString('de-DE', { hour: '2-digit', minute: '2-digit' });
    }
    if (period === 'day') {
        return d.toLocaleDateString('de-DE', { weekday: 'short', day: 'numeric', month: 'short' });
    }
    return d.toLocaleDateString('de-DE', { month: 'short', year: 'numeric' });
}

function hexToRgba(hex, alpha) {
    const r = parseInt(hex.slice(1, 3), 16);
    const g = parseInt(hex.slice(3, 5), 16);
    const b = parseInt(hex.slice(5, 7), 16);
    return `rgba(${r},${g},${b},${alpha})`;
}
