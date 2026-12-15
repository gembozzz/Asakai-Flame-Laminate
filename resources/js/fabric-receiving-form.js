window.fabricReceivingForm = (config) => ({
    searchUrl: config.searchUrl,
    storeUrl: config.storeUrl,
    reserveUrl: config.reserveUrl,
    cancelReservationUrl: config.cancelReservationUrl,
    csrfToken: config.csrfToken,
    updateUrl: config.updateUrl,
    isOpen: config.isOpen,
    mode: config.mode,
    updateId: config.updateId ?? '',
    status: config.status ?? '',
    fabricCode: config.fabricCode ?? '',
    fabric: config.fabric ?? '',
    color: config.color ?? '',
    lotProduction: config.lotProduction ?? '',
    rollNo: config.rollNo ?? '',
    qty: config.qty ?? '',
    receivingNo: config.receivingNo ?? '',
    reservationToken: config.reservationToken ?? '',
    reservationLoading: false,
    itemId: config.itemId ?? '',
    selectedItem: config.selectedItem ? window.fabricReceivingNormalizeItem(config.selectedItem) : null,
    itemSearch: '',
    trial: {
        id: config.trial?.id ?? 'TRIAL',
        customer: config.trial?.customer ?? '',
        model: config.trial?.model ?? '',
        fabricName: config.trial?.fabricName ?? '',
        color: config.trial?.color ?? '',
        foamType: config.trial?.foamType ?? '',
        ft: config.trial?.ft ?? '',
        sizeFoam: config.trial?.sizeFoam ?? '',
        scrim: config.trial?.scrim ?? '',
    },
    suggestions: [],
    suggestionType: '',
    suggestionsOpen: false,
    searchStatus: 'idle',
    searchController: null,
    searchSequence: 0,
    formError: '',

    init() {
        this.status = ['plan', 'common', 'trial'].includes(this.status)
            ? this.status
            : this.preferredStatus();
        this.itemSearch = this.selectedItem ? this.selectedItem.label : '';
        if (this.status === 'trial' && !this.trial.id) {
            this.trial.id = 'TRIAL';
        }
        if (this.mode === 'create' && this.isOpen && !this.reservationToken) {
            this.reserveNumber();
        }
    },

    preferredStatus() {
        const savedStatus = window.localStorage.getItem('fabricReceivingStatus');
        return ['plan', 'common', 'trial'].includes(savedStatus) ? savedStatus : 'plan';
    },

    setStatus(status) {
        if (status === this.status) {
            return;
        }
        this.status = status;
        this.clearStatusFields();
        this.formError = '';
        window.localStorage.setItem('fabricReceivingStatus', status);
        this.closeSuggestions();
    },

    clearStatusFields() {
        this.itemId = '';
        this.selectedItem = null;
        this.itemSearch = '';
        this.fabricCode = '';
        this.fabric = '';
        this.color = '';
        this.trial = {
            id: 'TRIAL',
            customer: '',
            model: '',
            fabricName: '',
            color: '',
            foamType: '',
            ft: '',
            sizeFoam: '',
            scrim: '',
        };
    },

    clearForm() {
        this.clearStatusFields();
        this.lotProduction = '';
        this.rollNo = '';
        this.qty = '';
    },

    openCreate() {
        this.mode = 'create';
        this.updateId = '';
        this.status = this.preferredStatus();
        this.clearForm();
        this.receivingNo = '';
        this.reservationToken = '';
        this.isOpen = true;
        this.formError = '';
        this.reserveNumber();
        this.$nextTick(() => {
            const input = this.status === 'plan'
                ? document.getElementById('fabric-receiving-item-search')
                : this.status === 'common'
                    ? document.getElementById('fabric-receiving-fabric-search')
                    : document.getElementById('trial-id');
            input?.focus();
        });
    },

    openUpdate(data) {
        this.mode = 'edit';
        this.updateId = data.id;
        this.receivingNo = data.receiving_no || '';
        this.reservationToken = '';
        this.reservationLoading = false;
        this.status = data.fabric_status || 'common';
        this.itemId = data.item_id || '';
        this.selectedItem = data.item_master
            ? window.fabricReceivingNormalizeItem(data.item_master)
            : null;
        this.itemSearch = this.selectedItem?.label || this.itemId;
        this.fabricCode = data.fabric_code || '';
        this.fabric = data.fabric || '';
        this.color = data.color || '';
        this.lotProduction = data.lot_production || '';
        this.rollNo = data.roll_no || '';
        this.qty = data.qty || '';
        this.trial = {
            id: data.trial_id || 'TRIAL',
            customer: data.trial_customer || '',
            model: data.trial_model || '',
            fabricName: data.trial_fabric_name || '',
            color: data.trial_color || '',
            foamType: data.trial_foam_type || '',
            ft: data.trial_ft || '',
            sizeFoam: data.trial_size_foam || '',
            scrim: data.trial_scrim || '',
        };
        this.formError = '';
        this.closeSuggestions();
        this.isOpen = true;
    },

    async reserveNumber() {
        if (this.reservationLoading || this.reservationToken) {
            return;
        }

        this.reservationLoading = true;
        this.formError = '';
        try {
            const response = await fetch(this.reserveUrl, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': this.csrfToken,
                },
                credentials: 'same-origin',
                body: JSON.stringify({}),
            });
            if (!response.ok) {
                throw new Error(`Nomor receiving gagal disiapkan (${response.status}).`);
            }

            const reservation = await response.json();
            if (!reservation.receiving_no || !reservation.reservation_token) {
                throw new Error('Respons nomor receiving tidak lengkap.');
            }
            this.receivingNo = reservation.receiving_no;
            this.reservationToken = reservation.reservation_token;
        } catch (error) {
            console.error(error);
            this.formError = error instanceof Error ? error.message : 'Nomor receiving gagal disiapkan.';
        } finally {
            this.reservationLoading = false;
        }
    },

    async releaseReservation() {
        const response = await fetch(this.cancelReservationUrl, {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': this.csrfToken,
            },
            credentials: 'same-origin',
            body: JSON.stringify({ reservation_token: this.reservationToken }),
        });
        if (!response.ok) {
            throw new Error(`Reservasi nomor receiving gagal ditutup (${response.status}).`);
        }
    },

    async close() {
        if (this.reservationLoading) {
            this.formError = 'Tunggu nomor receiving selesai disiapkan sebelum menutup formulir.';
            return;
        }

        if (this.mode === 'create' && this.reservationToken) {
            try {
                await this.releaseReservation();
            } catch (error) {
                console.error(error);
                this.formError = error instanceof Error
                    ? error.message
                    : 'Reservasi nomor receiving gagal ditutup.';
                return;
            }
        }

        this.isOpen = false;
        this.formError = '';
        this.receivingNo = '';
        this.reservationToken = '';
        this.closeSuggestions();
    },

    async searchOptions(type, query) {
        const cleanedQuery = query.trim();
        if (type === 'items') {
            this.itemId = '';
            this.selectedItem = null;
        } else {
            this.fabric = '';
            this.color = '';
        }

        this.searchController?.abort();
        this.searchSequence++;
        const sequence = this.searchSequence;
        this.suggestionType = type;
        this.suggestionsOpen = true;
        this.suggestions = [];
        this.searchStatus = cleanedQuery ? 'loading' : 'idle';
        if (!cleanedQuery) {
            return;
        }

        const controller = new AbortController();
        this.searchController = controller;
        const params = new URLSearchParams({ q: cleanedQuery });
        if (type === 'items') {
            params.set('type', 'items');
        }

        try {
            const response = await fetch(`${this.searchUrl}?${params.toString()}`, {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
                signal: controller.signal,
            });
            if (!response.ok) {
                throw new Error(`Pencarian Item Master gagal (${response.status}).`);
            }
            const results = await response.json();
            if (sequence !== this.searchSequence) {
                return;
            }
            this.suggestions = results;
            this.searchStatus = results.length ? 'results' : 'empty';
        } catch (error) {
            if (error.name === 'AbortError' || sequence !== this.searchSequence) {
                return;
            }
            console.error(error);
            this.searchStatus = 'error';
        }
    },

    selectItem(item) {
        this.selectedItem = window.fabricReceivingNormalizeItem(item);
        this.itemId = this.selectedItem.id_barang;
        this.itemSearch = this.selectedItem.label;
        this.closeSuggestions();
    },

    selectFabric(item) {
        this.fabricCode = item.fabric_code ?? '';
        this.fabric = item.fabric ?? '';
        this.color = item.color ?? '';
        this.closeSuggestions();
    },

    closeSuggestions() {
        this.searchController?.abort();
        this.searchController = null;
        this.suggestionsOpen = false;
        this.suggestions = [];
        this.suggestionType = '';
        this.searchStatus = 'idle';
    },

    validateBeforeSubmit(event) {
        const form = event.currentTarget;
        const invalidField = [...form.elements].find((field) => (
            !field.disabled
            && typeof field.value === 'string'
            && (field.value.includes('|') || /[\r\n]/.test(field.value))
        ));
        if (invalidField) {
            event.preventDefault();
            this.formError = 'Karakter | tidak diperbolehkan karena dipakai sebagai pemisah QR';
            invalidField.focus();
            return;
        }
        if (this.status === 'plan' && !this.itemId) {
            event.preventDefault();
            this.formError = 'Pilih item dari Item Master terlebih dahulu.';
            document.getElementById('fabric-receiving-item-search')?.focus();
            return;
        }
        if (this.status === 'common' && (!this.fabricCode || !this.fabric || !this.color)) {
            event.preventDefault();
            this.formError = 'Pilih fabric dari Item Master terlebih dahulu.';
            document.getElementById('fabric-receiving-fabric-search')?.focus();
            return;
        }
        this.formError = '';
    },
});

window.fabricReceivingNormalizeItem = (item) => {
    const normalized = {
        ...item,
        id_barang: String(item.id_barang ?? item.item_id ?? ''),
        foam_type: item.foam_type ?? item.foam ?? '',
        size_foam: item.size_foam ?? item.foam_width ?? '',
        scrim: item.scrim ?? item.scrim_code ?? '',
    };
    normalized.label = item.label || [normalized.id_barang, item.customer, item.model]
        .filter((value) => value !== null && String(value).trim() !== '')
        .join(' · ');
    return normalized;
};
