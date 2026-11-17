document.addEventListener('DOMContentLoaded', () => {
    const app = document.getElementById('fg-summary-app');
    if (!app) return;

    const notice = document.getElementById('fg-summary-notice');
    const form = document.getElementById('fg-summary-filters');
    let trendChart;
    let customerChart;
    const number = (value) => Number(value || 0).toLocaleString('id-ID', { maximumFractionDigits: 2 });
    const esc = (value) => String(value ?? '').replace(/[&<>"']/g, (char) => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;',
    })[char]);

    function filters() {
        return {
            start_date: document.getElementById('fg-summary-start').value,
            end_date: document.getElementById('fg-summary-end').value,
            customer: document.getElementById('fg-summary-customer').value.trim(),
            quality_status: document.getElementById('fg-summary-quality').value,
            source_type: document.getElementById('fg-summary-source').value,
        };
    }

    function queryString(values) {
        const query = new URLSearchParams();
        Object.entries(values).forEach(([key, value]) => { if (value) query.set(key, value); });
        return query.toString();
    }

    function updateExportLinks(activeFilters) {
        const suffix = queryString(activeFilters);
        document.getElementById('fg-summary-export').href = `${app.dataset.exportUrl}${suffix ? `?${suffix}` : ''}`;
        document.getElementById('fg-summary-pdf').href = `${app.dataset.pdfUrl}${suffix ? `?${suffix}` : ''}`;
    }

    function showNotice(message) {
        notice.textContent = message;
        notice.className = 'mb-3 rounded-lg border border-error-200 bg-error-50 px-3 py-2 text-sm text-error-700 dark:border-error-500/30 dark:bg-error-500/10 dark:text-error-400';
    }

    function renderRows(elementId, rows, columns, queryForRow) {
        const body = document.getElementById(elementId);
        if (!rows.length) {
            body.innerHTML = `<tr><td colspan="${columns}" class="p-3 text-center text-gray-500">Tidak ada data.</td></tr>`;
            return;
        }
        body.innerHTML = rows.map((row) => {
            const query = queryForRow(row);
            return `<tr data-fg-summary-link="${esc(query)}" tabindex="0" role="link" class="cursor-pointer border-t border-gray-100 hover:bg-gray-50 dark:border-gray-800 dark:hover:bg-gray-800/50">${row.cells}</tr>`;
        }).join('');
    }

    function renderSummary(data) {
        const cards = data.cards;
        document.getElementById('fg-card-available').textContent = `${number(cards.available_rolls)} roll · ${number(cards.available_qty)} m`;
        document.getElementById('fg-card-problem').textContent = `${number(cards.problem_rolls)} roll · ${number(cards.problem_qty)} m`;
        document.getElementById('fg-card-incoming').textContent = `${number(cards.incoming_rolls)} roll · ${number(cards.incoming_qty)} m`;
        document.getElementById('fg-card-outgoing').textContent = `${number(cards.outgoing_rolls)} roll · ${number(cards.outgoing_qty)} m`;
        document.getElementById('fg-card-today-incoming').textContent = `${number(cards.today_incoming_rolls)} roll · ${number(cards.today_incoming_qty)} m`;
        document.getElementById('fg-card-today-outgoing').textContent = `${number(cards.today_outgoing_rolls)} roll · ${number(cards.today_outgoing_qty)} m`;

        renderRows('fg-summary-customer-rows', data.per_customer.map((item) => ({
            ...item,
            cells: `<td class="p-2">${esc(item.customer)}</td><td class="p-2 text-right">${number(item.rolls)}</td><td class="p-2 text-right">${number(item.qty)}</td>`,
        })), 3, (row) => new URLSearchParams({ ...filters(), customer: row.customer }).toString());
        renderRows('fg-summary-fabric-rows', data.per_fabric_color.map((item) => ({
            ...item,
            cells: `<td class="p-2">${esc(item.fabric)}</td><td class="p-2">${esc(item.color)}</td><td class="p-2 text-right">${number(item.rolls)}</td><td class="p-2 text-right">${number(item.qty)}</td>`,
        })), 4, (row) => new URLSearchParams({ ...filters(), fabric: row.fabric, color: row.color }).toString());
        renderRows('fg-summary-age-rows', data.per_age.map((item) => ({
            ...item,
            cells: `<td class="p-2">${esc(item.age)}</td><td class="p-2 text-right">${number(item.rolls)}</td><td class="p-2 text-right">${number(item.qty)}</td>`,
        })), 3, (row) => {
            const today = new Date();
            const end = new Date(today.getFullYear(), today.getMonth(), today.getDate());
            const ranges = { '0-7 hari': [0, 7], '8-30 hari': [8, 30], '31-90 hari': [31, 90], '>90 hari': [91, 36500] };
            const [min, max] = ranges[row.age];
            const startDate = new Date(end);
            startDate.setDate(startDate.getDate() - max);
            const oldest = new Date(end);
            oldest.setDate(oldest.getDate() - min);
            const fmt = (date) => `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
            return new URLSearchParams({ ...filters(), start_date: fmt(startDate), end_date: fmt(oldest) }).toString();
        });
        renderRows('fg-summary-quality-rows', data.per_quality.map((item) => ({
            ...item,
            cells: `<td class="p-2 uppercase">${esc(item.quality_status)}</td><td class="p-2 text-right">${number(item.rolls)}</td><td class="p-2 text-right">${number(item.qty)}</td>`,
        })), 3, (row) => new URLSearchParams({ ...filters(), quality_status: row.quality_status }).toString());

        if (!window.ApexCharts) {
            showNotice('Grafik tidak dapat dimuat karena ApexCharts tidak tersedia.');
            return;
        }
        if (trendChart) trendChart.destroy();
        if (customerChart) customerChart.destroy();
        const dates = data.trends.map((item) => item.date);
        trendChart = new window.ApexCharts(document.getElementById('fg-chart-trend'), {
            chart: { type: 'area', height: 270, toolbar: { show: false }, fontFamily: 'inherit' },
            colors: ['#465fff', '#12b76a'],
            dataLabels: { enabled: false },
            stroke: { curve: 'smooth', width: 2 },
            fill: { type: 'gradient', gradient: { opacityFrom: 0.3, opacityTo: 0.05 } },
            series: [
                { name: 'Masuk (m)', data: data.trends.map((item) => item.incoming) },
                { name: 'Keluar (m)', data: data.trends.map((item) => item.outgoing) },
            ],
            xaxis: { categories: dates, labels: { rotate: -35, style: { fontSize: '10px' } } },
            yaxis: { labels: { formatter: (value) => number(value) } },
            tooltip: { y: { formatter: (value) => `${number(value)} m` } },
            legend: { position: 'top' },
        });
        trendChart.render();
        customerChart = new window.ApexCharts(document.getElementById('fg-chart-customer'), {
            chart: { type: 'bar', height: 270, toolbar: { show: false }, fontFamily: 'inherit' },
            colors: ['#465fff'],
            plotOptions: { bar: { horizontal: true, borderRadius: 3, barHeight: '55%' } },
            dataLabels: { enabled: false },
            series: [{ name: 'Stok (m)', data: data.customer_chart.map((item) => item.qty) }],
            xaxis: { categories: data.customer_chart.map((item) => item.customer), labels: { formatter: (value) => number(value) } },
            tooltip: { y: { formatter: (value) => `${number(value)} m` } },
        });
        customerChart.render();
    }

    async function loadData() {
        const activeFilters = filters();
        updateExportLinks(activeFilters);
        const query = queryString(activeFilters);
        try {
            const response = await fetch(`${app.dataset.dataUrl}${query ? `?${query}` : ''}`, {
                headers: { Accept: 'application/json' },
            });
            const data = await response.json();
            if (!response.ok) throw new Error(Object.values(data.errors || {}).flat()[0] || data.message || 'Ringkasan gagal dimuat.');
            renderSummary(data);
            notice.className = 'mb-3 hidden rounded-lg border px-3 py-2 text-sm';
        } catch (error) {
            showNotice(error.message);
        }
    }

    document.addEventListener('click', (event) => {
        const row = event.target.closest('[data-fg-summary-link]');
        if (row) window.location.href = `${app.dataset.fgUrl}?${row.dataset.fgSummaryLink}`;
    });
    form.addEventListener('submit', (event) => { event.preventDefault(); loadData(); });
    document.getElementById('fg-summary-reset').addEventListener('click', () => { form.reset(); loadData(); });
    loadData();
});
