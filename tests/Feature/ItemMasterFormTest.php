<?php

namespace Tests\Feature;

use App\Http\Controllers\ItemMasterController;
use App\Exports\ItemMasterTemplateExport;
use App\Imports\ItemMasterImport;
use App\Models\ItemMaster;
use App\Services\ItemMasterColumnFilter;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class ItemMasterFormTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('item_masters', function (Blueprint $table): void {
            $table->unsignedBigInteger('id_barang')->primary();
            $table->string('customer')->nullable();
            $table->string('model')->nullable();
            $table->string('fabric_code')->nullable()->index();
            $table->string('fabric')->nullable();
            $table->string('color')->nullable();
            $table->string('foam')->nullable();
            $table->string('ft')->nullable();
            $table->string('backing')->nullable();
            $table->string('tricot_label')->nullable();
            $table->string('wip_code')->nullable();
            $table->string('foam_code')->nullable();
            $table->string('foam_alt')->nullable()->index();
            $table->double('foam_width')->nullable();
            $table->string('scrim_code')->nullable()->index();
            $table->string('scrim_width')->nullable();
            $table->string('id_setting')->nullable();
            $table->double('qty_roll')->nullable();
            $table->double('speed')->nullable();
            $table->timestamps();
        });
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('item_masters');

        parent::tearDown();
    }

    public function test_create_item_master_saves_new_specifications_and_allows_repeated_setting_ids(): void
    {
        $fields = [
            'id_barang' => '123456',
            'customer' => 'Customer',
            'fabric_code' => '  FABRIC-CODE-1  ',
            'foam_code' => 'GRULGHGR24014503.1',
            'foam_alt' => 'GRULGHGR24014503.2',
            'foam_width' => '1450.5',
            'scrim_code' => 'SCRIM-01',
            'scrim_width' => '1500',
            'id_setting' => '184',
            'qty_roll' => '30',
            'speed' => '35',
            'tricot_label' => 'TRICOT CUSTOM 60"',
        ];

        app(ItemMasterController::class)->store(Request::create('/item-master', 'POST', $fields));
        $fields['id_barang'] = '123457';
        app(ItemMasterController::class)->store(Request::create('/item-master', 'POST', $fields));

        $this->assertDatabaseHas('item_masters', [
            'id_barang' => '123456',
            'fabric_code' => 'FABRIC-CODE-1',
            'foam_alt' => 'GRULGHGR24014503.2',
            'foam_width' => 1450.5,
            'scrim_code' => 'SCRIM-01',
            'scrim_width' => '1500',
            'id_setting' => '184',
            'qty_roll' => 30,
            'speed' => 35,
            'tricot_label' => 'TRICOT CUSTOM 60"',
        ]);
        $savedItem = ItemMaster::query()->findOrFail('123456');
        $this->assertSame('1450.5', (string) $savedItem->foam_width);
        $this->assertSame('30', (string) $savedItem->qty_roll);
        $this->assertSame('35', (string) $savedItem->speed);
        $this->assertSame(2, ItemMaster::query()->where('id_setting', '184')->count());
    }

    public function test_edit_item_master_updates_foam_code_and_scrim_width(): void
    {
        $itemMaster = ItemMaster::query()->create([
            'id_barang' => '123456',
            'customer' => 'Customer',
            'foam_code' => 'OLD-FOAM',
            'scrim_width' => '1400',
        ]);
        $request = Request::create('/item-master/123456', 'PUT', [
            'id_barang' => '123456',
            'customer' => 'Customer',
            'fabric' => 'Fabric',
            'fabric_code' => '  FABRIC-CODE-2  ',
            'foam' => 'Foam',
            'ft' => 'FT',
            'backing' => 'Backing',
            'tricot_label' => 'CUSTOM TRICOT',
            'wip_code' => 'WIP-123',
            'foam_code' => 'GRULGHGR24014503.1',
            'foam_alt' => 'GRULGHGR24014503.2',
            'foam_width' => '1450.5',
            'scrim_code' => 'SCRIM-01',
            'scrim_width' => '1500',
            'id_setting' => '193',
            'qty_roll' => '30',
            'speed' => '35',
        ]);

        app(ItemMasterController::class)->update($request, $itemMaster);

        $this->assertDatabaseHas('item_masters', [
            'id_barang' => '123456',
            'fabric_code' => 'FABRIC-CODE-2',
            'foam_alt' => 'GRULGHGR24014503.2',
            'foam_width' => 1450.5,
            'scrim_code' => 'SCRIM-01',
            'id_setting' => '193',
            'qty_roll' => 30,
            'speed' => 35,
            'tricot_label' => 'CUSTOM TRICOT',
        ]);
    }

    public function test_create_without_new_optional_columns_still_succeeds(): void
    {
        app(ItemMasterController::class)->store(Request::create('/item-master', 'POST', [
            'id_barang' => '123458',
        ]));

        $this->assertDatabaseHas('item_masters', [
            'id_barang' => '123458',
            'customer' => null,
            'model' => null,
            'fabric_code' => null,
            'foam_alt' => null,
            'scrim_code' => null,
            'id_setting' => null,
            'tricot_label' => null,
        ]);
    }

    public function test_update_accepts_nullable_item_master_fields(): void
    {
        $itemMaster = ItemMaster::query()->create([
            'id_barang' => '123461',
            'customer' => 'Customer',
            'model' => 'Model',
            'fabric' => 'Fabric',
            'foam' => 'Foam',
            'ft' => 'FT',
            'backing' => 'Backing',
            'wip_code' => 'WIP-123',
        ]);

        app(ItemMasterController::class)->update(
            Request::create('/item-master/123461', 'PUT', [
                'id_barang' => '123461',
                'customer' => null,
                'model' => null,
                'fabric' => null,
                'color' => null,
                'foam' => null,
                'ft' => null,
                'backing' => null,
                'tricot_label' => null,
                'wip_code' => null,
                'foam_code' => null,
                'foam_alt' => null,
                'foam_width' => null,
                'scrim_code' => null,
                'scrim_width' => null,
                'id_setting' => null,
                'qty_roll' => null,
                'speed' => null,
            ]),
            $itemMaster,
        );

        $this->assertDatabaseHas('item_masters', [
            'id_barang' => '123461',
            'customer' => null,
            'model' => null,
            'fabric' => null,
            'foam' => null,
            'wip_code' => null,
        ]);
    }

    public function test_negative_specification_values_are_rejected(): void
    {
        $this->expectException(\Illuminate\Validation\ValidationException::class);

        app(ItemMasterController::class)->store(Request::create('/item-master', 'POST', [
            'id_barang' => '123459',
            'customer' => 'Customer',
            'foam_width' => '-1',
        ]));
    }

    public function test_foam_alt_must_differ_from_foam_code(): void
    {
        $this->expectException(\Illuminate\Validation\ValidationException::class);

        app(ItemMasterController::class)->store(Request::create('/item-master', 'POST', [
            'id_barang' => '123460',
            'customer' => 'Customer',
            'foam_code' => 'FOAM-A',
            'foam_alt' => 'FOAM-A',
        ]));
    }

    public function test_item_master_column_filters_combine_and_and_or_conditions(): void
    {
        ItemMaster::query()->create(['id_barang' => '200001', 'customer' => 'A', 'color' => 'Red']);
        ItemMaster::query()->create(['id_barang' => '200002', 'customer' => 'A', 'color' => 'Blue']);
        ItemMaster::query()->create(['id_barang' => '200003', 'customer' => 'B', 'color' => 'Red']);

        $query = ItemMaster::query();
        app(ItemMasterColumnFilter::class)->applyFilters($query, [
            'customer' => ['A'],
            'color' => ['Red', 'Blue'],
        ]);

        $this->assertSame(
            ['200001', '200002'],
            $query->orderBy('id_barang')->pluck('id_barang')->map(static fn ($id) => (string) $id)->all(),
        );
    }

    public function test_item_master_filter_options_are_cascading_and_sort_numeric_values(): void
    {
        ItemMaster::query()->create(['id_barang' => '200011', 'customer' => 'A', 'color' => 'Red', 'scrim_width' => '100', 'foam_width' => 0]);
        ItemMaster::query()->create(['id_barang' => '200012', 'customer' => 'A', 'color' => 'Blue', 'scrim_width' => '20', 'foam_width' => 1]);
        ItemMaster::query()->create(['id_barang' => '200013', 'customer' => 'B', 'color' => 'Green', 'scrim_width' => '5']);
        ItemMaster::query()->create(['id_barang' => '200014', 'customer' => 'A', 'color' => 'Black', 'scrim_width' => null]);

        $filter = app(ItemMasterColumnFilter::class);
        $query = ItemMaster::query();
        $filter->applyFilters($query, ['customer' => ['A']]);
        $colors = $filter->options($query, 'color');
        $widths = $filter->options($query, 'scrim_width');
        $foamWidths = $filter->options($query, 'foam_width');

        $this->assertSame(['Black', 'Blue', 'Red'], array_column($colors['values'], 'label'));
        $this->assertSame(
            ['__empty__', '20', '100'],
            array_column($widths['values'], 'value'),
        );
        $this->assertSame(
            ['__empty__', '0', '1'],
            array_column($foamWidths['values'], 'value'),
        );
    }

    public function test_item_master_column_filter_rejects_columns_outside_the_whitelist(): void
    {
        $this->expectException(ValidationException::class);

        app(ItemMasterColumnFilter::class)->applyFilters(ItemMaster::query(), [
            'unknown_column' => ['value'],
        ]);
    }

    public function test_import_template_uses_the_required_column_order_and_headings(): void
    {
        $this->assertSame([
            'id_barang',
            'customer',
            'model',
            'fabric_code',
            'fabric',
            'color',
            'foam',
            'ft',
            'backing',
            'wip_code',
            'foam_code',
            'foam_alt',
            'foam_width',
            'scrim_code',
            'scrim_width',
            'Id Settings',
            'Qty/Roll (mtr)',
            'Speed (m/menit)',
        ], (new ItemMasterTemplateExport)->array()[0]);

        $itemMasterView = file_get_contents(resource_path('views/item-master/item-master.blade.php'));
        $this->assertNotFalse($itemMasterView);
        $fabricCodeColumn = strpos($itemMasterView, 'data-datatable-column="fabric_code"');
        $fabricColumn = strpos($itemMasterView, 'data-datatable-column="fabric"');
        $this->assertNotFalse($fabricCodeColumn);
        $this->assertNotFalse($fabricColumn);
        $this->assertLessThan($fabricColumn, $fabricCodeColumn);
    }

    public function test_import_accepts_old_template_and_new_display_headings(): void
    {
        $oldPath = tempnam(sys_get_temp_dir(), 'item-master-old-');
        $newPath = tempnam(sys_get_temp_dir(), 'item-master-new-');
        rename($oldPath, $oldPath .= '.csv');
        rename($newPath, $newPath .= '.csv');

        try {
            file_put_contents($oldPath, "id_barang,customer,foam_code,scrim_width,Speed\n123461,Old Customer,FOAM-OLD,1500,35\n");
            Excel::import(new ItemMasterImport, $oldPath);

            file_put_contents(
                $newPath,
                "id_barang,customer,fabric_code,foam_code,foam_alt,foam_width,scrim_code,scrim_width,Id Settings,Qty/Roll (mtr),Speed (m/menit)\n"
                ."123462,New Customer,FABRIC-CODE-NEW,FOAM-A,FOAM-B,1450.5,SCRIM-A,1500,184,30.25,35.5\n",
            );
            Excel::import(new ItemMasterImport, $newPath);
        } finally {
            @unlink($oldPath);
            @unlink($newPath);
        }

        $this->assertDatabaseHas('item_masters', [
            'id_barang' => '123461',
            'fabric_code' => null,
            'foam_alt' => null,
            'id_setting' => null,
            'qty_roll' => null,
        ]);
        $this->assertDatabaseHas('item_masters', [
            'id_barang' => '123462',
            'fabric_code' => 'FABRIC-CODE-NEW',
            'foam_alt' => 'FOAM-B',
            'foam_width' => 1450.5,
            'scrim_code' => 'SCRIM-A',
            'id_setting' => '184',
            'qty_roll' => 30.25,
            'speed' => 35.5,
        ]);
    }

    public function test_import_detects_heading_after_leading_blank_rows_and_skips_blank_data_rows(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'item-master-leading-blank-');
        rename($path, $path .= '.csv');

        try {
            file_put_contents(
                $path,
                "\n\nid_barang,customer,model,fabric_code,fabric\n123463,Customer,Model,FABRIC-3,Fabric\n\n",
            );
            $heading = ItemMasterImport::detectHeading($path);

            $this->assertSame(['sheet' => 0, 'row' => 3], $heading);
            Excel::import(new ItemMasterImport($heading['row'], $heading['sheet']), $path);
        } finally {
            @unlink($path);
        }

        $this->assertDatabaseHas('item_masters', [
            'id_barang' => '123463',
            'fabric_code' => 'FABRIC-3',
            'fabric' => 'Fabric',
        ]);
    }

    public function test_import_skips_trailing_rows_with_formulas_that_return_empty_values(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'item-master-empty-formulas-');
        rename($path, $path .= '.xlsx');
        $workbook = new Spreadsheet;
        $sheet = $workbook->getActiveSheet();
        $sheet->fromArray([
            ['id_barang', 'customer', 'fabric'],
            ['123465', 'Customer', 'Fabric'],
        ]);
        for ($row = 3; $row <= 7; $row++) {
            $sheet->setCellValue("B{$row}", '=""');
            $sheet->setCellValue("C{$row}", '=""');
        }
        $sheet->setCellValue('B8', '   ');
        (new Xlsx($workbook))->save($path);
        $workbook->disconnectWorksheets();

        try {
            $import = new ItemMasterImport;
            Excel::import($import, $path);
        } finally {
            @unlink($path);
        }

        $this->assertSame(1, $import->count);
        $this->assertDatabaseHas('item_masters', [
            'id_barang' => '123465',
            'customer' => 'Customer',
            'fabric' => 'Fabric',
        ]);
        $this->assertDatabaseCount('item_masters', 1);
    }

    public function test_import_treats_hyphen_as_empty_for_optional_numeric_columns(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'item-master-dash-number-');
        rename($path, $path .= '.csv');

        try {
            file_put_contents($path, "id_barang,customer,scrim_width\n123466,Customer,-\n");
            $import = new ItemMasterImport;
            Excel::import($import, $path);
        } finally {
            @unlink($path);
        }

        $this->assertSame(1, $import->count);
        $this->assertDatabaseHas('item_masters', [
            'id_barang' => '123466',
            'scrim_width' => null,
        ]);
    }

    public function test_import_uses_only_the_worksheet_with_item_master_headings(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'item-master-multi-sheet-');
        rename($path, $path .= '.xlsx');
        $workbook = new Spreadsheet;
        $itemMasterSheet = $workbook->getActiveSheet();
        $itemMasterSheet->setTitle('Worksheet');
        $itemMasterSheet->fromArray(
            [['ID Barang', 'Customer', 'Model', 'Fabric Code', 'Fabric'], ['123464', 'Customer', 'Model', 'FC-4', 'Fabric']],
        );
        $otherSheet = $workbook->createSheet();
        $otherSheet->setTitle('Sheet1');
        $otherSheet->fromArray(
            [['Description', 'Value'], ['Other row', 'Other value'], ['Another row', 'Another value']],
        );
        (new Xlsx($workbook))->save($path);
        $workbook->disconnectWorksheets();

        try {
            $heading = ItemMasterImport::detectHeading($path);
            $this->assertSame(['sheet' => 0, 'row' => 1], $heading);
            $import = new ItemMasterImport($heading['row'], $heading['sheet']);
            Excel::import($import, $path);
            $this->assertSame(1, $import->count);
        } finally {
            @unlink($path);
        }

        $this->assertDatabaseHas('item_masters', [
            'id_barang' => '123464',
            'fabric_code' => 'FC-4',
        ]);
        $this->assertDatabaseMissing('item_masters', [
            'id_barang' => 'Other row',
        ]);
    }
}
