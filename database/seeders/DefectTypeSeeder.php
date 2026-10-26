<?php

namespace Database\Seeders;

use App\Models\DefectType;
use Illuminate\Database\Seeder;

class DefectTypeSeeder extends Seeder
{
    public function run(): void
    {
        $names = [
            'curl',
            'deform',
            'dirty',
            'miss process',
            'no bonding',
            'orange skin',
            'foam bantat',
            'wrinkle/fishbone',
            'pin hole',
            'galer',
            'not center',
            'dimensi',
        ];

        foreach ($names as $index => $name) {
            DefectType::query()->firstOrCreate(
                ['name' => $name],
                [
                    'sort_order' => $index + 1,
                    'is_active' => true,
                    'is_system' => true,
                ],
            );
        }
    }
}
