@extends('layouts.app')

@section('title', 'Downtime | Asakai Flame Laminate')

@section('content')
<div x-data="{ pageName: 'Daftar Downtime' }">
    <div class="flex flex-wrap items-center justify-between gap-3 pb-6">
        <h2 class="text-xl font-semibold text-gray-800 dark:text-white/90" x-text="pageName"></h2>
        <nav>
            <ol class="flex items-center gap-1.5">
                <li>
                    <a class="inline-flex items-center gap-1.5 text-sm text-gray-500 dark:text-gray-400"
                        href="{{ route('dashboard') }}">
                        Home
                        <svg class="stroke-current rtl:rotate-180" width="17" height="16" viewBox="0 0 17 16"
                            fill="none" xmlns="http://www.w3.org/2000/svg">
                            <path d="M6.0765 12.667L10.2432 8.50033L6.0765 4.33366" stroke="" stroke-width="1.2"
                                stroke-linecap="round" stroke-linejoin="round" />
                        </svg>
                    </a>
                </li>
                <li class="text-sm text-gray-800 dark:text-white/90" x-text="pageName"></li>
            </ol>
        </nav>
    </div>
</div>

<div id="downtime-app" data-update-url-template="{{ url('/downtime/__ID__') }}">
    <div class="space-y-5 sm:space-y-6">
        <section class="rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/3">
            <div class="flex flex-wrap items-center justify-between gap-3 px-5 py-4 sm:px-6 sm:py-5">
                <h3 class="text-base font-medium text-gray-800 dark:text-white/90">Daftar Downtime</h3>
                <div class="flex flex-wrap items-center gap-3">
                    @can('downtime.create')
                    <button id="downtime-open-create" type="button"
                        class="inline-flex items-center gap-2 rounded-lg bg-brand-500 px-4 py-2 text-sm font-medium text-white transition hover:bg-brand-600">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                            <path d="M12 5v14m-7-7h14" stroke="currentColor" stroke-width="1.8"
                                stroke-linecap="round" />
                        </svg>
                        Tambah Downtime
                    </button>
                    @endcan
                    <x-report-export-button :url="route('export.downtime')" :pdf-url="route('export.downtime.pdf')" />
                </div>
            </div>
            <div class="border-t border-gray-100 p-5 dark:border-gray-800 sm:p-6">
                <div id="downtime-notice" class="mb-5 hidden rounded-lg border px-4 py-3 text-sm" role="status"
                    aria-live="polite"></div>
                <x-date-filter :action="route('downtime')" :export-url="route('export.downtime')" />
                <div
                    class="overflow-hidden rounded-xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/3">
                    <div class="custom-scrollbar data-table-scroll-wrapper">
                        <table id="downtime-table" class="display w-full whitespace-nowrap" style="min-width: 1500px;"
                            data-datatable data-datatable-filterable data-datatable-no-order data-datatable-scroll data-datatable-page-length="10">
                            <thead>
                                <tr class="border-b border-gray-100 dark:border-gray-800">
                                    <th data-filterable class="px-5 py-3 text-left sm:px-6 rtl:text-right">
                                        <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Report No
                                        </p>
                                    </th>
                                    <th data-filterable class="px-5 py-3 text-left sm:px-6 rtl:text-right">
                                        <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Date</p>
                                    </th>
                                    <th data-filterable class="px-5 py-3 text-left sm:px-6 rtl:text-right">
                                        <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Machine
                                        </p>
                                    </th>
                                    <th data-filterable class="px-5 py-3 text-left sm:px-6 rtl:text-right">
                                        <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Faktor
                                            4M1E</p>
                                    </th>
                                    <th data-filterable class="px-5 py-3 text-left sm:px-6 rtl:text-right">
                                        <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Problem
                                        </p>
                                    </th>
                                    <th data-filterable class="px-5 py-3 text-left sm:px-6 rtl:text-right">
                                        <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Start -
                                            End</p>
                                    </th>
                                    <th data-filterable class="px-5 py-3 text-left sm:px-6 rtl:text-right">
                                        <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Duration
                                            (min)</p>
                                    </th>
                                    {{-- <th class="px-5 py-3 text-left sm:px-6 rtl:text-right">
                                        <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Loss (m)
                                        </p>
                                    </th> --}}
                                    <th data-filterable class="px-5 py-3 text-left sm:px-6 rtl:text-right">
                                        <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Status</p>
                                    </th>
                                    <th data-filterable class="px-5 py-3 text-left sm:px-6 rtl:text-right">
                                        <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Reporter
                                        </p>
                                    </th>
                                    <th
                                        class="sticky right-0 z-10 bg-white px-5 py-3 text-left dark:bg-gray-900 sm:px-6 rtl:text-right">
                                        <p class="text-theme-xs font-medium text-gray-500 dark:text-gray-400">Action</p>
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($downtimes as $downtime)
                                <tr class="border-b border-gray-100 dark:border-gray-800">
                                    <td class="px-5 py-4 sm:px-6">
                                        <p class="text-theme-sm text-gray-500 dark:text-gray-400">{{
                                            $downtime->report_no }}</p>
                                    </td>
                                    <td data-order="{{ $downtime->tanggal->format('Y-m-d') }}"
                                        class="px-5 py-4 sm:px-6">
                                        <time datetime="{{ $downtime->tanggal->format('Y-m-d') }}"
                                            class="text-theme-sm text-gray-500 dark:text-gray-400">
                                            {{ $downtime->tanggal->format('d-m-Y') }}
                                        </time>
                                    </td>
                                    <td class="px-5 py-4 sm:px-6">
                                        <p class="text-theme-sm text-gray-500 dark:text-gray-400">{{ $downtime->machine
                                            }}</p>
                                    </td>
                                    <td class="px-5 py-4 sm:px-6">
                                        <p class="text-theme-sm text-gray-500 dark:text-gray-400">{{
                                            $downtime->faktor_4m1e ?: '-' }}</p>
                                    </td>
                                    <td class="max-w-xs px-5 py-4 sm:px-6">
                                        <p title="{{ $downtime->problem }}"
                                            class="truncate text-theme-sm text-gray-500 dark:text-gray-400">
                                            {{ $downtime->problem }}
                                        </p>
                                    </td>
                                    <td class="px-5 py-4 sm:px-6">
                                        <p class="text-theme-sm text-gray-500 dark:text-gray-400">{{
                                            $downtime->start_time ? substr((string) $downtime->start_time, 0, 5) : '-'
                                            }} s/d {{ $downtime->end_time
                                            ? substr((string) $downtime->end_time, 0, 5) : '-' }}</p>
                                    </td>
                                    <td class="px-5 py-4 sm:px-6">
                                        <p class="text-theme-sm text-gray-500 dark:text-gray-400">{{
                                            $downtime->duration_minutes ?? '-' }} menit</p>
                                    </td>
                                    {{-- <td class="px-5 py-4 sm:px-6">
                                        <p class="text-theme-sm text-gray-500 dark:text-gray-400">{{
                                            $downtime->loss_meter ?? '-' }}</p>
                                    </td> --}}
                                    <td class="px-5 py-4 sm:px-6">
                                        @if ($downtime->status === \App\Models\Downtime::STATUS_RESOLVED)
                                        <span
                                            class="inline-flex rounded-full bg-success-50 px-2.5 py-1 text-xs font-medium text-success-700 dark:bg-success-500/10 dark:text-success-400">RESOLVED</span>
                                        @else
                                        <span
                                            class="inline-flex rounded-full bg-warning-50 px-2.5 py-1 text-xs font-medium text-warning-700 dark:bg-warning-500/10 dark:text-warning-400">PENDING</span>
                                        @endif
                                    </td>
                                    <td class="px-5 py-4 sm:px-6">
                                        <p class="text-theme-sm text-gray-500 dark:text-gray-400">{{
                                            $downtime->reporter?->name ?? '-' }}</p>
                                    </td>
                                    <td class="sticky right-0 z-10 bg-white px-5 py-4 dark:bg-gray-900 sm:px-6">
                                        <div class="flex items-center gap-1">
                                            @can('downtime.edit')
                                            <button type="button" data-row-action="edit" data-id="{{ $downtime->id }}"
                                                data-tanggal="{{ $downtime->tanggal->format('Y-m-d') }}"
                                                data-edit-payload="{{ json_encode([
                                                    'id' => $downtime->id,
                                                    'report_no' => $downtime->report_no,
                                                    'tanggal' => $downtime->tanggal->format('Y-m-d'),
                                                    'machine' => $downtime->machine,
                                                    'faktor_4m1e' => $downtime->faktor_4m1e,
                                                    'problem' => $downtime->problem,
                                                    'start_time' => $downtime->start_time ? substr((string) $downtime->start_time, 0, 5) : null,
                                                    'end_time' => $downtime->end_time ? substr((string) $downtime->end_time, 0, 5) : null,
                                                    'status' => $downtime->status,
                                                    'action_taken' => $downtime->action_taken,
                                                    'loss_meter' => $downtime->loss_meter,
                                                ], JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG) }}"
                                                aria-label="Edit {{ $downtime->report_no }}" title="Edit"
                                                class="bg-warning-500 shadow-theme-xs hover:bg-warning-600 inline-flex items-center gap-2 rounded-lg px-2.5 py-2 text-sm font-medium text-white transition">
                                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none"
                                                    xmlns="http://www.w3.org/2000/svg">
                                                    <path fill-rule="evenodd" clip-rule="evenodd"
                                                        d="M19.3028 3.7801C18.4241 2.90142 16.9995 2.90142 16.1208 3.7801L14.3498 5.5511C14.3442 5.55633 14.3387 5.56166 14.3333 5.5671C14.3279 5.57253 14.3225 5.57803 14.3173 5.58359L5.83373 14.0672C5.57259 14.3283 5.37974 14.6497 5.27221 15.003L4.05205 19.0121C3.9714 19.2771 4.04336 19.565 4.23922 19.7608C4.43508 19.9567 4.72294 20.0287 4.98792 19.948L8.99703 18.7279C9.35035 18.6203 9.67176 18.4275 9.93291 18.1663L20.22 7.87928C21.0986 7.0006 21.0986 5.57598 20.22 4.6973L19.3028 3.7801ZM14.8639 7.15833L6.89439 15.1278C6.80735 15.2149 6.74306 15.322 6.70722 15.4398L5.8965 18.1036L8.56029 17.2928C8.67806 17.257 8.7852 17.1927 8.87225 17.1057L16.8417 9.13619L14.8639 7.15833ZM17.9024 8.07553L19.1593 6.81862C19.4522 6.52572 19.4522 6.05085 19.1593 5.75796L18.2421 4.84076C17.9492 4.54787 17.4743 4.54787 17.1814 4.84076L15.9245 6.09767L17.9024 8.07553Z"
                                                        fill="#ffffff" />
                                                </svg>
                                            </button>
                                            @endcan
                                            @can('downtime.delete')
                                            <form action="{{ route('downtime.destroy', $downtime->id) }}" method="POST"
                                                class="inline-block">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit"
                                                aria-label="Hapus {{ $downtime->report_no }}" title="Hapus"
                                                class="bg-error-500 shadow-theme-xs hover:bg-error-600 inline-flex items-center gap-2 rounded-lg px-2.5 py-2 text-sm font-medium text-white transition">
                                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none"
                                                    xmlns="http://www.w3.org/2000/svg">
                                                    <path
                                                        d="M14.7223 12.7585C14.7426 12.3448 14.4237 11.9929 14.01 11.9726C13.5963 11.9522 13.2444 12.2711 13.2241 12.6848L12.9999 17.2415C12.9796 17.6552 13.2985 18.0071 13.7122 18.0274C14.1259 18.0478 14.4778 17.7289 14.4981 17.3152L14.7223 12.7585Z"
                                                        fill="#ffffff" />
                                                    <path
                                                        d="M9.98802 11.9726C9.5743 11.9929 9.25542 12.3448 9.27577 12.7585L9.49993 17.3152C9.52028 17.7289 9.87216 18.0478 10.2859 18.0274C10.6996 18.0071 11.0185 17.6552 10.9981 17.2415L10.774 12.6848C10.7536 12.2711 10.4017 11.9522 9.98802 11.9726Z"
                                                        fill="#ffffff" />
                                                    <path fill-rule="evenodd" clip-rule="evenodd"
                                                        d="M10.249 2C9.00638 2 7.99902 3.00736 7.99902 4.25V5H5.5C4.25736 5 3.25 6.00736 3.25 7.25C3.25 8.28958 3.95503 9.16449 4.91303 9.42267L5.54076 19.8848C5.61205 21.0729 6.59642 22 7.78672 22H16.2113C17.4016 22 18.386 21.0729 18.4573 19.8848L19.085 9.42267C20.043 9.16449 20.748 8.28958 20.748 7.25C20.748 6.00736 19.7407 5 18.498 5H15.999V4.25C15.999 3.00736 14.9917 2 13.749 2H10.249ZM14.499 5V4.25C14.499 3.83579 14.1632 3.5 13.749 3.5H10.249C9.83481 3.5 9.49902 3.83579 9.49902 4.25V5H14.499ZM5.5 6.5C5.08579 6.5 4.75 6.83579 4.75 7.25C4.75 7.66421 5.08579 8 5.5 8H18.498C18.9123 8 19.248 7.66421 19.248 7.25C19.248 6.83579 18.9123 6.5 18.498 6.5H5.5ZM6.42037 9.5H17.5777L16.96 19.7949C16.9362 20.191 16.6081 20.5 16.2113 20.5H7.78672C7.38995 20.5 7.06183 20.191 7.03807 19.7949L6.42037 9.5Z"
                                                        fill="#ffffff" />
                                                </svg>
                                                </button>
                                            </form>
                                            @endcan
                                        </div>
                                    </td>
                                </tr>
                                @empty
                                <tr data-datatable-empty-state>
                                    <td colspan="12"
                                        class="px-5 py-8 text-center text-sm text-gray-500 dark:text-gray-400">
                                        Belum ada data downtime pada rentang tanggal ini.
                                    </td>
                                </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </section>
    </div>

    @include('downtime.downtime-create')
    @include('downtime.downtime-edit')
</div>

<script>
    (() => {
        ['downtime-create-modal', 'downtime-edit-modal'].forEach((modalId) => {
            const modal = document.getElementById(modalId);
            if (modal) {
                document.body.append(modal);
            }
        });

        const app = document.getElementById('downtime-app');
        const table = document.getElementById('downtime-table');
        if (!app || !table) {
            return;
        }

        const notice = document.getElementById('downtime-notice');
        const createModal = document.getElementById('downtime-create-modal');
        const editModal = document.getElementById('downtime-edit-modal');
        const createForm = document.getElementById('downtime-create-form');
        const editForm = document.getElementById('downtime-edit-form');
        let noticeTimer = null;

        const showNotice = (message, isError = false) => {
            window.clearTimeout(noticeTimer);
            notice.textContent = message;
            notice.className = `mb-5 rounded-lg border px-4 py-3 text-sm ${
                isError
                    ? 'border-error-200 bg-error-50 text-error-700 dark:border-error-500/30 dark:bg-error-500/10 dark:text-error-400'
                    : 'border-success-200 bg-success-50 text-success-700 dark:border-success-500/30 dark:bg-success-500/10 dark:text-success-400'
            }`;
            noticeTimer = window.setTimeout(() => notice.classList.add('hidden'), 6000);
        };

        table.addEventListener('datatable:configuring', (event) => {
            Object.assign(event.detail.options, {
                autoWidth: false,
                scrollX: true,
                pageLength: 10,
                lengthMenu: [10, 25, 50, 100],
                order: [[1, 'desc'], [0, 'desc']],
                language: {
                    emptyTable: 'Belum ada data untuk ditampilkan.',
                    info: 'Menampilkan _START_ sampai _END_ dari _TOTAL_ data',
                    infoEmpty: 'Menampilkan 0 sampai 0 dari 0 data',
                    infoFiltered: '(disaring dari _MAX_ total data)',
                    lengthMenu: 'Tampilkan _MENU_ data',
                    search: 'Cari:',
                    zeroRecords: 'Data yang dicari tidak ditemukan.',
                    paginate: {
                        first: 'Pertama',
                        last: 'Terakhir',
                        next: 'Berikutnya',
                        previous: 'Sebelumnya',
                    },
                },
            });
        });

        const clearErrors = (form) => {
            form.querySelectorAll('[data-error-for]').forEach((element) => {
                element.textContent = '';
                element.classList.add('hidden');
            });
        };

        const resetForm = (form) => {
            form.reset();
            clearErrors(form);
            const prefix = form === createForm ? 'create' : 'edit';
            document.getElementById(`${prefix}-duration-preview`).textContent = 'Durasi: -';
        };

        const showModal = (modal, focusSelector) => {
            modal.classList.remove('hidden');
            modal.classList.add('flex');
            window.setTimeout(() => modal.querySelector(focusSelector)?.focus(), 0);
        };

        const setDateInputValue = (input, value) => {
            const date = String(value ?? '').slice(0, 10);
            const validDate = /^\d{4}-\d{2}-\d{2}$/.test(date);
            if (input._flatpickr) {
                input._flatpickr.setDate(validDate ? date : null, false);
                return;
            }
            input.value = validDate ? date : '';
        };

        const closeModal = (modal) => {
            modal.classList.add('hidden');
            modal.classList.remove('flex');
        };

        const updateDurationPreview = (form) => {
            const prefix = form === createForm ? 'create' : 'edit';
            const start = form.elements.namedItem('start_time').value;
            const end = form.elements.namedItem('end_time').value;
            const preview = document.getElementById(`${prefix}-duration-preview`);
            if (!start || !end) {
                preview.textContent = 'Durasi: -';
                return;
            }

            const [startHour, startMinute] = start.split(':').map(Number);
            const [endHour, endMinute] = end.split(':').map(Number);
            let minutes = (endHour * 60 + endMinute) - (startHour * 60 + startMinute);
            if (minutes < 0) {
                minutes += 1440;
            }
            preview.textContent = `Durasi: ${minutes} menit`;
        };

        const showValidationErrors = (form, errors) => {
            clearErrors(form);
            let firstInvalid = null;
            Object.entries(errors ?? {}).forEach(([field, messages]) => {
                const target = form.querySelector(`[data-error-for="${field}"]`);
                if (!target) {
                    return;
                }
                target.textContent = Array.isArray(messages) ? messages[0] : String(messages);
                target.classList.remove('hidden');
                if (!firstInvalid) {
                    firstInvalid = form.elements.namedItem(field);
                }
            });
            firstInvalid?.focus();
        };

        document.getElementById('downtime-open-create')?.addEventListener('click', () => {
            resetForm(createForm);
            const today = new Intl.DateTimeFormat('en-CA', {
                timeZone: 'Asia/Jakarta',
                year: 'numeric',
                month: '2-digit',
                day: '2-digit',
            }).format(new Date());
            setDateInputValue(createForm.elements.namedItem('tanggal'), today);
            showModal(createModal, '[name="tanggal"]');
        });

        document.querySelectorAll('[data-close-modal]').forEach((button) => {
            button.addEventListener('click', () => {
                const modal = document.getElementById(button.dataset.closeModal);
                if (modal) {
                    closeModal(modal);
                }
            });
        });

        [createForm, editForm].filter(Boolean).forEach((form) => {
            form.addEventListener('change', (event) => {
                if (event.target.name === 'end_time') {
                    form.elements.namedItem('status').value = event.target.value ? 'RESOLVED' : 'PENDING';
                    updateDurationPreview(form);
                }
                if (event.target.name === 'start_time') {
                    updateDurationPreview(form);
                }
            });
        });

        const populateEdit = (record, fallbackDate) => {
            resetForm(editForm);
            setDateInputValue(
                editForm.elements.namedItem('tanggal'),
                record.tanggal || fallbackDate
            );
            editForm.elements.namedItem('machine').value = record.machine;
            editForm.elements.namedItem('faktor_4m1e').value = record.faktor_4m1e ?? '';
            editForm.elements.namedItem('problem').value = record.problem;
            editForm.elements.namedItem('start_time').value = record.start_time ?? '';
            editForm.elements.namedItem('end_time').value = record.end_time ?? '';
            editForm.elements.namedItem('status').value = record.status;
            editForm.elements.namedItem('action_taken').value = record.action_taken ?? '';
            editForm.elements.namedItem('loss_meter').value = record.loss_meter ?? '';
            document.getElementById('edit-report-no').value = record.report_no;
            editForm.action = app.dataset.updateUrlTemplate.replace('__ID__', encodeURIComponent(record.id));
            updateDurationPreview(editForm);
            showModal(editModal, '[name="tanggal"]');
        };

        table.addEventListener('click', (event) => {
            const button = event.target.closest('[data-row-action]');
            if (!button) {
                return;
            }
            if (button.dataset.rowAction !== 'edit') return;

            try {
                const record = JSON.parse(button.dataset.editPayload);
                populateEdit(record, button.dataset.tanggal);
            } catch (error) {
                showNotice('Data downtime tidak dapat dibaca untuk diedit.', true);
                console.error('Gagal membaca data downtime dari baris tabel', error);
            }
        });

        [createModal, editModal].filter(Boolean).forEach((modal) => {
            modal.addEventListener('click', (event) => {
                if (event.target === modal) {
                    closeModal(modal);
                }
            });
        });

        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') {
                [createModal, editModal].filter(Boolean).forEach(closeModal);
            }
        });

        @if ($errors->any() && in_array(old('_downtime_form'), ['create', 'edit'], true))
        const validationForm = @json(old('_downtime_form')) === 'create' ? createForm : editForm;
        const validationModal = validationForm === createForm ? createModal : editModal;
        const oldValues = @json(old());
        Object.entries(oldValues).forEach(([name, value]) => {
            if (name.startsWith('_') || typeof value !== 'string') return;
            const field = validationForm.elements.namedItem(name);
            if (!field) return;
            if (field.type === 'date') {
                setDateInputValue(field, value);
            } else {
                field.value = value;
            }
        });
        showValidationErrors(validationForm, @json($errors->getMessages()));
        updateDurationPreview(validationForm);
        showModal(validationModal, '[name="tanggal"]');
        @endif
    })();
</script>
@endsection