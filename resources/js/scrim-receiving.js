document.addEventListener('DOMContentLoaded', () => {
    const table = document.getElementById('scrim-receiving-table');
    const totalCount = document.getElementById('scrim-receiving-total-count');
    const totalQty = document.getElementById('scrim-receiving-total-qty');
    if (!table || !totalCount || !totalQty) return;

    table.addEventListener('datatable:initialized', (event) => {
        const dataTable = event.detail.dataTable;

        const updateSummary = () => {
            const rows = dataTable.rows({ search: 'applied' }).nodes().toArray();
            const qty = rows.reduce((total, row) => total + Number(row.dataset.qty || 0), 0);
            totalCount.textContent = rows.length.toLocaleString('id-ID');
            totalQty.textContent = qty.toLocaleString('id-ID', {
                maximumFractionDigits: 2,
            });
        };

        dataTable.on('draw', updateSummary);
        updateSummary();
    });
});
