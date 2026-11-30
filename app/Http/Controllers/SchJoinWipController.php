<?php

namespace App\Http\Controllers;

use App\Exports\SchProdExport;
use App\Models\SchJoinWip;
use App\Models\SchProdHeader;
use App\Services\SchJoinWipPresentationService;
use App\Services\SchJoinWipStockAvailabilityService;
use App\Services\SchProdDisplayService;
use App\Services\SchProdPrintFormatter;
use App\Support\PdfReport;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\Request;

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
        $headers = $this->printHeaders($request);
        app(SchProdDisplayService::class)->prepare($headers);
        $schedules = app(SchProdPrintFormatter::class)->prepare($headers);
        $allRows = app(SchJoinWipPresentationService::class)->aggregate($this->currentJoinWipsQuery()->get());
        $stockIndicators = app(SchJoinWipStockAvailabilityService::class)->calculate($allRows);
        $firstSchedule = $schedules->first();

        return (new SchProdExport($schedules, $stockIndicators))->download(
            app(SchProdController::class)->schedulePrintFilename($firstSchedule),
        );
    }

    public function exportPdf(Request $request, PdfReport $pdf)
    {
        $this->validateFilters($request);
        $headers = $this->printHeaders($request);
        app(SchProdDisplayService::class)->prepare($headers);
        $items = $headers->flatMap(fn (SchProdHeader $header) => $header->displayRows);
        $pdf->assertRowCount($items->count());
        $schedules = app(SchProdPrintFormatter::class)->prepare($headers);

        return $pdf->stream('pdf.reports.sch-prod', [
            'schedule' => $schedules->first(),
            'schedules' => $schedules,
            'qrCodes' => app(SchProdController::class)->scheduleQrCodes($headers),
            'schedulePrint' => true,
            'filters' => $request->only(['start_date', 'end_date', 'search']),
        ], 'Schedule Produksi', 'landscape', app(SchProdController::class)->schedulePrintFilename(
            $schedules->first(),
            'pdf',
        ), true);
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

    private function filteredHeadersQuery(Request $request): EloquentBuilder
    {
        return $this->latestHeadersQuery()
            ->when($request->input('start_date'), fn (EloquentBuilder $query, mixed $date) => $query->whereDate('schedule_date', '>=', $date))
            ->when($request->input('end_date'), fn (EloquentBuilder $query, mixed $date) => $query->whereDate('schedule_date', '<=', $date))
            ->when($request->input('search'), fn (EloquentBuilder $query, mixed $search) => $query->whereHas(
                'items.joinWip',
                fn (EloquentBuilder $joinWips) => $this->applySearch($joinWips, (string) $search),
            ));
    }

    private function printHeaders(Request $request)
    {
        return $this->filteredHeadersQuery($request)
            ->with(['items' => fn (HasMany $query) => $query
                ->with(['joinWip', 'segments', 'slices.segments'])
                ->orderBy('start_time')
                ->orderBy('no_urut')])
            ->orderBy('schedule_date')
            ->orderBy('shift')
            ->get();
    }

    private function applySearch(EloquentBuilder $query, string $search): EloquentBuilder
    {
        return $query->where(function (EloquentBuilder $query) use ($search): void {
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

    private function latestHeadersQuery(): EloquentBuilder
    {
        return SchProdHeader::query()->whereRaw(
            'id = (SELECT latest.id FROM sch_prod_headers AS latest WHERE latest.schedule_date = sch_prod_headers.schedule_date AND latest.shift = sch_prod_headers.shift ORDER BY latest.id DESC LIMIT 1)'
        )->whereHas('items.joinWip');
    }

    private function currentJoinWipsQuery(): EloquentBuilder
    {
        return SchJoinWip::query()
            ->with('productionRow.header')
            ->whereHas('productionRow.header', fn ($headers) => $headers->whereRaw(
                'id = (SELECT latest.id FROM sch_prod_headers AS latest WHERE latest.schedule_date = sch_prod_headers.schedule_date AND latest.shift = sch_prod_headers.shift ORDER BY latest.id DESC LIMIT 1)'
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
}
