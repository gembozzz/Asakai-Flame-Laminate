<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <style>
        @page { margin: 4mm; }
        body { color: #111827; font-family: "DejaVu Sans", sans-serif; font-size: 8pt; margin: 0; }
        .label { border: 1px solid #111827; padding: 5mm; width: 100%; }
        .top { border-bottom: 1px solid #9ca3af; padding-bottom: 3mm; }
        .code { font-size: 16pt; font-weight: bold; }
        .row { border-bottom: 0.4px solid #d1d5db; padding: 2mm 0; }
        .key { color: #4b5563; display: inline-block; width: 27mm; }
        .qr { float: right; height: 30mm; width: 30mm; }
        .small { color: #4b5563; font-size: 7pt; }
    </style>
</head>
<body>
    <div class="label">
        <div class="top">
            <img class="qr" src="{{ $qrCode }}" alt="QR {{ $finishGood->fg_code }}">
            <div class="small">PT INOAC POLYTECHNO INDONESIA</div>
            <div class="code">{{ $finishGood->fg_code }}</div>
            <div class="small">{{ $finishGood->production_date?->format('d/m/Y') }} · Shift {{ $finishGood->shift }}</div>
        </div>
        <div class="row"><span class="key">Customer</span>{{ $finishGood->customer ?: '-' }}</div>
        <div class="row"><span class="key">Fabric / Color</span>{{ $finishGood->fabric ?: '-' }} / {{ $finishGood->color ?: '-' }}</div>
        <div class="row"><span class="key">FT / Size Foam</span>{{ $finishGood->ft ?: '-' }} / {{ $finishGood->size_foam ?: '-' }}</div>
        <div class="row"><span class="key">Lot Fabric</span>{{ $finishGood->lot_fabric }}</div>
        <div class="row"><span class="key">Lot Foaming</span>{{ $finishGood->lot_foaming ?: '-' }}</div>
        <div class="row"><span class="key">Qty Awal / Sisa</span>{{ number_format((float) $finishGood->qty_initial, 2, '.', '') }} / {{ number_format((float) $finishGood->qty_remaining, 2, '.', '') }} m</div>
    </div>
</body>
</html>
