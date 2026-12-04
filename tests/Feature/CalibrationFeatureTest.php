<?php

namespace Tests\Feature;

use App\Exports\CalibrationRowsExport;
use App\Models\CalibrationInstrument;
use App\Models\CalibrationPlan;
use App\Models\CalibrationRecord;
use App\Models\User;
use App\Services\CalibrationImportService;
use App\Services\CalibrationScheduleService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class CalibrationFeatureTest extends TestCase
{
    use RefreshDatabase;

    public function test_calibration_routes_require_the_configured_permission(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('calibration-master'))
            ->assertForbidden();
    }

    public function test_all_three_calibration_pages_render_with_view_permissions(): void
    {
        $this->actingAs($this->userWithPermissions([
            'calibration-master.view',
            'calibration-internal.view',
            'calibration-external.view',
        ]));

        $this->get(route('calibration-master'))
            ->assertOk()
            ->assertSee('Daftar Alat Kalibrasi')
            ->assertSee('TIMBANGAN DIGITAL')
            ->assertSee('filteredSuggestions')
            ->assertSee('Tampilkan pilihan nama alat');
        $this->get(route('calibration-internal'))
            ->assertOk()
            ->assertSee('Schedule Kalibrasi Internal')
            ->assertSee('Merk · Kapasitas · Dept · Lokasi');
        $this->get(route('calibration-external'))
            ->assertOk()
            ->assertSee('Schedule Kalibrasi External')
            ->assertSee('kal-external-matrix-grid')
            ->assertSee('Plan')
            ->assertDontSee('Action');
    }

    public function test_role_page_separates_calibration_permissions_by_section(): void
    {
        $this->actingAs($this->userWithPermissions([
            'role.view',
            'calibration-master.view',
            'calibration-internal.view',
            'calibration-internal.record',
            'calibration-external.view',
            'calibration-external.record',
            'calibration.export',
        ]))
            ->get(route('role.index'))
            ->assertOk()
            ->assertSee('Master Alat')
            ->assertSee('Kalibrasi Internal')
            ->assertSee('Kalibrasi External')
            ->assertSee('Ekspor Kalibrasi')
            ->assertSee('View')
            ->assertSee('Record')
            ->assertSee('Export');
    }

    public function test_master_table_filters_rows_and_returns_column_options(): void
    {
        CalibrationInstrument::create([
            'inst_no' => 'TB-08',
            'inst_no_new' => 'TB-01',
            'name' => 'Timbangan Digital',
            'brand' => 'Mettler',
            'capacity' => '200 gr',
            'department' => 'QC AUTO',
            'location' => 'Karawang 1',
            'calibration_type' => 'internal',
            'first_plan_month' => 2,
            'plan_start_year' => 2027,
        ]);
        CalibrationInstrument::create([
            'inst_no' => 'LM-01',
            'inst_no_new' => 'LM-01',
            'name' => 'Lux Meter',
            'brand' => 'Krisbow',
            'capacity' => '60 lx',
            'department' => 'QC TEXTILE',
            'location' => 'Tangerang',
            'calibration_type' => 'external',
            'interval_months' => 24,
            'first_plan_month' => 10,
        ]);

        $response = $this->actingAs($this->userWithPermissions([
            'calibration-master.view',
            'calibration-master.edit',
            'calibration-master.delete',
        ]))
            ->getJson(route('calibration-master.data', [
                'filters' => ['department' => ['QC AUTO']],
            ]));
        $response
            ->assertOk()
            ->assertJsonPath('recordsTotal', 2)
            ->assertJsonPath('recordsFiltered', 1)
            ->assertJsonPath('data.0.inst_no_new', 'TB-01');
        $this->assertStringContainsString('aria-label="Edit alat"', $response->json('data.0.actions'));
        $this->assertStringContainsString('<svg', $response->json('data.0.actions'));
        $this->assertStringContainsString('aria-label="Hapus alat"', $response->json('data.0.actions'));

        $this->getJson(route('calibration-master.filter-options', [
            'column' => 'type',
            'filters' => ['department' => ['QC AUTO']],
        ]))
            ->assertOk()
            ->assertJsonPath('values.0.value', 'Internal')
            ->assertJsonCount(1, 'values');
    }

    public function test_master_accepts_manual_plant_not_in_workbook_suggestions(): void
    {
        $this->actingAs($this->userWithPermissions(['calibration-master.create']))
            ->postJson(route('calibration-master.store'), [
                'inst_no' => 'CUSTOM-01',
                'inst_no_new' => 'CUSTOM-01',
                'name' => 'Alat Custom',
                'brand' => 'Merk Custom',
                'capacity' => '10 unit',
                'department' => 'DEPARTEMEN BARU',
                'location' => 'Plant Baru',
                'calibration_type' => 'internal',
                'first_plan_month' => 3,
                'plan_start_year' => 2027,
            ])
            ->assertCreated();

        $this->assertDatabaseHas('calibration_instruments', [
            'inst_no' => 'CUSTOM-01',
            'department' => 'DEPARTEMEN BARU',
            'location' => 'Plant Baru',
        ]);
    }

    public function test_internal_plan_generation_is_idempotent_and_uses_six_month_intervals(): void
    {
        $instrument = CalibrationInstrument::create([
            'inst_no' => 'TB-08',
            'inst_no_new' => 'TB-01',
            'name' => 'Timbangan Digital',
            'department' => 'QC AUTO',
            'location' => 'Karawang 1',
            'calibration_type' => 'internal',
            'first_plan_month' => 2,
            'plan_start_year' => 2027,
        ]);
        $service = app(CalibrationScheduleService::class);

        $service->createInitialPlans($instrument, 2027);
        $service->createInitialPlans($instrument, 2027);

        $this->assertSame([2, 8, 2, 8], $instrument->plans()->orderBy('plan_year')->orderBy('plan_month')->pluck('plan_month')->all());
        $this->assertSame([2027, 2027, 2028, 2028], $instrument->plans()->orderBy('plan_year')->orderBy('plan_month')->pluck('plan_year')->all());
    }

    public function test_internal_future_plan_regeneration_uses_the_configured_start_year(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-06-15'));

        try {
            $instrument = CalibrationInstrument::create([
                'inst_no_new' => 'TB-09',
                'name' => 'Timbangan Digital',
                'department' => 'QC AUTO',
                'location' => 'Karawang 1',
                'calibration_type' => 'internal',
                'first_plan_month' => 2,
                'plan_start_year' => 2027,
            ]);

            app(CalibrationScheduleService::class)->regenerateFuturePlans($instrument);

            $this->assertSame(
                [[2027, 2], [2027, 8], [2028, 2], [2028, 8]],
                $instrument->plans()->orderBy('plan_year')->orderBy('plan_month')->get(['plan_year', 'plan_month'])
                    ->map(fn (CalibrationPlan $plan): array => [$plan->plan_year, $plan->plan_month])
                    ->all(),
            );
        } finally {
            CarbonImmutable::setTestNow();
        }
    }

    public function test_internal_actual_can_be_saved_against_a_plan_with_a_private_certificate(): void
    {
        Storage::fake('local');
        $user = $this->userWithPermissions(['calibration-internal.record']);
        $instrument = CalibrationInstrument::create([
            'inst_no' => 'TB-08',
            'inst_no_new' => 'TB-01',
            'name' => 'Timbangan Digital',
            'department' => 'QC AUTO',
            'location' => 'Karawang 1',
            'calibration_type' => 'internal',
            'first_plan_month' => 2,
            'plan_start_year' => 2027,
        ]);
        $plan = CalibrationPlan::create([
            'instrument_id' => $instrument->id,
            'plan_year' => 2027,
            'plan_month' => 2,
        ]);

        $this->actingAs($user)->postJson(route('calibration-internal.record.store', $instrument), [
            'plan_id' => $plan->id,
            'calibrated_at' => '2027-02-20',
            'result' => 'pass',
            'performed_by' => 'Teknisi QC',
            'certificate' => UploadedFile::fake()->create('hasil.pdf', 12, 'application/pdf'),
        ])->assertOk();

        $record = CalibrationRecord::where('plan_id', $plan->id)->firstOrFail();
        $this->assertSame('hasil.pdf', $record->certificate_name);
        $this->assertTrue(Storage::disk('local')->exists($record->certificate_path));
    }

    public function test_internal_schedule_keeps_plan_month_when_actual_occurs_later(): void
    {
        $instrument = CalibrationInstrument::create([
            'inst_no_new' => 'TB-01',
            'name' => 'Timbangan Digital',
            'department' => 'QC AUTO',
            'location' => 'Karawang 1',
            'calibration_type' => 'internal',
        ]);
        $plan = CalibrationPlan::create([
            'instrument_id' => $instrument->id,
            'plan_year' => 2027,
            'plan_month' => 1,
        ]);
        $record = $instrument->records()->create([
            'plan_id' => $plan->id,
            'calibrated_at' => '2027-03-15',
            'result' => 'pass',
            'certificate_path' => 'calibration/certificates/'.$instrument->id.'/2027/calibration.pdf',
            'certificate_name' => 'calibration.pdf',
        ]);

        $this->actingAs($this->userWithPermissions([
            'calibration-internal.view',
            'calibration.export',
        ]))
            ->getJson(route('calibration-internal.data', ['year' => 2027]))
            ->assertOk()
            ->assertJsonPath('rows.0.months.0.plan_status', 'plan')
            ->assertJsonPath('rows.0.months.0.status', 'plan')
            ->assertJsonPath('rows.0.months.2.status', 'done')
            ->assertJsonPath('rows.0.months.2.actual.date', '15/03')
            ->assertJsonPath('rows.0.months.2.actual.plan_id', $plan->id)
            ->assertJsonPath('rows.0.certificate_preview_url', route('calibration.certificate.preview', $record))
            ->assertJsonPath('rows.0.certificate_preview_type', 'pdf')
            ->assertJsonPath('rows.0.certificate_name', 'calibration.pdf');

        Excel::fake();
        $this->get(route('calibration.internal.export', ['year' => 2027]))->assertOk();
        Excel::assertDownloaded('schedule-kalibrasi-internal.xlsx', function (CalibrationRowsExport $export): bool {
            return $export->array()[0][6] === 'Plan'
                && $export->array()[0][8] === '15/03';
        });
    }

    public function test_internal_schedule_returns_every_certificate_for_the_selected_year(): void
    {
        $instrument = CalibrationInstrument::create([
            'inst_no_new' => 'TB-02',
            'name' => 'Timbangan Digital',
            'department' => 'QC AUTO',
            'location' => 'Karawang 1',
            'calibration_type' => 'internal',
        ]);
        $pdfRecord = $instrument->records()->create([
            'calibrated_at' => '2027-03-15',
            'certificate_path' => 'calibration/certificates/'.$instrument->id.'/2027/first.pdf',
            'certificate_name' => 'first.pdf',
        ]);
        $imageRecord = $instrument->records()->create([
            'calibrated_at' => '2027-10-10',
            'certificate_path' => 'calibration/certificates/'.$instrument->id.'/2027/second.jpg',
            'certificate_name' => 'second.jpg',
        ]);

        $response = $this->actingAs($this->userWithPermissions(['calibration-internal.view']))
            ->getJson(route('calibration-internal.data', ['year' => 2027]))
            ->assertOk()
            ->assertJsonCount(2, 'rows.0.certificates')
            ->assertJsonPath('rows.0.certificates.0.record_id', $imageRecord->id)
            ->assertJsonPath('rows.0.certificates.0.type', 'image')
            ->assertJsonPath('rows.0.certificates.0.url', route('calibration.certificate.preview', $imageRecord))
            ->assertJsonPath('rows.0.certificates.1.record_id', $pdfRecord->id)
            ->assertJsonPath('rows.0.certificates.1.type', 'pdf')
            ->assertJsonPath('rows.0.certificates.1.url', route('calibration.certificate.preview', $pdfRecord));

        $this->assertArrayNotHasKey('name', $response->json('rows.0.certificates.0'));
        $this->actingAs($this->userWithPermissions(['calibration-internal.view']))
            ->get(route('calibration-internal'))
            ->assertOk()
            ->assertSee('Preview Sertifikat')
            ->assertSee('kal-certificate-preview-panel');
    }

    public function test_internal_schedule_filters_multiple_columns_before_pagination(): void
    {
        $instruments = [];
        for ($number = 1; $number <= 11; $number++) {
            $instrument = CalibrationInstrument::create([
                'inst_no_new' => sprintf('TB-%02d', $number),
                'name' => 'Timbangan '.$number,
                'department' => 'QC AUTO',
                'location' => 'Karawang 1',
                'calibration_type' => 'internal',
            ]);
            CalibrationPlan::create([
                'instrument_id' => $instrument->id,
                'plan_year' => 2027,
                'plan_month' => 1,
            ]);
            $instruments[] = $instrument;
        }

        $this->actingAs($this->userWithPermissions(['calibration-internal.view']))
            ->getJson(route('calibration-internal.data', [
                'year' => 2027,
                'filters' => [
                    'inst_no_new' => ['TB-10', 'TB-11'],
                    'instrument' => [(string) $instruments[9]->id, (string) $instruments[10]->id],
                    'month_1' => ['plan', 'late'],
                ],
            ]))
            ->assertOk()
            ->assertJsonPath('pagination.total', 2)
            ->assertJsonPath('pagination.current_page', 1)
            ->assertJsonPath('rows.0.inst_no_new', 'TB-10')
            ->assertJsonPath('rows.1.inst_no_new', 'TB-11')
            ->assertJsonPath('rows.1.months.0.plan_status', 'plan');
    }

    public function test_external_schedule_uses_the_interval_and_private_download_needs_view_permission(): void
    {
        $instrument = CalibrationInstrument::create([
            'inst_no' => 'LM-01',
            'inst_no_new' => 'LM-01',
            'name' => 'Lux Meter',
            'department' => 'QC AUTO',
            'location' => 'Karawang 1',
            'calibration_type' => 'external',
            'interval_months' => 24,
            'first_plan_month' => 10,
            'last_calibrated_at' => '2024-10-30',
        ]);

        $next = app(CalibrationScheduleService::class)->nextExternalDate($instrument);
        $this->assertSame('2026-10-30', $next?->toDateString());

        Storage::fake('local');
        $path = 'calibration/certificates/'.$instrument->id.'/2024/'.fake()->uuid().'.pdf';
        Storage::disk('local')->put($path, '%PDF test');
        $record = $instrument->records()->create([
            'calibrated_at' => '2024-10-30',
            'certificate_path' => $path,
            'certificate_name' => 'calibration.pdf',
        ]);

        $this->actingAs($this->userWithPermissions(['calibration-internal.view']))
            ->get(route('calibration.certificate', $record))
            ->assertOk();

        $preview = $this->get(route('calibration.certificate.preview', $record))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('inline;', $preview->headers->get('Content-Disposition'));
    }

    public function test_external_schedule_keeps_the_plan_month_and_returns_year_certificates_for_preview(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-06-15'));

        try {
            $instrument = CalibrationInstrument::create([
                'inst_no_new' => 'LM-05',
                'name' => 'Pressure Gauge',
                'department' => 'QC AUTO',
                'location' => 'Karawang 1',
                'calibration_type' => 'external',
                'interval_months' => 12,
                'last_calibrated_at' => '2026-06-05',
            ]);
            $instrument->records()->create(['calibrated_at' => '2025-01-10']);
            $marchRecord = $instrument->records()->create([
                'calibrated_at' => '2026-03-20',
                'certificate_path' => 'calibration/certificates/'.$instrument->id.'/2026/march.pdf',
                'certificate_name' => 'march.pdf',
            ]);
            $juneRecord = $instrument->records()->create([
                'calibrated_at' => '2026-06-05',
                'certificate_path' => 'calibration/certificates/'.$instrument->id.'/2026/june.jpg',
                'certificate_name' => 'june.jpg',
            ]);

            $this->actingAs($this->userWithPermissions(['calibration-external.view']))
                ->getJson(route('calibration-external.data', ['year' => 2026]))
                ->assertOk()
                ->assertJsonPath('rows.0.months.0.plan_status', 'plan')
                ->assertJsonPath('rows.0.months.0.status', 'plan')
                ->assertJsonPath('rows.0.months.2.status', 'done')
                ->assertJsonPath('rows.0.months.2.date', '20/03')
                ->assertJsonCount(2, 'rows.0.certificates')
                ->assertJsonPath('rows.0.certificates.0.record_id', $juneRecord->id)
                ->assertJsonPath('rows.0.certificates.0.type', 'image')
                ->assertJsonPath('rows.0.certificates.0.url', route('calibration.certificate.preview', $juneRecord))
                ->assertJsonPath('rows.0.certificates.1.record_id', $marchRecord->id)
                ->assertJsonPath('rows.0.certificates.1.type', 'pdf')
                ->assertJsonPath('rows.0.certificates.1.url', route('calibration.certificate.preview', $marchRecord));

            $this->actingAs($this->userWithPermissions(['calibration-external.view']))
                ->get(route('calibration-external'))
                ->assertOk()
                ->assertSee('kal-certificate-preview-panel')
                ->assertSee('kal-certificate-preview-trigger');
        } finally {
            CarbonImmutable::setTestNow();
        }
    }

    public function test_external_actual_marker_loads_and_updates_the_existing_record(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-06-15'));

        try {
            $instrument = CalibrationInstrument::create([
                'inst_no_new' => 'LM-04',
                'name' => 'Pressure Gauge',
                'department' => 'QC AUTO',
                'location' => 'Karawang 1',
                'calibration_type' => 'external',
                'interval_months' => 12,
                'last_calibrated_at' => '2026-02-05',
            ]);
            $record = $instrument->records()->create([
                'calibrated_at' => '2026-02-05',
                'vendor' => 'Vendor Lama',
                'certificate_no' => 'CERT-OLD',
                'certificate_path' => 'calibration/certificates/'.$instrument->id.'/2026/old.pdf',
                'certificate_name' => 'old.pdf',
                'notes' => 'Catatan lama',
            ]);
            $this->actingAs($this->userWithPermissions([
                'calibration-external.view',
                'calibration-external.record',
            ]))
                ->getJson(route('calibration-external.data', ['year' => 2026]))
                ->assertOk()
                ->assertJsonPath('rows.0.months.1.status', 'done')
                ->assertJsonPath('rows.0.months.1.record.id', $record->id)
                ->assertJsonPath('rows.0.months.1.record.vendor', 'Vendor Lama');

            $this->postJson(route('calibration-external.record.store', $instrument), [
                'record_id' => $record->id,
                'calibrated_at' => '2026-03-20',
                'vendor' => 'Vendor Baru',
                'certificate_no' => 'CERT-NEW',
                'notes' => 'Catatan baru',
            ])
                ->assertOk()
                ->assertJsonPath('record.id', $record->id);

            $this->assertDatabaseCount('calibration_records', 1);
            $this->assertDatabaseHas('calibration_records', [
                'id' => $record->id,
                'vendor' => 'Vendor Baru',
                'certificate_no' => 'CERT-NEW',
                'certificate_path' => 'calibration/certificates/'.$instrument->id.'/2026/old.pdf',
                'notes' => 'Catatan baru',
            ]);
            $this->assertSame('2026-03-20', $record->refresh()->calibrated_at->toDateString());
            $this->assertSame('2026-03-20', $instrument->refresh()->last_calibrated_at->toDateString());
        } finally {
            CarbonImmutable::setTestNow();
        }
    }

    public function test_external_schedule_returns_year_matrix_and_unfiltered_month_plan_counts(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-06-15'));

        try {
            $completed = CalibrationInstrument::create([
                'inst_no_new' => 'LM-01',
                'name' => 'Lux Meter',
                'department' => 'QC AUTO',
                'location' => 'Karawang 1',
                'calibration_type' => 'external',
                'interval_months' => 12,
                'last_calibrated_at' => '2026-02-05',
            ]);
            $completed->records()->create(['calibrated_at' => '2026-02-05']);

            CalibrationInstrument::create([
                'inst_no_new' => 'LM-02',
                'name' => 'Thermometer',
                'department' => 'QC AUTO',
                'location' => 'Karawang 1',
                'calibration_type' => 'external',
                'interval_months' => 12,
                'last_calibrated_at' => '2025-03-10',
            ]);

            CalibrationInstrument::create([
                'inst_no_new' => 'LM-03',
                'name' => 'Gauge',
                'department' => 'QC AUTO',
                'location' => 'Karawang 1',
                'calibration_type' => 'external',
                'interval_months' => 12,
            ]);

            $this->actingAs($this->userWithPermissions(['calibration-external.view', 'calibration.export']))
                ->getJson(route('calibration-external.data', [
                    'year' => 2026,
                    'search' => 'LM-01',
                ]))
                ->assertOk()
                ->assertJsonPath('pagination.total', 1)
                ->assertJsonPath('rows.0.months.1.status', 'done')
                ->assertJsonPath('rows.0.months.1.date', '05/02')
                ->assertJsonPath('months.1.plans', 0)
                ->assertJsonPath('months.2.plans', 1);

            $this->getJson(route('calibration-external.data', [
                'year' => 2026,
                'filters' => [
                    'inst_no_new' => ['LM-01', 'LM-03'],
                    'month_2' => ['done', 'empty'],
                ],
            ]))
                ->assertOk()
                ->assertJsonPath('pagination.total', 2)
                ->assertJsonPath('rows.0.inst_no_new', 'LM-01')
                ->assertJsonPath('rows.1.inst_no_new', 'LM-03');

            $this->getJson(route('calibration-external.data', ['year' => 2027, 'search' => 'LM-01']))
                ->assertOk()
                ->assertJsonPath('rows.0.months.1.status', 'plan')
                ->assertJsonPath('rows.0.months.1.plan_date', '2027-02-05')
                ->assertJsonPath('months.1.plans', 1);

            Excel::fake();
            $this->get(route('calibration.external.export', ['year' => 2026, 'search' => 'LM-01']))
                ->assertOk();
            Excel::assertDownloaded('schedule-kalibrasi-external.xlsx', function (CalibrationRowsExport $export): bool {
                return $export->headings()[8] === 'Feb'
                    && $export->array()[0][8] === '05/02';
            });

            Excel::fake();
            $this->get(route('calibration.external.export', ['year' => 2027, 'search' => 'LM-01']))
                ->assertOk();
            Excel::assertDownloaded('schedule-kalibrasi-external.xlsx', function (CalibrationRowsExport $export): bool {
                return $export->array()[0][8] === 'Plan';
            });
        } finally {
            CarbonImmutable::setTestNow();
        }
    }

    public function test_excel_import_is_repeatable_and_marks_legacy_certificates(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'calibration-').'.xlsx';
        $workbook = new Spreadsheet();
        $internal = $workbook->getActiveSheet();
        $internal->setTitle('INTERNAL');
        $internal->setCellValue('B6', 'SCHEDULE INTERNAL KALIBRASI TAHUN 2027');
        $internal->fromArray(['TB-08', 'TB-01', 'TIMBANGAN DIGITAL', 'AND', '200 gr', 'QC  AUTO', 'KARAWANG  1'], null, 'C13');
        $internal->setCellValue('N13', 'o');
        $internal->setCellValue('Z13', 'o');
        $external = $workbook->createSheet();
        $external->setTitle('EXTERNAL');
        $external->fromArray(['LM-01', 'LM-01', 'LUX METER', 'KRISBOW', '60 lx', 'QC  AUTO', 'KARAWANG 1'], null, 'C13');
        $external->setCellValue('K13', '06 Okt 26');
        $external->setCellValue('AO13', 'ADA');
        $workbook->createSheet()->setTitle('MASTER KALIBRASI');
        $workbook->createSheet()->setTitle('summary external');
        (new Xlsx($workbook))->save($path);

        try {
            $importer = app(CalibrationImportService::class);
            $first = $importer->importWorkbook($path);
            $second = $importer->importWorkbook($path);

            $this->assertSame(1, $first['internal']);
            $this->assertSame(2, $first['plans']);
            $this->assertSame(1, $first['external']);
            $this->assertSame(1, $first['records']);
            $this->assertSame(0, $second['created']);
            $this->assertSame(0, $second['plans']);
            $this->assertSame(0, $second['records']);
            $this->assertTrue(CalibrationRecord::where('certificate_legacy', true)
                ->whereDate('calibrated_at', '2026-10-06')
                ->exists());
        } finally {
            @unlink($path);
        }
    }

    private function userWithPermissions(array $names): User
    {
        $permissions = collect($names)->map(fn (string $name) => Permission::findOrCreate($name, 'web'));
        $user = User::factory()->create();
        $user->givePermissionTo($permissions);

        return $user;
    }
}
