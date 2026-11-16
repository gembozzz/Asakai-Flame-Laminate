<?php

namespace App\Http\Controllers;

use App\Exports\SchJoinWipExport;
use App\Models\SchJoinWip;
use App\Models\SchProdHeader;
use App\Models\SchWip;
use App\Services\SchJoinWipPresentationService;
use App\Services\SchJoinWipPrintFormatter;
use App\Services\SchJoinWipStockAvailabilityService;
use App\Support\PdfReport;
use App\Support\ScheduleCode;
use App\Support\ScheduleQrCode;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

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
        $rows = $presentation->filter(
            $allRows,
            $request->input('start_date'),
            $request->input('end_date'),
            $request->input('search'),
        );
        $stockIndicators = app(SchJoinWipStockAvailabilityService::class)->calculate($allRows);
        $printData = app(SchJoinWipPrintFormatter::class)->prepare(
            $rows,
            $stockIndicators,
            $this->scheduleWipRows($rows),
        );

        return (new SchJoinWipExport($printData))->download('schedule-join-wip.xlsx');
    }

    public function exportPdf(Request $request, PdfReport $pdf)
    {
        $this->validateFilters($request);
        $presentation = app(SchJoinWipPresentationService::class);
        $allRows = $presentation->aggregate($this->currentJoinWipsQuery()->get());
        $rows = $presentation->filter(
            $allRows,
            $request->input('start_date'),
            $request->input('end_date'),
            $request->input('search'),
        );
        $pdf->assertRowCount($rows->count());
        $stockIndicators = app(SchJoinWipStockAvailabilityService::class)->calculate($allRows);
        $printData = app(SchJoinWipPrintFormatter::class)->prepare(
            $rows,
            $stockIndicators,
            $this->scheduleWipRows($rows),
        );
        $groups = array_map(static function (array $group): array {
            $prodId = $group['prod_id'];
            $group['qr_code'] = $prodId !== ''
                ? ScheduleQrCode::dataUri(ScheduleCode::toJoinWip($prodId))
                : null;

            return $group;
        }, $printData['groups']);

        return Pdf::loadView('pdf.reports.sch-join-wip', [
            'groups' => $groups,
            'layout' => $printData['layout'],
        ])->setPaper('a4', 'landscape')->stream('schedule-join-wip.pdf');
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

    private function scheduleWipRows($rows)
    {
        if ($rows->isEmpty() || ! Schema::hasTable('sch_wips') || ! Schema::hasTable('sch_wip_headers')) {
            return collect();
        }

        $dates = $rows
            ->map(fn (SchJoinWip $row): string => $row->tanggal?->format('Y-m-d') ?? (string) $row->tanggal)
            ->unique()
            ->values()
            ->all();

        return SchWip::query()
            ->with('header')
            ->whereIn('wip_code', $rows->pluck('wip_code')->filter()->unique()->values())
            ->whereHas('header', fn ($headers) => $headers
                ->whereIn('schedule_date', $dates)
                ->whereNull('archived_at'))
            ->get();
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
