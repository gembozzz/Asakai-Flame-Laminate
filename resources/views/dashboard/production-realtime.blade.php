@extends('layouts.app')

@section('title', 'Production Realtime | Asakai Flame Laminate')

@push('styles')
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700&display=swap" rel="stylesheet">
    @vite(['resources/css/production-realtime.css'])
@endpush

@section('content')
    <div class="pr-viewport">
        <div class="pr-canvas" id="pr-canvas">
            <main class="pr-main">
                <header class="pr-header">
                    <div class="pr-heading">
                        <h1><span class="pr-page-title">Monitoring Produksi</span></h1>
                        <div class="pr-mobile-meta">
                            <label class="pr-date-picker" title="Pilih tanggal produksi">
                                <svg aria-hidden="true" viewBox="0 0 24 24">
                                    <rect x="3" y="5" width="18" height="16" rx="3"></rect>
                                    <path d="M16 3v4M8 3v4M3 10h18"></path>
                                </svg>
                                <span class="pr-selected-date">{{ request()->query('date', now('Asia/Jakarta')->toDateString()) }}</span>
                                <input class="pr-date-picker-input" type="date"
                                    aria-label="Pilih tanggal pencapaian produksi"
                                    value="{{ request()->query('date', now('Asia/Jakarta')->toDateString()) }}"
                                    max="{{ now('Asia/Jakarta')->toDateString() }}">
                            </label>
                            <span class="pr-shift-label">Shift —</span>
                        </div>
                    </div>
                    <div class="pr-header-actions">
                        <div class="pr-live pr-live-state" role="status" aria-live="polite">
                            <span aria-hidden="true"></span>
                            <b class="pr-live-label">POLLING</b>
                        </div>
                    </div>
                </header>

                <div class="pr-slides-viewport">
                    <div class="pr-slides-track" id="pr-slides-track">
                        <section class="pr-slide pr-slide-summary" id="pr-slide-summary" role="tabpanel"
                            aria-labelledby="pr-tab-summary" aria-hidden="false">
                            <div class="pr-kpis">
                                <article class="pr-card pr-kpi">
                                    <div class="pr-kpi-icon pr-icon-blue"><svg aria-hidden="true" viewBox="0 0 24 24"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/></svg></div>
                                    <div class="pr-kpi-label">Schedule</div>
                                    <div class="pr-kpi-value" id="pr-kpi-schedule">0 <small>m</small></div>
                                    <div class="pr-kpi-foot" id="pr-kpi-schedule-foot">Tidak ada jadwal</div>
                                </article>
                                <article class="pr-card pr-kpi">
                                    <div class="pr-kpi-icon pr-icon-green"><svg aria-hidden="true" viewBox="0 0 24 24"><path d="m20 6-11 11-5-5"/></svg></div>
                                    <div class="pr-kpi-label">Actual</div>
                                    <div class="pr-kpi-value" id="pr-kpi-actual">0 <small>m</small></div>
                                    <div class="pr-kpi-foot" id="pr-kpi-actual-foot">0 scan</div>
                                </article>
                                <article class="pr-card pr-kpi">
                                    <div class="pr-kpi-icon pr-icon-red"><svg aria-hidden="true" viewBox="0 0 24 24"><path d="M12 4v16M5 13l7 7 7-7"/></svg></div>
                                    <div class="pr-kpi-label">Balance</div>
                                    <div class="pr-kpi-value" id="pr-kpi-balance">0 <small>m</small></div>
                                    <div class="pr-kpi-foot" id="pr-kpi-balance-foot">Aktual dikurangi schedule</div>
                                </article>
                                <article class="pr-card pr-kpi is-achievement-red" id="pr-achievement-kpi">
                                    <div class="pr-kpi-icon">%</div>
                                    <div class="pr-kpi-label">Persentase achievement</div>
                                    <div class="pr-kpi-value" id="pr-kpi-achievement">0,0%</div>
                                    <div class="pr-progress"><span id="pr-kpi-achievement-bar" style="width:0%"></span></div>
                                </article>
                            </div>

                            <div class="pr-charts">
                                <article class="pr-card pr-chart-card">
                                    <h2>Output per Jam</h2>
                                    <div class="pr-legend">
                                        <span><i class="pr-legend-schedule"></i>Schedule</span>
                                        <span><i class="pr-legend-actual"></i>Actual (m)</span>
                                        <span class="pr-legend-note" id="pr-hourly-note"></span>
                                    </div>
                                    <div class="pr-hourly-chart" id="pr-hourly-chart" role="img" aria-label="Output schedule dan aktual per jam"></div>
                                </article>
                                <article class="pr-card pr-chart-card">
                                    <h2>Kumulatif Schedule vs Achievement</h2>
                                    <div class="pr-legend">
                                        <span><i class="pr-legend-dashed"></i>Schedule</span>
                                        <span><i class="pr-legend-line"></i>Achievement</span>
                                    </div>
                                    <div class="pr-area-chart">
                                        <div class="pr-area-chart-content" id="pr-cumulative-chart" role="img" aria-label="Grafik area kumulatif schedule dibanding achievement per jam"></div>
                                    </div>
                                </article>
                            </div>

                            <div class="pr-bottom">
                                <article class="pr-card pr-running-panel">
                                    <div class="pr-card-heading"><h2>Sedang Diproses</h2><span class="pr-status-chip pr-chip-running" id="pr-running-status">Menunggu</span></div>
                                    <div class="pr-running-item">
                                        <div><small id="pr-running-meta">Belum ada item berjalan</small><strong id="pr-running-fabric">Tidak ada produksi berjalan</strong></div>
                                        <div class="pr-running-numbers"><b id="pr-running-actual">0<span> / 0 m</span></b><small id="pr-running-rolls">0 roll</small></div>
                                        <div class="pr-running-progress"><span id="pr-running-progress" style="width:0%"></span></div>
                                        <p id="pr-running-note">Data berjalan belum tersedia</p>
                                    </div>
                                    <div class="pr-next-item"><span>Berikutnya</span><b id="pr-next-item">Tidak ada item berikutnya</b></div>
                                </article>
                                <article class="pr-card pr-completed-panel">
                                    <h2>Item Baru Selesai Diproses</h2>
                                    <table class="pr-compact-table">
                                        <thead><tr><th>ITEM</th><th>SELESAI</th><th>OUTPUT</th><th>STATUS</th></tr></thead>
                                        <tbody id="pr-completed-items"></tbody>
                                    </table>
                                </article>
                                <article class="pr-card pr-downtime-panel">
                                    <div class="pr-downtime-heading">
                                        <div><h2>Downtime Penyebab Schedule Meleset</h2><p id="pr-downtime-date">Rekap untuk tanggal terpilih</p></div>
                                        <div class="pr-downtime-totals"><div><small>Total downtime</small><b id="pr-downtime-total">0 menit</b></div><div><small>Loss tercatat</small><b id="pr-downtime-loss">—</b></div></div>
                                    </div>
                                    <div class="pr-downtime-content">
                                        <div class="pr-downtime-bars" id="pr-downtime-factors"></div>
                                        <table class="pr-downtime-table">
                                            <thead><tr><th>MULAI</th><th>PENYEBAB</th><th>DURASI</th><th>LOSS</th></tr></thead>
                                            <tbody id="pr-downtime-items"></tbody>
                                        </table>
                                    </div>
                                    <div class="pr-reconciliation" id="pr-downtime-empty">Rekonsiliasi loss belum tersedia.</div>
                                </article>
                            </div>
                        </section>

                        <section class="pr-slide pr-slide-schedule" id="pr-slide-schedule" role="tabpanel"
                            aria-labelledby="pr-tab-schedule" aria-hidden="true">
                            <div class="pr-schedule-summary">
                                <article class="pr-summary-running">
                                    <div class="pr-summary-label"><span id="pr-schedule-running-label">SEDANG BERJALAN</span><span id="pr-schedule-running-time">--:--</span></div>
                                    <div class="pr-summary-item">
                                        <div><strong id="pr-schedule-running-fabric">Tidak ada produksi berjalan</strong><small id="pr-schedule-running-detail">Pilih tanggal dengan jadwal</small></div>
                                        <div class="pr-summary-actual"><b id="pr-schedule-running-actual">0 <small>/ 0 m</small></b><span id="pr-schedule-running-rolls">0 roll</span></div>
                                    </div>
                                    <div class="pr-summary-progress"><span id="pr-schedule-running-progress" style="width:0%"></span></div>
                                </article>
                                <article class="pr-summary-next">
                                    <small id="pr-schedule-next-time">BERIKUTNYA</small>
                                    <strong id="pr-schedule-next-fabric">Tidak ada item berikutnya</strong>
                                    <span id="pr-schedule-next-detail">—</span>
                                    <b id="pr-schedule-next-meta">—</b>
                                </article>
                                <article class="pr-summary-total">
                                    <small id="pr-total-period-label">TOTAL TANGGAL TERPILIH</small>
                                    <div><b id="pr-total-actual">0</b><span> / <span id="pr-total-target">0</span> m</span></div>
                                    <div class="pr-summary-total-bar"><span id="pr-total-progress" style="width:0%"></span></div>
                                    <small id="pr-total-rolls">0 roll terjadwal</small>
                                </article>
                            </div>

                            <article class="pr-card pr-schedule-card">
                                <div class="pr-schedule-toolbar">
                                    <h2>Jadwal Produksi</h2>
                                    <div class="pr-filters" role="group" aria-label="Filter status jadwal">
                                        <button class="is-selected" type="button" data-pr-filter="all">Semua 0</button>
                                        <button type="button" data-pr-filter="Selesai">Selesai 0</button>
                                        <button type="button" data-pr-filter="Berjalan">Berjalan 0</button>
                                        <button type="button" data-pr-filter="Terlewat">Terlewat 0</button>
                                        <button type="button" data-pr-filter="Menunggu">Menunggu 0</button>
                                    </div>
                                    <span>Klik baris untuk detail foam dan tricot</span>
                                </div>
                                <div class="pr-schedule-list">
                                    <div class="pr-table-grid pr-table-header"><span>No</span><span>Jam</span><span>No. ID</span><span>Customer</span><span>Fabric</span><span>Color</span><span>FT</span><span>Target (m)</span><span>Roll</span><span>Aktual (m)</span><span>Progres</span><span>Status</span></div>
                                    <div class="pr-table-rows" id="pr-table-rows"></div>
                                </div>
                                <button class="pr-back-to-running" type="button" hidden>Ke item berjalan</button>
                            </article>
                        </section>
                    </div>
                </div>
                <nav class="pr-slide-nav" aria-label="Navigasi slide produksi">
                    <button class="pr-nav-button" id="pr-slide-prev" type="button" aria-label="Slide sebelumnya">&#8249;</button>
                    <div class="pr-slide-tabs" role="tablist" aria-label="Halaman produksi">
                        <button type="button" class="pr-tab is-active" id="pr-tab-summary" role="tab"
                            aria-selected="true" aria-controls="pr-slide-summary" data-pr-slide="0">
                            <span class="pr-tab-fill" aria-hidden="true"></span>
                            <span class="pr-tab-text">Ringkasan</span>
                        </button>
                        <button type="button" class="pr-tab" id="pr-tab-schedule" role="tab"
                            aria-selected="false" aria-controls="pr-slide-schedule" data-pr-slide="1">
                            <span class="pr-tab-fill" aria-hidden="true"></span>
                            <span class="pr-tab-text">Jadwal</span>
                        </button>
                    </div>
                    <button class="pr-nav-button" id="pr-slide-next" type="button" aria-label="Slide berikutnya">&#8250;</button>
                    <button class="pr-nav-button pr-auto-button" id="pr-auto-toggle" type="button"
                        aria-label="Jeda slide otomatis" title="Jeda slide otomatis" aria-pressed="true">
                        <span id="pr-auto-icon" aria-hidden="true">&#10074;&#10074;</span>
                    </button>
                </nav>
                <div class="pr-toast-stack" id="pr-live-toasts" role="status" aria-live="polite"></div>
            </main>
        </div>
    </div>

    <div id="pr-data-error" class="pr-data-error" role="alert" hidden></div>
    @php
        $boardConfig = [
            'dataUrl' => route('production.realtime.data'),
            'interval' => (int) config('dashboard_realtime.slide_interval_ms', 20000),
            'pollInterval' => (int) config('dashboard_realtime.poll_interval_ms', 15000),
            'realtimeEnabled' => config('broadcasting.default') === 'reverb',
        ];
    @endphp
    <script type="application/json" id="pr-board-config">@json($boardConfig)</script>
    @vite(['resources/js/production-board.js'])
@endsection
