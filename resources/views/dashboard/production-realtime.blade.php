@extends('layouts.app')

@section('title', 'Dashboard Production | Flame Laminate')

@section('content')
<div id="productionRealtime" class="production-realtime">
    <header class="production-realtime-header">
        <div class="production-realtime-status">
            <span id="productionConnection" class="production-pill production-live">Realtime</span>
            <span id="productionDemoBadge" class="production-demo-badge" hidden>DEMO</span>
            <span id="productionUpdated" class="production-updated">Diperbarui --:--:--</span>
        </div>
        <div class="production-realtime-heading">
            <h1>Dashboard Production</h1>
        </div>
        <div class="production-realtime-controls">
            <div class="range-box production-date-box">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"
                    stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <rect x="3" y="5" widtdi aktual h="18" height="16" rx="3" />
                    <path d="M8 3v4M16 3v4M3 10h18" />
                </svg>
                <input id="productionDate" type="text" readonly aria-label="Tanggal produksi">
            </div>
            <span id="productionShift" class="production-pill">Shift -</span>
        </div>
    </header>

    <div id="productionDataBanner" class="production-data-banner" hidden>Data tidak ter-update</div>
    <div id="productionAlertChip" class="production-alert-chip" hidden></div>
    <div id="productionTargetBanner" class="production-target-banner" hidden>Target hari ini tercapai</div>
    <div id="productionDemoBanner" class="production-demo-banner" hidden>
        Mode demo: data simulasi, bukan data produksi
    </div>

    <main class="production-realtime-deck">
        <div id="productionSlideTrack" class="production-slide-track">
            <section id="productionOutputSlide" class="production-slide production-slide-active" data-slide="output"
                aria-hidden="false">
                <div class="kpi-row c4 production-kpis">
                    <article id="productionScheduleCard"
                        class="dash-card kpi quality-source-card quality-source-internal rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/3">
                        <p class="kpi-label">Jadwal Produksi</p>
                        <p class="kpi-num" id="productionSchedule">-</p>
                        <p class="kpi-sub">Jadwal produksi hari ini</p>
                    </article>
                    <article id="productionActualCard"
                        class="dash-card kpi quality-source-card quality-live-green rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/3">
                        <p class="kpi-label">Produksi Aktual</p>
                        <p class="kpi-num" id="productionActual">-</p>
                        <p class="kpi-sub">Aktual produksi hari ini</p>
                    </article>
                    <article id="productionDeltaCard"
                        class="dash-card kpi quality-source-card quality-live-amber rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/3">
                        <p class="kpi-label">Selisih</p>
                        <p class="kpi-num" id="productionDelta">-</p>
                        <p class="kpi-sub">Aktual dikurangi jadwal</p>
                    </article>
                    <article id="productionAchievementCard"
                        class="dash-card kpi quality-source-card quality-live-amber rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/3">
                        <p class="kpi-label">Pencapaian Produksi</p>
                        <p class="kpi-num" id="productionAchievement">-</p>
                        <div class="production-progress"><span id="productionAchievementBar"></span></div>
                    </article>
                </div>

                <div class="production-output-grid">
                    <div class="production-output-main">
                        <article
                            class="dash-card production-latest-card rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/3">
                            <div class="dash-head">
                                <h2 class="dash-title">Produksi Terkini</h2>
                                <span id="productionRecentCount" class="production-recent-count">Memuat scan...</span>
                            </div>
                            <div class="production-recent-table-wrap">
                                <table class="production-recent-table">
                                    <thead>
                                        <tr>
                                            <th scope="col">Jam</th>
                                            <th scope="col">ID Barang / Lot</th>
                                            <th scope="col">Customer</th>
                                            <th scope="col">Kain / Warna</th>
                                            <th scope="col">Aktual</th>
                                        </tr>
                                    </thead>
                                    <tbody id="productionRecentScans"></tbody>
                                </table>
                            </div>
                        </article>

                        <article
                            class="dash-card production-chart-card rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/3">
                            <div class="dash-head">
                                <div>
                                    <h2 class="dash-title">Output Produksi</h2>
                                    <p class="dash-sub">Aktual Maketory dan target per jam</p>
                                </div>
                                <div class="production-chart-tabs" role="group" aria-label="Pilih grafik produksi">
                                    <button type="button" class="production-chart-tab is-active" data-chart="0"
                                        aria-pressed="true">Per Jam</button>
                                    <button type="button" class="production-chart-tab" data-chart="1"
                                        aria-pressed="false">Area Per Jam</button>
                                </div>
                            </div>
                            <div id="productionChartError" class="production-chart-error" hidden></div>
                            <div class="production-charts-grid">
                                <section class="production-chart-panel is-active" data-chart-panel="0"
                                    aria-hidden="false">
                                    <h3>Output Per Jam</h3>
                                    <div id="productionHourlyChart"></div>
                                </section>
                                <section class="production-chart-panel" data-chart-panel="1" aria-hidden="true">
                                    <h3>Output Per Jam (Area)</h3>
                                    <div id="productionHourlyAreaChart"></div>
                                </section>
                            </div>
                        </article>
                    </div>

                    <aside class="production-side">
                        <article id="productionRunningCard"
                            class="dash-card production-running-card rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/3">
                            <div class="dash-head">
                                <h2 class="dash-title">Sedang berjalan</h2>
                                <span id="productionRunningStatus" class="production-status production-status-menunggu">
                                    Memuat...
                                </span>
                                <span id="productionRunningEstimate" class="production-estimate-tag"
                                    title="Belum ada scan hari ini" hidden>perkiraan</span>
                            </div>
                            <p id="productionRunningItem" class="production-running-item">Memuat posisi produksi...</p>
                            <div class="production-running-progress" role="progressbar"
                                aria-label="Progres item berjalan" aria-valuemin="0" aria-valuemax="100"
                                aria-valuenow="0">
                                <span id="productionRunningProgress"></span>
                            </div>
                            <span id="productionRunningLate" class="production-late-tag" hidden></span>
                            <span id="productionLastScanStale" class="production-scan-stale-tag" hidden></span>
                            <p id="productionMissedSummary" class="production-missed-summary" hidden></p>
                            <p id="productionScheduledItem" class="production-scheduled-item" hidden></p>
                            <p id="productionLineStatusCard" class="production-line-position" data-state="empty">
                                Memuat posisi produksi...
                            </p>
                        </article>
                        <article
                            class="dash-card rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/3">
                            <div class="dash-head">
                                <div>
                                    <h2 class="dash-title">Downtime</h2>
                                    <p class="dash-sub">Tanggal: <strong id="productionDowntimeDate">Memuat...</strong>
                                    </p>
                                </div>
                                <div class="production-downtime-total">
                                    <strong id="productionDowntimeTotal">0 mnt</strong>
                                    <span id="productionDowntimeCount">0 kejadian</span>
                                </div>
                            </div>
                            <p id="productionDowntimeError" class="production-chart-error" role="alert" hidden>
                                Gagal memuat data downtime.
                            </p>
                            <div class="dash-body production-downtime-body">
                                <div id="productionDowntimeFactors" class="production-downtime-factors"
                                    aria-label="Rekap downtime per faktor 4M1E"></div>
                                <div id="productionDowntimeList" class="production-downtime-list" role="list"
                                    aria-live="polite">
                                    <p class="production-downtime-state" data-downtime-loading>Memuat data downtime...
                                    </p>
                                    <p class="production-downtime-state" data-downtime-empty hidden>Belum ada downtime
                                        hari ini</p>
                                </div>
                            </div>
                        </article>
                    </aside>
                </div>
            </section>

            <section id="productionScheduleSlide" class="production-slide" data-slide="schedule" aria-hidden="true">
                <article
                    class="dash-card production-schedule-card rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/3">
                    <div class="production-schedule-head">
                        <div>
                            <h2 class="dash-title">Jadwal Produksi</h2>
                            <p id="productionScheduleDate" class="dash-sub">Memuat tanggal...</p>
                        </div>
                        <div id="productionItemCounts" class="production-item-counts">
                            <span>Selesai 0</span>
                            <span>Berjalan 0</span>
                            <span>Terlewat 0 · 0 M</span>
                            <span>Terlambat 0</span>
                            <span>Menunggu 0</span>
                        </div>
                        <span id="productionLineStatus" class="production-line-position" data-state="empty">
                            Memuat posisi produksi...
                        </span>
                    </div>
                    <div id="productionTableScroller" class="production-table-scroller">
                        <table class="production-table">
                            <colgroup>
                                <col class="production-col-number">
                                <col class="production-col-time">
                                <col class="production-col-id">
                                <col class="production-col-customer">
                                <col class="production-col-fabric">
                                <col class="production-col-color">
                                <col class="production-col-ft">
                                <col class="production-col-target">
                                <col class="production-col-actual">
                                <col class="production-col-progress">
                                <col class="production-col-status">
                            </colgroup>
                            <thead>
                                <tr>
                                    <th>No</th>
                                    <th>Jam</th>
                                    <th>No. ID</th>
                                    <th>Customer</th>
                                    <th>Fabric</th>
                                    <th>Color</th>
                                    <th>FT</th>
                                    <th>Target (M)</th>
                                    <th>Aktual (M)</th>
                                    <th>Progres</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody id="productionItemBody"></tbody>
                        </table>
                    </div>
                </article>
            </section>
        </div>
    </main>

    <nav class="production-slide-controls deck-nav" aria-label="Navigasi slide">
        <button id="productionPrev" type="button" class="nav-btn production-control-button"
            aria-label="Slide sebelumnya" title="Tampilkan slide sebelumnya">
            <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="m15 18-6-6 6-6" />
            </svg>
        </button>
        <div class="deck-tabs production-slide-tabs">
            <button type="button" class="deck-tab production-slide-tab on" data-slide="0"
                aria-controls="productionOutputSlide" aria-pressed="true" aria-label="Tampilkan slide Output Per Jam"
                title="Tampilkan grafik output per jam">
                <span class="tab-fill"></span><span class="tab-text">Output Per Jam</span>
            </button>
            <button type="button" class="deck-tab production-slide-tab" data-slide="1"
                aria-controls="productionScheduleSlide" aria-pressed="false"
                aria-label="Tampilkan slide Jadwal Produksi" title="Tampilkan tabel jadwal produksi">
                <span class="tab-fill"></span><span class="tab-text">Jadwal Produksi</span>
            </button>
        </div>
        <button id="productionNext" type="button" class="nav-btn production-control-button"
            aria-label="Slide berikutnya" title="Tampilkan slide berikutnya">
            <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="m9 18 6-6-6-6" />
            </svg>
        </button>
        <button id="productionPause" type="button" class="nav-btn production-control-button" aria-label="Jeda otomatis"
            title="Jeda perpindahan slide otomatis (spasi)" aria-pressed="false">
            <svg class="production-pause-icon" width="17" height="17" viewBox="0 0 24 24" fill="none"
                stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"
                aria-hidden="true">
                <path d="M8 5v14M16 5v14" />
            </svg>
            <svg class="production-play-icon" width="17" height="17" viewBox="0 0 24 24" fill="none"
                stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"
                hidden>
                <path d="m8 5 12 7-12 7V5Z" />
            </svg>
        </button>
        <button id="dashboardFxToggle" type="button" class="nav-btn dashboard-fx-toggle" aria-label="Mode efek: Penuh"
            title="Efek visual: Penuh. Klik untuk mengubah mode.">
            <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"
                stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M4 21v-7M4 10V3M12 21v-9M12 8V3M20 21v-5M20 12V3" />
                <path d="M2 14h4M10 8h4M18 16h4" />
            </svg>
            <span class="sr-only">Efek visual</span>
        </button>
        <button id="dashboardSoundButton" type="button" class="nav-btn dashboard-sound-button"
            aria-label="Pengaturan suara: mati" aria-expanded="false" aria-controls="dashboardSoundPopover"
            title="Buka pengaturan suara">
            <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"
                stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M11 5 6 9H3v6h3l5 4V5Z" />
                <path class="dashboard-sound-waves" d="M16 9a5 5 0 0 1 0 6M19 6a9 9 0 0 1 0 12" />
                <path class="dashboard-sound-muted" d="m16 9 5 6m0-6-5 6" hidden />
            </svg>
        </button>
        <button id="productionTv" type="button" class="nav-btn production-tv-toggle"
            title="Aktifkan Mode TV: sembunyikan menu dan tampilkan dashboard layar penuh"
            aria-label="Aktifkan Mode TV untuk tampilan layar penuh" aria-expanded="false" aria-pressed="false">
            <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"
                stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <rect x="3" y="4" width="18" height="13" rx="2" />
                <path d="M8 21h8M12 17v4" />
            </svg>
        </button>
        <div id="productionControlNotice" class="production-control-notice" role="status" aria-live="polite" hidden>
        </div>
    </nav>
    <div id="dashboardSoundPopover" class="dashboard-sound-popover" role="dialog" aria-label="Pengaturan suara" hidden>
        <label class="dashboard-sound-switch">
            <input id="dashboardSoundEnabled" type="checkbox">
            <span>Suara</span>
        </label>
        <label class="dashboard-sound-field" for="dashboardSoundVolume">
            Volume <span id="dashboardSoundVolumeValue">25%</span>
            <input id="dashboardSoundVolume" type="range" min="0" max="1" step="0.05" value="0.25">
        </label>
        <label class="dashboard-sound-field" for="dashboardSoundType">Jenis suara
            <select id="dashboardSoundType">
                <option value="all">Semua kejadian</option>
                <option value="warnings">Hanya peringatan</option>
            </select>
        </label>
        <button id="dashboardSoundTest" type="button">Tes suara</button>
    </div>
    <button id="productionDemoPanelToggle" class="production-demo-panel-toggle" type="button" hidden>
        Demo
    </button>
    <section id="productionDemoPanel" class="production-demo-panel" aria-label="Panel kontrol demo" hidden>
        <header>
            <strong>Simulasi Production</strong>
            <button id="productionDemoHide" type="button" aria-label="Sembunyikan panel demo">×</button>
        </header>
        <label><input id="productionDemoAuto" type="checkbox"> Otomatis</label>
        <div class="production-demo-actions">
            <button type="button" data-demo-action="scan">Scan sekarang</button>
            <button type="button" data-demo-action="complete">Item selesai</button>
            <button type="button" data-demo-action="warning">Peringatan tanpa scan</button>
            <button type="button" data-demo-action="downtime-start">Downtime mulai</button>
            <button type="button" data-demo-action="downtime-end">Downtime selesai</button>
            <button type="button" data-demo-action="target">Target tercapai</button>
            <button type="button" data-demo-action="reset">Reset</button>
        </div>
        <button id="productionDemoExit" class="production-demo-exit" type="button">Keluar demo</button>
    </section>
</div>

<script type="application/json" id="production-realtime-config">
    @json($runtimeConfig)
</script>
@vite(['resources/css/dashboard.css', 'resources/css/production-realtime.css', 'resources/js/production-realtime.js'])
@endsection