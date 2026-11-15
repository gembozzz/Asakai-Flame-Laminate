<?php

namespace Database\Seeders;

use App\Models\TricotTemplate;
use Illuminate\Database\Seeder;

class TricotTemplateSeeder extends Seeder
{
    public function run(): void
    {
        foreach ([
            [
                'match_type' => 'scrim_code',
                'match_value' => 'NH-15D',
                'template' => 'NYLON TRICOT NH15D LOKAL CHORI W.{scrim_width}',
            ],
            [
                'match_type' => 'backing',
                'match_value' => 'PU FILM',
                'template' => 'PU FILM SIKLON 30 MIKRON {scrim_width}MM',
            ],
            [
                'match_type' => 'scrim_code',
                'match_value' => 'PET75',
                'template' => 'TRICOT PET75 WIDTH {scrim_width_cm}',
            ],
        ] as $template) {
            TricotTemplate::query()->updateOrCreate(
                [
                    'match_type' => $template['match_type'],
                    'match_value' => $template['match_value'],
                ],
                ['template' => $template['template']],
            );
        }
    }
}
