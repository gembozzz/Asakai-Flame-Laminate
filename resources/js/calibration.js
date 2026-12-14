import DataTable from 'datatables.net';

document.addEventListener('DOMContentLoaded', () => {
    const searchInput = document.querySelector('#calibration-master-table_wrapper .dt-search input');
    if (searchInput) searchInput.placeholder = 'Kode, nama, merk, atau dept';
});

const csrfToken = () => document.querySelector('meta[name="csrf-token"]')?.content
    ?? document.querySelector('[data-calibration-csrf]')?.dataset.calibrationCsrf
    ?? '';

const showCalibrationToast = (message, type = 'success') => {
    if (!window.Swal?.fire) {
        console.error('SweetAlert2 tidak tersedia untuk notifikasi kalibrasi.', { message, type });
        return;
    }

    window.Swal.fire({
        toast: true,
        position: 'top-end',
        icon: type,
        title: String(message || 'Permintaan berhasil diproses.'),
        showConfirmButton: false,
        timer: type === 'error' ? 5000 : 3500,
        timerProgressBar: true,
        width: 'min(28rem, calc(100vw - 2rem))',
    });
};

window.addEventListener('calibration:notice', (event) => {
    showCalibrationToast(event.detail, 'success');
});
window.addEventListener('calibration:error', (event) => {
    showCalibrationToast(event.detail, 'error');
});

const calibrationYearRange = () => {
    const currentYear = new Date().getFullYear();
    return Array.from({ length: 11 }, (_, index) => currentYear - 5 + index);
};

const errorMessage = async (response) => {
    const body = await response.json().catch(() => ({}));
    if (body.errors) {
        return Object.values(body.errors).flat().join(' ');
    }

    return body.message || 'Permintaan gagal diproses.';
};

const escapeHtml = (value) => String(value).replace(/[&<>"']/g, (character) => ({
    '&': '&amp;',
    '<': '&lt;',
    '>': '&gt;',
    '"': '&quot;',
    "'": '&#39;',
})[character]);

const calibrationImportSummaryHtml = (summary, note = '') => {
    const count = (value) => Number.isFinite(Number(value)) ? Number(value) : 0;
    const skipped = Array.isArray(summary.skipped) ? summary.skipped : [];
    const skippedItems = skipped.slice(0, 5).map((item) => (
        `<li>${escapeHtml(`${item.sheet} baris ${item.row}: ${item.reason}`)}</li>`
    )).join('');
    const remaining = skipped.length > 5
        ? `<li>Dan ${skipped.length - 5} baris lainnya.</li>`
        : '';

    return `<div style="text-align:left">
        <p><strong>Internal:</strong> ${count(summary.internal)} alat · ${count(summary.plans)} plan baru</p>
        <p><strong>External:</strong> ${count(summary.external)} alat · ${count(summary.records)} record baru</p>
        <p><strong>Dibuat:</strong> ${count(summary.created)} · <strong>Diperbarui:</strong> ${count(summary.updated)}</p>
        ${note ? `<p>${escapeHtml(note)}</p>` : ''}
        ${skipped.length ? `<p><strong>Baris dilewati (${skipped.length}):</strong></p><ul>${skippedItems}${remaining}</ul>` : ''}
    </div>`;
};

const uploadCalibrationWorkbook = async (url, file, dryRun) => {
    const body = new FormData();
    body.append('file', file, file.name);
    body.append('dry_run', dryRun ? '1' : '0');

    const response = await fetch(url, {
        method: 'POST',
        headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken() },
        body,
    });
    if (!response.ok) {
        throw new Error(await errorMessage(response));
    }

    return response.json();
};

const refreshMaster = () => {
    const table = document.querySelector('#calibration-master-table');
    if (table && DataTable.isDataTable(table)) {
        new DataTable(table).ajax.reload(null, false);
    }
};

document.addEventListener('click', async (event) => {
    const target = event.target instanceof Element ? event.target : null;
    const exportLink = target?.closest('[data-calibration-export]');
    if (exportLink) {
        event.preventDefault();
        const url = new URL(exportLink.dataset.exportUrl, window.location.origin);
        const master = document.querySelector('#calibration-master-table');
        if (master) {
            const pageUrl = new URL(window.location.href);
            url.searchParams.set('type', pageUrl.searchParams.get('type') || 'all');
            const search = document.querySelector('#calibration-master-table_wrapper .dt-search input')?.value?.trim();
            if (search) url.searchParams.set('search', search);
            else url.searchParams.delete('search');
        } else {
            const root = exportLink.closest('[x-data]');
            const state = root && window.Alpine?.$data(root);
            if (state?.filter) url.searchParams.set('filter', state.filter);
            if (state?.search) url.searchParams.set('search', state.search);
            if (state?.year) url.searchParams.set('year', state.year);
        }
        if (exportLink.dataset.format === 'pdf') {
            window.open(url.toString(), '_blank', 'noopener');
        } else {
            window.location.assign(url.toString());
        }
        return;
    }

    const importButton = target?.closest('[data-calibration-import]');
    if (importButton) {
        const input = document.querySelector('[data-calibration-import-file]');
        if (!(input instanceof HTMLInputElement)) {
            window.dispatchEvent(new CustomEvent('calibration:error', {
                detail: 'Input file Excel tidak tersedia. Muat ulang halaman lalu coba kembali.',
            }));
            return;
        }
        input.click();
        return;
    }

    const edit = target?.closest('[data-calibration-edit]');
    if (edit) {
        try {
            window.dispatchEvent(new CustomEvent('calibration:open-edit', {
                detail: JSON.parse(edit.dataset.calibrationEdit || '{}'),
            }));
        } catch {
            window.dispatchEvent(new CustomEvent('calibration:error', {
                detail: 'Data alat tidak dapat dibuka. Muat ulang halaman dan coba lagi.',
            }));
        }
        return;
    }

    const remove = target?.closest('[data-calibration-delete]');
    if (!remove) return;

    if (!window.Swal?.fire) {
        window.dispatchEvent(new CustomEvent('calibration:error', {
            detail: 'SweetAlert2 tidak tersedia untuk konfirmasi hapus alat.',
        }));
        return;
    }

    const confirmation = await window.Swal.fire({
        icon: 'warning',
        iconColor: '#f04438',
        title: 'Arsipkan alat ini?',
        text: 'Alat akan dihapus dari daftar aktif. Riwayat kalibrasi tetap disimpan.',
        showCancelButton: true,
        confirmButtonText: 'Ya, hapus alat',
        cancelButtonText: 'Batal',
        confirmButtonColor: '#d92d20',
        cancelButtonColor: '#667085',
        reverseButtons: true,
        focusCancel: true,
        width: 'min(28rem, calc(100vw - 2rem))',
        customClass: { popup: 'delete-confirm-popup' },
    });
    if (!confirmation.isConfirmed) return;

    remove.disabled = true;
    try {
        const response = await fetch(remove.dataset.calibrationDelete, {
            method: 'DELETE',
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken() },
        });
        if (!response.ok) {
            throw new Error(await errorMessage(response));
        }
        const result = await response.json();
        refreshMaster();
        await window.Swal.fire({
            icon: 'success',
            title: 'Berhasil',
            text: result.message || 'Alat berhasil diarsipkan. Riwayat kalibrasi tetap disimpan.',
            confirmButtonColor: '#465fff',
        });
    } catch (error) {
        await window.Swal.fire({
            icon: 'error',
            title: 'Gagal menghapus alat',
            text: error instanceof Error ? error.message : 'Alat gagal diarsipkan.',
            confirmButtonColor: '#465fff',
        });
    } finally {
        remove.disabled = false;
    }
});

document.addEventListener('change', async (event) => {
    const input = event.target instanceof HTMLInputElement
        && event.target.matches('[data-calibration-import-file]')
        ? event.target
        : null;
    const file = input?.files?.[0];
    if (!input || !file) return;

    if (!window.Swal?.fire) {
        input.value = '';
        window.dispatchEvent(new CustomEvent('calibration:error', {
            detail: 'SweetAlert2 tidak tersedia untuk proses import Excel.',
        }));
        return;
    }

    const importButton = document.querySelector('[data-calibration-import]');
    input.disabled = true;
    if (importButton) importButton.disabled = true;

    try {
        window.Swal.fire({
            title: 'Memeriksa file Excel...',
            text: 'Menganalisis data pada sheet INTERNAL dan EXTERNAL.',
            allowOutsideClick: false,
            allowEscapeKey: false,
            showConfirmButton: false,
            didOpen: () => window.Swal.showLoading(),
        });

        const preview = await uploadCalibrationWorkbook(input.dataset.calibrationImportUrl, file, true);
        window.Swal.close();

        const instrumentCount = Number(preview.internal || 0) + Number(preview.external || 0);
        if (instrumentCount === 0) {
            await window.Swal.fire({
                icon: 'warning',
                title: 'Tidak ada data alat yang valid',
                html: calibrationImportSummaryHtml(preview),
                confirmButtonColor: '#465fff',
            });
            return;
        }

        const confirmation = await window.Swal.fire({
            icon: 'question',
            title: 'Import data alat kalibrasi?',
            html: calibrationImportSummaryHtml(preview, 'Data yang cocok akan diperbarui, data baru ditambahkan, dan data yang tidak ada di file tidak dihapus.'),
            showCancelButton: true,
            confirmButtonText: `Import ${instrumentCount} alat`,
            cancelButtonText: 'Batal',
            confirmButtonColor: '#465fff',
            cancelButtonColor: '#667085',
            reverseButtons: true,
            focusCancel: true,
            width: 'min(34rem, calc(100vw - 2rem))',
            customClass: { popup: 'delete-confirm-popup' },
        });
        if (!confirmation.isConfirmed) return;

        window.Swal.fire({
            title: 'Mengimpor data kalibrasi...',
            text: 'Mohon tunggu, jangan tutup halaman.',
            allowOutsideClick: false,
            allowEscapeKey: false,
            showConfirmButton: false,
            didOpen: () => window.Swal.showLoading(),
        });

        const result = await uploadCalibrationWorkbook(input.dataset.calibrationImportUrl, file, false);
        window.Swal.close();
        refreshMaster();
        await window.Swal.fire({
            icon: 'success',
            title: 'Import berhasil',
            html: calibrationImportSummaryHtml(result),
            confirmButtonColor: '#465fff',
        });
    } catch (error) {
        window.Swal.close();
        await window.Swal.fire({
            icon: 'error',
            title: 'Import gagal',
            text: error instanceof Error ? error.message : 'File Excel gagal diproses.',
            confirmButtonColor: '#465fff',
        });
    } finally {
        input.disabled = false;
        input.value = '';
        if (importButton) importButton.disabled = false;
    }
});

document.addEventListener('dragover', (event) => {
    if (event.target instanceof Element && event.target.closest('.kal-dropzone')) {
        event.preventDefault();
    }
});

document.addEventListener('drop', (event) => {
    const zone = event.target instanceof Element ? event.target.closest('.kal-dropzone') : null;
    const input = zone?.querySelector('input[type="file"]');
    if (!input || !event.dataTransfer?.files.length) return;
    event.preventDefault();
    input.files = event.dataTransfer.files;
    input.dispatchEvent(new Event('change', { bubbles: true }));
});

document.addEventListener('alpine:init', () => {
    window.Alpine.data('calibrationMaster', (suggestions) => ({
        suggestions,
        modal: false,
        saving: false,
        message: '',
        error: '',
        form: {},
        openSuggestion: null,
        init() {
            this.reset();
            document.addEventListener('pointerdown', (event) => {
                if (!(event.target instanceof Element) || !event.target.closest('.kal-suggestion-field')) {
                    this.closeSuggestions();
                }
            });
            window.addEventListener('calibration:open-edit', (event) => this.openEdit(event.detail));
            document.addEventListener('click', (event) => {
                const trigger = event.target instanceof Element ? event.target.closest('[data-calibration-add]') : null;
                if (trigger) this.openAdd();
            });
        },
        reset() {
            this.form = {
                id: null,
                inst_no: '',
                name: '',
                brand: '',
                capacity: '',
                department: '',
                location: 'Karawang 1',
                calibration_type: 'internal',
            };
        },
        openAdd() {
            this.reset();
            this.error = '';
            this.modal = true;
        },
        openEdit(data) {
            this.form = { ...this.form, ...data, id: data.id };
            this.error = '';
            this.modal = true;
        },
        openSuggestions(field) {
            this.openSuggestion = field;
        },
        toggleSuggestions(field) {
            this.openSuggestion = this.openSuggestion === field ? null : field;
            if (this.openSuggestion) {
                this.$nextTick(() => this.$el.querySelector(`[name="${field}"]`)?.focus());
            }
        },
        closeSuggestions() {
            this.openSuggestion = null;
        },
        filteredSuggestions(field) {
            const query = String(this.form[field] || '').trim().toLocaleLowerCase();
            return (this.suggestions[field] || [])
                .filter((option) => !query || option.toLocaleLowerCase().includes(query));
        },
        selectSuggestion(field, option) {
            this.form[field] = option;
            this.closeSuggestions();
        },
        setType(type) {
            this.form.calibration_type = type;
        },
        async save(event) {
            this.saving = true;
            this.error = '';
            const form = event.target;
            const body = new FormData(form);
            for (const field of ['inst_no', 'name', 'brand', 'capacity', 'department', 'location', 'calibration_type']) {
                body.set(field, this.form[field] || '');
            }
            if (this.form.id) body.set('_method', 'PUT');
            const template = form.dataset.updateUrl;
            const url = this.form.id ? template.replace('__ID__', this.form.id) : form.dataset.storeUrl;
            try {
                const response = await fetch(url, {
                    method: 'POST',
                    headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken() },
                    body,
                });
                if (!response.ok) throw new Error(await errorMessage(response));
                const result = await response.json();
                this.modal = false;
                this.flash(result.message, false);
                refreshMaster();
            } catch (error) {
                this.error = error instanceof Error ? error.message : 'Alat gagal disimpan.';
                showCalibrationToast(this.error, 'error');
            } finally {
                this.saving = false;
            }
        },
        flash(message, isError) {
            this.error = isError ? message : '';
            showCalibrationToast(message, isError ? 'error' : 'success');
        },
    }));

    window.Alpine.data('calibrationSchedule', (config) => ({
        ...config,
        selectableYears: calibrationYearRange,
        loading: false,
        rows: [],
        pagination: { current_page: 1, last_page: 1, from: null, to: null, total: 0 },
        summary: {},
        months: [],
        filterOptions: {},
        columnFilters: {},
        filterMenuOpen: false,
        filterMenuColumn: '',
        filterMenuTitle: '',
        filterMenuSearch: '',
        filterDraft: [],
        filterMenuAnchor: null,
        filterMenuStyle: {},
        yearDropdownOpen: false,
        modal: false,
        scheduleModal: false,
        scheduleSaving: false,
        scheduleError: '',
        scheduleInstrument: null,
        scheduleForm: {},
        scheduleMonthNames: ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'],
        certificatePreview: null,
        selected: null,
        draftDate: new Date().toISOString().slice(0, 10),
        result: 'pass',
        vendor: '',
        certificateNo: '',
        notes: '',
        file: null,
        filePreviewUrl: null,
        removeCertificate: false,
        error: '',
        message: '',
        async init() {
            await this.load();
            this.$watch('year', () => { this.page = 1; this.load(); });
            window.addEventListener('scroll', () => this.positionColumnFilter(), true);
            window.addEventListener('resize', () => this.positionColumnFilter());
        },
        async load() {
            this.loading = true;
            this.error = '';
            const url = new URL(this.dataUrl, window.location.origin);
            if (this.year) url.searchParams.set('year', this.year);
            if (this.filter) url.searchParams.set('filter', this.filter);
            if (this.search) url.searchParams.set('search', this.search);
            if (this.page) url.searchParams.set('page', this.page);
            Object.entries(this.columnFilters).forEach(([column, values]) => {
                values.forEach((value) => url.searchParams.append(`filters[${column}][]`, value));
            });
            try {
                const response = await fetch(url, { headers: { Accept: 'application/json' } });
                if (!response.ok) throw new Error(await errorMessage(response));
                const data = await response.json();
                this.rows = data.rows;
                this.pagination = data.pagination;
                this.summary = data.summary;
                this.months = data.months || [];
                this.filterOptions = data.filter_options || {};
                this.message = '';
            } catch (error) {
                this.error = error instanceof Error ? error.message : 'Jadwal gagal dimuat.';
                showCalibrationToast(this.error, 'error');
            } finally {
                this.loading = false;
            }
        },
        setFilter(filter) {
            this.filter = filter;
            this.page = 1;
            this.load();
        },
        setYear(year) {
            this.year = year;
            this.yearDropdownOpen = false;
        },
        searchRows() {
            this.page = 1;
            this.load();
        },
        openColumnFilter(event, column, title) {
            this.filterMenuAnchor = event.currentTarget;
            this.filterMenuColumn = column;
            this.filterMenuTitle = title;
            this.filterMenuSearch = '';
            this.filterDraft = [...(this.columnFilters[column] || [])];
            this.filterMenuOpen = true;
            this.$nextTick(() => this.positionColumnFilter());
        },
        positionColumnFilter() {
            if (!this.filterMenuOpen || !this.filterMenuAnchor?.isConnected) return;

            const rect = this.filterMenuAnchor.getBoundingClientRect();
            const menuRect = document.querySelector('.kal-column-filter-menu')?.getBoundingClientRect();
            const width = menuRect?.width || Math.min(300, window.innerWidth - 24);
            const height = menuRect?.height || Math.min(420, window.innerHeight - 24);
            const left = Math.max(12, Math.min(rect.left, window.innerWidth - width - 12));
            let top = rect.bottom + 6;
            if (top + height > window.innerHeight - 12) top = rect.top - height - 6;
            top = Math.max(12, Math.min(top, window.innerHeight - height - 12));
            this.filterMenuStyle = { left: `${left}px`, top: `${top}px` };
        },
        visibleColumnFilterOptions() {
            const options = this.filterOptions[this.filterMenuColumn] || [];
            const search = this.filterMenuSearch.trim().toLocaleLowerCase();
            return search
                ? options.filter((option) => String(option.label).toLocaleLowerCase().includes(search))
                : options;
        },
        hasColumnFilter(column) {
            return (this.columnFilters[column] || []).length > 0;
        },
        isColumnFilterOpen(column) {
            return this.filterMenuOpen && this.filterMenuColumn === column;
        },
        toggleFilterDraft(value) {
            const selected = String(value);
            this.filterDraft = this.filterDraft.includes(selected)
                ? this.filterDraft.filter((item) => item !== selected)
                : [...this.filterDraft, selected];
        },
        selectVisibleFilterOptions() {
            this.filterDraft = [...new Set([
                ...this.filterDraft,
                ...this.visibleColumnFilterOptions().map((option) => String(option.value)),
            ])];
        },
        clearFilterDraft() {
            this.filterDraft = [];
        },
        applyColumnFilter() {
            const filters = { ...this.columnFilters };
            if (this.filterDraft.length) {
                filters[this.filterMenuColumn] = [...this.filterDraft];
            } else {
                delete filters[this.filterMenuColumn];
            }
            this.columnFilters = filters;
            this.filterMenuOpen = false;
            this.page = 1;
            this.load();
        },
        closeColumnFilter() {
            this.filterMenuOpen = false;
            this.filterMenuAnchor = null;
        },
        closeColumnFilterOnOutside(event) {
            if (!(event.target instanceof Element)
                || !event.target.closest('.kal-column-filter-menu, .kal-column-filter-trigger')) {
                this.closeColumnFilter();
            }
        },
        movePage(delta) {
            const next = this.pagination.current_page + delta;
            if (next >= 1 && next <= this.pagination.last_page) {
                this.page = next;
                this.load();
            }
        },
        openCertificatePreview(certificate) {
            if (certificate?.url) this.certificatePreview = certificate;
        },
        openScheduleSettings(row) {
            this.scheduleInstrument = row;
            this.scheduleError = '';
            this.scheduleForm = this.scheduleType === 'internal'
                ? {
                    first_plan_month: Number(row.first_plan_month || (new Date().getMonth() + 1)),
                    plan_day: Number(row.plan_day || 25),
                    plan_start_year: Number(row.plan_start_year || new Date().getFullYear()),
                }
                : {
                    interval_months: Number(row.interval_months || 12),
                    last_calibrated_at: row.last_date_value || '',
                };
            this.scheduleModal = true;
        },
        chooseScheduleMonth(month) {
            this.scheduleForm.first_plan_month = month > 6 ? month - 6 : month;
        },
        scheduleMonthIsSelected(month) {
            const first = Number(this.scheduleForm.first_plan_month);
            return month === first || month === first + 6;
        },
        async saveSchedule(event) {
            this.scheduleSaving = true;
            this.scheduleError = '';
            const body = new FormData(event.target);
            if (this.scheduleType === 'internal') {
                body.set('first_plan_month', this.scheduleForm.first_plan_month);
                body.set('plan_day', this.scheduleForm.plan_day);
                body.set('plan_start_year', this.scheduleForm.plan_start_year);
            } else {
                body.set('interval_months', this.scheduleForm.interval_months);
                body.set('last_calibrated_at', this.scheduleForm.last_calibrated_at);
            }
            body.set('_method', 'PUT');

            try {
                const response = await fetch(this.scheduleSetupUrl.replace('__ID__', this.scheduleInstrument.id), {
                    method: 'POST',
                    headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken() },
                    body,
                });
                if (!response.ok) throw new Error(await errorMessage(response));
                const result = await response.json();
                this.scheduleModal = false;
                showCalibrationToast(result.message, 'success');
                await this.load();
            } catch (error) {
                this.scheduleError = error instanceof Error ? error.message : 'Schedule gagal disimpan.';
                showCalibrationToast(this.scheduleError, 'error');
            } finally {
                this.scheduleSaving = false;
            }
        },
        closeScheduleSettings() {
            this.scheduleModal = false;
            this.scheduleError = '';
        },
        closeCertificatePreview() {
            this.certificatePreview = null;
        },
        openInternal(row, month, entry = 'plan') {
            this.clearFile();
            const record = entry === 'actual' ? month.actual : month.plan_record;
            const selectedMonth = {
                ...month,
                month: entry === 'actual' ? (record?.plan_month || month.month) : month.month,
                plan_id: entry === 'actual' ? record?.plan_id : month.plan_id,
                plan_year: entry === 'actual'
                    ? (record?.plan_year || this.year)
                    : (month.plan_year || this.year),
                record: record || null,
            };
            this.selected = { ...row, month: selectedMonth };
            this.draftDate = record?.calibrated_at || new Date().toISOString().slice(0, 10);
            this.result = record?.result || 'pass';
            this.notes = record?.notes || '';
            this.removeCertificate = false;
            this.error = '';
            this.modal = true;
        },
        openExternal(row, month = null) {
            this.clearFile();
            const record = month?.record || null;
            this.selected = {
                ...row,
                record,
                selected_plan_date: month?.plan_date || null,
                selected_plan_label: month?.plan_date_label || null,
            };
            this.draftDate = record?.calibrated_at || month?.plan_date || new Date().toISOString().slice(0, 10);
            this.vendor = record?.vendor || '';
            this.certificateNo = record?.certificate_no || '';
            this.notes = record?.notes || '';
            this.removeCertificate = false;
            this.error = '';
            this.modal = true;
        },
        closeModal() {
            this.modal = false;
            this.clearFile();
            this.removeCertificate = false;
        },
        async saveRecord(event) {
            const form = event.target;
            const body = new FormData(form);
            body.set('calibrated_at', this.draftDate);
            body.set('notes', this.notes);
            if (this.selected.month) body.set('result', this.result);
            if (this.selected.month) body.set('plan_id', this.selected.month.plan_id);
            try {
                const response = await fetch(this.recordUrl.replace('__ID__', this.selected.id), {
                    method: 'POST',
                    headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken() },
                    body,
                });
                if (!response.ok) throw new Error(await errorMessage(response));
                const result = await response.json();
                this.closeModal();
                this.flash(result.message);
                await this.load();
            } catch (error) {
                this.error = error instanceof Error ? error.message : 'Aktual gagal disimpan.';
                showCalibrationToast(this.error, 'error');
            }
        },
        async deleteActual() {
            if (!this.selected?.month?.plan_id) return;
            if (!window.Swal?.fire) {
                showCalibrationToast('SweetAlert2 tidak tersedia untuk konfirmasi hapus aktual.', 'error');
                return;
            }

            const confirmation = await window.Swal.fire({
                icon: 'warning',
                iconColor: '#f04438',
                title: 'Hapus aktual kalibrasi?',
                text: 'Data aktual dan file sertifikat yang terkait akan dihapus permanen.',
                showCancelButton: true,
                confirmButtonText: 'Ya, hapus aktual',
                cancelButtonText: 'Batal',
                confirmButtonColor: '#d92d20',
                cancelButtonColor: '#667085',
                reverseButtons: true,
                focusCancel: true,
                width: 'min(28rem, calc(100vw - 2rem))',
                customClass: { popup: 'delete-confirm-popup' },
            });
            if (!confirmation.isConfirmed) return;

            try {
                const url = this.deleteUrl.replace('__ID__', this.selected.id).replace('__PLAN__', this.selected.month.plan_id);
                const response = await fetch(url, {
                    method: 'DELETE',
                    headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken() },
                });
                if (!response.ok) throw new Error(await errorMessage(response));
                const result = await response.json();
                this.closeModal();
                this.flash(result.message);
                await this.load();
            } catch (error) {
                this.error = error instanceof Error ? error.message : 'Aktual gagal dihapus.';
                showCalibrationToast(this.error, 'error');
            }
        },
        chooseFile(event) {
            this.clearFilePreview();
            this.file = event.target.files?.[0] || null;
            if (this.file && this.filePreviewType()) {
                this.filePreviewUrl = URL.createObjectURL(this.file);
            }
            this.removeCertificate = false;
        },
        filePreviewType() {
            const extension = this.file?.name.split('.').pop()?.toLowerCase();
            if (['jpg', 'jpeg', 'png'].includes(extension)) return 'image';
            if (extension === 'pdf') return 'pdf';
            return null;
        },
        fileSize() {
            if (!this.file) return '';
            const size = this.file.size < 1024 * 1024
                ? `${Math.max(1, Math.round(this.file.size / 1024))} KB`
                : `${(this.file.size / (1024 * 1024)).toFixed(1)} MB`;
            return size;
        },
        clearFile() {
            this.clearFilePreview();
            this.file = null;
            const input = document.querySelector('[data-calibration-file]');
            if (input) input.value = '';
        },
        clearFilePreview() {
            if (this.filePreviewUrl) URL.revokeObjectURL(this.filePreviewUrl);
            this.filePreviewUrl = null;
        },
        nextExternalDate() {
            if (!this.draftDate || !this.selected) return '-';
            const date = new Date(`${this.draftDate}T00:00:00`);
            const day = date.getDate();
            date.setDate(1);
            date.setMonth(date.getMonth() + Number(this.selected.interval_months || 12));
            const lastDay = new Date(date.getFullYear(), date.getMonth() + 1, 0).getDate();
            date.setDate(Math.min(day, lastDay));
            return date.toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' });
        },
        statusClass(status) {
            return {
                Terlambat: 'kal-status-late',
                Segera: 'kal-status-soon',
                Terjadwal: 'kal-status-scheduled',
                'Data kosong': 'kal-status-empty',
            }[status] || 'kal-status-empty';
        },
        flash(message) {
            showCalibrationToast(message, 'success');
        },
    }));
});
