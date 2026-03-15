/**
 * app.js – Haupt-Controller
 */

const App = (() => {

    // -- Zustand ----------------------------------------------------------

    const state = {
        view:          'day',    // 'day' | 'week' | 'month'
        date:          new Date(),
        station:       null,
        refreshTimer:  null,
        loading:       false,
    };

    // -- Initialisierung --------------------------------------------------

    async function init() {
        document.getElementById('btn-day').addEventListener('click', () => switchView('day'));
        document.getElementById('btn-week').addEventListener('click', () => switchView('week'));
        document.getElementById('btn-month').addEventListener('click', () => switchView('month'));
        document.getElementById('btn-prev').addEventListener('click', () => navigate(-1));
        document.getElementById('btn-next').addEventListener('click', () => navigate(1));
        document.getElementById('btn-today').addEventListener('click', goToday);

        try {
            state.station = await Api.getStation(CONFIG.stationId);
            document.getElementById('station-name').textContent = state.station.name;
            document.title = `WetterApp – ${state.station.name}`;
        } catch (e) {
            showError('Station konnte nicht geladen werden: ' + e.message);
            return;
        }

        buildChartGrid();
        await refresh();
        scheduleAutoRefresh();
    }

    // -- Grid aufbauen (einmalig) -----------------------------------------

    function buildChartGrid() {
        const grid      = document.getElementById('charts-grid');
        const valCards  = document.getElementById('current-values');
        grid.innerHTML  = '';
        valCards.innerHTML = '';

        for (const sensor of state.station.sensors) {
            const meta = getSensorMeta(sensor.slug);

            // Aktuelle-Werte-Karte
            const card = document.createElement('div');
            card.className   = 'value-card';
            card.id          = `card-${sensor.slug}`;
            card.innerHTML   = `<span class="val-icon">${meta.icon}</span>
                                <span class="val-label">${sensor.label}</span>
                                <span class="val-value" id="val-${sensor.slug}">–</span>
                                <span class="val-unit">${sensor.unit}</span>`;
            valCards.appendChild(card);

            // Chart-Kachel
            const tile = document.createElement('div');
            tile.className = 'chart-tile';
            tile.innerHTML = `<div class="chart-header">
                                  <span>${meta.icon} ${sensor.label}</span>
                                  <span class="chart-unit">${sensor.unit}</span>
                              </div>
                              <div class="chart-wrap">
                                  <canvas id="chart-${sensor.slug}"></canvas>
                              </div>`;
            grid.appendChild(tile);
        }
    }

    // -- Refresh ----------------------------------------------------------

    async function refresh() {
        if (state.loading) return;
        state.loading = true;
        updateDateLabel();

        const { from, to } = getDateRange();
        const isToday      = rangeIsToday(from, to);

        const promises = [
            refreshCurrentValues(),
            ...state.station.sensors.map(s => refreshChart(s, from, to, isToday)),
        ];

        await Promise.allSettled(promises);
        state.loading = false;
    }

    async function refreshCurrentValues() {
        for (const sensor of state.station.sensors) {
            Api.getLatestValue(CONFIG.stationId, sensor.slug)
                .then(entry => {
                    const el = document.getElementById(`val-${sensor.slug}`);
                    if (el) el.textContent = entry ? formatValue(entry.value) : '–';
                })
                .catch(() => {});
        }
    }

    async function refreshChart(sensor, from, to, isToday) {
        const period = getPeriod();
        try {
            const res  = await Api.getMeasurements(CONFIG.stationId, sensor.slug, period, from, to);
            const data = res.data ?? [];
            const canvasId = `chart-${sensor.slug}`;

            if (sensor.value_type === 'cumulative') {
                createOrUpdateBarChart(canvasId, sensor, data, period);
            } else {
                createOrUpdateLineChart(canvasId, sensor, data, period);
            }
        } catch (e) {
            console.warn(`Chart ${sensor.slug}:`, e.message);
        }
    }

    // -- Navigation -------------------------------------------------------

    function navigate(direction) {
        const d = new Date(state.date);
        if (state.view === 'day') {
            d.setDate(d.getDate() + direction);
        } else if (state.view === 'week') {
            d.setDate(d.getDate() + direction * 7);
        } else {
            d.setMonth(d.getMonth() + direction);
        }
        state.date = d;
        refresh();
    }

    function switchView(view) {
        state.view = view;
        state.date = new Date();  // Zurück auf heute/diese Woche/diesen Monat
        document.querySelectorAll('.nav-view button').forEach(b => b.classList.remove('active'));
        document.getElementById(`btn-${view}`).classList.add('active');
        refresh();
    }

    function goToday() {
        state.view = 'day';
        state.date = new Date();
        document.querySelectorAll('.nav-view button').forEach(b => b.classList.remove('active'));
        document.getElementById('btn-day').classList.add('active');
        refresh();
    }

    // -- Auto-Refresh (60s, nur aktuelle Werte + Charts wenn Heute) -------

    function scheduleAutoRefresh() {
        clearInterval(state.refreshTimer);
        state.refreshTimer = setInterval(async () => {
            await refreshCurrentValues();
            const { from, to } = getDateRange();
            if (rangeIsToday(from, to)) {
                for (const sensor of state.station.sensors) {
                    await refreshChart(sensor, from, to, true);
                }
            }
        }, 60_000);
    }

    // -- Hilfsfunktionen --------------------------------------------------

    function getPeriod() {
        return state.view === 'day' ? '15min' : 'day';
    }

    function getDateRange() {
        const d = new Date(state.date);

        if (state.view === 'day') {
            const from = new Date(d.getFullYear(), d.getMonth(), d.getDate(), 0, 0, 0);
            const to   = new Date(d.getFullYear(), d.getMonth(), d.getDate(), 23, 59, 59);
            return { from, to };
        }

        if (state.view === 'week') {
            const day  = d.getDay() === 0 ? 6 : d.getDay() - 1; // Montag = 0
            const from = new Date(d.getFullYear(), d.getMonth(), d.getDate() - day, 0, 0, 0);
            const to   = new Date(from);
            to.setDate(from.getDate() + 6);
            to.setHours(23, 59, 59);
            return { from, to };
        }

        // month
        const from = new Date(d.getFullYear(), d.getMonth(), 1, 0, 0, 0);
        const to   = new Date(d.getFullYear(), d.getMonth() + 1, 0, 23, 59, 59);
        return { from, to };
    }

    function rangeIsToday(from, to) {
        const today = new Date();
        return from.toDateString() === today.toDateString();
    }

    function updateDateLabel() {
        const d   = state.date;
        let label = '';

        if (state.view === 'day') {
            label = d.toLocaleDateString('de-DE', { day: 'numeric', month: 'long', year: 'numeric' });
        } else if (state.view === 'week') {
            const { from, to } = getDateRange();
            const kw = getWeekNumber(d);
            label = `KW ${kw} · ${from.toLocaleDateString('de-DE', { day: 'numeric', month: 'short' })} – ${to.toLocaleDateString('de-DE', { day: 'numeric', month: 'short', year: 'numeric' })}`;
        } else {
            label = d.toLocaleDateString('de-DE', { month: 'long', year: 'numeric' });
        }

        document.getElementById('date-label').textContent = label;
    }

    function getWeekNumber(date) {
        const d     = new Date(Date.UTC(date.getFullYear(), date.getMonth(), date.getDate()));
        const start = new Date(Date.UTC(d.getUTCFullYear(), 0, 1));
        const diff  = (d - start + ((start.getDay() === 4 ? 1 : 0)) * 86400000);
        return Math.ceil(((diff / 86400000) + start.getDay() + 1) / 7);
    }

    function formatValue(v) {
        return typeof v === 'number' ? v.toLocaleString('de-DE', { maximumFractionDigits: 1 }) : v;
    }

    function showError(msg) {
        const el = document.getElementById('error-banner');
        if (el) { el.textContent = msg; el.hidden = false; }
    }

    return { init };
})();

document.addEventListener('DOMContentLoaded', App.init);
