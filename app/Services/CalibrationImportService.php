<?php

namespace App\Services;

use App\Models\CalibrationInstrument;
use App\Models\CalibrationPlan;
use App\Models\CalibrationRecord;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use Throwable;

class CalibrationImportService
{
    public function importWorkbook(string $path, bool $dryRun = false): array
    {
        $workbook = IOFactory::load($path);
        $result = [
            'internal' => 0,
            'external' => 0,
            'plans' => 0,
            'records' => 0,
            'created' => 0,
            'updated' => 0,
            'skipped' => [],
        ];

        foreach (['INTERNAL', 'EXTERNAL'] as $sheetName) {
            $sheet = $workbook->getSheetByName($sheetName);
            if (! $sheet) {
                $result['skipped'][] = ['sheet' => $sheetName, 'row' => '-', 'reason' => 'Sheet tidak ditemukan.'];
                continue;
            }

            $year = $sheetName === 'INTERNAL'
                ? $this->sheetYear((string) $sheet->getCell('B6')->getValue())
                : null;
            $seenPhysical = [];

            for ($row = 13; $row <= $sheet->getHighestDataRow(); $row++) {
                $raw = [
                    'inst_no' => $this->clean($sheet->getCell("C{$row}")->getValue()),
                    'inst_no_new' => $this->clean($sheet->getCell("D{$row}")->getValue()),
                    'name' => $this->clean($sheet->getCell("E{$row}")->getValue()),
                    'brand' => $this->clean($sheet->getCell("F{$row}")->getValue()),
                    'capacity' => $this->clean($sheet->getCell("G{$row}")->getValue()),
                    'department' => $this->clean($sheet->getCell("H{$row}")->getValue()),
                    'location' => $this->normalizeLocation($this->clean($sheet->getCell("I{$row}")->getValue())),
                ];

                if (! $raw['inst_no'] && ! $raw['inst_no_new'] && ! $raw['name']) {
                    continue;
                }
                if (! $raw['inst_no'] && ! $raw['inst_no_new']) {
                    $result['skipped'][] = ['sheet' => $sheetName, 'row' => $row, 'reason' => 'Inst No. lama dan baru kosong.'];
                    continue;
                }
                if (! $raw['name'] || ! $raw['department'] || ! $raw['location']) {
                    $result['skipped'][] = ['sheet' => $sheetName, 'row' => $row, 'reason' => 'Nama, departemen, atau lokasi kosong.'];
                    continue;
                }

                $calibratedAt = null;
                $legacyCertificate = false;
                $planMonths = [];
                if ($sheetName === 'INTERNAL') {
                    foreach ([12, 14, 16, 18, 20, 22, 24, 26, 28, 30, 32, 34] as $index => $column) {
                        $coordinate = Coordinate::stringFromColumnIndex($column).$row;
                        if (strtolower(trim((string) $sheet->getCell($coordinate)->getValue())) === 'o') {
                            $planMonths[] = $index + 1;
                        }
                    }
                } else {
                    try {
                        $calibratedAt = $this->parseDate($sheet->getCell("K{$row}")->getValue());
                    } catch (Throwable $exception) {
                        $result['skipped'][] = ['sheet' => $sheetName, 'row' => $row, 'reason' => 'Tanggal kalibrasi tidak dapat dibaca: '.$exception->getMessage()];
                        continue;
                    }
                    $legacyCertificate = strtoupper((string) $this->clean($sheet->getCell('AO'.$row)->getValue())) === 'ADA';
                    $physicalFingerprint = hash('sha256', json_encode([
                        $raw['inst_no_new'], $raw['name'], $raw['brand'], $raw['capacity'],
                        $raw['department'], $raw['location'], $calibratedAt,
                    ], JSON_UNESCAPED_UNICODE));
                    if (isset($seenPhysical[$physicalFingerprint])) {
                        $result['skipped'][] = ['sheet' => $sheetName, 'row' => $row, 'reason' => 'Duplikat persis alat pada baris '.$seenPhysical[$physicalFingerprint].'.'];
                        continue;
                    }
                    $seenPhysical[$physicalFingerprint] = $row;
                }

                $type = strtolower($sheetName);
                $importKey = hash('sha256', json_encode([
                    $type, $raw['inst_no'], $raw['inst_no_new'], $raw['name'], $raw['brand'],
                    $raw['capacity'], $raw['department'], $raw['location'],
                ], JSON_UNESCAPED_UNICODE));
                $existing = CalibrationInstrument::withTrashed()->where('import_key', $importKey)->first();
                $instrumentData = [
                    ...$raw,
                    'import_key' => $importKey,
                    'calibration_type' => $type,
                    'interval_months' => $type === 'external' ? 24 : null,
                    'first_plan_month' => $type === 'internal'
                        ? ($planMonths ? (($planMonths[0] - 1) % 6) + 1 : null)
                        : ($calibratedAt ? (int) CarbonImmutable::parse($calibratedAt)->month : 1),
                    'plan_day' => $existing?->plan_day ?: 25,
                    'plan_start_year' => $type === 'internal' ? $year : null,
                    'last_calibrated_at' => $type === 'external' ? $calibratedAt : null,
                    'is_active' => true,
                ];

                if (! $dryRun) {
                    DB::transaction(function () use ($existing, $instrumentData, $type, $planMonths, $year, $calibratedAt, $legacyCertificate, &$result): void {
                        $instrument = $existing ?: new CalibrationInstrument();
                        $instrument->fill($instrumentData);
                        if ($instrument->trashed()) {
                            $instrument->restore();
                        }
                        $instrument->save();

                        if ($type === 'internal') {
                            foreach ($planMonths as $month) {
                                $plan = CalibrationPlan::firstOrCreate([
                                    'instrument_id' => $instrument->id,
                                    'plan_year' => $year,
                                    'plan_month' => $month,
                                ], ['plan_day' => $instrument->plan_day ?: 25]);
                                $result['plans'] += (int) $plan->wasRecentlyCreated;
                            }
                        } elseif ($calibratedAt) {
                            $record = CalibrationRecord::query()
                                ->where('instrument_id', $instrument->id)
                                ->whereNull('plan_id')
                                ->whereDate('calibrated_at', $calibratedAt)
                                ->first();
                            if (! $record) {
                                $record = new CalibrationRecord([
                                    'instrument_id' => $instrument->id,
                                    'plan_id' => null,
                                    'calibrated_at' => $calibratedAt,
                                ]);
                            }
                            $record->fill([
                                'result' => 'pass',
                                'certificate_legacy' => $legacyCertificate,
                                'created_by' => $record->created_by ?: null,
                                'updated_by' => null,
                            ]);
                            $record->save();
                            $result['records'] += (int) $record->wasRecentlyCreated;
                        }
                    });
                } else {
                    if ($type === 'internal') {
                        foreach ($planMonths as $month) {
                            if (! CalibrationPlan::where([
                                'instrument_id' => $existing?->id,
                                'plan_year' => $year,
                                'plan_month' => $month,
                            ])->exists()) {
                                $result['plans']++;
                            }
                        }
                    } elseif ($calibratedAt && (! $existing || ! CalibrationRecord::where('instrument_id', $existing->id)->whereNull('plan_id')->whereDate('calibrated_at', $calibratedAt)->exists())) {
                        $result['records']++;
                    }
                }

                $result[$type]++;
                $result[$existing ? 'updated' : 'created']++;
            }
        }

        return $result;
    }

    private function clean(mixed $value): ?string
    {
        if ($value === null || is_string($value) && strtolower(trim($value)) === 'none') {
            return null;
        }

        $value = preg_replace('/\s+/u', ' ', trim((string) $value));

        return $value === '' ? null : $value;
    }

    private function normalizeLocation(?string $location): ?string
    {
        if (! $location) {
            return null;
        }

        $normalized = strtoupper(preg_replace('/\s+/u', ' ', trim($location)));

        return match ($normalized) {
            'KARAWANG 1' => 'Karawang 1',
            'KARAWANG 2' => 'Karawang 2',
            'TANGERANG' => 'Tangerang',
            'CIKUPA' => 'Cikupa',
            default => ucwords(strtolower($normalized)),
        };
    }

    private function sheetYear(string $title): int
    {
        if (preg_match('/\b(20\d{2})\b/', $title, $matches)) {
            return (int) $matches[1];
        }

        return now()->year;
    }

    private function parseDate(mixed $value): ?string
    {
        if ($value === null || trim((string) $value) === '') {
            return null;
        }
        if ($value instanceof DateTimeInterface) {
            return CarbonImmutable::instance($value)->toDateString();
        }
        if (is_numeric($value)) {
            return CarbonImmutable::instance(ExcelDate::excelToDateTimeObject((float) $value))->toDateString();
        }

        $value = trim(str_replace(["'", '’'], '', (string) $value));
        $value = preg_replace('/\s+/u', ' ', $value);
        $months = [
            'Jan' => 'Jan',
            'Feb' => 'Feb',
            'Mar' => 'Mar',
            'Apr' => 'Apr',
            'Mei' => 'May',
            'Jun' => 'Jun',
            'Jul' => 'Jul',
            'Agu' => 'Aug',
            'Sep' => 'Sep',
            'Okt' => 'Oct',
            'Nov' => 'Nov',
            'Des' => 'Dec',
        ];
        $value = preg_replace_callback(
            '/\b('.implode('|', array_keys($months)).')\b/iu',
            fn (array $matches): string => $months[ucfirst(strtolower($matches[1]))],
            $value,
        );
        foreach (['Y-m-d', 'd M y', 'j M y', 'd M Y', 'j M Y', 'd F Y', 'j F Y'] as $format) {
            try {
                $parsed = CarbonImmutable::createFromFormat('!'.$format, $value);
                if ($parsed !== false) {
                    return $parsed->toDateString();
                }
            } catch (Throwable) {
            }
        }

        return CarbonImmutable::parse($value)->toDateString();
    }
}
