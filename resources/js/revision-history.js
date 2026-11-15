const URGENT_EVENT_LABELS = {
    created: 'Urgent dibuat',
    position_changed: 'Posisi urgent diubah',
    rolls_added: 'Roll urgent ditambahkan',
    canceled: 'Urgent dibatalkan',
};

function escapeHtml(value) {
    return String(value ?? '').replace(/[&<>"']/g, (character) => ({
        '&': '&amp;',
        '<': '&lt;',
        '>': '&gt;',
        '"': '&quot;',
        "'": '&#039;',
    })[character]);
}

function renderUrgentEvents(events) {
    if (!Array.isArray(events) || events.length === 0) {
        return '';
    }

    return `
        <ul class="mt-3 space-y-2 border-l-2 border-amber-200 pl-4 text-left dark:border-amber-500/30">
            ${events.map((event) => `
                <li class="text-sm text-gray-600 dark:text-gray-300">
                    <span class="font-medium text-gray-800 dark:text-white/90">${escapeHtml(URGENT_EVENT_LABELS[event.event_type] || 'Urgent diperbarui')}</span>
                    <span class="text-gray-500 dark:text-gray-400"> · ${escapeHtml(event.user || 'pengguna tidak diketahui')} · ${escapeHtml(event.created_at || 'waktu tidak diketahui')}</span>
                    ${event.note ? `<p class="mt-1 text-xs text-gray-500 dark:text-gray-400">${escapeHtml(event.note)}</p>` : ''}
                </li>
            `).join('')}
        </ul>
    `;
}

function renderRevisions(revisions) {
    if (!Array.isArray(revisions) || revisions.length === 0) {
        return '<p class="rounded-xl border border-dashed border-gray-300 px-4 py-8 text-center text-sm text-gray-500 dark:border-gray-700 dark:text-gray-400">Belum ada riwayat revisi.</p>';
    }

    return `
        <ol class="grid max-h-[60dvh] list-none gap-3 overflow-y-auto p-0 pr-2 text-left">
            ${revisions.map((revision) => `
                <li class="rounded-xl border border-gray-200 bg-white p-4 shadow-theme-xs dark:border-gray-800 dark:bg-white/[0.03]">
                    <div class="flex flex-col gap-1.5 sm:flex-row sm:items-center sm:justify-between sm:gap-4">
                        <h3 class="text-sm font-semibold text-gray-800 dark:text-white/90">Revisi ${escapeHtml(revision.revision)}</h3>
                        <span class="text-xs text-gray-500 dark:text-gray-400 sm:shrink-0">${escapeHtml(revision.created_at || 'waktu tidak diketahui')}</span>
                    </div>
                    <p class="mt-1.5 text-sm text-gray-600 dark:text-gray-300">Oleh ${escapeHtml(revision.user || 'pengguna tidak diketahui')}</p>
                    ${revision.reason ? `<p class="mt-2 border-t border-gray-100 pt-2 text-sm text-gray-600 dark:border-gray-800 dark:text-gray-300">${escapeHtml(revision.reason)}</p>` : ''}
                    ${renderUrgentEvents(revision.urgent_events)}
                </li>
            `).join('')}
        </ol>
    `;
}

function renderManualHistory(entries) {
    if (!Array.isArray(entries) || entries.length === 0) {
        return '';
    }

    return `
        <section class="mt-5 border-t border-gray-200 pt-4 text-left dark:border-gray-800">
            <h3 class="mb-3 text-sm font-semibold text-gray-800 dark:text-white/90">Riwayat pemakaian kain Trial</h3>
            <ol class="grid max-h-[50dvh] list-none gap-2 overflow-y-auto p-0 pr-2">
                ${entries.map((entry) => `
                    <li class="rounded-xl border border-gray-200 bg-white p-3 dark:border-gray-800 dark:bg-white/[0.03]">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="rounded-full bg-warning-100 px-2 py-0.5 text-[10px] font-semibold text-warning-700 dark:bg-warning-500/15 dark:text-warning-300">Manual</span>
                            <span class="text-sm font-semibold text-gray-800 dark:text-white/90">${escapeHtml(entry.lot_fabric || '-')} · ${escapeHtml(entry.qty_fabric ?? 0)} m</span>
                            <span class="rounded-full ${entry.status === 'Dibatalkan' ? 'bg-gray-100 text-gray-600 dark:bg-gray-800 dark:text-gray-400' : 'bg-success-50 text-success-700 dark:bg-success-500/10 dark:text-success-300'} px-2 py-0.5 text-[10px] font-semibold">${escapeHtml(entry.status || 'Aktif')}</span>
                        </div>
                        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">${escapeHtml(entry.id_barang || '-')} · ${escapeHtml(entry.customer || '-')} · ${escapeHtml(entry.fabric || '-')} · ${escapeHtml(entry.color || '-')}</p>
                        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">${escapeHtml(entry.user || 'pengguna tidak diketahui')} · ${escapeHtml(entry.scanned_at || 'waktu tidak diketahui')}${entry.canceled_at ? ` · Dibatalkan ${escapeHtml(entry.canceled_at)} oleh ${escapeHtml(entry.canceled_by || 'pengguna tidak diketahui')}` : ''}</p>
                        ${entry.notes ? `<p class="mt-2 break-words border-t border-gray-100 pt-2 text-xs text-gray-600 dark:border-gray-800 dark:text-gray-300">${escapeHtml(entry.notes)}</p>` : ''}
                    </li>
                `).join('')}
            </ol>
        </section>
    `;
}

document.addEventListener('click', (event) => {
    if (!(event.target instanceof Element)) {
        return;
    }

    const button = event.target.closest('[data-revision-history]');
    if (!(button instanceof HTMLElement)) {
        return;
    }

    if (!window.Swal?.fire) {
        console.error('SweetAlert2 tidak tersedia untuk menampilkan riwayat revisi.');
        return;
    }

    let revisions;
    let manualHistory;
    try {
        revisions = JSON.parse(button.dataset.revisionHistory || '[]');
        manualHistory = JSON.parse(button.dataset.manualHistory || '[]');
    } catch (error) {
        console.error('Data riwayat revisi tidak valid.', error);
        window.Swal.fire({
            icon: 'error',
            title: 'Riwayat tidak dapat ditampilkan',
            text: 'Muat ulang halaman lalu coba kembali.',
        });
        return;
    }

    window.Swal.fire({
        title: button.dataset.revisionTitle || 'Riwayat revisi',
        html: `${renderRevisions(revisions)}${renderManualHistory(manualHistory)}`,
        width: 'min(48rem, calc(100vw - 2rem))',
        padding: 0,
        showCloseButton: true,
        confirmButtonText: 'Tutup',
        buttonsStyling: false,
        customClass: {
            popup: '!overflow-hidden !rounded-2xl !border !border-gray-200 !bg-white !shadow-theme-xl dark:!border-gray-800 dark:!bg-gray-900',
            title: '!px-5 !pt-6 !text-lg !font-semibold !leading-6 !text-gray-800 dark:!text-white/90 sm:!px-6',
            htmlContainer: '!mx-0 !mt-4 !overflow-hidden !px-5 !pb-2 sm:!px-6',
            actions: '!mt-3 !px-5 !pb-5 sm:!px-6 sm:!pb-6',
            confirmButton: 'inline-flex items-center justify-center rounded-lg bg-brand-500 px-4 py-2 text-sm font-medium text-white transition hover:bg-brand-600 focus:outline-none focus:ring-3 focus:ring-brand-500/20',
            closeButton: '!text-gray-400 hover:!text-gray-600 focus:!shadow-none dark:!text-gray-500 dark:hover:!text-gray-300',
        },
    });
});
