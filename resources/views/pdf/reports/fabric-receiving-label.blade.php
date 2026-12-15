<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <style>
        @page { size: 100mm 50mm; margin: 0; }
        html, body { width: 100mm; height: 50mm; margin: 0; padding: 0; }
        body { color: #000; background: #fff; font-family: "DejaVu Sans", sans-serif; }
        .label { box-sizing: border-box; position: relative; width: 100mm; height: 50mm; overflow: hidden; }
        .page-break { page-break-after: always; }
        .qr { position: absolute; top: 10mm; left: 6.5mm; width: 30mm; height: 30mm; }
        .content { position: absolute; top: 11.5mm; right: 2mm; bottom: 4mm; left: 40mm; overflow: hidden; }
        .title, .line { overflow: hidden; overflow-wrap: break-word; }
        .title { max-height: 8.4mm; line-height: 4.2mm; }
        .line { max-height: 6.4mm; line-height: 3.2mm; }
        .title { margin-bottom: 1mm; font-weight: bold; }
        .line { margin-bottom: 0.6mm; }
        .receiving-no { position: absolute; right: 2mm; bottom: 1mm; left: 40mm; overflow: hidden; font-size: 6pt; text-align: right; white-space: nowrap; }
    </style>
</head>
<body>
    @foreach ($labels as $label)
    <div class="label{{ $loop->last ? '' : ' page-break' }}">
        <img class="qr" src="{{ $label['qr_code'] }}" alt="QR {{ $label['receiving_no'] }}">
        <div class="content">
            <div class="title" style="font-size: {{ $label['title_font_size'] }}pt">{{ $label['title'] }}</div>
            @foreach ($label['lines'] as $lineIndex => $line)
            <div class="line" style="font-size: {{ $label['line_font_sizes'][$lineIndex] }}pt">{{ $line }}</div>
            @endforeach
        </div>
        <div class="receiving-no">{{ $label['receiving_no'] }}</div>
    </div>
    @endforeach
</body>
</html>
