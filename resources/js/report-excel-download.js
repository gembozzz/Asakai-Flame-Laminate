const exportButtons = document.querySelectorAll('[data-excel-export]');
const reportPdfLinks = document.querySelectorAll('[data-report-pdf-requires-period]');

const escapeHtml = (value) => String(value ?? '')
    .replaceAll('&', '&amp;')
    .replaceAll('<', '&lt;')
    .replaceAll('>', '&gt;')
    .replaceAll('"', '&quot;')
    .replaceAll("'", '&#039;');

const getErrorMessage = async (response) => {
    try {
        const body = await response.json();
        const validationMessages = Object.values(body.errors ?? {}).flat();

        return validationMessages[0] ?? body.message ?? 'Gagal memproses laporan.';
    } catch {
        return 'Gagal memproses laporan. Silakan coba kembali.';
    }
};

const renderPreview = (preview) => {
    const headings = Array.isArray(preview.headings) ? preview.headings : [];
    const rows = Array.isArray(preview.rows) ? preview.rows : [];
    const count = Number(preview.total ?? rows.length);
    const table = rows.length
        ? `<div style="max-height: 50vh; overflow: auto; text-align: left;">
            <table style="width: 100%; border-collapse: collapse; font-size: 12px;">
                <thead><tr>${headings.map((heading) => `<th style="position: sticky; top: 0; background: #f3f4f6; border: 1px solid #d1d5db; padding: 6px;">${escapeHtml(heading)}</th>`).join('')}</tr></thead>
                <tbody>${rows.map((row) => `<tr>${headings.map((_, index) => `<td style="border: 1px solid #d1d5db; padding: 6px; white-space: pre-wrap;">${escapeHtml(row[index])}</td>`).join('')}</tr>`).join('')}</tbody>
            </table>
        </div>`
        : '<p style="padding: 16px 0;">Tidak ada data pada periode ini. File Excel tetap dapat diunduh dengan header laporan.</p>';

    return `${table}<p style="margin-top: 12px; font-size: 13px;">Preview menampilkan ${rows.length} dari ${count} baris data.</p>`;
};

const showError = (message) => {
    if (window.Swal) {
        return window.Swal.fire({
            icon: 'error',
            title: 'Gagal',
            text: message,
            confirmButtonText: 'Tutup',
        });
    }

    window.alert(message);
    return Promise.resolve();
};

const getSelectedDates = (button) => {
    const controls = button.closest('[data-report-export-controls]')?.parentElement
        ?? document;
    const start = controls.querySelector('[data-report-date-filter="start"]')
        ?? document.querySelector('[data-report-date-filter="start"]');
    const end = controls.querySelector('[data-report-date-filter="end"]')
        ?? document.querySelector('[data-report-date-filter="end"]');

    return { start: start?.value?.trim(), end: end?.value?.trim() };
};

const updateReportPdfLink = (link) => {
    const { start, end } = getSelectedDates(link);
    const url = new URL(link.dataset.reportPdfUrl, window.location.href);
    if (start && end) {
        url.searchParams.set('start', start);
        url.searchParams.set('end', end);
    } else {
        url.searchParams.delete('start');
        url.searchParams.delete('end');
    }
    const filterParams = new URLSearchParams(
        link.closest('[data-report-export-controls]')?.dataset.columnFilterParams ?? '',
    );
    filterParams.forEach((value, key) => url.searchParams.append(key, value));
    link.href = url.toString();
};

document.addEventListener('datatable:column-filters-changed', (event) => {
    const { table, filters, globalSearch } = event.detail;
    const controlsSelector = table?.dataset.datatableExportControls;
    if (!controlsSelector) {
        return;
    }

    const params = new URLSearchParams();
    Object.entries(filters).forEach(([column, values]) => {
        values.forEach((value) => params.append(`filters[${column}][]`, value));
    });
    if (globalSearch) {
        params.set('global_search', globalSearch);
    }

    document.querySelectorAll(controlsSelector).forEach((controls) => {
        controls.dataset.columnFilterParams = params.toString();
    });
    reportPdfLinks.forEach(updateReportPdfLink);
});

reportPdfLinks.forEach((link) => {
    updateReportPdfLink(link);
    link.addEventListener('click', async (event) => {
        const { start, end } = getSelectedDates(link);
        if (!start || !end) {
            event.preventDefault();
            await showError('Pilih tanggal mulai dan tanggal akhir terlebih dahulu.');
            return;
        }
        updateReportPdfLink(link);
    });
});

document.querySelectorAll('[data-report-date-filter]').forEach((input) => {
    input.addEventListener('input', () => reportPdfLinks.forEach(updateReportPdfLink));
    input.addEventListener('change', () => reportPdfLinks.forEach(updateReportPdfLink));
});

const downloadReport = async (button, url, params, label) => {
    button.querySelector('[data-excel-export-label]').textContent = 'Mengunduh Excel...';
    const response = await fetch(`${url}?${params}`, {
        headers: { Accept: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet, application/json' },
    });

    if (!response.ok) {
        throw new Error(await getErrorMessage(response));
    }

    const blob = await response.blob();
    const objectUrl = URL.createObjectURL(blob);
    const anchor = document.createElement('a');
    const disposition = response.headers.get('content-disposition') ?? '';
    const filename = disposition.match(/filename="?([^";]+)"?/i)?.[1];
    anchor.href = objectUrl;
    anchor.download = filename ?? `laporan_${params.get('start')}_${params.get('end')}.xlsx`;
    document.body.append(anchor);
    anchor.click();
    anchor.remove();
    URL.revokeObjectURL(objectUrl);
    button.querySelector('[data-excel-export-label]').textContent = label;
};

exportButtons.forEach((button) => {
    button.addEventListener('click', async () => {
        const { start, end } = getSelectedDates(button);

        if (!start || !end) {
            await showError('Pilih tanggal mulai dan tanggal akhir terlebih dahulu.');
            return;
        }

        const url = button.dataset.exportUrl;
        const params = new URLSearchParams({ start, end });
        const filterParams = new URLSearchParams(
            button.closest('[data-report-export-controls]')?.dataset.columnFilterParams ?? '',
        );
        filterParams.forEach((value, key) => params.append(key, value));
        const labelElement = button.querySelector('[data-excel-export-label]');
        const label = labelElement?.textContent ?? 'Download Excel';
        button.disabled = true;
        if (labelElement) {
            labelElement.textContent = 'Menyiapkan preview...';
        }

        try {
            if (!window.Swal) {
                throw new Error('Fitur preview memerlukan SweetAlert. Muat ulang halaman dan coba kembali.');
            }

            window.Swal.fire({
                title: 'Menyiapkan preview...',
                allowOutsideClick: false,
                didOpen: () => window.Swal.showLoading(),
            });

            const previewParams = new URLSearchParams(params);
            previewParams.set('preview', '1');
            const response = await fetch(`${url}?${previewParams}`, {
                headers: { Accept: 'application/json' },
            });

            if (!response.ok) {
                throw new Error(await getErrorMessage(response));
            }

            const preview = await response.json();
            const result = await window.Swal.fire({
                title: 'Preview Excel',
                html: renderPreview(preview),
                width: '90%',
                showCancelButton: true,
                confirmButtonText: 'Unduh Excel',
                cancelButtonText: 'Batal',
                reverseButtons: true,
                focusCancel: true,
            });

            if (result.isConfirmed) {
                await downloadReport(button, url, params, label);
            }
        } catch (error) {
            window.Swal?.close();
            await showError(error instanceof Error ? error.message : 'Gagal memproses laporan.');
        } finally {
            button.disabled = false;
            if (labelElement) {
                labelElement.textContent = label;
            }
        }
    });
});
