<div x-data="joinWipHistory" x-init="init()" x-cloak>
    <template x-teleport="body">
        <div id="join-wip-history-modal" class="rw-overlay" x-show="open" role="dialog" aria-modal="true"
            aria-labelledby="join-wip-history-title" @click.self="close()">
            <section class="rw-modal" @click.stop>
                <header class="rw-head">
                    <div class="rw-title">
                        <div class="rw-icon" aria-hidden="true">
                            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                stroke-width="2" stroke-linecap="round">
                                <path d="M3 12a9 9 0 1 0 3-6.7M3 4v5h5M12 8v4l3 2"></path>
                            </svg>
                        </div>
                        <div>
                            <div class="rw-title-line">
                                <h2 id="join-wip-history-title">Riwayat Join WIP</h2>
                                <span class="rw-code" x-text="titleWipCode"></span>
                            </div>
                            <div class="rw-muted" x-text="scheduleCaption"></div>
                        </div>
                    </div>
                    <button type="button" class="rw-close" aria-label="Tutup riwayat" @click="close()">×</button>
                </header>

                <div class="rw-summary">
                    <div class="rw-stats">
                        <div class="rw-stat"><span>Total pemakaian</span><strong x-text="`${formatNumber(totals().use)} m`"></strong></div>
                        <div class="rw-stat"><span class="rw-ok">Hasil OK</span><div class="rw-stat-line"><strong class="rw-ok" x-text="`${formatNumber(totals().ok)} m`"></strong><b class="rw-ok" x-text="okRate()"></b></div></div>
                        <div class="rw-stat"><span class="rw-ng">Total NG</span><strong class="rw-ng" x-text="`${formatNumber(totals().ng)} m`"></strong></div>
                        <div class="rw-stat"><span class="rw-dofu">Dofu</span><strong class="rw-dofu" x-text="`${formatNumber(totals().dofu)} m`"></strong></div>
                    </div>
                    <div class="rw-composition" role="img" aria-label="Komposisi total OK, NG, dan Dofu">
                        <span class="rw-comp-ok" :style="compositionStyle(totals().ok)"></span>
                        <span class="rw-comp-ng" x-show="totals().ng > 0" :style="compositionStyle(totals().ng)"
                            :class="{ 'rw-comp-min': totals().ng > 0 }"></span>
                        <span class="rw-comp-dofu" x-show="totals().dofu > 0" :style="compositionStyle(totals().dofu)"
                            :class="{ 'rw-comp-min': totals().dofu > 0 }"></span>
                    </div>
                </div>

                <div class="rw-toolbar" x-show="!editingId">
                    <div class="rw-tabs" role="group" aria-label="Filter riwayat">
                        <button type="button" :class="{ 'is-active': filter === 'all' }" :aria-pressed="filter === 'all'"
                            @click="filter = 'all'">Semua (<span x-text="count('all')"></span>)</button>
                        <button type="button" :class="{ 'is-active': filter === 'ng' }" :aria-pressed="filter === 'ng'"
                            @click="filter = 'ng'">Ada NG (<span x-text="count('ng')"></span>)</button>
                        <button type="button" :class="{ 'is-active': filter === 'clean' }" :aria-pressed="filter === 'clean'"
                            @click="filter = 'clean'">Tanpa NG (<span x-text="count('clean')"></span>)</button>
                    </div>
                    <div>Klik baris untuk melihat detail</div>
                </div>

                <div class="rw-success" role="status" x-show="saved" x-text="saved"></div>
                <div class="rw-error rw-error-alert" role="alert" x-show="loadError" x-text="loadError"></div>
                <div class="rw-list" :class="{ 'is-editing': editingId }">
                    <div class="rw-empty" x-show="loading">Memuat riwayat...</div>
                    <div class="rw-empty" x-show="!loading && loadError && entries.length === 0" x-text="loadError"></div>
                    <div class="rw-empty" x-show="!loading && !loadError && filteredEntries().length === 0">
                        Tidak ada riwayat untuk filter ini.
                    </div>

                    <template x-for="entry in filteredEntries()" :key="entry.id">
                        <article class="rw-item" :class="{ 'is-open': activeId === Number(entry.id) }"
                            x-show="!editingId || editingId === Number(entry.id)">
                            <button type="button" class="rw-row" :aria-expanded="activeId === Number(entry.id)"
                                @click="if (!editingId) { activeId = activeId === Number(entry.id) ? null : Number(entry.id); confirmId = null; }">
                                <span>
                                    <b class="rw-time" x-text="timePart(entry)"></b>
                                    <span class="rw-muted" x-text="datePart(entry)"></span>
                                    <span class="rw-pill is-info" x-show="entry.edited_at">Diedit</span>
                                </span>
                                <span class="rw-user">
                                    <span class="rw-avatar" x-text="initials(entry.user)"></span>
                                    <span class="rw-user-text">
                                        <span class="rw-user-name" x-text="entry.user || '-'"></span>
                                        <span class="rw-muted" x-text="entryRollLabel(entry)"></span>
                                    </span>
                                </span>
                                <span><span class="rw-muted">Pemakaian</span><b class="rw-value" x-text="formatMeter(use(entry))"></b></span>
                                <span><span class="rw-muted">OK</span><b class="rw-value rw-ok" x-text="formatMeter(entry.good_meter)"></b></span>
                                <span><span class="rw-muted">NG</span><span class="rw-pill"
                                    :class="ng(entry) > 0 ? 'is-ng' : ''"
                                    x-text="ng(entry) > 0 ? `${formatNumber(ng(entry))} m` : 'Tanpa NG'"></span></span>
                                <span><span class="rw-muted">Dofu</span><b class="rw-value rw-dofu" x-text="formatMeter(entry.dofu_meter)"></b></span>
                                <span class="rw-chevron" aria-hidden="true">
                                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                        stroke-width="2" stroke-linecap="round"><path d="m6 9 6 6 6-6"></path></svg>
                                </span>
                            </button>

                            <template x-if="activeId === Number(entry.id) && editingId !== Number(entry.id)">
                                <div class="rw-detail">
                                    <dl class="rw-identity">
                                        <div><dt>ID Barang</dt><dd x-text="entry.product_snapshot?.id_barang || '—'"></dd></div>
                                        <div><dt>WIP Plan</dt><dd x-text="entry.product_snapshot?.wip_code || entry.plan_wip_code || '—'"></dd></div>
                                        <div>
                                            <dt>WIP Actual</dt>
                                            <dd>
                                                <span x-text="entry.wip_code || '—'"></span>
                                                <span class="rw-muted" x-show="!entry.is_substitute">✓ sesuai plan</span>
                                                <span class="rw-pill is-info" x-show="entry.is_substitute"
                                                    x-text="`Pengganti · ${entry.reason_label || 'WIP pengganti'}`"></span>
                                            </dd>
                                        </div>
                                        <div><dt>Fabric Code</dt><dd x-text="entry.product_snapshot?.fabric_code || '—'"></dd></div>
                                        <div><dt>Foam Code</dt><dd x-text="entry.product_snapshot?.foam_code || '—'"></dd></div>
                                    </dl>
                                    <div class="rw-panels">
                                        <section class="rw-panel">
                                            <h3>Rincian NG</h3>
                                            <template x-for="defect in groupedDefects(entry)" :key="defect.name">
                                                <div>
                                                    <div class="rw-defect-line">
                                                        <span x-text="defect.name"></span>
                                                        <b class="rw-ng rw-defect-value"
                                                            x-text="`${formatMeter(defect.meter)} · ${defectShare(defect, entry)}`"></b>
                                                    </div>
                                                    <div class="rw-bar"><span :style="{ width: defectWidth(defect, entry) }"></span></div>
                                                </div>
                                            </template>
                                            <div class="rw-clean" x-show="ng(entry) === 0">✓ Tidak ada NG pada input ini</div>
                                            <button type="button" class="rw-btn is-primary rw-bottom" x-show="canEdit"
                                                @click="startEdit(entry)">Edit data ini</button>
                                        </section>
                                        <section class="rw-panel">
                                            <h3>Roll WIP yang dipakai</h3>
                                            <template x-for="(roll, index) in entry.rolls || []" :key="`${entry.id}-${index}`">
                                                <div class="rw-roll">
                                                    <span>
                                                        <b class="rw-roll-main" x-text="roll.label"></b>
                                                        <span class="rw-muted" x-text="formatMeter(roll.meter)"></span>
                                                    </span>
                                                    <span class="rw-pill is-warn" x-show="roll.automatic">Stok otomatis</span>
                                                </div>
                                            </template>
                                            <div class="rw-roll" x-show="!entry.rolls || entry.rolls.length === 0">
                                                <span class="rw-muted">Otomatis (FIFO)</span>
                                            </div>
                                            <div>
                                                <span class="rw-muted">Catatan</span>
                                                <div class="rw-note-text" x-text="entry.note || 'Tidak ada catatan'"></div>
                                            </div>
                                            <div class="rw-confirm" role="alert" x-show="confirmId === Number(entry.id)">
                                                <div x-text="`Hapus input ${timePart(entry)}? Pemakaian ${formatMeter(use(entry))} akan dibatalkan.`"></div>
                                                <div>
                                                    <button type="button" class="rw-btn" @click="confirmId = null">Batal</button>
                                                    <button type="button" class="rw-btn is-danger" :disabled="saving"
                                                        @click="remove(entry)">Ya, hapus</button>
                                                </div>
                                            </div>
                                            <button type="button" class="rw-btn is-danger-line rw-bottom" x-show="canDelete && confirmId !== Number(entry.id)"
                                                @click="confirmId = Number(entry.id)">Hapus riwayat ini</button>
                                        </section>
                                    </div>
                                </div>
                            </template>

                            <template x-if="editingId === Number(entry.id) && draft">
                                <div class="rw-detail">
                                    <div class="rw-note" x-show="draft.unassignedRollWarning">
                                        Defect lama belum memiliki alokasi roll; saat disimpan akan ditautkan ke Roll 1.
                                    </div>
                                    <div class="rw-note" x-show="draft.allocationWarning">
                                        Alokasi OK/Dofu lama tidak sama dengan total entry; angka per roll disesuaikan agar total tetap sama.
                                    </div>
                                    <template x-for="roll in draft.rolls" :key="roll.entry_roll_id || `new-${roll.roll_no}`">
                                        <section class="rw-editor-roll">
                                            <h4 x-text="`Roll ${roll.roll_no}`"></h4>
                                            <div class="rw-totals">
                                                <div class="rw-total is-ok">
                                                    <label>Hasil OK (meter)</label>
                                                    <div class="rw-stepper">
                                                        <button type="button" class="rw-square" aria-label="Kurangi Hasil OK" @click="adjust(roll, 'ok', -1)">−</button>
                                                        <input class="rw-input" type="number" min="0" step="1" x-model.number="roll.ok" @input="setMeter(roll, 'ok')">
                                                        <button type="button" class="rw-square" aria-label="Tambah Hasil OK" @click="adjust(roll, 'ok', 1)">+</button>
                                                    </div>
                                                </div>
                                                <div class="rw-total is-ng">
                                                    <span>NG (total rincian defect)</span>
                                                    <strong x-text="`${formatNumber(draftRollNg(roll))} m`"></strong>
                                                </div>
                                                <div class="rw-total is-dofu">
                                                    <label>Dofu (meter)</label>
                                                    <div class="rw-stepper">
                                                        <button type="button" class="rw-square" aria-label="Kurangi Dofu" @click="adjust(roll, 'dofu', -1)">−</button>
                                                        <input class="rw-input" type="number" min="0" step="1" x-model.number="roll.dofu" @input="setMeter(roll, 'dofu')">
                                                        <button type="button" class="rw-square" aria-label="Tambah Dofu" @click="adjust(roll, 'dofu', 1)">+</button>
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="rw-defects">
                                                <div class="rw-defect" :class="{ 'is-filled': roll.fields.curl > 0 }">
                                                    <label>Curl</label><div class="rw-stepper"><button type="button" class="rw-square" aria-label="Kurangi Curl" @click="adjust(roll.fields, 'curl', -1)">−</button><input class="rw-input" type="number" min="0" step="1" aria-label="Meter Curl" x-model.number="roll.fields.curl" @input="setMeter(roll.fields, 'curl')"><button type="button" class="rw-square" aria-label="Tambah Curl" @click="adjust(roll.fields, 'curl', 1)">+</button></div>
                                                </div>
                                                <div class="rw-defect" :class="{ 'is-filled': roll.fields.deform > 0 }">
                                                    <label>Deform</label><div class="rw-stepper"><button type="button" class="rw-square" aria-label="Kurangi Deform" @click="adjust(roll.fields, 'deform', -1)">−</button><input class="rw-input" type="number" min="0" step="1" aria-label="Meter Deform" x-model.number="roll.fields.deform" @input="setMeter(roll.fields, 'deform')"><button type="button" class="rw-square" aria-label="Tambah Deform" @click="adjust(roll.fields, 'deform', 1)">+</button></div>
                                                </div>
                                                <div class="rw-defect" :class="{ 'is-filled': roll.fields.dirty > 0 }">
                                                    <label>Dirty</label><div class="rw-stepper"><button type="button" class="rw-square" aria-label="Kurangi Dirty" @click="adjust(roll.fields, 'dirty', -1)">−</button><input class="rw-input" type="number" min="0" step="1" aria-label="Meter Dirty" x-model.number="roll.fields.dirty" @input="setMeter(roll.fields, 'dirty')"><button type="button" class="rw-square" aria-label="Tambah Dirty" @click="adjust(roll.fields, 'dirty', 1)">+</button></div>
                                                </div>
                                                <div class="rw-defect" :class="{ 'is-filled': roll.fields.miss_process > 0 }">
                                                    <label>Miss process</label><div class="rw-stepper"><button type="button" class="rw-square" aria-label="Kurangi Miss process" @click="adjust(roll.fields, 'miss_process', -1)">−</button><input class="rw-input" type="number" min="0" step="1" aria-label="Meter Miss process" x-model.number="roll.fields.miss_process" @input="setMeter(roll.fields, 'miss_process')"><button type="button" class="rw-square" aria-label="Tambah Miss process" @click="adjust(roll.fields, 'miss_process', 1)">+</button></div>
                                                </div>
                                                <div class="rw-defect" :class="{ 'is-filled': roll.fields.no_bonding > 0 }">
                                                    <label>No bonding</label><div class="rw-stepper"><button type="button" class="rw-square" aria-label="Kurangi No bonding" @click="adjust(roll.fields, 'no_bonding', -1)">−</button><input class="rw-input" type="number" min="0" step="1" aria-label="Meter No bonding" x-model.number="roll.fields.no_bonding" @input="setMeter(roll.fields, 'no_bonding')"><button type="button" class="rw-square" aria-label="Tambah No bonding" @click="adjust(roll.fields, 'no_bonding', 1)">+</button></div>
                                                </div>
                                                <div class="rw-defect" :class="{ 'is-filled': roll.fields.orange_skin > 0 }">
                                                    <label>Orange skin</label><div class="rw-stepper"><button type="button" class="rw-square" aria-label="Kurangi Orange skin" @click="adjust(roll.fields, 'orange_skin', -1)">−</button><input class="rw-input" type="number" min="0" step="1" aria-label="Meter Orange skin" x-model.number="roll.fields.orange_skin" @input="setMeter(roll.fields, 'orange_skin')"><button type="button" class="rw-square" aria-label="Tambah Orange skin" @click="adjust(roll.fields, 'orange_skin', 1)">+</button></div>
                                                </div>
                                                <div class="rw-defect" :class="{ 'is-filled': roll.fields.foam_bantat > 0 }">
                                                    <label>Foam bantat</label><div class="rw-stepper"><button type="button" class="rw-square" aria-label="Kurangi Foam bantat" @click="adjust(roll.fields, 'foam_bantat', -1)">−</button><input class="rw-input" type="number" min="0" step="1" aria-label="Meter Foam bantat" x-model.number="roll.fields.foam_bantat" @input="setMeter(roll.fields, 'foam_bantat')"><button type="button" class="rw-square" aria-label="Tambah Foam bantat" @click="adjust(roll.fields, 'foam_bantat', 1)">+</button></div>
                                                </div>
                                                <div class="rw-defect" :class="{ 'is-filled': roll.fields.wrinkle_fishbone > 0 }">
                                                    <label>Wrinkle/fishbone</label><div class="rw-stepper"><button type="button" class="rw-square" aria-label="Kurangi Wrinkle/fishbone" @click="adjust(roll.fields, 'wrinkle_fishbone', -1)">−</button><input class="rw-input" type="number" min="0" step="1" aria-label="Meter Wrinkle/fishbone" x-model.number="roll.fields.wrinkle_fishbone" @input="setMeter(roll.fields, 'wrinkle_fishbone')"><button type="button" class="rw-square" aria-label="Tambah Wrinkle/fishbone" @click="adjust(roll.fields, 'wrinkle_fishbone', 1)">+</button></div>
                                                </div>
                                                <div class="rw-defect" :class="{ 'is-filled': roll.fields.pin_hole > 0 }">
                                                    <label>Pin hole</label><div class="rw-stepper"><button type="button" class="rw-square" aria-label="Kurangi Pin hole" @click="adjust(roll.fields, 'pin_hole', -1)">−</button><input class="rw-input" type="number" min="0" step="1" aria-label="Meter Pin hole" x-model.number="roll.fields.pin_hole" @input="setMeter(roll.fields, 'pin_hole')"><button type="button" class="rw-square" aria-label="Tambah Pin hole" @click="adjust(roll.fields, 'pin_hole', 1)">+</button></div>
                                                </div>
                                                <div class="rw-defect" :class="{ 'is-filled': roll.fields.galer > 0 }">
                                                    <label>Galer</label><div class="rw-stepper"><button type="button" class="rw-square" aria-label="Kurangi Galer" @click="adjust(roll.fields, 'galer', -1)">−</button><input class="rw-input" type="number" min="0" step="1" aria-label="Meter Galer" x-model.number="roll.fields.galer" @input="setMeter(roll.fields, 'galer')"><button type="button" class="rw-square" aria-label="Tambah Galer" @click="adjust(roll.fields, 'galer', 1)">+</button></div>
                                                </div>
                                                <div class="rw-defect" :class="{ 'is-filled': roll.fields.not_center > 0 }">
                                                    <label>Not center</label><div class="rw-stepper"><button type="button" class="rw-square" aria-label="Kurangi Not center" @click="adjust(roll.fields, 'not_center', -1)">−</button><input class="rw-input" type="number" min="0" step="1" aria-label="Meter Not center" x-model.number="roll.fields.not_center" @input="setMeter(roll.fields, 'not_center')"><button type="button" class="rw-square" aria-label="Tambah Not center" @click="adjust(roll.fields, 'not_center', 1)">+</button></div>
                                                </div>
                                                <div class="rw-defect" :class="{ 'is-filled': roll.fields.dimensi > 0 }">
                                                    <label>Dimensi</label><div class="rw-stepper"><button type="button" class="rw-square" aria-label="Kurangi Dimensi" @click="adjust(roll.fields, 'dimensi', -1)">−</button><input class="rw-input" type="number" min="0" step="1" aria-label="Meter Dimensi" x-model.number="roll.fields.dimensi" @input="setMeter(roll.fields, 'dimensi')"><button type="button" class="rw-square" aria-label="Tambah Dimensi" @click="adjust(roll.fields, 'dimensi', 1)">+</button></div>
                                                </div>
                                            </div>
                                            <template x-for="(defect, index) in roll.extras" :key="`${roll.roll_no}-${defect.defect_type_id || defect.name}-${index}`">
                                                <div class="rw-other">
                                                    <span class="rw-other-name" x-text="defect.name"></span>
                                                    <input class="rw-input rw-other-meter" type="number" min="0" step="1" :aria-label="`Meter ${defect.name}`"
                                                        x-model.number="defect.meter" @input="setMeter(defect, 'meter')">
                                                    <button type="button" class="rw-btn is-danger-line" aria-label="Hapus jenis defect"
                                                        @click="removeOther(roll, index)">Hapus</button>
                                                </div>
                                            </template>
                                            <div class="rw-other">
                                                <label :for="`join-wip-other-${entry.id}-${roll.roll_no}`">Jenis lain</label>
                                                <input class="rw-input rw-other-name-input" type="text" placeholder="Nama defect"
                                                    :id="`join-wip-other-${entry.id}-${roll.roll_no}`" x-model="roll.newOther">
                                                <button type="button" class="rw-btn is-link" @click="addOther(roll)">+ Tambah</button>
                                            </div>
                                        </section>
                                    </template>
                                    <div class="rw-editfoot rw-bottom">
                                        <div>
                                            <div>Pemakaian <span class="rw-muted" x-text="`${formatNumber(oldUse())} m`"></span>
                                                → <b class="rw-new" x-text="`${formatNumber(draftUse())} m`"></b>
                                                <span class="rw-pill" :class="diffClass()" x-text="diffLabel()"></span>
                                            </div>
                                            <div class="rw-muted" x-text="stockMessage()"></div>
                                        </div>
                                        <div class="rw-error" role="alert" x-show="loadError" x-text="loadError"></div>
                                        <button type="button" class="rw-btn" :disabled="saving" @click="cancelEdit()">Batal</button>
                                        <button type="button" class="rw-btn is-primary" :disabled="saving" @click="save()"
                                            x-text="saving ? 'Menyimpan...' : 'Simpan perubahan'"></button>
                                    </div>
                                </div>
                            </template>
                        </article>
                    </template>
                </div>
            </section>
        </div>
    </template>
</div>
