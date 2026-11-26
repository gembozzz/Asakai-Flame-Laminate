<?php

namespace Tests\Feature;

use App\Http\Controllers\ProductionScanReportController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ProductionScanReportTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
        });
        Schema::create('sch_prod_headers', function (Blueprint $table): void {
            $table->id();
            $table->string('prod_id');
            $table->date('schedule_date');
            $table->unsignedInteger('revisi')->default(0);
        });
        Schema::create('sch_prods', function (Blueprint $table): void {
            $table->id();
            $table->string('schprod_id');
            $table->unsignedInteger('no_urut')->nullable();
            $table->string('id_barang')->nullable();
            $table->string('production_type')->default('regular');
            $table->string('customer')->nullable();
            $table->string('fabric')->nullable();
            $table->string('color')->nullable();
            $table->string('ft')->nullable();
            $table->string('foam')->nullable();
            $table->string('size_foam')->nullable();
            $table->string('tricot')->nullable();
        });
        Schema::create('join_fabric_scans', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('sch_prod_id')->nullable();
            $table->unsignedBigInteger('repair_header_id')->nullable();
            $table->timestamp('deleted_at')->nullable();
            $table->timestamp('canceled_at')->nullable();
            $table->string('scan_type')->nullable();
            $table->string('id_barang')->nullable();
            $table->string('lot_fabric')->nullable();
            $table->decimal('qty_fabric', 10, 2)->nullable();
            $table->decimal('repair_qty', 10, 2)->nullable();
            $table->string('remark')->nullable();
            $table->string('repair_note')->nullable();
            $table->string('notes')->nullable();
            $table->string('barcode')->nullable();
            $table->unsignedInteger('slot_no')->nullable();
            $table->timestamp('scanned_at');
            $table->unsignedBigInteger('user_id')->nullable();
        });
        Schema::create('sch_join_wips', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('sch_prod_id');
            $table->unsignedInteger('no_urut');
            $table->string('foam_code')->nullable();
            $table->string('type_foam')->nullable();
            $table->string('width')->nullable();
            $table->string('thickness')->nullable();
            $table->string('scrim')->nullable();
            $table->string('wip_ft')->nullable();
        });
        Schema::create('join_wip_entries', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('sch_join_wip_id');
            $table->string('wip_code');
            $table->decimal('actual_meter', 10, 2);
            $table->decimal('good_meter', 10, 2);
            $table->decimal('stock_shortage', 10, 2);
            $table->string('note')->nullable();
            $table->timestamp('canceled_at')->nullable();
            $table->timestamp('created_at');
            $table->unsignedBigInteger('created_by')->nullable();
        });
        Schema::create('join_wip_entry_defects', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('join_wip_entry_id');
            $table->unsignedBigInteger('defect_type_id')->nullable();
            $table->string('defect_name_other')->nullable();
            $table->decimal('meter', 10, 2);
        });
        Schema::create('defect_types', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->unsignedInteger('sort_order')->default(0);
        });
        Schema::create('sch_wip_headers', function (Blueprint $table): void {
            $table->string('wip_id');
            $table->date('schedule_date');
            $table->unsignedInteger('revisi')->default(0);
        });
        Schema::create('sch_wips', function (Blueprint $table): void {
            $table->id();
            $table->string('schwip_id');
            $table->string('wip_code');
            $table->string('wip_type')->default('REGULAR');
        });
        Schema::create('join_foam_scans', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('wip_schedule_item_id');
            $table->string('foam_code_scan');
            $table->string('lot_looper');
            $table->string('lot_produksi');
            $table->decimal('aktual', 10, 3);
            $table->boolean('is_alt')->default(false);
            $table->string('barcode_raw');
            $table->timestamp('scanned_at');
            $table->unsignedBigInteger('scanned_by')->nullable();
        });

        DB::table('users')->insert(['id' => 1, 'name' => 'Operator Satu']);
        DB::table('sch_prod_headers')->insert([
            ['id' => 1, 'prod_id' => 'PS1-261124-R0', 'schedule_date' => '2026-11-24'],
        ]);
        DB::table('sch_prods')->insert([
            [
                'id' => 11,
                'schprod_id' => 'PS1-261124-R0',
                'no_urut' => 3,
                'id_barang' => 'ITEM-300',
                'customer' => 'LINE TO LINE',
                'fabric' => 'TIARA IP86',
                'color' => 'BLUE BLACK',
                'ft' => '2',
                'foam' => 'ULG GR',
                'size_foam' => '180000X1530X3.4 MM',
                'tricot' => 'NT',
            ],
        ]);
        DB::table('join_fabric_scans')->insert([
            'id' => 21,
            'sch_prod_id' => 11,
            'scan_type' => 'regular',
            'id_barang' => 'ITEM-300',
            'lot_fabric' => 'LOT-F-24',
            'qty_fabric' => 125.5,
            'barcode' => 'FABRIC-BARCODE',
            'scanned_at' => '2026-11-24 08:15:00',
            'user_id' => 1,
        ]);
        DB::table('sch_join_wips')->insert([
            'id' => 31,
            'sch_prod_id' => 11,
            'no_urut' => 3,
            'foam_code' => 'FOAM-CODE-18015303.4',
            'type_foam' => 'ULQ-GR',
            'width' => '1530',
            'thickness' => '3.4',
            'scrim' => 'NT',
            'wip_ft' => '2',
        ]);
        DB::table('join_wip_entries')->insert([
            'id' => 41,
            'sch_join_wip_id' => 31,
            'wip_code' => 'WIP-300',
            'actual_meter' => 125.5,
            'good_meter' => 120,
            'stock_shortage' => 5.5,
            'created_at' => '2026-11-24 09:15:00',
            'created_by' => 1,
        ]);
        DB::table('sch_wip_headers')->insert([
            'wip_id' => 'PWS1-261124-R0',
            'schedule_date' => '2026-11-24',
        ]);
        DB::table('sch_wips')->insert([
            'id' => 51,
            'schwip_id' => 'PWS1-261124-R0',
            'wip_code' => 'WIP-300',
        ]);
        DB::table('join_foam_scans')->insert([
            'id' => 61,
            'wip_schedule_item_id' => 51,
            'foam_code_scan' => 'FOAM-300',
            'lot_looper' => 'LOOP-24',
            'lot_produksi' => 'PROD-24',
            'aktual' => 125.5,
            'is_alt' => true,
            'barcode_raw' => 'FOAM-BARCODE',
            'scanned_at' => '2026-11-24 10:15:00',
            'scanned_by' => 1,
        ]);
        DB::table('defect_types')->insert([
            ['id' => 1, 'name' => 'curl', 'sort_order' => 1],
            ['id' => 2, 'name' => 'dirty', 'sort_order' => 2],
            ['id' => 3, 'name' => 'pin hole', 'sort_order' => 3],
        ]);
    }

    protected function tearDown(): void
    {
        foreach ([
            'join_foam_scans',
            'sch_wips',
            'sch_wip_headers',
            'defect_types',
            'join_wip_entry_defects',
            'join_wip_entries',
            'sch_join_wips',
            'join_fabric_scans',
            'sch_prods',
            'sch_prod_headers',
            'users',
        ] as $table) {
            Schema::dropIfExists($table);
        }

        parent::tearDown();
    }

    public function test_join_fabric_report_filters_scan_rows_by_date_schedule_and_single_search(): void
    {
        $result = $this->report('join-fabric', [
            'start_date' => '2026-11-24',
            'end_date' => '2026-11-24',
            'schedule_id' => 'PS1-261124-R0',
            'search' => ['value' => 'LOT-F-24'],
            'draw' => 2,
            'start' => 0,
            'length' => 25,
        ]);

        $this->assertSame(1, $result['recordsTotal']);
        $this->assertSame(1, $result['recordsFiltered']);
        $this->assertSame('PS1-261124-R0', $result['data'][0]['schedule_id']);
        $this->assertSame('ITEM-300', $result['data'][0]['id_barang']);
        $this->assertSame('Operator Satu', $result['data'][0]['operator']);
        $this->assertSame('LINE TO LINE', $result['data'][0]['customer']);
        $this->assertSame('TIARA IP86', $result['data'][0]['fabric']);
        $this->assertSame('BLUE BLACK', $result['data'][0]['color']);
        $this->assertSame('2', $result['data'][0]['ft']);
        $this->assertSame('ULG GR', $result['data'][0]['foam']);
        $this->assertSame('180000X1530X3.4 MM', $result['data'][0]['size_foam']);
        $this->assertSame('NT', $result['data'][0]['scrim']);
    }

    public function test_join_fabric_report_filters_by_product_specifications(): void
    {
        $result = $this->report('join-fabric', [
            'column_filters' => ['scrim' => ['NT']],
            'search' => ['value' => 'LINE TO LINE'],
        ]);

        $this->assertSame(1, $result['recordsFiltered']);
        $this->assertSame('NT', $result['data'][0]['scrim']);
    }

    public function test_join_fabric_global_search_does_not_search_the_removed_remark_column(): void
    {
        DB::table('join_fabric_scans')->where('id', 21)->update([
            'remark' => 'HIDDEN-REMARK-21',
            'notes' => 'HIDDEN-NOTE-21',
            'repair_note' => 'HIDDEN-REPAIR-NOTE-21',
        ]);

        foreach (['HIDDEN-REMARK-21', 'HIDDEN-NOTE-21', 'HIDDEN-REPAIR-NOTE-21'] as $search) {
            $result = $this->report('join-fabric', [
                'search' => ['value' => $search],
            ]);
            $this->assertSame(0, $result['recordsFiltered']);
        }
    }

    public function test_join_fabric_column_filter_accepts_multiple_selected_values(): void
    {
        DB::table('join_fabric_scans')->insert([
            'id' => 22,
            'sch_prod_id' => 11,
            'scan_type' => 'regular',
            'id_barang' => 'ITEM-300',
            'lot_fabric' => 'LOT-F-25',
            'qty_fabric' => 80,
            'barcode' => 'FABRIC-BARCODE-2',
            'scanned_at' => '2026-11-24 09:15:00',
            'user_id' => 1,
        ]);

        $result = $this->report('join-fabric', [
            'column_filters' => ['lot_fabric' => ['LOT-F-24', 'LOT-F-25']],
        ]);

        $this->assertSame(2, $result['recordsFiltered']);
        $this->assertEqualsCanonicalizing(['LOT-F-24', 'LOT-F-25'], array_column($result['data'], 'lot_fabric'));
    }

    public function test_join_wip_report_displays_join_wip_schedule_code(): void
    {
        DB::table('join_wip_entry_defects')->insert([
            ['join_wip_entry_id' => 41, 'defect_type_id' => 1, 'meter' => 2.5],
            ['join_wip_entry_id' => 41, 'defect_type_id' => 2, 'meter' => 3],
        ]);

        $result = $this->report('join-wip', [
            'schedule_id' => 'PJWS1-261124-R0',
            'search' => ['value' => 'WIP-300'],
        ]);

        $this->assertSame(1, $result['recordsFiltered']);
        $this->assertSame('PJWS1-261124-R0', $result['data'][0]['schedule_id']);
        $this->assertSame('24/11/2026', $result['data'][0]['scanned_at']);
        $this->assertSame('FOAM-CODE-18015303.4', $result['data'][0]['foam_code']);
        $this->assertSame('ULQ-GR', $result['data'][0]['type_foam']);
        $this->assertSame('1530', $result['data'][0]['width']);
        $this->assertSame('3.4', $result['data'][0]['thickness']);
        $this->assertSame('NT', $result['data'][0]['scrim']);
        $this->assertSame('2', $result['data'][0]['wip_ft']);
        $this->assertSame(120.0, (float) $result['data'][0]['good_meter']);
        $this->assertSame(5.5, (float) $result['data'][0]['ng_meter']);
        $this->assertSame(2.5, (float) $result['data'][0]['defect_type_1']);
        $this->assertSame(3.0, (float) $result['data'][0]['defect_type_2']);
        $this->assertSame(0.0, (float) $result['data'][0]['defect_type_3']);

        $filteredByNg = $this->report('join-wip', [
            'column_filters' => ['ng_meter' => ['5.5']],
        ]);
        $this->assertSame(1, $filteredByNg['recordsFiltered']);

        $filteredByDefectType = $this->report('join-wip', [
            'column_filters' => ['defect_type_1' => ['2.5']],
        ]);
        $this->assertSame(1, $filteredByDefectType['recordsFiltered']);
    }

    public function test_join_wip_input_date_column_filters_by_calendar_date(): void
    {
        $options = $this->reportOptions('join-wip', [
            'column' => 'scanned_at',
        ]);
        $this->assertSame([
            ['value' => '2026-11-24', 'label' => '24/11/2026'],
        ], $options['values']);

        $result = $this->report('join-wip', [
            'column_filters' => ['scanned_at' => ['2026-11-24']],
        ]);
        $this->assertSame(1, $result['recordsFiltered']);

        $withoutDefects = $this->report('join-wip', [
            'column_filters' => ['ng_meter' => ['0']],
        ]);
        $this->assertSame(1, $withoutDefects['recordsFiltered']);
        $this->assertSame(0.0, (float) $withoutDefects['data'][0]['defect_type_1']);
    }

    public function test_join_wip_report_includes_custom_defect_name_and_meter(): void
    {
        DB::table('join_wip_entry_defects')->insert([
            'join_wip_entry_id' => 41,
            'defect_name_other' => 'edge chip',
            'meter' => 0.25,
        ]);
        DB::table('join_wip_entries')->where('id', 41)->update(['good_meter' => 125.25]);

        $result = $this->report('join-wip', []);

        $this->assertSame(0.25, (float) $result['data'][0]['defect_other_1']);
        $this->assertSame(0.25, (float) $result['data'][0]['ng_meter']);

        $filteredByOther = $this->report('join-wip', [
            'column_filters' => ['defect_other_1' => ['0.25']],
        ]);
        $this->assertSame(1, $filteredByOther['recordsFiltered']);
    }

    public function test_join_foam_report_includes_material_type_and_searchable_scan_details(): void
    {
        $result = $this->report('join-foam', [
            'start_date' => '2026-11-24',
            'end_date' => '2026-11-24',
            'schedule_id' => 'PWS1-261124-R0',
            'search' => ['value' => 'FOAM-300'],
        ]);

        $this->assertSame(1, $result['recordsFiltered']);
        $this->assertSame('Alternatif', $result['data'][0]['material_type']);
        $this->assertSame('FOAM-300', $result['data'][0]['foam_code']);
    }

    public function test_join_fabric_filters_compose_and_include_the_last_second_of_the_end_date(): void
    {
        DB::table('join_fabric_scans')->insert([
            'id' => 22,
            'sch_prod_id' => 11,
            'scan_type' => 'regular',
            'id_barang' => 'ITEM-300',
            'lot_fabric' => 'LOT-F-END',
            'qty_fabric' => 125.5,
            'barcode' => 'FABRIC-BARCODE-END',
            'scanned_at' => '2026-11-24 23:59:59',
            'user_id' => 1,
        ]);

        $result = $this->report('join-fabric', [
            'start_date' => '2026-11-24',
            'end_date' => '2026-11-24',
            'schedule_id' => 'PS1-261124-R0',
            'filters' => [
                'type' => 'regular',
                'id_barang' => 'ITEM-300',
                'operator' => 'Operator Satu',
            ],
            'search' => ['value' => 'LOT-F-END'],
            'start' => 0,
            'length' => 25,
        ]);

        $this->assertSame(2, $result['recordsTotal']);
        $this->assertSame(1, $result['recordsFiltered']);
        $this->assertSame('LOT-F-END', $result['data'][0]['lot_fabric']);

        $secondPage = $this->report('join-fabric', [
            'schedule_id' => 'PS1-261124-R0',
            'start' => 1,
            'length' => 1,
        ]);
        $this->assertSame(2, $secondPage['data'][0]['row_number']);

        $wrongSchedule = $this->report('join-fabric', [
            'schedule_id' => 'PS1-261124-R00',
        ]);
        $this->assertSame(0, $wrongSchedule['recordsFiltered']);
    }

    public function test_toolbar_filters_accept_multiple_values_with_or_within_field_and_and_between_fields(): void
    {
        DB::table('join_fabric_scans')->insert([
            'id' => 22,
            'sch_prod_id' => 11,
            'scan_type' => 'repair',
            'id_barang' => 'ITEM-300',
            'lot_fabric' => 'LOT-F-REPAIR',
            'qty_fabric' => 80,
            'repair_qty' => 80,
            'remark' => 'repair',
            'barcode' => 'FABRIC-REPAIR',
            'scanned_at' => '2026-11-24 08:30:00',
            'user_id' => 1,
        ]);

        $result = $this->report('join-fabric', [
            'filters' => [
                'type' => ['regular', 'repair'],
                'id_barang' => ['ITEM-300'],
                'operator' => ['Operator Satu'],
            ],
        ]);

        $this->assertSame(2, $result['recordsTotal']);
        $this->assertSame(2, $result['recordsFiltered']);

        $filtered = $this->report('join-fabric', [
            'filters' => [
                'type' => ['repair', 'trial'],
                'id_barang' => ['ITEM-300'],
            ],
        ]);

        $this->assertSame(1, $filtered['recordsFiltered']);
        $this->assertSame('LOT-F-REPAIR', $filtered['data'][0]['lot_fabric']);

        $operatorOptions = $this->reportOptions('join-fabric', [
            'field' => 'operator',
            'filters' => ['type' => ['regular', 'repair']],
        ]);
        $this->assertSame([['value' => 'Operator Satu', 'label' => 'Operator Satu']], $operatorOptions['options']);
    }

    public function test_each_join_report_supports_single_column_filters_and_searchable_options(): void
    {
        $fabric = $this->report('join-fabric', [
            'column_filters' => ['lot_fabric' => ['LOT-F-24']],
        ]);
        $this->assertSame(1, $fabric['recordsFiltered']);
        $this->assertSame('LOT-F-24', $fabric['data'][0]['lot_fabric']);

        $wip = $this->report('join-wip', [
            'column_filters' => ['wip_code' => ['WIP-300']],
        ]);
        $this->assertSame(1, $wip['recordsFiltered']);
        $this->assertSame('WIP-300', $wip['data'][0]['wip_code']);

        $wipSchedule = $this->report('join-wip', [
            'column_filters' => ['schedule_id' => ['PJWS1-261124-R0']],
        ]);
        $this->assertSame(1, $wipSchedule['recordsFiltered']);

        $foam = $this->report('join-foam', [
            'column_filters' => ['foam_code' => ['FOAM-300']],
        ]);
        $this->assertSame(1, $foam['recordsFiltered']);
        $this->assertSame('FOAM-300', $foam['data'][0]['foam_code']);

        $options = $this->reportOptions('join-foam', [
            'column' => 'material_type',
            'column_filters' => ['foam_code' => ['FOAM-300']],
            'global_search' => 'FOAM-300',
            'option_search' => 'alternatif',
        ]);
        $this->assertSame([['value' => 'Alternatif', 'label' => 'Alternatif']], $options['values']);

        $wipScheduleOptions = $this->reportOptions('join-wip', [
            'column' => 'schedule_id',
            'option_search' => 'PJWS1-261124-R0',
        ]);
        $this->assertSame([['value' => 'PJWS1-261124-R0', 'label' => 'PJWS1-261124-R0']], $wipScheduleOptions['values']);
    }

    public function test_report_json_matches_explicit_blade_columns_without_nan_or_empty_cells(): void
    {
        foreach (['join-fabric', 'join-wip', 'join-foam'] as $process) {
            $result = $this->report($process, []);
            $row = $result['data'][0];
            preg_match_all(
                '/data-datatable-column="([a-z_]+)"/',
                file_get_contents(resource_path('views/production/reports/'.$process.'.blade.php')),
                $matches,
            );

            $expectedColumns = $matches[1];
            if ($process === 'join-wip') {
                $ngColumnIndex = array_search('ng_meter', $expectedColumns, true);
                $defectColumns = DB::table('defect_types')
                    ->orderBy('sort_order')
                    ->orderBy('id')
                    ->pluck('id')
                    ->map(static fn (int $id): string => 'defect_type_'.$id)
                    ->all();
                array_splice($expectedColumns, $ngColumnIndex + 1, 0, $defectColumns);
            }

            $this->assertSame($expectedColumns, array_keys($row), $process.' JSON keys must match the Blade columns.');
            preg_match_all(
                '/<th\b[^>]*data-filterable[^>]*>/',
                file_get_contents(resource_path('views/production/reports/'.$process.'.blade.php')),
                $filterHeaders,
            );
            $filterHeaderCount = count($filterHeaders[0]);
            if ($process === 'join-wip') {
                $filterHeaderCount--;
            }
            $this->assertSame(count($matches[1]) - 1, $filterHeaderCount, $process.' must expose a multi-select filter on every data column.');
            $this->assertDoesNotMatchRegularExpression('/NaN/i', json_encode($row), $process.' JSON must not contain NaN.');
            $this->assertNotContains('', array_values($row));
        }
    }

    public function test_schedule_options_are_searchable_and_filtered_by_scan_date(): void
    {
        $result = $this->reportOptions('join-fabric', [
            'field' => 'schedule_id',
            'start_date' => '2026-11-24',
            'end_date' => '2026-11-24',
            'option_search' => 'PS1-261124-R0',
        ]);
        $this->assertSame('schedule_id', $result['field']);
        $this->assertCount(1, $result['options']);
        $this->assertSame('PS1-261124-R0', $result['options'][0]['value']);
        $this->assertStringContainsString('Revisi 0', $result['options'][0]['label']);

        $empty = $this->reportOptions('join-fabric', [
            'field' => 'schedule_id',
            'start_date' => '2026-11-25',
            'end_date' => '2026-11-25',
        ]);
        $this->assertSame([], $empty['options']);
    }

    public function test_schedule_and_toolbar_options_use_the_correct_join_wip_and_foam_codes(): void
    {
        $wipSchedule = $this->reportOptions('join-wip', [
            'field' => 'schedule_id',
            'start_date' => '2026-11-24',
            'end_date' => '2026-11-24',
        ]);
        $this->assertSame('PJWS1-261124-R0', $wipSchedule['options'][0]['value']);

        $foamSchedule = $this->reportOptions('join-foam', [
            'field' => 'schedule_id',
            'start_date' => '2026-11-24',
            'end_date' => '2026-11-24',
        ]);
        $this->assertSame('PWS1-261124-R0', $foamSchedule['options'][0]['value']);

        $foamTypes = $this->reportOptions('join-foam', [
            'field' => 'type',
            'start_date' => '2026-11-24',
            'end_date' => '2026-11-24',
        ]);
        $this->assertSame([['value' => 'regular', 'label' => 'Regular']], $foamTypes['options']);
    }

    public function test_report_routes_use_the_existing_process_permissions(): void
    {
        $this->assertContains('permission:join-fabric.view', Route::getRoutes()->getByName('reports.join-fabric.index')->gatherMiddleware());
        $this->assertContains('permission:join-wip.view', Route::getRoutes()->getByName('reports.join-wip.index')->gatherMiddleware());
        $this->assertContains('permission:join-foam.view|join-foam.track', Route::getRoutes()->getByName('reports.join-foam.index')->gatherMiddleware());
        $this->assertContains('permission:join-fabric.view', Route::getRoutes()->getByName('reports.join-fabric.options')->gatherMiddleware());
        $this->assertContains('permission:join-wip.view', Route::getRoutes()->getByName('reports.join-wip.options')->gatherMiddleware());
        $this->assertContains('permission:join-foam.view|join-foam.track', Route::getRoutes()->getByName('reports.join-foam.options')->gatherMiddleware());
    }

    private function report(string $process, array $parameters): array
    {
        $response = app(ProductionScanReportController::class)->data(
            Request::create('/reports/'.$process.'/data', 'GET', $parameters),
            $process,
        );

        return $response->getData(true);
    }

    private function reportOptions(string $process, array $parameters): array
    {
        $response = app(ProductionScanReportController::class)->options(
            Request::create('/reports/'.$process.'/options', 'GET', $parameters),
            $process,
        );

        return $response->getData(true);
    }
}
