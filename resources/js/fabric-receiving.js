document.addEventListener('DOMContentLoaded', () => {
    const page = document.getElementById('fabric-receiving-page');
    if (!page) {
        return;
    }

    const table = document.getElementById('fabric-receiving-table');
    const totalCount = document.getElementById('fabric-receiving-total-count');
    const totalQty = document.getElementById('fabric-receiving-total-qty');
    if (table && totalCount && totalQty) {
        table.addEventListener('datatable:initialized', (event) => {
            const dataTable = event.detail.dataTable;
            const updateSummary = () => {
                const response = dataTable.ajax?.json();
                if (response && typeof response.recordsFiltered === 'number') {
                    totalCount.textContent = response.recordsFiltered.toLocaleString('id-ID');
                    totalQty.textContent = Number(response.totalQtyFiltered || 0)
                        .toLocaleString('id-ID', { maximumFractionDigits: 2 });
                    return;
                }

                const rows = dataTable.rows({ search: 'applied' }).nodes().toArray();
                const qty = rows.reduce((total, row) => total + Number(row.dataset.qty || 0), 0);
                totalCount.textContent = rows.length.toLocaleString('id-ID');
                totalQty.textContent = qty.toLocaleString('id-ID', { maximumFractionDigits: 2 });
            };

            dataTable.on('draw', updateSummary);
            updateSummary();
        });
    }

    const statusSelect = document.querySelector('[data-fabric-status-select]');
    const statusInput = statusSelect?.querySelector('input[type="search"]');
    const statusValue = statusSelect?.querySelector('[data-fabric-status-value]');
    const statusOptions = statusSelect?.querySelector('[role="listbox"]');
    const exportControls = document.querySelector('[data-report-export-controls]');
    const pdfLinks = [...document.querySelectorAll('[data-report-pdf]')];

    const applyExportStatus = () => {
        if (!statusValue || !exportControls) {
            return;
        }
        const params = new URLSearchParams(exportControls.dataset.columnFilterParams || '');
        params.delete('status');
        if (statusValue.value) {
            params.set('status', statusValue.value);
        }
        exportControls.dataset.columnFilterParams = params.toString();

        pdfLinks.forEach((link) => {
            const url = new URL(link.href, window.location.href);
            url.searchParams.delete('status');
            if (statusValue.value) {
                url.searchParams.set('status', statusValue.value);
            }
            link.href = url.toString();
        });
    };

    if (statusSelect && statusInput && statusValue && statusOptions) {
        const options = [...statusOptions.querySelectorAll('[data-status-value]')];
        const filterOptions = () => {
            const query = statusInput.value.trim().toLocaleLowerCase('id');
            statusOptions.classList.remove('hidden');
            options.forEach((option) => {
                option.classList.toggle(
                    'hidden',
                    !option.dataset.statusLabel.toLocaleLowerCase('id').includes(query),
                );
            });
        };
        statusInput.addEventListener('focus', filterOptions);
        statusInput.addEventListener('input', () => {
            statusValue.value = '';
            filterOptions();
            applyExportStatus();
        });
        options.forEach((option) => {
            option.addEventListener('click', () => {
                statusInput.value = option.dataset.statusLabel;
                statusValue.value = option.dataset.statusValue;
                statusOptions.classList.add('hidden');
                applyExportStatus();
            });
        });
        document.addEventListener('click', (event) => {
            if (!statusSelect.contains(event.target)) {
                statusOptions.classList.add('hidden');
            }
        });
        document.addEventListener('datatable:column-filters-changed', () => {
            window.setTimeout(applyExportStatus, 0);
        });
        statusSelect.closest('form')?.addEventListener('submit', () => {
            const selected = options.find((option) => option.dataset.statusLabel === statusInput.value);
            if (!selected) {
                statusInput.value = 'Semua status';
                statusValue.value = '';
            }
        });
        applyExportStatus();
    }

    const batchLabelModal = document.getElementById('fabric-receiving-batch-label-modal');
    const openBatchLabelButton = document.querySelector('[data-label-batches-open]');
    const batchLabelPicker = batchLabelModal?.querySelector('[data-batch-label-picker]');
    const batchLabelTrigger = batchLabelPicker?.querySelector('[role="combobox"]');
    const batchLabelSelected = batchLabelPicker?.querySelector('[data-batch-label-selected]');
    const batchLabelChevron = batchLabelPicker?.querySelector('[data-batch-label-chevron]');
    const batchLabelDropdown = batchLabelPicker?.querySelector('[data-batch-label-dropdown]');
    const batchLabelSearch = batchLabelPicker?.querySelector('[data-batch-label-search]');
    const batchLabelOptions = batchLabelPicker?.querySelector('[data-batch-label-options]');
    const batchLabelItems = batchLabelModal?.querySelector('[data-batch-label-items]');
    const batchLabelSummary = batchLabelModal?.querySelector('[data-batch-label-summary]');
    const batchLabelError = batchLabelModal?.querySelector('[data-batch-label-error]');
    const batchLabelPrintButton = batchLabelModal?.querySelector('[data-batch-label-print]');
    let activeBatchPrintUrl = batchLabelModal?.dataset.defaultPrintUrl || '';
    let batchOptions = [];
    let selectedReceivingNo = batchLabelModal?.dataset.defaultReceivingNo || '';
    let batchOptionsLoaded = false;
    let batchOptionsPromise = null;
    let batchPreviewSequence = 0;
    let batchPreviewController = null;

    const showBatchLabelError = (message) => {
        if (!batchLabelError) {
            return;
        }
        batchLabelError.textContent = message;
        batchLabelError.classList.remove('hidden');
    };

    const clearBatchLabelError = () => {
        batchLabelError?.classList.add('hidden');
        if (batchLabelError) {
            batchLabelError.textContent = '';
        }
    };

    const closeBatchLabelPicker = () => {
        batchLabelDropdown?.classList.add('hidden');
        batchLabelTrigger?.setAttribute('aria-expanded', 'false');
        batchLabelChevron?.classList.remove('rotate-180');
    };

    const openBatchLabelPicker = () => {
        if (!batchLabelDropdown || batchLabelTrigger?.disabled) {
            return;
        }
        batchLabelDropdown.classList.remove('hidden');
        batchLabelTrigger.setAttribute('aria-expanded', 'true');
        batchLabelChevron?.classList.add('rotate-180');
        void loadBatchOptions();
        if (batchLabelSearch) {
            batchLabelSearch.value = '';
            batchLabelSearch.dispatchEvent(new Event('input'));
            batchLabelSearch.focus();
        }
    };

    const visibleBatchOptions = () => [...(batchLabelOptions?.querySelectorAll('[role="option"]') || [])]
        .filter((option) => !option.classList.contains('hidden'));

    const focusBatchOption = (direction, currentOption = document.activeElement) => {
        const options = visibleBatchOptions();
        if (!options.length) {
            return;
        }
        const currentIndex = options.indexOf(currentOption);
        const nextIndex = currentIndex === -1
            ? (direction > 0 ? 0 : options.length - 1)
            : (currentIndex + direction + options.length) % options.length;
        options[nextIndex].focus();
    };

    const filterBatchOptions = () => {
        const query = batchLabelSearch?.value.trim().toLocaleLowerCase('id') || '';
        let visibleCount = 0;
        batchLabelOptions?.querySelectorAll('[role="option"]').forEach((option) => {
            const matches = option.textContent.toLocaleLowerCase('id').includes(query);
            option.classList.toggle('hidden', !matches);
            visibleCount += Number(matches);
        });
        const emptyMessage = batchLabelOptions?.querySelector('[data-batch-label-empty]');
        emptyMessage?.classList.toggle('hidden', visibleCount > 0);
    };

    const updateBatchOptionSelection = () => {
        batchLabelOptions?.querySelectorAll('[role="option"]').forEach((option) => {
            const isSelected = option.dataset.receivingNo === selectedReceivingNo;
            option.setAttribute('aria-selected', String(isSelected));
            option.classList.toggle('bg-brand-50', isSelected);
            option.classList.toggle('font-medium', isSelected);
            option.classList.toggle('text-gray-700', !isSelected);
            option.classList.toggle('text-brand-600', isSelected);
            option.classList.toggle('dark:bg-brand-500/10', isSelected);
            option.classList.toggle('dark:text-gray-200', !isSelected);
            option.classList.toggle('dark:text-brand-300', isSelected);
        });
    };

    const setBatchLabelPlaceholder = (message) => {
        if (!batchLabelItems) {
            return;
        }
        const row = document.createElement('tr');
        const cell = document.createElement('td');
        cell.colSpan = 6;
        cell.className = 'px-3 py-8 text-center text-sm text-gray-500 dark:text-gray-400';
        cell.textContent = message;
        row.append(cell);
        batchLabelItems.replaceChildren(row);
    };

    const closeBatchLabelModal = () => {
        if (!batchLabelModal) {
            return;
        }
        closeBatchLabelPicker();
        batchLabelModal.classList.add('hidden');
        batchLabelModal.classList.remove('flex');
        openBatchLabelButton?.focus();
    };

    const fetchBatchLabelJson = async (url, signal) => {
        const response = await fetch(url, {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
            signal,
        });
        const data = await response.json().catch(() => ({}));
        if (!response.ok) {
            throw new Error(data.message || `Data receiving gagal dimuat (${response.status}).`);
        }
        return data;
    };

    const loadBatchLabelPreview = async (receivingNo) => {
        if (!receivingNo || !batchLabelItems || !batchLabelPrintButton) {
            return;
        }

        const sequence = ++batchPreviewSequence;
        batchPreviewController?.abort();
        const controller = new AbortController();
        batchPreviewController = controller;
        activeBatchPrintUrl = '';
        batchLabelPrintButton.disabled = true;
        clearBatchLabelError();
        if (batchLabelSummary) {
            batchLabelSummary.textContent = '';
        }
        setBatchLabelPlaceholder('Memuat preview...');

        try {
            const url = page.dataset.labelBatchPreviewUrl.replace(
                '__RECEIVING_NO__',
                encodeURIComponent(receivingNo),
            );
            const data = await fetchBatchLabelJson(url, controller.signal);
            if (sequence !== batchPreviewSequence) {
                return;
            }

            const fragment = document.createDocumentFragment();
            data.items.forEach((item) => {
                const row = document.createElement('tr');
                row.className = 'text-gray-800 dark:text-white/90';
                [
                    ['type', 'px-3 py-3'],
                    ['item_code', 'px-3 py-3'],
                    ['fabric', 'px-3 py-3'],
                    ['color', 'px-3 py-3'],
                    ['lot_no', 'px-3 py-3'],
                    ['qty', 'px-3 py-3 text-right tabular-nums'],
                ].forEach(([key, className]) => {
                    const cell = document.createElement('td');
                    cell.className = className;
                    cell.textContent = item[key] || '-';
                    row.append(cell);
                });
                fragment.append(row);
            });
            batchLabelItems.replaceChildren(fragment);
            if (batchLabelSummary) {
                batchLabelSummary.textContent = `${Number(data.item_count).toLocaleString('id-ID')} item · ${Number(data.total_qty).toLocaleString('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 })} mtr`;
            }
            activeBatchPrintUrl = data.print_url;
            batchLabelPrintButton.disabled = data.items.length === 0 || !activeBatchPrintUrl;
            if (data.items.length === 0) {
                setBatchLabelPlaceholder('Tidak ada item aktif pada receiving no ini.');
            }
        } catch (error) {
            if (error.name === 'AbortError' || sequence !== batchPreviewSequence) {
                return;
            }
            setBatchLabelPlaceholder('Preview gagal dimuat.');
            showBatchLabelError(error instanceof Error ? error.message : 'Preview label gagal dimuat.');
        }
    };

    const selectBatch = (batch) => {
        const hasCurrentPreview = batch.receiving_no === selectedReceivingNo && Boolean(activeBatchPrintUrl);
        selectedReceivingNo = batch.receiving_no;
        if (batchLabelSelected) {
            batchLabelSelected.textContent = batch.label;
        }
        updateBatchOptionSelection();
        closeBatchLabelPicker();
        batchLabelTrigger?.focus();
        if (!hasCurrentPreview) {
            loadBatchLabelPreview(selectedReceivingNo);
        }
    };

    const renderBatchOptions = () => {
        if (!batchLabelOptions) {
            return;
        }
        const fragment = document.createDocumentFragment();
        batchOptions.forEach((batch) => {
            const option = document.createElement('button');
            option.type = 'button';
            option.setAttribute('role', 'option');
            option.dataset.receivingNo = batch.receiving_no;
            option.className = 'block w-full rounded-md px-3 py-2.5 text-left text-sm text-gray-700 transition hover:bg-gray-50 focus:bg-gray-50 focus:outline-none dark:text-gray-200 dark:hover:bg-gray-800 dark:focus:bg-gray-800';
            option.textContent = batch.label;
            option.addEventListener('click', () => selectBatch(batch));
            fragment.append(option);
        });

        const emptyMessage = document.createElement('p');
        emptyMessage.dataset.batchLabelEmpty = '';
        emptyMessage.className = 'hidden px-3 py-5 text-center text-sm text-gray-500 dark:text-gray-400';
        emptyMessage.textContent = 'Receiving No tidak ditemukan.';
        fragment.append(emptyMessage);
        batchLabelOptions.replaceChildren(fragment);
        filterBatchOptions();
        updateBatchOptionSelection();
    };

    const loadBatchOptions = async () => {
        if (!batchLabelOptions || batchOptionsLoaded) {
            return;
        }
        if (batchOptionsPromise) {
            return batchOptionsPromise;
        }

        const loadingMessage = document.createElement('p');
        loadingMessage.className = 'px-3 py-5 text-center text-sm text-gray-500 dark:text-gray-400';
        loadingMessage.textContent = 'Memuat daftar Receiving No...';
        batchLabelOptions.replaceChildren(loadingMessage);
        batchOptionsPromise = (async () => {
            try {
                const data = await fetchBatchLabelJson(page.dataset.labelBatchesUrl);
                batchOptions = data.batches;
                batchOptionsLoaded = true;
                renderBatchOptions();
            } catch (error) {
                const errorMessage = document.createElement('p');
                errorMessage.className = 'px-3 py-5 text-center text-sm text-error-600 dark:text-error-400';
                errorMessage.textContent = 'Daftar receiving gagal dimuat. Buka kembali pilihan untuk mencoba lagi.';
                batchLabelOptions.replaceChildren(errorMessage);
                showBatchLabelError(error instanceof Error ? error.message : 'Daftar receiving gagal dimuat.');
            } finally {
                batchOptionsPromise = null;
            }
        })();

        return batchOptionsPromise;
    };

    const openBatchLabelModal = () => {
        if (!batchLabelModal || !batchLabelTrigger || !batchLabelItems || !batchLabelPrintButton) {
            return;
        }
        batchLabelModal.classList.remove('hidden');
        batchLabelModal.classList.add('flex');
        batchLabelTrigger.disabled = !selectedReceivingNo;
        clearBatchLabelError();
        (selectedReceivingNo ? batchLabelTrigger : batchLabelModal.querySelector('[data-batch-label-close]'))?.focus();
        if (!selectedReceivingNo) {
            batchLabelPrintButton.disabled = true;
            setBatchLabelPlaceholder('Belum ada data Fabric Receiving untuk dicetak.');
        }
        void loadBatchOptions();
    };

    openBatchLabelButton?.addEventListener('click', openBatchLabelModal);
    batchLabelTrigger?.addEventListener('click', () => {
        if (batchLabelTrigger.getAttribute('aria-expanded') === 'true') {
            closeBatchLabelPicker();
        } else {
            openBatchLabelPicker();
        }
    });
    batchLabelTrigger?.addEventListener('keydown', (event) => {
        if (event.key === 'ArrowDown') {
            event.preventDefault();
            openBatchLabelPicker();
        }
    });
    batchLabelSearch?.addEventListener('input', filterBatchOptions);
    batchLabelSearch?.addEventListener('keydown', (event) => {
        if (event.key === 'ArrowDown') {
            event.preventDefault();
            focusBatchOption(1);
        } else if (event.key === 'Escape') {
            event.preventDefault();
            event.stopPropagation();
            closeBatchLabelPicker();
            batchLabelTrigger?.focus();
        } else if (event.key === 'Enter') {
            const options = visibleBatchOptions();
            if (options.length === 1) {
                event.preventDefault();
                options[0].click();
            }
        }
    });
    batchLabelOptions?.addEventListener('keydown', (event) => {
        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();
            focusBatchOption(event.key === 'ArrowDown' ? 1 : -1);
        } else if (event.key === 'Home' || event.key === 'End') {
            event.preventDefault();
            const options = visibleBatchOptions();
            options[event.key === 'Home' ? 0 : options.length - 1]?.focus();
        } else if (event.key === 'Escape') {
            event.preventDefault();
            event.stopPropagation();
            closeBatchLabelPicker();
            batchLabelTrigger?.focus();
        }
    });
    document.addEventListener('click', (event) => {
        if (event.target instanceof Node && !batchLabelPicker?.contains(event.target)) {
            closeBatchLabelPicker();
        }
    });
    batchLabelModal?.querySelectorAll('[data-batch-label-close]').forEach((button) => {
        button.addEventListener('click', closeBatchLabelModal);
    });
    batchLabelModal?.addEventListener('click', (event) => {
        if (event.target === batchLabelModal) {
            closeBatchLabelModal();
        }
    });
    batchLabelPrintButton?.addEventListener('click', () => {
        if (!activeBatchPrintUrl) {
            return;
        }
        window.open(activeBatchPrintUrl, '_blank', 'noopener');
    });

    const labelModal = document.getElementById('fabric-receiving-label-modal');
    const preview = document.getElementById('fabric-receiving-label-preview');
    const previewQr = preview?.querySelector('[data-preview-qr]');
    const previewTitle = preview?.querySelector('[data-preview-title]');
    const previewLines = preview?.querySelector('[data-preview-lines]');
    const previewReceivingNo = preview?.querySelector('[data-preview-receiving-no]');
    let activeLabelUrl = '';

    const closeLabelModal = () => {
        labelModal?.classList.add('hidden');
        labelModal?.classList.remove('flex');
        activeLabelUrl = '';
    };

    const showLabelError = (message) => {
        window.AppAlerts.notify(message, 'error');
    };

    const openLabelModal = async (url) => {
        if (!labelModal || !previewQr || !previewTitle || !previewLines || !previewReceivingNo) {
            return;
        }
        activeLabelUrl = url;
        previewTitle.textContent = 'Memuat preview label...';
        previewLines.replaceChildren();
        previewQr.removeAttribute('src');
        labelModal.classList.remove('hidden');
        labelModal.classList.add('flex');

        try {
            const response = await fetch(`${url}${url.includes('?') ? '&' : '?'}preview=1`, {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
            });
            if (!response.ok) {
                throw new Error(`Preview label gagal dimuat (${response.status}).`);
            }
            const label = await response.json();
            if (activeLabelUrl !== url) {
                return;
            }
            previewQr.src = label.qr_code;
            previewTitle.textContent = label.title;
            previewTitle.style.fontSize = `${label.title_font_size}pt`;
            previewReceivingNo.textContent = label.receiving_no;
            label.lines.forEach((line, index) => {
                const element = document.createElement('div');
                element.className = 'max-h-[6.4mm] overflow-hidden break-words leading-[3.2mm]';
                element.style.fontSize = `${label.line_font_sizes[index]}pt`;
                element.textContent = line;
                previewLines.append(element);
            });
            activeLabelUrl = label.url;
        } catch (error) {
            closeLabelModal();
            showLabelError(error instanceof Error ? error.message : 'Preview label gagal dimuat.');
        }
    };

    document.addEventListener('click', (event) => {
        const button = event.target instanceof Element
            ? event.target.closest('[data-label-trigger]')
            : null;
        if (button instanceof HTMLElement && button.dataset.labelUrl) {
            openLabelModal(button.dataset.labelUrl);
        }
    });
    labelModal?.querySelectorAll('[data-label-close]').forEach((button) => {
        button.addEventListener('click', closeLabelModal);
    });
    labelModal?.addEventListener('click', (event) => {
        if (event.target === labelModal) {
            closeLabelModal();
        }
    });
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && batchLabelModal && !batchLabelModal.classList.contains('hidden')) {
            if (batchLabelDropdown && !batchLabelDropdown.classList.contains('hidden')) {
                closeBatchLabelPicker();
                batchLabelTrigger?.focus();
                return;
            }
            closeBatchLabelModal();
        }
        if (event.key === 'Escape' && labelModal && !labelModal.classList.contains('hidden')) {
            closeLabelModal();
        }
    });
    labelModal?.querySelector('[data-label-print]')?.addEventListener('click', () => {
        if (!activeLabelUrl) {
            showLabelError('URL label belum tersedia. Tutup dan buka kembali preview.');
            return;
        }
        const url = new URL(activeLabelUrl, window.location.href);
        window.open(url.toString(), '_blank', 'noopener');
    });

    const printId = page.dataset.printReceivingId;
    if (printId) {
        const labelButton = [...document.querySelectorAll('[data-label-url]')]
            .find((button) => button.dataset.labelUrl.endsWith(`/${printId}`));
        if (labelButton) {
            openLabelModal(labelButton.dataset.labelUrl);
        } else {
            openLabelModal(`/fabric-receiving/${encodeURIComponent(printId)}/label`);
        }
    }

    const toast = document.querySelector('[data-fabric-receiving-toast]');
    if (toast) {
        window.setTimeout(() => toast.remove(), 5000);
    }
});
