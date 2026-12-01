const DEFECT_FIELDS = [
    { key: 'curl', label: 'Curl', master: 'curl' },
    { key: 'deform', label: 'Deform', master: 'deform' },
    { key: 'dirty', label: 'Dirty', master: 'dirty' },
    { key: 'miss_process', label: 'Miss process', master: 'miss process' },
    { key: 'no_bonding', label: 'No bonding', master: 'no bonding' },
    { key: 'orange_skin', label: 'Orange skin', master: 'orange skin' },
    { key: 'foam_bantat', label: 'Foam bantat', master: 'foam bantat' },
    { key: 'wrinkle_fishbone', label: 'Wrinkle/fishbone', master: 'wrinkle/fishbone' },
    { key: 'pin_hole', label: 'Pin hole', master: 'pin hole' },
    { key: 'galer', label: 'Galer', master: 'galer' },
    { key: 'not_center', label: 'Not center', master: 'not center' },
    { key: 'dimensi', label: 'Dimensi', master: 'dimensi' },
];

const normalize = (value) => String(value ?? '').trim().toLocaleLowerCase('id-ID');
const wholeMeter = (value) => Math.max(0, Math.floor(Number(value) || 0));
const safeUuid = () => window.crypto?.randomUUID?.()
    || `${Date.now()}-${Math.random().toString(16).slice(2)}-${Math.random().toString(16).slice(2)}`;

export const joinWipHistory = () => ({
    open: false,
    loading: false,
    saving: false,
    row: null,
    schedule: null,
    canEdit: false,
    canDelete: false,
    entries: [],
    defectTypes: [],
    activeId: null,
    filter: 'all',
    editingId: null,
    confirmId: null,
    draft: null,
    saved: '',
    loadError: '',
    init() {
        window.addEventListener('join-wip-history:open', (event) => {
            this.openHistory(event.detail);
        });
        window.addEventListener('join-wip-history:close', () => this.close());
        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && this.open) {
                this.close();
            }
        });
    },
    async openHistory(detail) {
        this.open = true;
        document.body.classList.add('overflow-hidden');
        this.row = detail.row;
        this.schedule = detail.schedule;
        this.canEdit = Boolean(detail.canEdit);
        this.canDelete = Boolean(detail.canDelete);
        this.entries = [];
        this.activeId = null;
        this.editingId = null;
        this.confirmId = null;
        this.filter = 'all';
        this.saved = '';
        this.loadError = '';
        await this.load();
    },
    async load(keepActive = false) {
        if (!this.row) return;
        const previousId = keepActive ? this.activeId : null;
        this.loading = true;
        this.loadError = '';
        try {
            const config = window.joinWipPageConfig;
            const url = config.historyUrl.replace('__ID__', encodeURIComponent(this.row.entry_row_id));
            const result = await this.request(url);
            this.defectTypes = result.defect_types || [];
            this.entries = [...(result.entries || [])]
                .filter((entry) => !entry.canceled_at)
                .sort((left, right) => Number(right.id) - Number(left.id));
            this.activeId = this.entries.some((entry) => Number(entry.id) === Number(previousId))
                ? Number(previousId)
                : (this.entries[0] ? Number(this.entries[0].id) : null);
            this.confirmId = null;
        } catch (error) {
            this.loadError = error.message;
        } finally {
            this.loading = false;
        }
    },
    async request(url, method = 'GET', body = null) {
        const config = window.joinWipPageConfig;
        const response = await fetch(url, {
            method,
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': config.csrfToken,
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: body === null ? undefined : JSON.stringify(body),
        });
        let payload = {};
        try {
            payload = await response.json();
        } catch (error) {
            if (response.ok) throw error;
        }
        if (!response.ok) {
            const validationMessage = Object.values(payload.errors || {}).flat()[0];
            throw new Error(validationMessage || payload.message || `Permintaan gagal (${response.status}).`);
        }
        return payload;
    },
    close() {
        this.open = false;
        this.editingId = null;
        this.draft = null;
        this.confirmId = null;
        if (!document.querySelector('#join-wip-actual-modal:not(.hidden)')) {
            document.body.classList.remove('overflow-hidden');
        }
    },
    get titleWipCode() {
        return this.row?.wip_code || '';
    },
    get scheduleCaption() {
        const dateValue = this.schedule?.schedule?.date || this.row?.tanggal || '';
        const shift = this.schedule?.schedule?.shift || this.row?.shift || '';
        let date = dateValue;
        if (/^\d{4}-\d{2}-\d{2}$/.test(dateValue)) {
            date = new Date(`${dateValue}T00:00:00`).toLocaleDateString('id-ID', {
                weekday: 'long',
                day: '2-digit',
                month: 'long',
                year: 'numeric',
            });
        }
        return [date, shift].filter(Boolean).join(' · ');
    },
    activeEntries() {
        return this.entries.filter((entry) => !entry.canceled_at);
    },
    filteredEntries() {
        return this.activeEntries().filter((entry) => {
            const hasNg = this.ng(entry) > 0;
            return this.filter === 'all' || (this.filter === 'ng' ? hasNg : !hasNg);
        });
    },
    count(filter) {
        return this.activeEntries().filter((entry) => {
            const hasNg = this.ng(entry) > 0;
            return filter === 'all' || (filter === 'ng' ? hasNg : !hasNg);
        }).length;
    },
    ng(entry) {
        return (entry.defects || []).reduce((total, defect) => total + Number(defect.meter || 0), 0);
    },
    use(entry) {
        return Number(entry.actual_meter || 0);
    },
    totals() {
        const active = this.activeEntries();
        return active.reduce((totals, entry) => ({
            use: totals.use + this.use(entry),
            ok: totals.ok + Number(entry.good_meter || 0),
            ng: totals.ng + this.ng(entry),
            dofu: totals.dofu + Number(entry.dofu_meter || 0),
        }), { use: 0, ok: 0, ng: 0, dofu: 0 });
    },
    okRate() {
        const totals = this.totals();
        return totals.use > 0 ? `${this.formatNumber((totals.ok / totals.use) * 100, 1)}%` : '0,0%';
    },
    formatNumber(value, digits = 0) {
        return Number(value || 0).toLocaleString('id-ID', {
            minimumFractionDigits: 0,
            maximumFractionDigits: digits,
        });
    },
    formatMeter(value) {
        return `${this.formatNumber(value, 2)} m`;
    },
    datePart(entry) {
        return String(entry.created_at || '').split(' ')[0] || '';
    },
    timePart(entry) {
        return String(entry.created_at || '').split(' ')[1] || '';
    },
    initials(name) {
        return String(name || '-').split(/\s+/).filter(Boolean).slice(0, 2).map((part) => part[0]).join('').toUpperCase();
    },
    entryRollLabel(entry) {
        const rolls = entry.entry_rolls || [];
        if (rolls.length === 0) return 'Roll 1';
        return rolls.map((roll) => `Roll ${roll.roll_no}`).join(', ');
    },
    groupedDefects(entry) {
        const grouped = new Map();
        for (const defect of entry.defects || []) {
            const key = normalize(defect.name);
            if (!key) continue;
            const current = grouped.get(key) || { name: defect.name, meter: 0 };
            current.meter += Number(defect.meter || 0);
            grouped.set(key, current);
        }
        return [...grouped.values()];
    },
    defectWidth(defect, entry) {
        const total = this.ng(entry);
        return `${total > 0 ? Math.min((Number(defect.meter) / total) * 100, 100) : 0}%`;
    },
    defectShare(defect, entry) {
        return this.use(entry) > 0
            ? `${this.formatNumber((Number(defect.meter) / this.use(entry)) * 100, 1)}%`
            : '0,0%';
    },
    defectTypeId(name) {
        const type = this.defectTypes.find((item) => normalize(item.name) === normalize(name));
        return type ? Number(type.id) : null;
    },
    rollDefects(entry, rollId) {
        return (entry.defects || []).filter((defect) => Number(defect.entry_roll_id || 0) === Number(rollId || 0));
    },
    buildDefectDraft(entry, sourceDefects) {
        const fields = Object.fromEntries(DEFECT_FIELDS.map((field) => [field.key, 0]));
        const extrasByKey = new Map();
        for (const defect of sourceDefects) {
            const masterName = defect.defect_type_id
                ? this.defectTypes.find((item) => Number(item.id) === Number(defect.defect_type_id))?.name
                : null;
            const standard = masterName
                ? DEFECT_FIELDS.find((field) => normalize(field.master) === normalize(masterName))
                : null;
            if (standard) {
                fields[standard.key] += wholeMeter(defect.meter);
                continue;
            }
            const key = defect.defect_type_id ? `type:${defect.defect_type_id}` : `other:${normalize(defect.defect_name_other)}`;
            const current = extrasByKey.get(key);
            if (current) {
                current.meter += wholeMeter(defect.meter);
            } else {
                extrasByKey.set(key, {
                    defect_type_id: defect.defect_type_id ? Number(defect.defect_type_id) : null,
                    defect_name_other: defect.defect_name_other || '',
                    name: masterName || defect.defect_name_other || defect.name || 'Jenis tidak tersedia',
                    meter: wholeMeter(defect.meter),
                });
            }
        }
        return { fields, extras: [...extrasByKey.values()], newOther: '' };
    },
    distributeTotal(rolls, property, target) {
        const targetValue = wholeMeter(target);
        const current = rolls.reduce((sum, roll) => sum + wholeMeter(roll[property]), 0);
        if (rolls.length === 0 || current === targetValue) return false;
        let left = targetValue;
        const weights = rolls.map((roll) => wholeMeter(roll[property]));
        const weightTotal = weights.reduce((sum, value) => sum + value, 0);
        rolls.forEach((roll, index) => {
            const value = index === rolls.length - 1
                ? left
                : (weightTotal > 0 ? Math.floor((targetValue * weights[index]) / weightTotal) : Math.floor(targetValue / rolls.length));
            roll[property] = value;
            left -= value;
        });
        return true;
    },
    startEdit(entry) {
        const entryRolls = [...(entry.entry_rolls || [])].sort((a, b) => Number(a.roll_no) - Number(b.roll_no));
        const sourceRolls = entryRolls.length > 0
            ? entryRolls
            : [{ id: null, roll_no: 1, ok_meter: entry.good_meter, dofu_meter: entry.dofu_meter }];
        const rolls = sourceRolls.map((roll) => ({
            entry_roll_id: roll.id ? Number(roll.id) : null,
            roll_no: Number(roll.roll_no || 1),
            ok: wholeMeter(roll.ok_meter),
            dofu: wholeMeter(roll.dofu_meter),
            ...this.buildDefectDraft(entry, roll.id ? this.rollDefects(entry, roll.id) : []),
        }));
        const unassigned = (entry.defects || []).filter((defect) => !defect.entry_roll_id);
        if (unassigned.length > 0) {
            const first = rolls[0];
            const legacyDraft = this.buildDefectDraft(entry, unassigned);
            for (const field of DEFECT_FIELDS) {
                first.fields[field.key] += legacyDraft.fields[field.key];
            }
            first.extras.push(...legacyDraft.extras);
        }
        const okAllocationChanged = this.distributeTotal(rolls, 'ok', entry.good_meter);
        const dofuAllocationChanged = this.distributeTotal(rolls, 'dofu', entry.dofu_meter);
        const allocationWarning = okAllocationChanged || dofuAllocationChanged;
        this.draft = {
            entry_id: Number(entry.id),
            updated_at: entry.updated_at,
            request_id: safeUuid(),
            rolls,
            unassignedRollWarning: unassigned.length > 0,
            unassigned: this.buildDefectDraft(entry, []),
            allocationWarning,
            auto_stock_confirmed: false,
            auto_stock_lot: '',
        };
        this.editingId = Number(entry.id);
        this.confirmId = null;
        this.filter = 'all';
        this.loadError = '';
    },
    cancelEdit() {
        this.editingId = null;
        this.draft = null;
    },
    adjust(target, key, amount) {
        target[key] = wholeMeter(target[key]) + amount;
        if (target[key] < 0) target[key] = 0;
    },
    setMeter(target, key) {
        target[key] = wholeMeter(target[key]);
    },
    addOther(target) {
        const name = String(target.newOther || '').trim();
        if (!name) {
            this.loadError = 'Nama defect jenis lain wajib diisi.';
            return;
        }
        const nameKey = normalize(name);
        const standardNames = DEFECT_FIELDS.map((field) => normalize(field.label));
        const duplicate = standardNames.includes(nameKey)
            || target.extras.some((defect) => normalize(defect.name) === nameKey);
        if (duplicate) {
            this.loadError = 'Jenis defect tidak boleh duplikat.';
            return;
        }
        this.loadError = '';
        target.extras.push({
            defect_type_id: null,
            defect_name_other: name,
            name,
            meter: 1,
        });
        target.newOther = '';
    },
    removeOther(target, index) {
        target.extras.splice(index, 1);
    },
    draftNg() {
        if (!this.draft) return 0;
        const sumGroup = (group) => Object.values(group.fields).reduce((total, value) => total + wholeMeter(value), 0)
            + group.extras.reduce((total, defect) => total + wholeMeter(defect.meter), 0);
        return this.draft.rolls.reduce((total, roll) => total + sumGroup(roll), 0) + sumGroup(this.draft.unassigned);
    },
    draftRollNg(roll) {
        return Object.values(roll.fields).reduce((total, value) => total + wholeMeter(value), 0)
            + roll.extras.reduce((total, defect) => total + wholeMeter(defect.meter), 0);
    },
    draftUse() {
        if (!this.draft) return 0;
        const rollTotals = this.draft.rolls.reduce((totals, roll) => ({
            ok: totals.ok + wholeMeter(roll.ok),
            dofu: totals.dofu + wholeMeter(roll.dofu),
        }), { ok: 0, dofu: 0 });
        return rollTotals.ok + this.draftNg() + rollTotals.dofu;
    },
    oldUse() {
        return this.use(this.entries.find((entry) => Number(entry.id) === Number(this.editingId)) || {});
    },
    useDifference() {
        return this.draftUse() - this.oldUse();
    },
    stockMessage() {
        const difference = this.useDifference();
        if (difference > 0) return `Stok WIP akan berkurang lagi ${this.formatMeter(difference)}.`;
        if (difference < 0) return `${this.formatMeter(Math.abs(difference))} dikembalikan ke stok WIP.`;
        return 'Stok WIP tidak berubah.';
    },
    diffLabel() {
        const difference = this.useDifference();
        if (difference > 0) return `+${this.formatNumber(difference)} m`;
        if (difference < 0) return `−${this.formatNumber(Math.abs(difference))} m`;
        return 'tetap';
    },
    diffClass() {
        const difference = this.useDifference();
        return difference > 0 ? 'is-warn' : difference < 0 ? 'is-ok' : 'is-neutral';
    },
    defectPayload(group) {
        const defects = [];
        for (const field of DEFECT_FIELDS) {
            const meter = wholeMeter(group.fields[field.key]);
            if (meter <= 0) continue;
            const defectTypeId = this.defectTypeId(field.master);
            defects.push(defectTypeId
                ? { defect_type_id: defectTypeId, defect_name_other: null, meter }
                : { defect_type_id: null, defect_name_other: field.label, meter });
        }
        for (const defect of group.extras) {
            const meter = wholeMeter(defect.meter);
            if (meter <= 0) continue;
            defects.push({
                defect_type_id: defect.defect_type_id,
                defect_name_other: defect.defect_type_id ? null : String(defect.defect_name_other || defect.name).trim(),
                meter,
            });
        }
        return defects;
    },
    async save() {
        if (!this.draft || this.saving) return;
        if (this.draft.rolls.reduce((total, roll) => total + wholeMeter(roll.ok), 0) + this.draftNg() <= 0) {
            this.loadError = 'Isi OK atau NG terlebih dahulu.';
            return;
        }
        if (this.draft.unassigned.extras.some((defect) => wholeMeter(defect.meter) > 0 && !String(defect.defect_name_other || '').trim())) {
            this.loadError = 'Nama defect jenis lain wajib diisi.';
            return;
        }
        this.saving = true;
        this.loadError = '';
        const payload = {
            request_id: this.draft.request_id,
            updated_at: this.draft.updated_at,
            rolls: this.draft.rolls.map((roll) => ({
                entry_roll_id: roll.entry_roll_id,
                ok: wholeMeter(roll.ok),
                dofu: wholeMeter(roll.dofu),
                defects: this.defectPayload(roll),
            })),
            unassigned_defects: this.defectPayload(this.draft.unassigned),
        };
        try {
            let result = await this.saveRequest(payload);
            if (result.confirmation_required === 'auto_stock_adjustment') {
                const confirmation = await this.confirmAutoStock(result);
                if (!confirmation.confirmed) {
                    this.saving = false;
                    return;
                }
                result = await this.saveRequest({
                    ...payload,
                    auto_stock_confirmed: true,
                    auto_stock_lot: confirmation.lot,
                });
            }
            if (result.confirmation_required) {
                throw new Error(result.message || 'Penyesuaian stok otomatis tidak dapat diproses.');
            }
            this.editingId = null;
            this.draft = null;
            this.filter = 'all';
            await this.load(true);
            this.saved = `✓ Perubahan input ${this.timePart(this.entries.find((entry) => Number(entry.id) === Number(result.entry_id)) || {})} tersimpan.`;
            window.dispatchEvent(new CustomEvent('join-wip-history:updated', {
                detail: {
                    rowId: this.row.entry_row_id,
                    progress: result.progress,
                    message: result.message,
                    action: 'edit',
                },
            }));
        } catch (error) {
            this.loadError = error.message;
        } finally {
            this.saving = false;
        }
    },
    async saveRequest(payload) {
        const config = window.joinWipPageConfig;
        return this.request(config.editUrl.replace('__ID__', encodeURIComponent(this.draft.entry_id)), 'PUT', payload);
    },
    async confirmAutoStock(result) {
        const suggestedLot = String(result.auto_stock_lot || '');
        if (!window.Swal?.fire) {
            throw new Error('Konfirmasi stok otomatis tidak tersedia.');
        }
        const response = await window.Swal.fire({
            icon: 'warning',
            title: 'Tambahkan stok otomatis?',
            text: result.message,
            input: suggestedLot ? undefined : 'text',
            inputLabel: suggestedLot ? undefined : 'Lot WIP',
            inputPlaceholder: suggestedLot ? undefined : 'Masukkan lot untuk stok otomatis',
            inputValue: suggestedLot || undefined,
            inputValidator: suggestedLot ? undefined : (value) => (String(value || '').trim() ? undefined : 'Lot WIP wajib diisi.'),
            showCancelButton: true,
            confirmButtonText: 'Ya, lanjutkan',
            cancelButtonText: 'Batal',
            confirmButtonColor: '#465fff',
            cancelButtonColor: '#667085',
        });
        return {
            confirmed: response.isConfirmed,
            lot: String(response.value || suggestedLot).trim(),
        };
    },
    async remove(entry) {
        if (this.saving) return;
        this.saving = true;
        this.loadError = '';
        try {
            const config = window.joinWipPageConfig;
            const result = await this.request(config.cancelUrl.replace('__ID__', encodeURIComponent(entry.id)), 'DELETE', {});
            this.filter = 'all';
            await this.load(false);
            this.activeId = this.entries[0] ? Number(this.entries[0].id) : null;
            this.saved = result.message || 'Riwayat berhasil dihapus.';
            window.dispatchEvent(new CustomEvent('join-wip-history:updated', {
                detail: {
                    rowId: this.row.entry_row_id,
                    progress: result.progress,
                    message: result.message,
                    action: 'delete',
                },
            }));
        } catch (error) {
            this.loadError = error.message;
        } finally {
            this.saving = false;
            this.confirmId = null;
        }
    },
    compositionStyle(value) {
        return { flexGrow: Math.max(Number(value) || 0, 0) };
    },
    compositionMin(value) {
        return Number(value) > 0 ? '6px' : '0';
    },
});
