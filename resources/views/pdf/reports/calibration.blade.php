@extends('pdf.layouts.report')

@section('report-content')
<h2 class="report-section-title">{{ $title }}</h2>
<table class="report-table">
    <thead><tr>@foreach ($headings as $heading)<th>{{ $heading }}</th>@endforeach</tr></thead>
    <tbody>
        @forelse ($rows as $row)
        <tr>@foreach ($row as $value)<td>{{ $value }}</td>@endforeach</tr>
        @empty
        <tr><td class="empty-state" colspan="{{ count($headings) }}">Tidak ada data.</td></tr>
        @endforelse
    </tbody>
</table>
@endsection
