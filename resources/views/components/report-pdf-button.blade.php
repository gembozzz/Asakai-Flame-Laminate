@props(['url', 'id' => null])

<a @if ($id) id="{{ $id }}" @endif
    href="{{ $url }}" target="_blank" rel="noopener"
    data-report-pdf data-report-pdf-url="{{ $url }}"
    class="inline-flex h-10 shrink-0 items-center justify-center gap-2 rounded-lg border border-gray-300 bg-gray-50 px-4 text-sm font-medium text-gray-700 shadow-theme-xs transition hover:bg-gray-100 dark:border-gray-500 dark:bg-gray-700 dark:text-white dark:hover:bg-gray-600">
    <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
        <path d="M5 2.5A1.5 1.5 0 0 0 3.5 4v12A1.5 1.5 0 0 0 5 17.5h10a1.5 1.5 0 0 0 1.5-1.5V7l-4.5-4.5H5Zm6.5 1.75L14.75 7.5H12a.5.5 0 0 1-.5-.5V4.25ZM5 4h5v3a1.5 1.5 0 0 0 1.5 1.5h3.5V16H5V4Z" />
        <path d="M6.5 11a.5.5 0 0 1 .5-.5h6a.5.5 0 0 1 0 1H7a.5.5 0 0 1-.5-.5Zm0 2.5A.5.5 0 0 1 7 13h6a.5.5 0 0 1 0 1H7a.5.5 0 0 1-.5-.5Z" />
    </svg>
    Print PDF
</a>
