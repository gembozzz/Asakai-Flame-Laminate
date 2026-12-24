window.scrimReceivingForm = (config) => ({
    mode: config.mode,
    searchUrl: config.searchUrl,
    nextNumberUrl: config.nextNumberUrl ?? '',
    completeBatchUrl: config.completeBatchUrl ?? '',
    csrfToken: config.csrfToken ?? '',
    isOpen: config.isOpen,
    receivingNo: config.receivingNo ?? '',
    continuingBatchId: config.continuingBatchId ?? '',
    numberLoading: false,
    numberError: '',
    completingBatch: false,
    batchError: '',
    updateId: config.updateId ?? null,
    updateUrl: config.updateUrl ?? '',
    scrimCode: config.scrimCode ?? '',
    scrimType: config.scrimType ?? '',
    scrimWidth: config.scrimWidth ?? '',
    lotProduction: config.lotProduction ?? '',
    rollNo: config.rollNo ?? '',
    qty: config.qty ?? '',
    originalScrimCode: config.originalScrimCode ?? '',
    scrimCodeValid: config.scrimCodeValid,
    searchResults: [],
    searchStatus: 'idle',
    dropdownOpen: false,
    highlightedIndex: -1,
    dropdownStyle: {},
    manuallyChangedType: false,
    manuallyChangedWidth: false,
    searchTimer: null,
    searchController: null,
    searchSequence: 0,

    init() {
        if (this.mode === 'create' && this.isOpen) {
            void this.refreshNumber();
        }
    },

    openCreate() {
        this.receivingNo = config.receivingNo ?? this.receivingNo;
        this.continuingBatchId = config.continuingBatchId ?? '';
        void this.refreshNumber();
        this.scrimCode = '';
        this.scrimType = '';
        this.scrimWidth = '';
        this.lotProduction = '';
        this.rollNo = '';
        this.qty = '';
        this.scrimCodeValid = false;
        this.isOpen = true;
        this.resetManualChanges();
        this.resetSearch();
        this.$nextTick(() => this.$refs.scrimCodeInput.focus());
    },

    async refreshNumber() {
        if (!this.nextNumberUrl) return;
        this.numberLoading = true;
        this.numberError = '';
        try {
            const response = await fetch(this.nextNumberUrl, {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
            });
            if (!response.ok) throw new Error('Nomor receiving scrim gagal disiapkan.');
            const data = await response.json();
            this.receivingNo = data.receiving_no || '';
            this.continuingBatchId = data.batch_id ?? '';
        } catch (error) {
            console.error(error);
            this.numberError = error instanceof Error ? error.message : 'Nomor receiving gagal disiapkan.';
        } finally {
            this.numberLoading = false;
        }
    },

    async completeBatch() {
        if (!this.continuingBatchId || this.completingBatch || !this.completeBatchUrl) return;
        this.completingBatch = true;
        this.batchError = '';
        try {
            const response = await fetch(
                this.completeBatchUrl.replace('__BATCH_ID__', String(this.continuingBatchId)),
                {
                    method: 'POST',
                    headers: {
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': this.csrfToken,
                    },
                    credentials: 'same-origin',
                },
            );
            const data = await response.json();
            if (!response.ok) throw new Error(data.message || 'Batch receiving gagal diselesaikan.');
            this.continuingBatchId = '';
            this.receivingNo = data.receiving_no || '';
            this.close();
            window.AppAlerts.notify(data.message, 'success');
        } catch (error) {
            this.batchError = error instanceof Error ? error.message : 'Batch receiving gagal diselesaikan.';
        } finally {
            this.completingBatch = false;
        }
    },

    openUpdate(data) {
        this.updateId = data.id;
        this.receivingNo = data.receiving_no ?? '';
        this.scrimCode = data.scrim_code ?? '';
        this.originalScrimCode = this.scrimCode;
        this.scrimType = data.scrim_type ?? '';
        this.scrimWidth = data.scrim_width ?? '';
        this.lotProduction = data.lot_production ?? '';
        this.rollNo = data.roll_no ?? '';
        this.qty = data.qty ?? '';
        this.scrimCodeValid = true;
        this.isOpen = true;
        this.resetManualChanges();
        this.resetSearch();
    },

    close() {
        this.isOpen = false;
        this.resetSearch();
        if (this.mode === 'edit') {
            this.updateId = null;
        }
    },

    handleEscape() {
        if (this.dropdownOpen) {
            this.resetSearch();
            return;
        }
        this.close();
    },

    resetManualChanges() {
        this.manuallyChangedType = false;
        this.manuallyChangedWidth = false;
    },

    resetSearch() {
        window.clearTimeout(this.searchTimer);
        this.searchController?.abort();
        this.searchController = null;
        this.searchSequence++;
        this.searchResults = [];
        this.searchStatus = 'idle';
        this.dropdownOpen = false;
        this.highlightedIndex = -1;
    },

    handleScrimCodeInput() {
        this.scrimCodeValid = this.mode === 'edit' && this.scrimCode === this.originalScrimCode;
        window.clearTimeout(this.searchTimer);
        this.searchController?.abort();
        this.searchController = null;
        this.searchSequence++;
        this.searchResults = [];
        this.highlightedIndex = -1;

        const query = this.scrimCode.trim();
        if (!query) {
            this.dropdownOpen = false;
            this.searchStatus = 'idle';
            return;
        }

        this.dropdownOpen = true;
        this.searchStatus = 'loading';
        this.$nextTick(() => this.positionDropdown());
        this.searchTimer = window.setTimeout(() => this.searchItemMasters(query), 300);
    },

    async searchItemMasters(query) {
        const sequence = this.searchSequence;
        this.searchController = new AbortController();

        try {
            const response = await fetch(`${this.searchUrl}?q=${encodeURIComponent(query)}`, {
                headers: { Accept: 'application/json' },
                signal: this.searchController.signal,
            });
            if (!response.ok) {
                throw new Error(`Pencarian Item Master gagal (${response.status}).`);
            }

            const results = await response.json();
            if (sequence !== this.searchSequence) {
                return;
            }
            this.searchResults = results;
            this.searchStatus = results.length > 0 ? 'results' : 'empty';
            this.highlightedIndex = -1;
            this.$nextTick(() => this.positionDropdown());
        } catch (error) {
            if (error.name === 'AbortError' || sequence !== this.searchSequence) {
                return;
            }
            console.error(error);
            this.searchStatus = 'error';
        }
    },

    async selectScrim(item) {
        if (
            this.mode === 'edit'
            && (this.manuallyChangedWidth || this.manuallyChangedType)
        ) {
            if (!window.Swal) {
                throw new Error('SweetAlert2 tidak tersedia untuk konfirmasi perubahan Scrim Code.');
            }
            const confirmation = await window.Swal.fire({
                icon: 'question',
                title: 'Ganti Scrim Code?',
                text: 'Scrim Width dan Scrim Type akan diisi ulang dari Item Master.',
                showCancelButton: true,
                confirmButtonText: 'Ya, ganti',
                cancelButtonText: 'Batal',
            });
            if (!confirmation.isConfirmed) {
                return;
            }
        }

        this.scrimCode = item.scrim_code;
        this.scrimWidth = item.scrim_width ?? '';
        this.scrimType = item.scrim_type ?? '';
        this.scrimCodeValid = true;
        this.resetManualChanges();
        this.resetSearch();
        this.$nextTick(() => this.$refs.lotProductionInput.focus());
    },

    moveHighlight(direction) {
        if (this.searchResults.length === 0) {
            return;
        }
        const next = this.highlightedIndex + direction;
        this.highlightedIndex = (next + this.searchResults.length) % this.searchResults.length;
    },

    selectHighlighted() {
        if (this.highlightedIndex >= 0) {
            this.selectScrim(this.searchResults[this.highlightedIndex]);
        }
    },

    positionDropdown() {
        if (!this.dropdownOpen || !this.$refs.scrimCodeInput) {
            return;
        }

        const rect = this.$refs.scrimCodeInput.getBoundingClientRect();
        const margin = 12;
        const width = Math.min(rect.width, window.innerWidth - margin * 2);
        const left = Math.min(Math.max(margin, rect.left), window.innerWidth - margin - width);
        const spaceBelow = window.innerHeight - rect.bottom - margin;
        const openAbove = spaceBelow < 180 && rect.top > spaceBelow;
        const availableHeight = Math.max(0, openAbove ? rect.top - margin : spaceBelow);
        const maxHeight = Math.min(256, availableHeight);

        this.dropdownStyle = {
            position: 'fixed',
            left: `${left}px`,
            width: `${width}px`,
            maxHeight: `${maxHeight}px`,
            zIndex: 1000000,
            ...(openAbove
                ? { bottom: `${window.innerHeight - rect.top + 4}px` }
                : { top: `${rect.bottom + 4}px` }),
        };
    },
});
