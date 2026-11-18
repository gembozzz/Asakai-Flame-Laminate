<?php

namespace App\Http\Controllers;

use App\Exports\SchJoinWipExport;
use App\Models\SchJoinWip;
use App\Models\SchProdHeader;
use App\Services\SchJoinWipPresentationService;
use App\Services\SchJoinWipStockAvailabilityService;
use App\Support\PdfReport;
use App\Support\ScheduleCode;
use App\Support\ScheduleQrCode;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Facades\Excel;

class SchJoinWipController extends Controller
{
    public function index(Request $request)
    {
        $this->validateFilters($request);
        $headers = $this->filteredHeadersQuery($request)
            ->orderByDesc('schedule_date')
            ->orderBy('shift')
            ->paginate(8)
            ->withQueryString();
        $presentation = app(SchJoinWipPresentationService::class);
        $allRows = $presentation->aggregate($this->currentJoinWipsQuery()->get());
        $stockIndicators = app(SchJoinWipStockAvailabilityService::class)->calculate($allRows);

        foreach ($headers as $header) {
            $headerRows = $allRows
                ->filter(fn (SchJoinWip $row): bool => $row->productionRow?->header?->prod_id === $header->prod_id);
            $header->setRelation(
                'items',
                $presentation->filter(
                    $headerRows,
                    null,
                    null,
                    $request->input('search'),
                ),
            );
        }

        return view('sch-join-wip.index', [
            'headers' => $headers,
            'filters' => $request->only(['start_date', 'end_date', 'search']),
            'stockIndicators' => $stockIndicators,
        ]);
    }

    public function data(Request $request)
    {
        $this->validateFilters($request);
        $presentation = app(SchJoinWipPresentationService::class);
        $allRows = $presentation->aggregate($this->currentJoinWipsQuery()->get());
        $filteredRows = $presentation->filter(
            $allRows,
            $request->input('start_date'),
            $request->input('end_date'),
            $request->input('search'),
        )->sortBy([
            ['tanggal', 'asc'],
            ['no_urut', 'asc'],
        ])->values();
        $length = min(max((int) $request->input('length', 25), 1), 100);
        $rows = $filteredRows->slice(max((int) $request->input('start', 0), 0), $length)->values();
        $stockIndicators = app(SchJoinWipStockAvailabilityService::class)->calculate($allRows);

        return response()->json([
            'draw' => max((int) $request->input('draw', 0), 0),
            'recordsTotal' => $allRows->count(),
            'recordsFiltered' => $filteredRows->count(),
            'data' => $rows->map(fn (SchJoinWip $row): array => $this->rowData($row, $stockIndicators))->values(),
        ]);
    }

    public function export(Request $request)
    {
        $this->validateFilters($request);
        $presentation = app(SchJoinWipPresentationService::class);
        $allRows = $presentation->aggregate($this->currentJoinWipsQuery()->get());
        $rows = $this->numberPrintRows($presentation->filter(
            $allRows,
            $request->input('start_date'),
            $request->input('end_date'),
            $request->input('search'),
        ));
        $stockIndicators = app(SchJoinWipStockAvailabilityService::class)->calculate($allRows);

        return Excel::download(
            new SchJoinWipExport($rows, $stockIndicators),
            'schedule-join-wip.xlsx',
        );
    }

    public function exportPdf(Request $request, PdfReport $pdf)
    {
        $this->validateFilters($request);
        $presentation = app(SchJoinWipPresentationService::class);
        $allRows = $presentation->aggregate($this->currentJoinWipsQuery()->get());
        $rows = $this->numberPrintRows($presentation->filter(
            $allRows,
            $request->input('start_date'),
            $request->input('end_date'),
            $request->input('search'),
        ));
        $pdf->assertRowCount($rows->count());
        $stockIndicators = app(SchJoinWipStockAvailabilityService::class)->calculate($allRows);

        return $pdf->stream('pdf.reports.sch-join-wip', [
            'rows' => $rows,
            'qrCodes' => $rows
                ->map(fn (SchJoinWip $row) => $row->productionRow?->header?->prod_id)
                ->filter()
                ->unique()
                ->mapWithKeys(fn (string $prodId) => [
                    $prodId => ScheduleQrCode::dataUri(ScheduleCode::toJoinWip($prodId)),
                ])
                ->all(),
            'stockIndicators' => $stockIndicators,
            'filters' => $request->only(['start_date', 'end_date', 'search']),
            'summary' => [
                'Jumlah baris' => $rows->count(),
                'Total roll' => (int) $rows->sum('roll'),
                'Total meter' => (float) $rows->sum('meter'),
            ],
        ], 'Schedule Join WIP', 'landscape');
    }

    private function validateFilters(Request $request): void
    {
        if (is_array($request->input('search'))) {
            $request->merge(['search' => $request->input('search.value', '')]);
        }

        $request->validate([
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'search' => ['nullable', 'string', 'max:255'],
        ]);
    }

    private function filteredHeadersQuery(Request $request)
    {
        return $this->latestHeadersQuery()
            ->when($request->input('start_date'), fn ($query, $date) => $query->whereDate('schedule_date', '>=', $date))
            ->when($request->input('end_date'), fn ($query, $date) => $query->whereDate('schedule_date', '<=', $date))
            ->when($request->input('search'), fn ($query, $search) => $query->whereHas('items.joinWip', fn ($joinWips) => $this->applySearch($joinWips, $search)));
    }

    private function applySearch($query, string $search)
    {
        return $query->where(function ($query) use ($search): void {
            foreach ([
                'wip_code',
                'foam_code',
                'type_foam',
                'width',
                'thickness',
                'scrim',
                'scrim_code',
                'scrim_width',
                'wip_ft',
            ] as $column) {
                $query->orWhere($column, 'like', '%'.$search.'%');
            }
        });
    }

    private function latestHeadersQuery()
    {
        return SchProdHeader::query()->whereRaw(
            'revisi = (SELECT MAX(latest.revisi) FROM sch_prod_headers AS latest WHERE latest.schedule_date = sch_prod_headers.schedule_date AND latest.shift = sch_prod_headers.shift)'
        )->whereHas('items.joinWip');
    }

    private function currentJoinWipsQuery()
    {
        return SchJoinWip::query()
            ->with('productionRow.header')
            ->whereHas('productionRow.header', fn ($headers) => $headers->whereRaw(
                'revisi = (SELECT MAX(latest.revisi) FROM sch_prod_headers AS latest WHERE latest.schedule_date = sch_prod_headers.schedule_date AND latest.shift = sch_prod_headers.shift)'
            ));
    }

    private function rowData(SchJoinWip $row, array $stockIndicators): array
    {
        return [
            'id' => $row->id,
            'tanggal' => $row->tanggal?->format('Y-m-d'),
            'no_urut' => $row->no_urut,
            'wip_code' => $row->wip_code,
            'specification_conflict' => (bool) $row->getAttribute('presentation_specification_conflict'),
            'source_row_count' => (int) $row->getAttribute('presentation_source_count'),
            'source_rows' => $row->getAttribute('presentation_source_details'),
            'foam_code' => $row->foam_code,
            'specification_incomplete' => ! $row->hasCompleteSpecification(),
            'type_foam' => $row->type_foam,
            'width' => $row->width,
            'thickness' => $row->thickness,
            'scrim' => $row->scrim,
            'scrim_code' => $row->scrim_code,
            'scrim_width' => $row->scrim_width,
            'wip_ft' => $row->wip_ft,
            'roll' => $row->roll,
            'meter' => $row->meter,
            'actual_meter' => $row->actual_meter,
            'status' => $row->actualMeterDisplay(),
            'actual_roll' => $row->actual_roll,
            'stock' => $stockIndicators[$row->id] ?? null,
            'production_url' => route('sch-prod.edit', $row->sch_prod_id),
        ];
    }

    private function numberPrintRows(Collection $rows): Collection
    {
        return $rows
            ->sortBy([
                ['tanggal', 'asc'],
                ['no_urut', 'asc'],
            ])
            ->values()
            ->each(fn (SchJoinWip $row, int $index) => $row->setAttribute('print_no', $index + 1));
    }
}
