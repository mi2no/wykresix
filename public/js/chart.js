/*
 * Wykres pomiarów kategorii (Chart.js + adapter date-fns, pliki lokalne w js/vendor).
 * Dane przychodzą z szablonu w atrybutach data-*: punkty {t: data ISO, v: liczba}, jednostka i opcjonalny cel.
 */
(() => {
    const figure = document.querySelector('[data-chart]');
    const canvas = figure?.querySelector('[data-chart-canvas]');
    if (!figure || !canvas || typeof Chart === 'undefined') return;

    const points = JSON.parse(figure.dataset.points || '[]').map((p) => ({ x: new Date(p.t), y: p.v }));
    if (points.length === 0) return;

    const unit = figure.dataset.unit || '';
    const goal = figure.dataset.goal !== undefined ? Number(figure.dataset.goal) : null;

    // Kolory zgodne z monochromatycznym stylem aplikacji (zmienne z app.css).
    const css = getComputedStyle(document.documentElement);
    const ink = css.getPropertyValue('--ink').trim() || '#111';
    const muted = css.getPropertyValue('--muted').trim() || '#555';
    const paper = css.getPropertyValue('--paper').trim() || '#fbfbf7';
    const grid = '#dcdcd4';

    const numberFormat = new Intl.NumberFormat('pl-PL', { maximumFractionDigits: 4 });
    const withUnit = (value) => numberFormat.format(value) + (unit ? ` ${unit}` : '');
    const pad = (n) => String(n).padStart(2, '0');
    const formatDate = (d) => `${pad(d.getDate())}.${pad(d.getMonth() + 1)}.${d.getFullYear()} ${pad(d.getHours())}:${pad(d.getMinutes())}`;

    Chart.defaults.font.family = 'Verdana, Arial, sans-serif';
    Chart.defaults.font.size = 12;
    Chart.defaults.color = muted;

    const datasets = [{
        label: 'Pomiar',
        data: points,
        borderColor: ink,
        backgroundColor: ink,
        borderWidth: 2,
        borderCapStyle: 'round',
        borderJoinStyle: 'round',
        pointRadius: points.length > 60 ? 0 : 4,
        pointHoverRadius: 6,
        pointBorderColor: paper,
        pointBorderWidth: 2,
        pointHitRadius: 12,
        tension: 0,
    }];

    if (goal !== null && Number.isFinite(goal)) {
        // Linia celu: pozioma, przerywana, rozciągnięta na cały zakres dat pomiarów.
        const first = points[0].x;
        const last = points[points.length - 1].x;
        datasets.push({
            label: 'Cel',
            data: [{ x: first, y: goal }, { x: last, y: goal }],
            borderColor: muted,
            borderWidth: 1.5,
            borderDash: [6, 4],
            pointRadius: 0,
            pointHitRadius: 0,
            isGoal: true,
        });
    }

    // Wtyczka zoom (UMD) rejestruje się sama, ale jawna rejestracja jest bezpieczna i nie dubluje jej.
    if (window.ChartZoom) Chart.register(window.ChartZoom);

    const zoomButtons = figure.querySelectorAll('[data-chart-zoom]');
    const resetButton = figure.querySelector('[data-chart-zoom="reset"]');
    const canZoom = points.length > 1;
    const syncResetButton = ({ chart }) => {
        if (resetButton) resetButton.disabled = !chart.isZoomedOrPanned();
    };

    const chart = new Chart(canvas, {
        type: 'line',
        data: { datasets },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            animation: false,
            interaction: { mode: 'nearest', axis: 'x', intersect: false },
            scales: {
                x: {
                    type: 'time',
                    time: {
                        tooltipFormat: 'dd.MM.yyyy HH:mm',
                        displayFormats: {
                            minute: 'HH:mm',
                            hour: 'dd.MM HH:mm',
                            day: 'dd.MM',
                            week: 'dd.MM',
                            month: 'MM.yyyy',
                            quarter: 'MM.yyyy',
                            year: 'yyyy',
                        },
                    },
                    grid: { display: false },
                    border: { color: ink, width: 2 },
                    ticks: { maxRotation: 0, autoSkipPadding: 16 },
                },
                y: {
                    grace: '5%',
                    grid: { color: grid, lineWidth: 1 },
                    border: { color: ink, width: 2 },
                    ticks: { callback: (value) => numberFormat.format(value) },
                    title: { display: unit !== '', text: unit, color: muted },
                },
            },
            plugins: {
                legend: { display: false },
                // Przybliżanie i przesuwanie tylko w osi czasu; oś Y dopasowuje się do widocznych pomiarów.
                zoom: {
                    limits: {
                        x: { min: 'original', max: 'original', minRange: 60 * 60 * 1000 },
                    },
                    pan: {
                        enabled: canZoom,
                        mode: 'x',
                        onPanComplete: syncResetButton,
                    },
                    zoom: {
                        mode: 'x',
                        wheel: { enabled: canZoom, modifierKey: 'ctrl', speed: 0.15 },
                        pinch: { enabled: canZoom },
                        onZoomComplete: syncResetButton,
                    },
                },
                tooltip: {
                    filter: (item) => !item.dataset.isGoal,
                    backgroundColor: '#fff',
                    borderColor: ink,
                    borderWidth: 2,
                    cornerRadius: 0,
                    titleColor: muted,
                    titleFont: { weight: 'normal' },
                    bodyColor: ink,
                    bodyFont: { family: '"Courier New", Courier, monospace', size: 14, weight: 'bold' },
                    displayColors: false,
                    padding: 10,
                    callbacks: {
                        title: (items) => (items.length ? formatDate(items[0].raw.x) : ''),
                        label: (item) => withUnit(item.parsed.y),
                        afterLabel: () => (goal !== null ? `cel: ${withUnit(goal)}` : ''),
                    },
                },
            },
        },
    });

    // Przyciski +, − i "Cały zakres" (dostępne także z klawiatury).
    zoomButtons.forEach((button) => {
        if (!canZoom) {
            button.disabled = true;
            return;
        }
        button.addEventListener('click', () => {
            const action = button.dataset.chartZoom;
            if (action === 'in') chart.zoom(1.5);
            else if (action === 'out') chart.zoom(1 / 1.5);
            else chart.resetZoom();
            syncResetButton({ chart });
        });
    });

    // Przy jednym pomiarze nie ma czego przybliżać - ukrywamy podpowiedź o gestach.
    if (!canZoom) figure.querySelector('.chart__hint')?.setAttribute('hidden', '');
})();
