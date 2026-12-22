const URGENT_EVENT_LABELS = {
    created: 'Urgent dibuat',
    position_changed: 'Posisi urgent diubah',
    rolls_added: 'Roll urgent ditambahkan',
    canceled: 'Urgent dibatalkan',
};
let activeRevisionHistory = null;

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
        <ul class="mt-2 space-y-1 border-l-2 border-amber-200 pl-3 text-left dark:border-amber-500/30">
            ${events.map((event) => `
                <li class="text-sm leading-5 text-gray-600 dark:text-gray-300">
                    <span class="font-medium text-amber-700 dark:text-amber-300">${escapeHtml(URGENT_EVENT_LABELS[event.event_type] || 'Urgent diperbarui')}</span>
                    <span class="text-gray-500 dark:text-gray-400"> · ${escapeHtml(event.user || 'pengguna tidak diketahui')} · ${escapeHtml(event.created_at || 'waktu tidak diketahui')}</span>
                    ${event.note ? `<span class="text-gray-500 dark:text-gray-400"> · ${escapeHtml(event.note)}</span>` : ''}
                </li>
            `).join('')}
        </ul>
    `;
}

function renderRevisions(revisions, snapshotUrlTemplate, joinFabricUrlTemplate = '') {
    if (!Array.isArray(revisions) || revisions.length === 0) {
        return '<p class="rounded-xl border border-dashed border-gray-300 px-4 py-8 text-center text-sm text-gray-500 dark:border-gray-700 dark:text-gray-400">Belum ada riwayat revisi.</p>';
    }

    return `
        <ol class="grid list-none gap-2 p-0 pr-1 text-left">
            ${revisions.map((revision) => `
                <li>
                <div class="rounded-xl border border-gray-200 bg-white px-3 py-2.5 shadow-theme-xs transition hover:border-brand-200 dark:border-gray-800 dark:bg-white/[0.03] dark:hover:border-brand-500/30 sm:px-3.5">
                    <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                        <span class="inline-flex shrink-0 items-center rounded-md bg-brand-50 px-2 py-0.5 text-sm font-semibold text-brand-700 dark:bg-brand-500/15 dark:text-brand-300">Revisi ${escapeHtml(revision.revision)}</span>
                        <span class="ml-auto whitespace-nowrap text-sm font-medium text-gray-500 dark:text-gray-400">${escapeHtml(revision.created_at || 'waktu tidak diketahui')}</span>
                    </div>
                    <div class="mt-2 flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between sm:gap-3">
                        <p class="min-w-0 truncate text-sm text-gray-600 dark:text-gray-300">
                            <span class="text-gray-400 dark:text-gray-500">Oleh</span> ${escapeHtml(revision.user || 'pengguna tidak diketahui')}
                            ${revision.reason ? `<span class="mx-1 text-gray-300 dark:text-gray-700">·</span><span class="text-gray-500 dark:text-gray-400">${escapeHtml(revision.reason)}</span>` : ''}
                        </p>
                        <button type="button" data-revision-prod-id="${escapeHtml(revision.prod_id || '')}"
                            data-snapshot-url-template="${escapeHtml(snapshotUrlTemplate || '')}"
                            aria-label="Lihat schedule revisi ${escapeHtml(revision.revision)}"
                            class="inline-flex shrink-0 items-center justify-center gap-2 rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 transition hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-brand-500/20 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 dark:hover:bg-gray-800">
                            Lihat schedule
                        </button>
                        ${joinFabricUrlTemplate ? `
                        <a href="${escapeHtml(joinFabricUrlTemplate.replace('__PROD_ID__', encodeURIComponent(revision.prod_id || '')))}"
                            target="_blank" rel="noopener"
                            class="inline-flex shrink-0 items-center justify-center gap-2 rounded-lg border border-error-300 bg-error-50 px-4 py-2 text-sm font-medium text-error-700 transition hover:bg-error-100 dark:border-error-500/30 dark:bg-error-500/10 dark:text-error-300 dark:hover:bg-error-500/20">
                            Buka revisi di Join Fabric
                        </a>` : ''}
                    </div>
                    ${renderUrgentEvents(revision.urgent_events)}
                </div>
                </li>
            `).join('')}
        </ol>
    `;
}

function displayValue(value) {
    return value === null || value === undefined || value === '' ? '-' : String(value);
}

function formatRevisionActual(value) {
    if (value === null || value === undefined || value === '' || !Number.isFinite(Number(value))) {
        return '';
    }

    return new Intl.NumberFormat('id-ID', { maximumFractionDigits: 1 }).format(Number(value));
}

function renderRevisionSnapshot(snapshot) {
    const rows = Array.isArray(snapshot.rows) ? snapshot.rows : [];
    return `
        <div class="text-left">
            <div class="overflow-x-auto rounded-lg border border-gray-200 dark:border-gray-700">
                <table class="w-full min-w-[1050px] border-collapse text-xs">
                    <thead class="sticky top-0 bg-gray-50 text-gray-600 dark:bg-gray-800 dark:text-gray-300">
                        <tr>
                            ${[
                                ['No.', ''],
                                ['Start', ''],
                                ['Finish', ''],
                                ['Tipe', 'hidden'],
                                ['No. ID', ''],
                                ['No. Sett', ''],
                                ['Customer', ''],
                                ['Fabric Code', 'hidden'],
                                ['Fabric', ''],
                                ['Color', ''],
                                ['FT', ''],
                                ['Foam', ''],
                                ['WIP Code', 'hidden'],
                                ['Stok WIP (m)', 'hidden'],
                                ['Size Foam', ''],
                                ['Tricot', 'hidden'],
                                ['Meter', ''],
                                ['Roll', ''],
                                ['Aktual', ''],
                                ['Act R', 'hidden'],
                                ['Remark', ''],
                            ].map(([label, visibility]) => `<th class="${visibility} whitespace-nowrap border-b border-gray-200 px-2 py-2 text-left font-semibold dark:border-gray-700">${label}</th>`).join('')}
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                        ${rows.length ? rows.map((row, index) => {
                            if (row.row_type === 'break') {
                                const empty = ['hidden', '', '', '', 'hidden', '', '', '', '', 'hidden', 'hidden', '', 'hidden', '', '', '', 'hidden'];
                                return `<tr class="bg-gray-50 dark:bg-white/[0.04]">
                                    <td class="px-2 py-2">${index + 1}</td>
                                    <td class="whitespace-nowrap px-2 py-2">${escapeHtml(displayValue(row.start_time))}</td>
                                    <td class="whitespace-nowrap px-2 py-2">${escapeHtml(displayValue(row.finish_time))}</td>
                                    ${empty.map((visibility) => `<td class="${visibility} px-2 py-2"></td>`).join('')}
                                    <td class="px-2 py-2">${escapeHtml(row.break_label || 'Break')}</td>
                                </tr>`;
                            }
                            const values = [
                                [row.production_type === 'trial' ? 'Trial' : 'Regular', 'hidden'],
                                [row.production_type === 'trial' ? 'TRIAL' : row.id_barang, ''],
                                [row.no_setting, ''],
                                [row.customer, ''],
                                [row.fabric_code, 'hidden'],
                                [row.fabric, ''],
                                [row.color, ''],
                                [row.ft, ''],
                                [row.foam, ''],
                                [row.wip_code, 'hidden'],
                                ['-', 'hidden'],
                                [row.size_foam, ''],
                                [row.tricot, 'hidden'],
                                [row.meter, ''],
                                [row.roll, ''],
                                [formatRevisionActual(row.actual_meter), ''],
                                [row.actual_roll ?? (row.production_type === 'trial' ? '-' : ''), 'hidden'],
                                [row.remark, ''],
                            ];
                            const start = row.start_time
                                ? `<span class="whitespace-nowrap">${escapeHtml(row.start_time)}</span>`
                                : '<span class="text-amber-600">Jam belum dapat dihitung</span>';
                            return `<tr class="${row.production_type === 'trial' ? 'bg-amber-50/70 dark:bg-amber-500/5' : ''}">
                                <td class="px-2 py-2">${index + 1}</td>
                                <td class="px-2 py-2">${start}</td>
                                <td class="whitespace-nowrap px-2 py-2">${escapeHtml(displayValue(row.finish_time))}</td>
                                ${values.map(([value, visibility]) => `<td class="${visibility} whitespace-nowrap px-2 py-2 text-gray-700 dark:text-gray-300">${escapeHtml(displayValue(value))}</td>`).join('')}
                            </tr>`;
                        }).join('') : '<tr><td class="px-3 py-5 text-center text-gray-500" colspan="21">Tidak ada baris schedule.</td></tr>'}
                    </tbody>
                </table>
            </div>
        </div>
    `;
}

function renderManualHistory(entries) {
    if (!Array.isArray(entries) || entries.length === 0) {
        return '';
    }

    return `
        <section class="mt-5 border-t border-gray-200 pt-4 text-left dark:border-gray-800">
            <h3 class="mb-3 text-sm font-semibold text-gray-800 dark:text-white/90">Riwayat pemakaian kain Trial</h3>
            <ol class="grid list-none gap-2 p-0 pr-2">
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

const revisionModal = document.getElementById('sch-prod-revision-modal');
if (revisionModal) {
    document.body.appendChild(revisionModal);
    revisionModal.style.setProperty('z-index', '2147483647', 'important');
}
const revisionModalTitle = revisionModal?.querySelector('#sch-prod-revision-modal-title');
const revisionModalSubtitle = revisionModal?.querySelector('#sch-prod-revision-modal-subtitle');
const revisionModalContent = revisionModal?.querySelector('#sch-prod-revision-modal-content');
const revisionModalPanel = revisionModal?.querySelector('[data-revision-modal-panel]');
const revisionModalBack = revisionModal?.querySelector('[data-revision-modal-back]');
const revisionExportExcel = revisionModal?.querySelector('[data-revision-export-excel]');
const revisionExportPdf = revisionModal?.querySelector('[data-revision-export-pdf]');
let previousFocus = null;
let bodyHadOverflowHidden = false;
let snapshotRequestId = 0;

function hideRevisionExports() {
    [revisionExportExcel, revisionExportPdf].forEach((link) => {
        link?.classList.add('hidden');
        link?.classList.remove('inline-flex');
        link?.removeAttribute('href');
    });
}

function showRevisionExports(button, prodId) {
    [
        [revisionExportExcel, button.dataset.excelUrlTemplate],
        [revisionExportPdf, button.dataset.pdfUrlTemplate],
    ].forEach(([link, template]) => {
        if (!link || !template) {
            return;
        }

        link.href = template.replace('__PROD_ID__', encodeURIComponent(prodId));
        link.classList.remove('hidden');
        link.classList.add('inline-flex');
    });
}

function openRevisionModal() {
    if (!revisionModal) {
        return;
    }

    previousFocus = document.activeElement instanceof HTMLElement ? document.activeElement : null;
    bodyHadOverflowHidden = document.body.classList.contains('overflow-hidden');
    document.body.classList.add('overflow-hidden');
    revisionModal.classList.remove('hidden');
    revisionModal.classList.add('flex');
    revisionModal.setAttribute('aria-hidden', 'false');
    revisionModal.removeAttribute('aria-busy');
    revisionModal.querySelector('[data-revision-modal-close]')?.focus();
}

function closeRevisionModal() {
    if (!revisionModal) {
        return;
    }

    revisionModal.classList.add('hidden');
    revisionModal.classList.remove('flex');
    revisionModal.setAttribute('aria-hidden', 'true');
    revisionModal.removeAttribute('aria-busy');
    snapshotRequestId += 1;
    if (!bodyHadOverflowHidden) {
        document.body.classList.remove('overflow-hidden');
    }
    activeRevisionHistory = null;
    previousFocus?.focus();
}

function showRevisionHistory() {
    if (!activeRevisionHistory || !revisionModalContent || !revisionModalTitle) {
        return;
    }

    const { button, revisions, manualHistory } = activeRevisionHistory;
    snapshotRequestId += 1;
    revisionModal.removeAttribute('aria-busy');
    revisionModalTitle.textContent = button.dataset.revisionTitle || 'Riwayat revisi';
    revisionModalSubtitle.textContent = '';
    revisionModalSubtitle.classList.add('hidden');
    hideRevisionExports();
    revisionModalContent.innerHTML = `${renderRevisions(revisions, button.dataset.snapshotUrlTemplate, button.dataset.joinFabricUrlTemplate)}${renderManualHistory(manualHistory)}`;
    revisionModalBack.classList.add('hidden');
    revisionModalBack.classList.remove('inline-flex');
    revisionModalPanel.classList.remove('max-w-[96rem]');
    revisionModalPanel.classList.add('max-w-[42rem]');
    revisionModalPanel.style.maxWidth = '42rem';
    revisionModalPanel.style.height = '';
    revisionModal.dataset.view = 'history';
}

function showModalMessage(message, isError = false) {
    if (!revisionModalContent) {
        return;
    }

    revisionModalContent.innerHTML = `
        <div class="rounded-xl border ${isError ? 'border-error-200 bg-error-50 dark:border-error-500/20 dark:bg-error-500/10' : 'border-gray-200 bg-gray-50 dark:border-gray-800 dark:bg-white/[0.03]'} p-4 text-sm ${isError ? 'text-error-700 dark:text-error-300' : 'text-gray-600 dark:text-gray-300'}" role="${isError ? 'alert' : 'status'}">
            ${escapeHtml(message)}
        </div>
    `;
}

async function showRevisionSnapshot(button) {
    const template = button.dataset.snapshotUrlTemplate;
    const prodId = button.dataset.revisionProdId;
    if (!template || !prodId) {
        showModalMessage('Schedule tidak tersedia. Muat ulang halaman lalu pilih revisi kembali.', true);
        return;
    }

    const requestId = ++snapshotRequestId;
    const selectedRevision = activeRevisionHistory?.revisions.find(
        (revision) => String(revision.prod_id) === String(prodId),
    );
    hideRevisionExports();
    revisionModal.dataset.view = 'snapshot';
    revisionModalPanel.classList.remove('max-w-[42rem]');
    revisionModalPanel.classList.add('max-w-[96rem]');
    revisionModalPanel.style.maxWidth = '96rem';
    revisionModalPanel.style.height = 'calc(100dvh - 2rem)';
    revisionModalTitle.textContent = `Schedule Revisi ${selectedRevision?.revision ?? ''}`.trim();
    revisionModalSubtitle.textContent = selectedRevision?.created_at || '';
    revisionModalSubtitle.classList.toggle('hidden', !selectedRevision?.created_at);
    revisionModalBack.classList.remove('hidden');
    revisionModalBack.classList.add('inline-flex');
    showModalMessage('Memuat schedule revisi...');
    revisionModal.setAttribute('aria-busy', 'true');

    try {
        const response = await fetch(template.replace('__PROD_ID__', encodeURIComponent(prodId)), {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
        });
        const payload = await response.json();
        if (requestId !== snapshotRequestId) {
            return;
        }
        if (!response.ok) {
            throw new Error(payload.message || 'Schedule revisi gagal dimuat.');
        }

        revisionModalTitle.textContent = `Schedule Revisi ${payload.schedule.revision}`;
        revisionModalSubtitle.textContent = `${payload.schedule.schedule_date} · ${payload.schedule.shift}`;
        revisionModalSubtitle.classList.remove('hidden');
        revisionModalContent.innerHTML = renderRevisionSnapshot(payload);
        showRevisionExports(activeRevisionHistory.button, prodId);
    } catch (error) {
        if (requestId === snapshotRequestId) {
            showModalMessage(error.message || 'Riwayat schedule gagal dimuat. Muat ulang halaman lalu coba kembali.', true);
        }
    } finally {
        if (requestId === snapshotRequestId) {
            revisionModal.removeAttribute('aria-busy');
        }
    }
}

document.addEventListener('click', async (event) => {
    if (!(event.target instanceof Element)) {
        return;
    }

    if (event.target.closest('[data-revision-modal-close]')) {
        closeRevisionModal();
        return;
    }

    if (event.target === revisionModal) {
        closeRevisionModal();
        return;
    }

    if (event.target.closest('[data-revision-modal-back]')) {
        showRevisionHistory();
        revisionModal.querySelector('[data-revision-modal-close]')?.focus();
        return;
    }

    const button = event.target.closest('[data-revision-history]');
    const revisionButton = event.target.closest('[data-revision-prod-id]');
    if (revisionButton instanceof HTMLElement) {
        await showRevisionSnapshot(revisionButton);
        return;
    }

    if (!(button instanceof HTMLElement) || !revisionModal) {
        return;
    }

    let revisions;
    let manualHistory;
    try {
        revisions = JSON.parse(button.dataset.revisionHistory || '[]');
        manualHistory = JSON.parse(button.dataset.manualHistory || '[]');
    } catch (error) {
        console.error('Data riwayat revisi tidak valid.', error);
        revisionModalTitle.textContent = 'Riwayat tidak dapat ditampilkan';
        revisionModalSubtitle.classList.add('hidden');
        showModalMessage('Data riwayat revisi tidak valid. Muat ulang halaman lalu coba kembali.', true);
        revisionModalBack.classList.add('hidden');
        openRevisionModal();
        return;
    }

    activeRevisionHistory = { button, revisions, manualHistory };
    showRevisionHistory();
    openRevisionModal();
});

document.addEventListener('keydown', (event) => {
    if (!revisionModal || revisionModal.classList.contains('hidden')) {
        return;
    }

    if (event.key === 'Escape') {
        closeRevisionModal();
        return;
    }

    if (event.key !== 'Tab') {
        return;
    }

    const focusableElements = [...revisionModal.querySelectorAll(
        'button:not([disabled]), [href], input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])',
    )].filter((element) => element instanceof HTMLElement && !element.classList.contains('hidden'));
    const firstElement = focusableElements[0];
    const lastElement = focusableElements[focusableElements.length - 1];
    if (!firstElement || !lastElement) {
        return;
    }

    if (event.shiftKey && document.activeElement === firstElement) {
        event.preventDefault();
        lastElement.focus();
    } else if (!event.shiftKey && document.activeElement === lastElement) {
        event.preventDefault();
        firstElement.focus();
    }
});
