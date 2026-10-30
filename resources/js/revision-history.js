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
        return '<p class="py-8 text-center text-sm text-gray-500">Belum ada riwayat revisi.</p>';
    }

    return `
        <ol class="max-h-[65vh] space-y-3 overflow-y-auto pr-2 text-left">
            ${revisions.map((revision) => `
                <li class="rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-800/60">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h3 class="font-semibold text-gray-800 dark:text-white/90">Revisi ${escapeHtml(revision.revision)}</h3>
                        <span class="text-xs text-gray-500 dark:text-gray-400">${escapeHtml(revision.created_at || 'waktu tidak diketahui')}</span>
                    </div>
                    <p class="mt-1 text-sm text-gray-600 dark:text-gray-300">Oleh ${escapeHtml(revision.user || 'pengguna tidak diketahui')}</p>
                    ${revision.reason ? `<p class="mt-2 text-sm text-gray-600 dark:text-gray-300">${escapeHtml(revision.reason)}</p>` : ''}
                    ${renderUrgentEvents(revision.urgent_events)}
                </li>
            `).join('')}
        </ol>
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
    try {
        revisions = JSON.parse(button.dataset.revisionHistory || '[]');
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
        html: renderRevisions(revisions),
        width: 'min(48rem, calc(100vw - 2rem))',
        confirmButtonText: 'Tutup',
        customClass: {
            htmlContainer: '!mx-0 !mt-4',
        },
    });
});
