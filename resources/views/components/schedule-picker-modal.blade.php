@props([
    'modalId',
    'titleId',
    'title',
    'subtitle',
    'errorId',
    'closeButtonClass',
    'errorMessage',
    'panelClass' => 'max-w-5xl',
    'panelStyle' => '',
])

<div id="{{ $modalId }}"
    class="schedule-picker-overlay fixed inset-0 z-[1000000] hidden items-center justify-center overflow-y-auto bg-gray-900/50 p-4 sm:p-6"
    style="z-index: 2147483647;"
    role="dialog" aria-modal="true" aria-labelledby="{{ $titleId }}">
    <div
        class="schedule-picker-panel relative flex max-h-[calc(100dvh-2rem)] w-full flex-col overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-xl dark:border-gray-800 dark:bg-gray-900 {{ $panelClass }}"
        @if ($panelStyle) style="{{ $panelStyle }}" @endif>
        <div
            class="flex shrink-0 items-center justify-between border-b border-gray-100 px-5 py-4 dark:border-gray-800 sm:px-6">
            <div>
                <h2 id="{{ $titleId }}" class="text-lg font-semibold text-gray-800 dark:text-white/90">{{ $title }}</h2>
                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ $subtitle }}</p>
            </div>
            <button type="button"
                class="schedule-picker-close {{ $closeButtonClass }} flex h-9 w-9 shrink-0 items-center justify-center rounded-lg text-gray-400 transition hover:bg-gray-100 hover:text-gray-700 dark:hover:bg-gray-800 dark:hover:text-white"
                aria-label="Tutup {{ $title }}">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                    <path d="m6 6 12 12M18 6 6 18" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" />
                </svg>
            </button>
        </div>
        <div class="min-h-0 flex-1 overflow-auto px-5 py-5 sm:px-6">
            <p id="{{ $errorId }}" class="mb-3 hidden text-sm text-error-500" role="alert">{{ $errorMessage }}</p>
            {{ $slot }}
        </div>
    </div>
</div>
