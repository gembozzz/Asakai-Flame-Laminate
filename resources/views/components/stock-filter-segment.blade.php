@props(['legacyStatus' => false, 'label' => 'Status'])

@php
    $selectedStock = request()->input('stock');
    if (! in_array($selectedStock, ['available', 'empty', 'all'], true)) {
        if ($legacyStatus && request()->query->has('status')) {
            $selectedStock = match (request()->input('status')) {
                'in_stock' => 'available',
                'issued' => 'empty',
                default => 'all',
            };
        } elseif ($legacyStatus && request()->boolean('show_cancelled')) {
            $selectedStock = 'all';
        } else {
            $selectedStock = request()->boolean('show_zero') || request()->boolean('show_empty')
                ? 'all'
                : 'available';
        }
    }
@endphp

<x-filter-segment
    :label="$label"
    name="stock"
    default-value="available"
    :selected-value="$selectedStock"
    first-value="available"
    first-label="Tersedia"
    second-value="empty"
    second-label="Kosong"
    third-value="all"
    third-label="Semua" />
