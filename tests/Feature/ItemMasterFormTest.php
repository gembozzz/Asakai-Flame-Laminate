<?php

namespace Tests\Feature;

use App\Http\Controllers\ItemMasterController;
use App\Models\ItemMaster;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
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
            $table->string('fabric')->nullable();
            $table->string('color')->nullable();
            $table->string('foam')->nullable();
            $table->string('ft')->nullable();
            $table->string('backing')->nullable();
            $table->string('wip_code')->nullable();
            $table->string('foam_code')->nullable();
            $table->string('scrim_width')->nullable();
            $table->timestamps();
        });
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('item_masters');

        parent::tearDown();
    }

    public function test_create_item_master_saves_foam_code_and_scrim_width(): void
    {
        $request = Request::create('/item-master', 'POST', [
            'id_barang' => '123456',
            'customer' => 'Customer',
            'foam_code' => 'GRULGHGR24014503.1',
            'scrim_width' => '1500',
        ]);

        app(ItemMasterController::class)->store($request);

        $this->assertDatabaseHas('item_masters', [
            'id_barang' => '123456',
            'foam_code' => 'GRULGHGR24014503.1',
            'scrim_width' => '1500',
        ]);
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
            'foam' => 'Foam',
            'ft' => 'FT',
            'backing' => 'Backing',
            'wip_code' => 'WIP-123',
            'foam_code' => 'GRULGHGR24014503.1',
            'scrim_width' => '1500',
        ]);

        app(ItemMasterController::class)->update($request, $itemMaster);

        $this->assertDatabaseHas('item_masters', [
            'id_barang' => '123456',
            'foam_code' => 'GRULGHGR24014503.1',
            'scrim_width' => '1500',
        ]);
    }
}
