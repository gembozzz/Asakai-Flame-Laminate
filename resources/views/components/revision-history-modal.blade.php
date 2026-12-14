<div id="sch-prod-revision-modal"
    class="fixed inset-0 z-[1000000] hidden items-center justify-center overflow-y-auto bg-gray-900/50 p-2 sm:p-4"
    style="z-index: 2147483647 !important"
    role="dialog" aria-modal="true" aria-labelledby="sch-prod-revision-modal-title" aria-hidden="true">
    <section data-revision-modal-panel
        class="my-auto flex max-h-[calc(100dvh-1rem)] w-full max-w-[42rem] flex-col overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-xl dark:border-gray-800 dark:bg-gray-900 sm:max-h-[calc(100dvh-2rem)]">
        <header class="flex shrink-0 items-start justify-between gap-4 border-b border-gray-100 px-4 py-3 dark:border-gray-800 sm:px-5">
            <div class="min-w-0">
                <h2 id="sch-prod-revision-modal-title" class="text-base font-semibold text-gray-800 dark:text-white/90"></h2>
                <p id="sch-prod-revision-modal-subtitle" class="mt-0.5 hidden text-xs text-gray-500 dark:text-gray-400"></p>
            </div>
            <div class="flex shrink-0 items-center gap-2">
                @can('sch-prod.view')
                <a data-revision-export-excel href="#"
                    class="hidden items-center gap-2 rounded-lg bg-success-500 px-3 py-2 text-xs font-medium text-white shadow-theme-xs transition hover:bg-success-600">
                    Download Excel
                </a>
                <a data-revision-export-pdf href="#" target="_blank" rel="noopener"
                    class="hidden items-center gap-2 rounded-lg border border-gray-300 bg-gray-50 px-3 py-2 text-xs font-medium text-gray-700 shadow-theme-xs transition hover:bg-gray-100 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-300 dark:hover:bg-gray-700">
                    Print PDF
                </a>
                @endcan
                <button type="button" data-revision-modal-close aria-label="Tutup modal"
                    class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg text-gray-500 transition hover:bg-gray-100 hover:text-gray-700 focus:outline-none focus:ring-2 focus:ring-brand-500/30 dark:text-gray-400 dark:hover:bg-gray-800 dark:hover:text-white">
                    <svg class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                        <path fill-rule="evenodd" d="M4.22 4.22a.75.75 0 0 1 1.06 0L10 8.94l4.72-4.72a.75.75 0 1 1 1.06 1.06L11.06 10l4.72 4.72a.75.75 0 0 1-1.06 1.06L10 11.06l-4.72 4.72a.75.75 0 0 1-1.06-1.06L8.94 10 4.22 5.28a.75.75 0 0 1 0-1.06Z" clip-rule="evenodd" />
                    </svg>
                </button>
            </div>
        </header>
        <div id="sch-prod-revision-modal-content"
            class="min-h-0 flex-1 overflow-y-auto overscroll-contain px-3 py-3 sm:px-4 sm:py-4"
            aria-live="polite"></div>
        <footer class="flex shrink-0 justify-end gap-2 border-t border-gray-100 px-4 py-3 dark:border-gray-800 sm:px-5">
            <button type="button" data-revision-modal-back
                class="hidden h-9 items-center justify-center rounded-lg border border-gray-300 bg-white px-3.5 text-xs font-medium text-gray-700 shadow-theme-xs transition hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-brand-500/20 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 dark:hover:bg-gray-800">
                Kembali ke riwayat
            </button>
            <button type="button" data-revision-modal-close
                class="inline-flex h-9 items-center justify-center rounded-lg bg-brand-500 px-4 text-xs font-medium text-white shadow-theme-xs transition hover:bg-brand-600 focus:outline-none focus:ring-2 focus:ring-brand-500/30">
                Tutup
            </button>
        </footer>
    </section>
</div>
