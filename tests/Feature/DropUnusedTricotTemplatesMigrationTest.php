<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DropUnusedTricotTemplatesMigrationTest extends TestCase
{
    protected function tearDown(): void
    {
        Schema::dropIfExists('tricot_templates');
        Schema::dropIfExists('item_masters');

        parent::tearDown();
    }

    public function test_migration_drops_templates_but_keeps_item_master_tricot_labels(): void
    {
        Schema::create('item_masters', function (Blueprint $table): void {
            $table->string('id_barang')->primary();
            $table->string('tricot_label')->nullable();
        });
        Schema::create('tricot_templates', function (Blueprint $table): void {
            $table->id();
            $table->enum('match_type', ['backing', 'scrim_code']);
            $table->string('match_value');
            $table->string('template', 255);
            $table->timestamps();
            $table->unique(['match_type', 'match_value']);
        });
        DB::table('item_masters')->insert([
            'id_barang' => 'ITEM-1',
            'tricot_label' => 'CUSTOM TRICOT',
        ]);
        DB::table('tricot_templates')->insert([
            'match_type' => 'backing',
            'match_value' => 'PU FILM',
            'template' => 'Template',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $migration = require database_path('migrations/2026_11_22_000001_drop_unused_tricot_templates.php');
        $migration->up();

        $this->assertFalse(Schema::hasTable('tricot_templates'));
        $this->assertTrue(Schema::hasColumn('item_masters', 'tricot_label'));
        $this->assertSame(
            'CUSTOM TRICOT',
            DB::table('item_masters')->where('id_barang', 'ITEM-1')->value('tricot_label'),
        );
    }
}
