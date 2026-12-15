<section
    class="dash-card quality-calendar-card rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]"
    data-quality-calendar data-calendar-type="{{ $type }}"
    data-calendar-url="{{ route('dashboard.quality-calendar') }}">
    <div class="dash-head quality-calendar-header">
        <div>
            <h3 class="dash-title text-gray-800 dark:text-white/90">Kalender Defect</h3>
            <p class="dash-sub" data-calendar-month></p>
        </div>
        <div class="quality-calendar-navigation">
            <button type="button" data-calendar-previous aria-label="Bulan sebelumnya"
                class="quality-calendar-nav-button">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                    <path d="m15 18-6-6 6-6" stroke="currentColor" stroke-width="2" stroke-linecap="round"
                        stroke-linejoin="round" />
                </svg>
            </button>
            <button type="button" data-calendar-next aria-label="Bulan berikutnya" class="quality-calendar-nav-button">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                    <path d="m9 18 6-6-6-6" stroke="currentColor" stroke-width="2" stroke-linecap="round"
                        stroke-linejoin="round" />
                </svg>
            </button>
        </div>
    </div>
    <div class="quality-calendar-weekdays" aria-hidden="true">
        <span>Sen</span>
        <span>Sel</span>
        <span>Rab</span>
        <span>Kam</span>
        <span>Jum</span>
        <span>Sab</span>
        <span>Min</span>
    </div>
    <div class="quality-calendar-days" data-calendar-days role="grid"></div>
    <p class="quality-calendar-status" data-calendar-status role="status" aria-live="polite"></p>
    <div class="quality-calendar-legend">
        @if ($type === 'external')
        <span class="quality-calendar-legend-item">
            <span class="quality-calendar-swatch quality-calendar-swatch-defect" aria-hidden="true"></span>
            Claim
        </span>
        <span class="quality-calendar-legend-item">
            <span class="quality-calendar-swatch quality-calendar-swatch-complain" aria-hidden="true"></span>
            Complain
        </span>
        <span class="quality-calendar-legend-item">
            <span class="quality-calendar-swatch quality-calendar-swatch-clear" aria-hidden="true"></span>
            Normal
        </span>
        @else
        <span class="quality-calendar-legend-item">
            <span class="quality-calendar-swatch quality-calendar-swatch-defect" aria-hidden="true"></span>
            Ada defect
        </span>
        <span class="quality-calendar-legend-item">
            <span class="quality-calendar-swatch quality-calendar-swatch-clear" aria-hidden="true"></span>
            Tidak ada defect
        </span>
        @endif
        <span class="quality-calendar-legend-item">
            <span class="quality-calendar-swatch quality-calendar-swatch-default" aria-hidden="true"></span>
            Libur/belum ada data
        </span>
    </div>
</section>