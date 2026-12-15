window.fabricReceivingForm = (config) => ({
    mode: config.mode,
    searchUrl: config.searchUrl,
    isOpen: config.isOpen,
    updateId: config.updateId ?? null,
    updateUrl: config.updateUrl ?? '',
    fabricCode: config.fabricCode ?? '',
    fabric: config.fabric ?? '',
    color: config.color ?? '',
    lotProduction: config.lotProduction ?? '',
    rollNo: config.rollNo ?? '',
    qty: config.qty ?? '',
    originalFabricCode: config.originalFabricCode ?? '',
    fabricCodeValid: config.fabricCodeValid,
    searchResults: [],
    searchStatus: 'idle',
    dropdownOpen: false,
    highlightedIndex: -1,
    dropdownStyle: {},
    searchTimer: null,
    searchController: null,
    searchSequence: 0,

    openCreate() {
        this.fabricCode = '';
        this.fabric = '';
        this.color = '';
        this.lotProduction = '';
        this.rollNo = '';
        this.qty = '';
        this.fabricCodeValid = false;
        this.isOpen = true;
        this.resetSearch();
        this.$nextTick(() => this.$refs.fabricCodeInput.focus());
    },

    openUpdate(data) {
        this.updateId = data.id;
        this.fabricCode = data.fabric_code ?? '';
        this.originalFabricCode = this.fabricCode.trim();
        this.fabric = data.fabric ?? '';
        this.color = data.color ?? '';
        this.lotProduction = data.lot_production ?? '';
        this.rollNo = data.roll_no ?? '';
        this.qty = data.qty ?? '';
        this.fabricCodeValid = true;
        this.isOpen = true;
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

    handleFabricCodeInput() {
        this.fabricCodeValid = this.mode === 'edit' && this.fabricCode.trim() === this.originalFabricCode;
        window.clearTimeout(this.searchTimer);
        this.searchController?.abort();
        this.searchController = null;
        this.searchSequence++;
        this.searchResults = [];
        this.highlightedIndex = -1;

        const query = this.fabricCode.trim();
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

    selectFabric(item) {
        this.fabricCode = item.fabric_code;
        this.fabric = item.fabric ?? '';
        this.color = item.color ?? '';
        this.fabricCodeValid = true;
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
            this.selectFabric(this.searchResults[this.highlightedIndex]);
        }
    },

    positionDropdown() {
        if (!this.dropdownOpen || !this.$refs.fabricCodeInput) {
            return;
        }

        const rect = this.$refs.fabricCodeInput.getBoundingClientRect();
        const margin = 12;
        const width = Math.min(rect.width, window.innerWidth - margin * 2);
        const left = Math.min(Math.max(margin, rect.left), window.innerWidth - margin - width);
        const spaceBelow = window.innerHeight - rect.bottom - margin;
        const openAbove = spaceBelow < 180 && rect.top > spaceBelow;
        const availableHeight = Math.max(0, openAbove ? rect.top - margin : spaceBelow);

        this.dropdownStyle = {
            position: 'fixed',
            left: `${left}px`,
            width: `${width}px`,
            maxHeight: `${Math.min(256, availableHeight)}px`,
            zIndex: 1000000,
            ...(openAbove
                ? { bottom: `${window.innerHeight - rect.top + 4}px` }
                : { top: `${rect.bottom + 4}px` }),
        };
    },
});
