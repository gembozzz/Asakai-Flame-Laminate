<?php

namespace App\Support;

use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response;

class PdfReport
{
    public function stream(
        string $view,
        array $data,
        string $title,
        string $orientation = 'landscape',
        ?string $filename = null,
        bool $printPageNumberOnly = false,
    ): Response {
        if (! in_array($orientation, ['portrait', 'landscape'], true)) {
            throw new InvalidArgumentException('PDF orientation must be portrait or landscape.');
        }

        $printedAt = CarbonImmutable::now('Asia/Jakarta');
        $pdf = Pdf::loadView($view, array_merge($data, [
            'title' => $title,
            'printedAt' => $printedAt,
            'printedBy' => Auth::user()?->name ?? '-',
            'period' => $this->period($data['filters'] ?? []),
            'activeFilters' => $this->activeFilters($data['filters'] ?? []),
            'logo' => $this->logoUri(),
        ]))->setPaper('a4', $orientation);

        $pdf->render();
        $canvas = $pdf->getDomPDF()->getCanvas();
        $font = $pdf->getDomPDF()->getFontMetrics()->getFont('DejaVu Sans', 'normal');
        $footerY = $canvas->get_height() - 24;

        if ($printPageNumberOnly) {
            $pageText = '{PAGE_NUM}';
            $pageTextWidth = $pdf->getDomPDF()->getFontMetrics()->getTextWidth($pageText, $font, 7);
            $canvas->page_text(
                $canvas->get_width() - 12 - $pageTextWidth,
                $canvas->get_height() - 10,
                $pageText,
                $font,
                7,
                [0.2, 0.2, 0.2],
            );
        } else {
            $pageText = 'Halaman {PAGE_NUM} dari {PAGE_COUNT}';
            $pageTextWidth = $pdf->getDomPDF()->getFontMetrics()->getTextWidth($pageText, $font, 8);
            $canvas->page_text(36, $footerY, config('app.name'), $font, 8, [0.35, 0.39, 0.45]);
            $canvas->page_text(
                $canvas->get_width() - 36 - $pageTextWidth,
                $footerY,
                $pageText,
                $font,
                8,
                [0.35, 0.39, 0.45],
            );
        }

        $filename ??= Str::slug($title).'-'.$printedAt->format('Ymd-His').'.pdf';

        return $pdf->stream($filename);
    }

    /**
     * @param  EloquentBuilder<Model>|QueryBuilder  $query
     * @param  callable(mixed): array  $map
     * @return array<int, array>
     */
    public function mappedRows(EloquentBuilder|QueryBuilder $query, callable $map): array
    {
        $limit = $this->rowLimit();
        $records = (clone $query)->limit($limit + 1)->get();
        $this->assertRowCount($records->count());

        return $records->map($map)->all();
    }

    public function assertRowCount(int $count): void
    {
        if ($count > $this->rowLimit()) {
            abort(422, 'Data terlalu banyak untuk PDF, persempit filter tanggal.');
        }
    }

    public function rowLimit(): int
    {
        return max(1, (int) config('pdf.max_rows', 2000));
    }

    private function period(array $filters): string
    {
        $start = $filters['start'] ?? $filters['start_date'] ?? null;
        $end = $filters['end'] ?? $filters['end_date'] ?? null;
        $date = $filters['date'] ?? null;

        if ($date) {
            return $this->formatDate($date);
        }

        if ($start && $end) {
            return $this->formatDate($start).' - '.$this->formatDate($end);
        }

        if ($start || $end) {
            return $this->formatDate($start ?? $end);
        }

        return 'Semua tanggal';
    }

    private function activeFilters(array $filters): array
    {
        $labels = [
            'status' => 'Status',
            'wip_code' => 'WIP Code',
            'foam_code' => 'Foam Code',
            'lot_foaming' => 'Lot Foaming',
            'type_foam' => 'Type Foam',
            'scrim_code' => 'Scrim Code',
            'lot_production' => 'Lot Production',
            'scrim_type' => 'Scrim Type',
            'contains_trial' => 'Tipe WIP',
            'stock' => 'Stok',
            'show_zero' => 'Stok 0',
            'show_cancelled' => 'WIP dibatalkan',
            'customer' => 'Customer',
            'quality_status' => 'Kualitas',
            'stock_status' => 'Status stok',
            'source_type' => 'Tipe',
            'reference_no' => 'Nomor DO',
        ];

        $active = [];
        foreach ($labels as $key => $label) {
            if (! isset($filters[$key]) || $filters[$key] === '' || $filters[$key] === false) {
                continue;
            }

            $value = $filters[$key];
            if ($key === 'show_zero') {
                $value = 'Ditampilkan';
            } elseif ($key === 'stock') {
                $value = match ($value) {
                    'available' => 'Tersedia',
                    'empty' => 'Kosong',
                    'all' => 'Semua',
                    default => $value,
                };
            } elseif ($key === 'show_cancelled') {
                $value = 'Ditampilkan';
            } elseif ($key === 'contains_trial') {
                $value = $value ? 'Mengandung TRIAL' : 'Semua Jadwal';
            } elseif ($key === 'type_foam' && $value === '__empty__') {
                $value = 'Kosong';
            }

            $active[] = ['label' => $label, 'value' => (string) $value];
        }

        return $active;
    }

    private function formatDate(string $date): string
    {
        return CarbonImmutable::parse($date, 'Asia/Jakarta')->format('d/m/Y');
    }

    private function logoUri(): string
    {
        $path = str_replace('\\', '/', public_path('assets/src/images/logo/inoac.png'));

        return str_starts_with($path, '/')
            ? 'file://'.$path
            : 'file:///'.$path;
    }
}
