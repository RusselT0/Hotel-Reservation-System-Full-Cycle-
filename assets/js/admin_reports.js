document.addEventListener('DOMContentLoaded', () => {
    const printButton = document.getElementById('printReport');
    const printDetails = new Map();
    const controls = document.getElementById('reportViews');
    const panels = [...document.querySelectorAll('[data-report-panel]')];
    const buttons = controls ? [...controls.querySelectorAll('[data-report-view]')] : [];
    let selectedView = 'summary';
    let printing = false;
    function resizeCharts(...size) {
        if (typeof Chart === 'undefined') return;
        document.querySelectorAll('.report-chart-canvas canvas:not([hidden])').forEach(canvas => {
            Chart.getChart(canvas)?.resize(...size);
        });
    }
    function selectView(view) {
        selectedView = view;
        panels.forEach(panel => { panel.hidden = panel.dataset.reportPanel !== view; });
        buttons.forEach(button => button.setAttribute('aria-pressed', String(button.dataset.reportView === view)));
        if (view === 'charts') resizeCharts();
    }
    if (controls) {
        buttons.forEach(button => button.addEventListener('click', () => selectView(button.dataset.reportView)));
        controls.hidden = false;
    }
    printButton?.addEventListener('click', () => window.print());
    window.addEventListener('beforeprint', () => {
        if (printing) return;
        printing = true;
        panels.forEach(panel => { panel.hidden = false; });
        document.querySelectorAll('#admin-main details').forEach(detail => {
            printDetails.set(detail, detail.open);
            detail.open = true;
        });
        resizeCharts(650, 210);
    });
    window.addEventListener('afterprint', () => {
        if (!printing) return;
        printing = false;
        printDetails.forEach((open, detail) => { detail.open = open; });
        printDetails.clear();
        resizeCharts();
        if (controls) selectView(selectedView);
    });
    const source = document.getElementById('report-chart-data');
    if (!source || typeof Chart === 'undefined') {
        if (controls) selectView(selectedView);
        return;
    }

    const report = JSON.parse(source.textContent);
    const colors = ['#536c47', '#a18c64', '#65839a', '#ac665c', '#8f779d', '#508780', '#b5a758', '#788188', '#bd8862', '#887760'];
    const pesos = new Intl.NumberFormat('en-PH', {style: 'currency', currency: 'PHP'});
    const legend = {position: 'bottom'};
    const dateLabels = Object.keys(report.daily);

    function draw(id, type, labels, datasets, options = {}, empty = false) {
        const canvas = document.getElementById(`report-${id}`);
        if (empty || !labels.length) {
            canvas.hidden = true;
            canvas.nextElementSibling.hidden = false;
            return;
        }
        new Chart(canvas, {
            type,
            data: {labels, datasets},
            options: {responsive: true, maintainAspectRatio: false, animation: false, ...options}
        });
    }

    draw('status', 'doughnut', report.bookings.map(row => row.status), [{
        data: report.bookings.map(row => Number(row.total)), backgroundColor: colors
    }], {plugins: {legend}});

    draw('occupancy', 'line', dateLabels, [{
        label: 'Scheduled occupancy', data: Object.values(report.daily).map(count => report.inventory ? count / report.inventory * 100 : 0),
        borderColor: colors[0], backgroundColor: 'rgba(83,108,71,.15)', fill: true, pointRadius: dateLabels.length > 60 ? 0 : 3
    }], {scales: {x: {ticks: {maxTicksLimit: 12}}, y: {min: 0, max: 100, ticks: {callback: value => `${value}%`}}},
        plugins: {legend: {display: false}, tooltip: {callbacks: {label: item => `${item.parsed.y.toFixed(1)}% (${report.daily[item.label]}/${report.inventory} rooms)`}}}}, !report.inventory);

    const moneyTooltip = {callbacks: {label: item => `${item.dataset.label || item.label}: ${pesos.format(typeof item.parsed === 'number' ? item.parsed : item.parsed.y)}`}};
    draw('cashflow', 'bar', dateLabels, [
        {label: 'Received', data: dateLabels.map(date => report.payment_daily[date].received / 100), backgroundColor: colors[0]},
        {label: 'Refunded', data: dateLabels.map(date => report.payment_daily[date].refunded / 100), backgroundColor: colors[3]}
    ], {scales: {x: {ticks: {maxTicksLimit: 12}}, y: {beginAtZero: true, ticks: {callback: value => pesos.format(value)}}},
        plugins: {legend, tooltip: moneyTooltip}}, !report.totals.received && !report.totals.refunded);

    const receiptMethods = report.payments.filter(row => row.received > 0);
    draw('methods', 'doughnut', receiptMethods.map(row => row.method), [{
        data: receiptMethods.map(row => row.received / 100), backgroundColor: colors
    }], {plugins: {legend, tooltip: moneyTooltip}});

    draw('cancellations', 'bar', report.cancellations.map(row => row.origin), [{
        label: 'Approved cancellations', data: report.cancellations.map(row => Number(row.total)), backgroundColor: colors[3]
    }], {scales: {y: {beginAtZero: true, ticks: {precision: 0}}}, plugins: {legend: {display: false}}});
    if (controls) selectView(selectedView);
});
