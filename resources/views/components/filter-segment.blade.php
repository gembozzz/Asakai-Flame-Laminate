@props([
    'label',
    'name',
    'defaultValue' => '',
    'selectedValue' => null,
    'inputId' => null,
    'firstValue' => '',
    'firstLabel' => '',
    'secondValue' => null,
    'secondLabel' => null,
    'thirdValue' => null,
    'thirdLabel' => null,
    'fourthValue' => null,
    'fourthLabel' => null,
])

@php
    $selectedValue = $selectedValue ?? request()->input($name, $defaultValue);
    $isValidValue = $selectedValue === $firstValue
        || ($secondValue !== null && $selectedValue === $secondValue)
        || ($thirdValue !== null && $selectedValue === $thirdValue)
        || ($fourthValue !== null && $selectedValue === $fourthValue);

    if (! $isValidValue) {
        $selectedValue = $defaultValue;
    }
@endphp

<div data-filter-segment data-default="{{ $defaultValue }}" class="filter-bar__field filter-bar__field--segment min-w-fit">
    <span class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-400">{{ $label }}</span>
    <input type="hidden" data-segment-value name="{{ $name }}" value="{{ $selectedValue }}" @if ($inputId) id="{{ $inputId }}" @endif>
    <div class="inline-flex h-9 shrink-0 items-center rounded-lg border border-gray-200 bg-gray-50 p-0.5 dark:border-gray-700 dark:bg-gray-800"
        role="radiogroup" aria-label="{{ $label }}">
        <button type="button" data-segment-option="{{ $firstValue }}" role="radio"
            aria-checked="{{ $selectedValue === $firstValue ? 'true' : 'false' }}"
            tabindex="{{ $selectedValue === $firstValue ? '0' : '-1' }}"
            class="inline-flex h-8 items-center justify-center rounded-md px-2 text-sm font-medium transition hover:bg-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 dark:hover:bg-white/5 {{ $selectedValue === $firstValue ? 'bg-brand-50 text-brand-600 dark:bg-brand-500/15 dark:text-brand-400' : 'text-gray-500 dark:text-gray-400' }}">
            {{ $firstLabel }}
        </button>
        @if ($secondValue !== null)
        <button type="button" data-segment-option="{{ $secondValue }}" role="radio"
            aria-checked="{{ $selectedValue === $secondValue ? 'true' : 'false' }}"
            tabindex="{{ $selectedValue === $secondValue ? '0' : '-1' }}"
            class="inline-flex h-8 items-center justify-center rounded-md px-2 text-sm font-medium transition hover:bg-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 dark:hover:bg-white/5 {{ $selectedValue === $secondValue ? 'bg-brand-50 text-brand-600 dark:bg-brand-500/15 dark:text-brand-400' : 'text-gray-500 dark:text-gray-400' }}">
            {{ $secondLabel }}
        </button>
        @endif
        @if ($thirdValue !== null)
        <button type="button" data-segment-option="{{ $thirdValue }}" role="radio"
            aria-checked="{{ $selectedValue === $thirdValue ? 'true' : 'false' }}"
            tabindex="{{ $selectedValue === $thirdValue ? '0' : '-1' }}"
            class="inline-flex h-8 items-center justify-center rounded-md px-2 text-sm font-medium transition hover:bg-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 dark:hover:bg-white/5 {{ $selectedValue === $thirdValue ? 'bg-brand-50 text-brand-600 dark:bg-brand-500/15 dark:text-brand-400' : 'text-gray-500 dark:text-gray-400' }}">
            {{ $thirdLabel }}
        </button>
        @endif
        @if ($fourthValue !== null)
        <button type="button" data-segment-option="{{ $fourthValue }}" role="radio"
            aria-checked="{{ $selectedValue === $fourthValue ? 'true' : 'false' }}"
            tabindex="{{ $selectedValue === $fourthValue ? '0' : '-1' }}"
            class="inline-flex h-8 items-center justify-center rounded-md px-2 text-sm font-medium transition hover:bg-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 dark:hover:bg-white/5 {{ $selectedValue === $fourthValue ? 'bg-brand-50 text-brand-600 dark:bg-brand-500/15 dark:text-brand-400' : 'text-gray-500 dark:text-gray-400' }}">
            {{ $fourthLabel }}
        </button>
        @endif
    </div>
</div>
