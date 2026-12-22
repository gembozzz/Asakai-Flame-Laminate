@extends('layouts.app') {{-- ganti sesuai nama file layout kamu --}}

@section('title', 'Dashboard Asakai')

@section('content')


<form id="filterForm" method="GET" action="{{ route('dashboard') }}" style="display:none">
    <input type="hidden" name="abs_start" value="{{ $absR['start']->toDateString() }}">
    <input type="hidden" name="abs_end" value="{{ $absR['end']->toDateString() }}">
    <input type="hidden" name="morality_start" value="{{ $moralityR['start']->toDateString() }}">
    <input type="hidden" name="morality_end" value="{{ $moralityR['end']->toDateString() }}">
    <input type="hidden" name="prod_start" value="{{ $prodR['start']->toDateString() }}">
    <input type="hidden" name="prod_end" value="{{ $prodR['end']->toDateString() }}">
    <input type="hidden" name="flow_start" value="{{ $flowR['start']->toDateString() }}">
    <input type="hidden" name="flow_end" value="{{ $flowR['end']->toDateString() }}">
    <input type="hidden" name="quality_start" value="{{ $qualityR['start']->toDateString() }}">
    <input type="hidden" name="quality_end" value="{{ $qualityR['end']->toDateString() }}">
    <input type="hidden" name="acc_start" value="{{ $accR['start']->toDateString() }}">
    <input type="hidden" name="acc_end" value="{{ $accR['end']->toDateString() }}">
    <input type="hidden" name="acc_summary_start" value="{{ $accSummaryR['start']->toDateString() }}">
    <input type="hidden" name="acc_summary_end" value="{{ $accSummaryR['end']->toDateString() }}">
</form>

<div class="deck" id="deck">
    <div class="deck-viewport" id="deckViewport">
        <div class="deck-track" id="deckTrack">

            {{-- ============================================================ --}}
            {{-- SLIDE 1 - RINGKASAN --}}
            {{-- ============================================================ --}}
            <section class="slide active" data-title="Ringkasan">
                <div class="slide-section">
                    {{-- <header class="slide-heading">
                        <h2>Ringkasan Dashboard</h2>
                        <p>Pantauan umum produksi, kehadiran, kualitas, dan keselamatan kerja</p>
                    </header> --}}
                    <div class="s-sum slide-content">
                        {{-- Production Achievement --}}
                        <div
                            class="dash-card c-prod rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]">
                            <div class="dash-head">
                                <div>
                                    <h3 class="dash-title text-gray-800 dark:text-white/90">Pencapaian Produksi</h3>
                                    <p class="dash-sub">Schedule, aktual, dan Balance</p>
                                </div>
                                <div class="range-box">
                                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                        stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">
                                        <rect x="3" y="5" width="18" height="16" rx="3" />
                                        <path d="M8 3v4M16 3v4M3 10h18" />
                                    </svg>
                                    <input type="text" readonly data-range="prod" placeholder="Pilih tanggal">
                                </div>
                            </div>
                            <div class="dash-body">
                                <div data-chart="prod" data-size-bars style="height:100%"></div>
                            </div>
                        </div>

                        {{-- Karyawan Tidak Hadir --}}
                        <div
                            class="dash-card c-abs rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]">
                            <div class="dash-head">
                                <div>
                                    <h3 class="dash-title text-gray-800 dark:text-white/90">Karyawan Tidak Hadir</h3>
                                    <p class="dash-sub" data-absent-sub="summary"></p>
                                </div>
                                <div class="range-box">
                                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                        stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">
                                        <rect x="3" y="5" width="18" height="16" rx="3" />
                                        <path d="M8 3v4M16 3v4M3 10h18" />
                                    </svg>
                                    <input type="text" readonly data-range="abs" placeholder="Pilih tanggal">
                                </div>
                            </div>
                            <div class="dash-body abs-wrap">
                                <table class="abs-table">
                                    <thead>
                                        <tr>
                                            <th>No</th>
                                            <th>Tanggal</th>
                                            <th>Nama</th>
                                            <th>Departemen</th>
                                            <th>Status</th>
                                        </tr>
                                    </thead>
                                    <tbody data-absent-body="summary"></tbody>
                                </table>
                            </div>
                        </div>

                        {{-- External & Internal --}}
                        <div class="dash-card c-flow rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]"
                            data-flow>
                            <div class="dash-head">
                                <div>
                                    <h3 class="dash-title text-gray-800 dark:text-white/90">NG External &amp; Internal
                                    </h3>
                                    <p class="dash-sub" data-flow-sub>Total qty per defect type</p>
                                </div>
                                <div class="range-box">
                                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                        stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">
                                        <rect x="3" y="5" width="18" height="16" rx="3" />
                                        <path d="M8 3v4M16 3v4M3 10h18" />
                                    </svg>
                                    <input type="text" readonly data-range="flow" placeholder="Pilih tanggal">
                                </div>
                            </div>
                            <div class="flow-bar">
                                <div class="seg" data-flow-view>
                                    <button type="button" data-view="total" class="on">Total per defect</button>
                                    <button type="button" data-view="daily">Tren harian</button>
                                </div>
                                <div class="flow-legend flow-source-legend" data-flow-src style="display:none">
                                    <button type="button" data-src="internal" class="on" aria-pressed="true">
                                        <i style="background:#465fff"></i>Internal
                                    </button>
                                    <button type="button" data-src="outflow" aria-pressed="false">
                                        <i style="background:#f04438"></i>External
                                    </button>
                                </div>
                                <div class="flow-legend" data-flow-legend>
                                    <button type="button" data-flow-series="internal" aria-pressed="true">
                                        <i style="background:#465fff"></i>Internal
                                    </button>
                                    <button type="button" data-flow-series="outflow" aria-pressed="true">
                                        <i style="background:#f04438"></i>External
                                    </button>
                                </div>
                            </div>
                            <div class="dash-body">
                                <div data-flow-chart data-size-bars style="height:100%"></div>
                            </div>
                        </div>

                        {{-- Work Accident --}}
                        <div
                            class="dash-card c-summary-acc rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]">
                            <div class="dash-head">
                                <div>
                                    <h3 class="dash-title text-gray-800 dark:text-white/90">Kecelakaan Kerja</h3>
                                    <p class="dash-sub" data-acc-summary-sub>Jumlah kecelakaan per hari</p>
                                </div>
                                <div class="range-box">
                                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                        stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">
                                        <rect x="3" y="5" width="18" height="16" rx="3" />
                                        <path d="M8 3v4M16 3v4M3 10h18" />
                                    </svg>
                                    <input type="text" readonly data-range="acc_summary" placeholder="Pilih tanggal">
                                </div>
                            </div>
                            <div class="dash-body">
                                <div data-chart="acc_summary" style="height:100%"></div>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            {{-- ============================================================ --}}
            {{-- SLIDE 2 - SAFETY --}}
            {{-- ============================================================ --}}
            <section class="slide" data-title="Safety">
                <div class="slide-section">
                    <header class="slide-heading">
                        <h2>Keselamatan Kerja</h2>
                        <p>Pantauan kecelakaan kerja dan ketersediaan alat pelindung diri</p>
                    </header>
                    <div class="s-kpi s-safety slide-content">
                        <div class="kpi-row c4">
                            <div
                                class="dash-card kpi quality-source-card quality-live-green rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]">
                                <p class="kpi-label">Hari tanpa kecelakaan kerja</p>
                                <p class="kpi-num" id="kSafDays" data-to="0">0</p>
                                <p class="kpi-sub" id="kSafDaysSub">Memuat...</p>
                            </div>
                            <div
                                class="dash-card kpi quality-source-card quality-source-external rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]">
                                <p class="kpi-label">Total kecelakaan</p>
                                <p class="kpi-num" id="kSafTotal" data-to="0">0</p>
                                <p class="kpi-sub">Pada rentang tanggal terpilih</p>
                            </div>
                            <div
                                class="dash-card kpi quality-source-card quality-source-external rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]">
                                <p class="kpi-label">Kecelakaan kerja</p>
                                <p class="kpi-num" id="kSafWork" data-to="0">0</p>
                                <p class="kpi-sub">Kecelakaan Kerja</p>
                            </div>
                            <div
                                class="dash-card kpi quality-source-card quality-live-amber rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]">
                                <p class="kpi-label">Kecelakaan lalu lintas</p>
                                <p class="kpi-num" id="kSafTraffic" data-to="0">0</p>
                                <p class="kpi-sub">Kecelakaan Lalu Lintas</p>
                            </div>
                        </div>

                        <div
                            class="dash-card span12 rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]">
                            <div class="dash-head">
                                <div>
                                    <h3 class="dash-title text-gray-800 dark:text-white/90">Kecelakaan Kerja</h3>
                                    <p class="dash-sub" data-acc-sub>Jumlah kecelakaan per hari</p>
                                </div>
                                <div class="range-box">
                                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                        stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">
                                        <rect x="3" y="5" width="18" height="16" rx="3" />
                                        <path d="M8 3v4M16 3v4M3 10h18" />
                                    </svg>
                                    <input type="text" readonly data-range="acc" placeholder="Pilih tanggal">
                                </div>
                            </div>
                            <div class="dash-body">
                                <div data-chart="acc" style="height:100%"></div>
                            </div>
                        </div>

                        <div class="safety-ppe-tables">
                            <section
                                class="dash-card safety-ppe-card safety-ppe-image-card flex h-full flex-col rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]">
                                <div class="dash-head">
                                    <div>
                                        <h3 class="dash-title text-gray-800 dark:text-white/90">APD Kerja</h3>
                                        <p class="dash-sub">Daftar alat pelindung untuk pekerjaan</p>
                                    </div>
                                </div>
                                <div id="safetyWorkPpeImage" class="dash-body safety-ppe-image-wrap"></div>
                            </section>

                            <section
                                class="dash-card safety-ppe-card safety-ppe-image-card flex h-full flex-col rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]">
                                <div class="dash-head">
                                    <div>
                                        <h3 class="dash-title text-gray-800 dark:text-white/90">APD Lalu Lintas</h3>
                                        <p class="dash-sub">Daftar alat pelindung untuk lalu lintas</p>
                                    </div>
                                </div>
                                <div id="safetyTrafficPpeImage" class="dash-body safety-ppe-image-wrap"></div>
                            </section>
                        </div>
                    </div>
                </div>
            </section>

            {{-- ============================================================ --}}
            {{-- SLIDE 3 - QUALITY INTERNAL --}}
            {{-- ============================================================ --}}
            <section class="slide" data-title="Quality Internal">
                <div class="slide-section">
                    <header class="slide-heading">
                        <h2>Quality Internal</h2>
                        <p>Pantauan internal reject dan dokumentasi foto defect</p>
                    </header>
                    <div class="s-kpi slide-content quality-layout-v2">
                        <div class="quality-defect-column span8" data-quality-pareto="internal">
                            <div class="dash-card rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]"
                                data-flow data-flow-source="internal" data-flow-range="quality">
                                <div class="dash-head">
                                    <div>
                                        <h3 class="dash-title text-gray-800 dark:text-white/90">Defect Kemarin</h3>
                                        <p class="dash-sub" data-flow-sub>Total qty per defect type</p>
                                    </div>
                                    <div class="range-box">
                                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none"
                                            stroke="currentColor" stroke-width="1.7" stroke-linecap="round"
                                            stroke-linejoin="round">
                                            <rect x="3" y="5" width="18" height="16" rx="3" />
                                            <path d="M8 3v4M16 3v4M3 10h18" />
                                        </svg>
                                        <input type="text" readonly data-range="quality" placeholder="Pilih tanggal">
                                    </div>
                                </div>
                                <div class="flow-bar">
                                    <div class="seg" data-flow-view>
                                        <button type="button" data-view="total" class="on">Total per defect</button>
                                        <button type="button" data-view="daily">Tren harian</button>
                                    </div>
                                    <div class="seg" data-flow-src style="display:none">
                                        <button type="button" data-src="internal" class="on">Internal</button>
                                        <button type="button" data-src="outflow">External</button>
                                    </div>
                                </div>
                                <div class="dash-body">
                                    <div data-flow-chart data-size-bars style="height:100%"></div>
                                </div>
                            </div>
                            <article
                                class="dash-card quality-pareto-card rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]">
                                <div class="dash-head quality-pareto-heading">
                                    <div>
                                        <h3 class="dash-title text-gray-800 dark:text-white/90">Defect Bulanan</h3>
                                        <p class="dash-sub">Internal Reject · qty dan persentase kumulatif</p>
                                    </div>
                                    <div class="quality-pareto-controls production-month-controls">
                                        <button type="button" data-quality-pareto-previous aria-label="Bulan sebelumnya"
                                            class="quality-calendar-nav-button">
                                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none"
                                                aria-hidden="true">
                                                <path d="m15 18-6-6 6-6" stroke="currentColor" stroke-width="2"
                                                    stroke-linecap="round" stroke-linejoin="round" />
                                            </svg>
                                        </button>
                                        <div class="range-box">
                                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none"
                                                stroke="currentColor" stroke-width="1.7" stroke-linecap="round"
                                                stroke-linejoin="round">
                                                <rect x="3" y="5" width="18" height="16" rx="3" />
                                                <path d="M8 3v4M16 3v4M3 10h18" />
                                            </svg>
                                            <input id="dashboard-quality-pareto-internal-month" type="text" readonly
                                                data-quality-pareto-month aria-label="Pilih bulan Pareto internal"
                                                placeholder="Pilih bulan">
                                        </div>
                                        <button type="button" data-quality-pareto-next aria-label="Bulan berikutnya"
                                            class="quality-calendar-nav-button">
                                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none"
                                                aria-hidden="true">
                                                <path d="m9 18 6-6-6-6" stroke="currentColor" stroke-width="2"
                                                    stroke-linecap="round" stroke-linejoin="round" />
                                            </svg>
                                        </button>
                                    </div>
                                </div>
                                <div class="dash-body quality-pareto-body">
                                    <div data-quality-pareto-chart data-size-bars></div>
                                    <p class="production-empty-message" data-quality-pareto-empty hidden>
                                        Belum ada data pada bulan ini
                                    </p>
                                </div>
                            </article>
                        </div>

                        <div class="quality-gallery-column span4">
                            <div class="quality-kpi-row">
                                <div
                                    class="dash-card kpi quality-kpi-card quality-source-card quality-source-internal rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]">
                                    <p class="kpi-label">Total Internal Reject</p>
                                    <p class="kpi-num" id="kQualInternal" data-to="0">0</p>
                                    <p class="kpi-sub">meter pada rentang terpilih</p>
                                </div>
                                <div
                                    class="dash-card kpi quality-kpi-card quality-source-card quality-source-internal rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]">
                                    <p class="kpi-label">Defect Terbanyak</p>
                                    <p class="kpi-num quality-kpi-top-name" id="kQualInternalTop">-</p>
                                    <p class="kpi-sub" id="kQualInternalTopSub">Tidak ada data</p>
                                </div>
                            </div>
                            <div class="dash-card rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]"
                                data-gallery data-gallery-source="internal">
                                <div class="dash-head">
                                    <div>
                                        <h3 class="dash-title text-gray-800 dark:text-white/90">Foto Defect</h3>
                                        <p class="dash-sub" data-photo-sub>Foto defect internal reject</p>
                                    </div>
                                    <div class="seg" data-photo-src>
                                        {{-- <button type="button" data-src="all" disabled>Semua</button> --}}
                                        <button type="button" data-src="internal" class="on" disabled>Internal</button>
                                        {{-- <button type="button" data-src="outflow" disabled>External</button> --}}
                                    </div>
                                </div>
                                <div class="flow-bar" style="margin:.1rem 0 .35rem">
                                    <span class="photo-info" data-photo-info></span>
                                    <button type="button" class="photo-chip" data-photo-chip></button>
                                </div>
                                <div class="dash-body photo-scroll" data-photo-scroll>
                                    <div class="photo-grid" data-photo-grid></div>
                                </div>
                            </div>
                            @include('dashboard.partials.quality-calendar', ['type' => 'internal'])
                        </div>
                    </div>
                </div>
            </section>

            {{-- ============================================================ --}}
            {{-- SLIDE 4 - QUALITY EXTERNAL --}}
            {{-- ============================================================ --}}
            <section class="slide" data-title="Quality External">
                <div class="slide-section">
                    <header class="slide-heading">
                        <h2>Quality External</h2>
                        <p>Pantauan defect external dan dokumentasi foto defect</p>
                    </header>
                    <div class="s-kpi slide-content quality-layout-v2">
                        <div class="quality-defect-column span8" data-quality-pareto="outflow">
                            <div class="dash-card rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]"
                                data-flow data-flow-source="outflow" data-flow-range="quality">
                                <div class="dash-head">
                                    <div>
                                        <h3 class="dash-title text-gray-800 dark:text-white/90">Defect Kemarin</h3>
                                        <p class="dash-sub" data-flow-sub>Total qty per defect type</p>
                                    </div>
                                    <div class="range-box">
                                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none"
                                            stroke="currentColor" stroke-width="1.7" stroke-linecap="round"
                                            stroke-linejoin="round">
                                            <rect x="3" y="5" width="18" height="16" rx="3" />
                                            <path d="M8 3v4M16 3v4M3 10h18" />
                                        </svg>
                                        <input type="text" readonly data-range="quality" placeholder="Pilih tanggal">
                                    </div>
                                </div>
                                <div class="flow-bar">
                                    <div class="seg" data-flow-view>
                                        <button type="button" data-view="total" class="on">Total per defect</button>
                                        <button type="button" data-view="daily">Tren harian</button>
                                    </div>
                                    <div class="seg" data-flow-src style="display:none">
                                        <button type="button" data-src="internal">Internal</button>
                                        <button type="button" data-src="outflow" class="on">External</button>
                                    </div>
                                </div>
                                <div class="dash-body">
                                    <div data-flow-chart data-size-bars style="height:100%"></div>
                                </div>
                            </div>
                            <article
                                class="dash-card quality-pareto-card rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]">
                                <div class="dash-head quality-pareto-heading">
                                    <div>
                                        <h3 class="dash-title text-gray-800 dark:text-white/90">Defect Bulanan</h3>
                                        <p class="dash-sub">External · qty dan persentase kumulatif</p>
                                    </div>
                                    <div class="quality-pareto-controls production-month-controls">
                                        <button type="button" data-quality-pareto-previous aria-label="Bulan sebelumnya"
                                            class="quality-calendar-nav-button">
                                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none"
                                                aria-hidden="true">
                                                <path d="m15 18-6-6 6-6" stroke="currentColor" stroke-width="2"
                                                    stroke-linecap="round" stroke-linejoin="round" />
                                            </svg>
                                        </button>
                                        <div class="range-box">
                                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none"
                                                stroke="currentColor" stroke-width="1.7" stroke-linecap="round"
                                                stroke-linejoin="round">
                                                <rect x="3" y="5" width="18" height="16" rx="3" />
                                                <path d="M8 3v4M16 3v4M3 10h18" />
                                            </svg>
                                            <input id="dashboard-quality-pareto-external-month" type="text" readonly
                                                data-quality-pareto-month aria-label="Pilih bulan Pareto external"
                                                placeholder="Pilih bulan">
                                        </div>
                                        <button type="button" data-quality-pareto-next aria-label="Bulan berikutnya"
                                            class="quality-calendar-nav-button">
                                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none"
                                                aria-hidden="true">
                                                <path d="m9 18 6-6-6-6" stroke="currentColor" stroke-width="2"
                                                    stroke-linecap="round" stroke-linejoin="round" />
                                            </svg>
                                        </button>
                                    </div>
                                </div>
                                <div class="dash-body quality-pareto-body">
                                    <div data-quality-pareto-chart data-size-bars></div>
                                    <p class="production-empty-message" data-quality-pareto-empty hidden>
                                        Belum ada data pada bulan ini
                                    </p>
                                </div>
                            </article>
                        </div>

                        <div class="quality-gallery-column span4">
                            <div class="quality-kpi-row">
                                <div
                                    class="dash-card kpi quality-kpi-card quality-source-card quality-source-external rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]">
                                    <p class="kpi-label">Total External</p>
                                    <p class="kpi-num" id="kQualOutflow" data-to="0">0</p>
                                    <p class="kpi-sub">meter pada rentang terpilih</p>
                                </div>
                                <div
                                    class="dash-card kpi quality-kpi-card quality-source-card quality-source-external rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]">
                                    <p class="kpi-label">Defect Terbanyak</p>
                                    <p class="kpi-num quality-kpi-top-name" id="kQualExternalTop">-</p>
                                    <p class="kpi-sub" id="kQualExternalTopSub">Tidak ada data</p>
                                </div>
                            </div>
                            <div class="dash-card rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]"
                                data-gallery data-gallery-source="outflow">
                                <div class="dash-head">
                                    <div>
                                        <h3 class="dash-title text-gray-800 dark:text-white/90">Foto Defect</h3>
                                        <p class="dash-sub" data-photo-sub>Foto defect external</p>
                                    </div>
                                    <div class="seg" data-photo-src>
                                        {{-- <button type="button" data-src="all" disabled>Semua</button> --}}
                                        {{-- <button type="button" data-src="internal" disabled>Internal</button> --}}
                                        <button type="button" data-src="outflow" class="on" disabled>External</button>
                                    </div>
                                </div>
                                <div class="flow-bar" style="margin:.1rem 0 .35rem">
                                    <span class="photo-info" data-photo-info></span>
                                    <button type="button" class="photo-chip" data-photo-chip></button>
                                </div>
                                <div class="dash-body photo-scroll" data-photo-scroll>
                                    <div class="photo-grid" data-photo-grid></div>
                                </div>
                            </div>
                            @include('dashboard.partials.quality-calendar', ['type' => 'external'])
                        </div>
                    </div>
                </div>
            </section>

            {{-- ============================================================ --}}
            {{-- SLIDE 5 - PRODUCTION --}}
            {{-- ============================================================ --}}
            <section class="slide" data-title="Production">
                <div class="slide-section">
                    <div class="production-layout slide-content">
                        <div class="kpi-row c4 production-kpis">
                            <div
                                class="dash-card kpi quality-source-card quality-source-internal rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]">
                                <p class="kpi-label">Schedule produksi</p>
                                <p class="kpi-num" id="kProdSchedule" data-to="0">0</p>
                                <p class="kpi-sub">total pada rentang terpilih</p>
                            </div>
                            <div
                                class="dash-card kpi quality-source-card quality-live-green rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]">
                                <p class="kpi-label">Aktual produksi</p>
                                <p class="kpi-num" id="kProdActual" data-to="0">0</p>
                                <p class="kpi-sub">total pada rentang terpilih</p>
                            </div>
                            <div
                                class="dash-card kpi quality-source-card quality-live-amber rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]">
                                <p class="kpi-label">Balance</p>
                                <p class="kpi-num" id="kProdBalance" data-to="0">0</p>
                                <p class="kpi-sub">aktual dikurangi schedule</p>
                            </div>
                            <div
                                class="dash-card kpi quality-source-card quality-live-purple rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]">
                                <p class="kpi-label">Pencapaian</p>
                                <p class="kpi-num" id="kProdPct" data-to="0">0%</p>
                                <p class="kpi-sub">aktual dibanding schedule</p>
                            </div>
                        </div>

                        <article
                            class="dash-card production-chart-card production-achievement-card rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]">
                            <div class="dash-head">
                                <div class="production-chart-heading">
                                    <h3 class="dash-title text-gray-800 dark:text-white/90">Pencapaian Produksi</h3>
                                    <p class="dash-sub production-today-summary">
                                        <span>Tanggal: <strong data-production-achievement-date>{{
                                                $productionAchievementInitial['tanggal'] ?
                                                \Carbon\Carbon::parse($productionAchievementInitial['tanggal'],
                                                'Asia/Jakarta')->translatedFormat('j F Y') : 'Tidak ada tanggal
                                                pencapaian' }}</strong></span>
                                        <span class="production-last-workday-badge" data-production-last-workday
                                            hidden>Hari kerja terakhir</span>
                                    </p>
                                </div>
                                <div class="production-card-controls">
                                    <div class="range-box production-date-picker">
                                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none"
                                            stroke="currentColor" stroke-width="1.7" stroke-linecap="round"
                                            stroke-linejoin="round" aria-hidden="true">
                                            <rect x="3" y="5" width="18" height="16" rx="3" />
                                            <path d="M8 3v4M16 3v4M3 10h18" />
                                        </svg>
                                        <input id="dashboard-production-achievement-date" type="text" readonly
                                            data-production-achievement-date-picker
                                            aria-label="Pilih tanggal pencapaian produksi" placeholder="Pilih tanggal">
                                    </div>
                                    <div class="production-achievement-percent" data-production-achievement-percent>0%
                                    </div>
                                </div>
                            </div>
                            <div class="dash-body production-chart-body">
                                <div data-production-chart="achievement" class="production-chart"></div>
                                <p class="production-empty-message" data-production-achievement-empty hidden>Belum ada
                                    data pencapaian sebelumnya</p>
                            </div>
                        </article>

                        <article
                            class="dash-card production-chart-card production-today-card rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]">
                            <div class="dash-head">
                                <div class="production-chart-heading">
                                    <h3 class="dash-title text-gray-800 dark:text-white/90">Schedule Hari Ini</h3>
                                    <p class="dash-sub production-today-summary">
                                        <span>Tanggal: <strong data-production-today-date>{{
                                                \Carbon\Carbon::parse($productionTodayInitial['tanggal'],
                                                'Asia/Jakarta')->translatedFormat('j F Y') }}</strong></span>
                                    </p>
                                </div>
                                <div class="range-box production-date-picker">
                                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                        stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"
                                        aria-hidden="true">
                                        <rect x="3" y="5" width="18" height="16" rx="3" />
                                        <path d="M8 3v4M16 3v4M3 10h18" />
                                    </svg>
                                    <input id="dashboard-production-today-date" type="text" readonly
                                        data-production-today-date-picker aria-label="Pilih tanggal schedule produksi"
                                        placeholder="Pilih tanggal">
                                </div>
                            </div>
                            <div class="dash-body production-chart-body">
                                <div data-production-chart="today" class="production-chart"></div>
                                <p class="production-empty-message" data-production-today-empty hidden>Belum ada
                                    schedule hari ini</p>
                            </div>
                        </article>

                        <article
                            class="dash-card production-chart-card production-downtime-card rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]"
                            data-production-downtime-card>
                            <div class="dash-head">
                                <div class="production-chart-heading">
                                    <h3 class="dash-title text-gray-800 dark:text-white/90">Downtime</h3>
                                    <p class="dash-sub production-today-summary">
                                        <span>Tanggal: <strong data-production-downtime-date>Memuat
                                                tanggal...</strong></span>
                                        <span class="production-last-workday-badge" data-production-downtime-fallback
                                            hidden>Hari kerja terakhir</span>
                                    </p>
                                </div>
                                <div class="production-downtime-controls">
                                    <div class="range-box production-date-picker production-downtime-date-picker">
                                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none"
                                            stroke="currentColor" stroke-width="1.7" stroke-linecap="round"
                                            stroke-linejoin="round" aria-hidden="true">
                                            <rect x="3" y="5" width="18" height="16" rx="3" />
                                            <path d="M8 3v4M16 3v4M3 10h18" />
                                        </svg>
                                        <input id="dashboard-production-downtime-date" type="text" readonly
                                            data-production-downtime-date-picker aria-label="Pilih tanggal downtime"
                                            placeholder="Pilih tanggal">
                                    </div>
                                    <div class="production-downtime-total">
                                        <strong data-production-downtime-total>0 mnt</strong>
                                        <span data-production-downtime-count>0 kejadian</span>
                                    </div>
                                </div>
                            </div>
                            <div class="dash-body production-downtime-body">
                                <div class="production-downtime-factors" data-production-downtime-factors
                                    aria-label="Rekap downtime per faktor 4M1E"></div>
                                <div class="production-downtime-list" data-production-downtime-list role="list"
                                    aria-live="polite">
                                    <p class="production-downtime-state" data-production-downtime-loading>Memuat data
                                        downtime...</p>
                                    <p class="production-downtime-state" data-production-downtime-empty hidden>Tidak ada
                                        downtime</p>
                                </div>
                            </div>
                        </article>

                        <article
                            class="dash-card production-chart-card production-monthly-card rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]">
                            <div class="dash-head production-monthly-heading">
                                <div class="production-chart-heading">
                                    <h3 class="dash-title text-gray-800 dark:text-white/90">Pencapaian Produksi Bulanan
                                    </h3>
                                    <p class="dash-sub production-today-summary">
                                        <span>Bulan: <strong data-production-monthly-sub>Memuat
                                                bulan...</strong></span>
                                    </p>
                                </div>
                                <div class="production-month-controls">
                                    <button type="button" data-production-month-previous aria-label="Bulan sebelumnya"
                                        class="quality-calendar-nav-button">
                                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                            <path d="m15 18-6-6 6-6" stroke="currentColor" stroke-width="2"
                                                stroke-linecap="round" stroke-linejoin="round" />
                                        </svg>
                                    </button>
                                    <div class="range-box">
                                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none"
                                            stroke="currentColor" stroke-width="1.7" stroke-linecap="round"
                                            stroke-linejoin="round">
                                            <rect x="3" y="5" width="18" height="16" rx="3" />
                                            <path d="M8 3v4M16 3v4M3 10h18" />
                                        </svg>
                                        <input id="dashboard-production-range" type="text" readonly
                                            data-production-range
                                            aria-label="Rentang tanggal pencapaian produksi bulanan"
                                            placeholder="Pilih tanggal">
                                    </div>
                                    <button type="button" data-production-month-next aria-label="Bulan berikutnya"
                                        class="quality-calendar-nav-button">
                                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                            <path d="m9 18 6-6-6-6" stroke="currentColor" stroke-width="2"
                                                stroke-linecap="round" stroke-linejoin="round" />
                                        </svg>
                                    </button>
                                </div>
                            </div>
                            <div class="dash-body production-chart-body">
                                <div data-production-chart="monthly" data-size-bars class="production-chart"></div>
                                <p class="production-empty-message" data-production-monthly-empty hidden>
                                    Belum ada data pencapaian pada periode ini
                                </p>
                            </div>
                        </article>
                    </div>
                </div>
            </section>

            {{-- ============================================================ --}}
            {{-- SLIDE 6 - MORALITY --}}
            {{-- ============================================================ --}}
            <section class="slide" data-title="Morality">
                <div class="slide-section">
                    <header class="slide-heading">
                        <h2>Absensi Karyawan</h2>
                        <p>Pantauan kedisiplinan dan data ketidakhadiran karyawan</p>
                    </header>
                    <div class="s-kpi slide-content">
                        <div class="kpi-row c4 morality-kpis">
                            <div
                                class="dash-card kpi quality-source-card quality-live-purple rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]">
                                <p class="kpi-label">Total tidak hadir</p>
                                <p class="kpi-num" id="kMorTotal" data-to="0">0</p>
                                <p class="kpi-sub">orang pada rentang terpilih</p>
                            </div>
                            <div
                                class="dash-card kpi quality-source-card quality-source-external rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]">
                                <p class="kpi-label">Sakit</p>
                                <p class="kpi-num" id="kMorSakit" data-to="0">0</p>
                                <p class="kpi-sub">sick</p>
                            </div>
                            <div
                                class="dash-card kpi quality-source-card quality-source-internal rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]">
                                <p class="kpi-label">Cuti</p>
                                <p class="kpi-num" id="kMorCuti" data-to="0">0</p>
                                <p class="kpi-sub">leave</p>
                            </div>
                            <div
                                class="dash-card kpi quality-source-card quality-live-amber rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]">
                                <p class="kpi-label">Dispen</p>
                                <p class="kpi-num" id="kMorDispen" data-to="0">0</p>
                                <p class="kpi-sub">Dispense</p>
                            </div>
                        </div>

                        <div class="morality-tables span12">
                            <div class="dash-head morality-table-head">
                                <div>
                                    <h3 class="dash-title text-gray-800 dark:text-white/90">Karyawan Tidak Hadir</h3>
                                    <p class="dash-sub" data-absent-sub="morality"></p>
                                </div>
                                <div class="range-box">
                                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                        stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">
                                        <rect x="3" y="5" width="18" height="16" rx="3" />
                                        <path d="M8 3v4M16 3v4M3 10h18" />
                                    </svg>
                                    <input type="text" readonly data-range="morality" placeholder="Pilih tanggal">
                                </div>
                            </div>
                            <div class="morality-table-grid">
                                @foreach (['Flame Laminate', 'QC Flame Laminate', 'PPIC Flame Laminate'] as $department)
                                <div
                                    class="dash-card morality-table rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]">
                                    <div class="dash-head">
                                        <div>
                                            <h3 class="dash-title text-gray-800 dark:text-white/90">{{ $department }}
                                            </h3>
                                            <p class="dash-sub morality-department-count"
                                                data-absent-count="{{ $department }}">0 orang</p>
                                        </div>
                                    </div>
                                    <div class="dash-body morality-list" role="list" data-absent-body="morality"
                                        data-department="{{ $department }}">
                                    </div>
                                </div>
                                @endforeach
                            </div>
                        </div>
                    </div>
                </div>
            </section>

        </div>
    </div>

    {{-- Navigasi slide --}}
    <div class="deck-nav">
        <button type="button" class="nav-btn" id="deckPrev" aria-label="Slide sebelumnya">&#8249;</button>
        <div class="deck-tabs">
            <button type="button" class="deck-tab on" data-go="0"><span class="tab-fill"></span><span
                    class="tab-text">Summary</span></button>
            <button type="button" class="deck-tab" data-go="1"><span class="tab-fill"></span><span
                    class="tab-text">Safety</span></button>
            <button type="button" class="deck-tab" data-go="2"><span class="tab-fill"></span><span
                    class="tab-text">Quality Internal</span></button>
            <button type="button" class="deck-tab" data-go="3"><span class="tab-fill"></span><span
                    class="tab-text">Quality External</span></button>
            <button type="button" class="deck-tab" data-go="4"><span class="tab-fill"></span><span
                    class="tab-text">Production</span></button>
            <button type="button" class="deck-tab" data-go="5"><span class="tab-fill"></span><span
                    class="tab-text">Morality</span></button>
        </div>
        <button type="button" class="nav-btn" id="deckNext" aria-label="Slide berikutnya">&#8250;</button>
        <button type="button" class="nav-btn" id="deckPlay"
            title="Jeda / putar otomatis (spasi)">&#10074;&#10074;</button>
    </div>
</div>

{{-- Modal foto defect --}}
<div class="pm" id="photoModal" hidden role="dialog" aria-modal="true" aria-label="Foto defect">
    <div class="pm-box">
        <button type="button" class="pm-close" id="pmClose" aria-label="Tutup">&times;</button>
        <div class="pm-photo">
            <img id="pmImg" alt="">
            <div class="pm-photo-nav" id="pmPhotoNav" hidden>
                <button type="button" id="pmPhotoPrev" aria-label="Foto sebelumnya">&lsaquo;</button>
                <span id="pmPhotoCount" aria-live="polite"></span>
                <button type="button" id="pmPhotoNext" aria-label="Foto berikutnya">&rsaquo;</button>
            </div>
            <div class="pm-zoom" aria-label="Kontrol zoom gambar">
                <button type="button" id="pmZoomOut" aria-label="Perkecil gambar" title="Perkecil">−</button>
                <button type="button" id="pmZoomReset" aria-label="Reset zoom" title="Reset zoom">100%</button>
                <button type="button" id="pmZoomIn" aria-label="Perbesar gambar" title="Perbesar">+</button>
            </div>
        </div>
        <div class="pm-info">
            <span class="badge" id="pmBadge"></span>
            <h4 id="pmType"></h4>
            <div id="pmDetails"></div>
        </div>
    </div>
</div>

<div class="acc-modal" id="safetyAccidentModal" hidden role="dialog" aria-modal="true"
    aria-labelledby="safetyAccidentTitle">
    <div class="acc-modal-panel">
        <header class="acc-modal-header">
            <div>
                <h3 id="safetyAccidentTitle">Detail Kecelakaan</h3>
                <p id="safetyAccidentPeriod"></p>
            </div>
            <button type="button" class="acc-modal-close" id="safetyAccidentClose" aria-label="Tutup">&times;</button>
        </header>
        <div class="acc-modal-content" id="safetyAccidentContent" aria-live="polite">
            <p class="acc-modal-message" id="safetyAccidentLoading">Memuat detail kecelakaan...</p>
            <p class="acc-modal-message" id="safetyAccidentError" hidden>Gagal memuat detail kecelakaan.</p>
            <p class="acc-modal-message" id="safetyAccidentEmpty" hidden>Tidak ada laporan kecelakaan pada periode ini.
            </p>
            <div id="safetyAccidentDetails"></div>
        </div>
    </div>
</div>

<div class="trend-modal" id="trendModal" hidden role="dialog" aria-modal="true" aria-labelledby="trendTitle">
    <div class="trend-panel">
        <header class="trend-header">
            <div class="trend-heading">
                <h3 id="trendTitle">Tren Defect</h3>
                <span class="badge" id="trendSourceBadge"></span>
                <p class="trend-period-subtitle" id="trendPeriodSubtitle"></p>
            </div>
            <button type="button" class="acc-modal-close" id="trendClose" aria-label="Tutup"><span
                    class="trend-close-icon" aria-hidden="true">&times;</span></button>
        </header>
        <div class="trend-content">
            <section class="trend-controls" aria-label="Filter tren defect">
                <div class="trend-control-row trend-period-row">
                    <span class="trend-control-label">Periode</span>
                    <div class="trend-control-main">
                        <div class="trend-segment" role="group" aria-label="Periode">
                            <button type="button" data-trend-period="daily" class="on">Harian</button>
                            <button type="button" data-trend-period="weekly">Mingguan</button>
                            <button type="button" data-trend-period="monthly">Bulanan</button>
                            <button type="button" data-trend-period="yearly">Tahunan</button>
                        </div>
                        <div class="trend-period-selectors" id="trendMonthYearControls">
                            <label class="trend-select-wrap">
                                <span class="sr-only">Bulan</span>
                                <select id="trendMonth" aria-label="Bulan"></select>
                            </label>
                            <label class="trend-select-wrap">
                                <span class="sr-only">Tahun</span>
                                <select id="trendYear" aria-label="Tahun"></select>
                            </label>
                        </div>
                        <div class="trend-period-selectors" id="trendMonthlyYearControls" hidden>
                            <label class="trend-select-wrap">
                                <span class="sr-only">Tahun</span>
                                <select id="trendMonthlyYear" aria-label="Tahun"></select>
                            </label>
                        </div>
                        <div class="trend-period-selectors" id="trendYearRangeControls" hidden>
                            <label class="trend-select-wrap">
                                <span>Dari</span>
                                <select id="trendYearFrom" aria-label="Dari tahun"></select>
                            </label>
                            <label class="trend-select-wrap">
                                <span>Sampai</span>
                                <select id="trendYearTo" aria-label="Sampai tahun"></select>
                            </label>
                        </div>
                        <label class="trend-compare" title="Bandingkan dengan periode sebelumnya">
                            <input type="checkbox" id="trendCompare">
                            <span>Bandingkan periode sebelumnya</span>
                        </label>
                        <span class="trend-compare-note" id="trendCompareNote" hidden></span>
                    </div>
                </div>
                <div class="trend-control-row trend-type-controls">
                    <span class="trend-control-label">Defect</span>
                    <div class="trend-control-main trend-type-controls-main">
                        <div class="trend-type-selection-row">
                            <div id="trendTypeChips" class="trend-chips" aria-live="polite"></div>
                            <div class="trend-type-picker">
                                <button type="button" class="trend-add-button" id="trendAddType"><span
                                        aria-hidden="true">+</span> Tambah defect</button>
                                <div class="trend-type-menu" id="trendTypeMenu" hidden>
                                    <input type="search" id="trendTypeSearch" placeholder="Cari defect..."
                                        aria-label="Cari defect">
                                    <div id="trendTypeOptions" class="trend-type-options"></div>
                                </div>
                            </div>
                        </div>
                        <div class="trend-segment trend-mode-control" id="trendModeControl" role="group"
                            aria-label="Mode grafik" hidden>
                            <button type="button" id="trendStacked">Gabungan</button>
                            <button type="button" id="trendSeparated" class="on">Terpisah</button>
                        </div>
                    </div>
                </div>
            </section>

            <section class="trend-summary-card" id="trendSummaryCard" hidden aria-label="Angka kunci tren">
                <div class="trend-summary" id="trendSummary" hidden>
                    <article class="trend-stat">
                        <div class="trend-stat-heading">
                            <p class="trend-stat-label">Total qty</p>
                        </div>
                        <p class="trend-stat-value" id="trendTotal">0 m</p>
                        <p class="trend-stat-note" id="trendTotalNote"></p>
                    </article>
                    <article class="trend-stat">
                        <div class="trend-stat-heading">
                            <p class="trend-stat-label" id="trendAverageLabel">Rata-rata per hari</p>
                        </div>
                        <p class="trend-stat-value" id="trendAverage">0 m</p>
                        <p class="trend-stat-note" id="trendAverageNote"></p>
                    </article>
                    <article class="trend-stat">
                        <div class="trend-stat-heading">
                            <p class="trend-stat-label">Puncak</p>
                        </div>
                        <p class="trend-stat-value" id="trendPeak">-</p>
                        <p class="trend-stat-note" id="trendPeakNote"></p>
                    </article>
                    <article class="trend-stat" id="trendTrendCard">
                        <div class="trend-stat-heading">
                            <p class="trend-stat-label"
                                title="Dibandingkan antara paruh kedua dan paruh pertama periode yang ditampilkan.">Tren
                            </p>
                        </div>
                        <p class="trend-stat-value" id="trendChange">—</p>
                        <p class="trend-stat-note" id="trendTrendNote"></p>
                        <p class="trend-stat-status" id="trendStatus"></p>
                    </article>
                </div>
                <div class="trend-contributions" id="trendContributions" hidden></div>
            </section>

            <p class="trend-message" id="trendLoading" hidden>Memuat tren defect...</p>
            <p class="trend-message trend-error" id="trendError" hidden>Gagal memuat tren defect.</p>
            <div class="trend-empty-state trend-message" id="trendEmpty" hidden>
                <span class="trend-empty-icon" aria-hidden="true">⌁</span>
                <strong>Tidak ada data defect pada rentang ini</strong>
                <span>Coba pilih rentang tanggal lain atau defect yang berbeda.</span>
            </div>
            <div class="trend-chart" id="trendChart" aria-label="Grafik tren defect"></div>

            <section class="trend-photos" id="trendPhotos" hidden aria-label="Foto defect pada bucket terpilih">
                <header class="trend-photos-header">
                    <div>
                        <h4 id="trendPhotosTitle">Foto Defect</h4>
                        <p id="trendPhotosInfo" class="photo-info"></p>
                    </div>
                    <button type="button" class="trend-secondary-button" id="trendPhotosClose">Tutup panel</button>
                </header>
                <p class="trend-message" id="trendPhotosLoading" hidden>Memuat foto defect...</p>
                <p class="trend-message trend-error" id="trendPhotosError" hidden>Gagal memuat foto defect.</p>
                <div class="photo-grid trend-photo-grid" id="trendPhotoGrid"></div>
                <button type="button" class="trend-secondary-button trend-more-button" id="trendPhotosMore" hidden>
                    Muat lebih banyak
                </button>
            </section>
        </div>
    </div>
</div>

@php
$dashboardConfig = [
'prod' => $prod,
'flow' => $flow,
'quality' => $quality,
'acc' => $acc,
'accSummary' => $accSummary,
'productionAchievementInitial' => $productionAchievementInitial,
'productionTodayInitial' => $productionTodayInitial,
'productionMonthlyInitial' => $productionMonthlyInitial,
'qualityParetoInitial' => $qualityParetoInitial,
'today' => now('Asia/Jakarta')->toDateString(),
'absentInit' => [
'rows' => $absent->values(),
'label' => $absLabel,
'count' => $absent->count(),
],
'moralityAbsentInit' => [
'rows' => $moralityAbsent->values(),
'label' => $moralityAbsLabel,
'count' => $moralityAbsent->count(),
],
'flowPerMonth' => $flowR['perMonth'],
'qualityPerMonth' => $qualityR['perMonth'],
'safetyUrl' => route('dashboard.safety'),
'safetyAccidentsUrl' => route('dashboard.safety.accidents'),
'photosUrl' => route('dashboard.photos'),
'chartUrl' => route('dashboard.chart', ['chart' => '__NAME__']),
'qualityParetoUrl' => route('dashboard.quality.pareto'),
'qualityTrendUrl' => route('dashboard.quality.trend'),
'qualityTrendTypesUrl' => route('dashboard.quality.trend.types'),
'productionAchievementUrl' => route('dashboard.production.achievement'),
'productionTodayUrl' => route('dashboard.production.today'),
'productionDowntimeUrl' => route('dashboard.production.downtime'),
'productionMonthlyUrl' => route('dashboard.production.monthly'),
'absentUrl' => route('dashboard.absent'),
];
@endphp
<script type="application/json" id="dashboard-config">
    @json($dashboardConfig)
</script>
@endsection

@section('script')
<script defer src="https://cdn.jsdelivr.net/npm/apexcharts@8.3.1"></script>
@vite(['resources/css/dashboard.css', 'resources/js/dashboard.js'])
@endsection