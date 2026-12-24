<?php

namespace App\Reports;

use Illuminate\Http\Request;

class CalibrationMasterReport extends CalibrationExternalReport
{
    /**
     * @return array<string, mixed>
     */
    public function build(Request $request): array
    {
        return $this->buildForType($request, 'master');
    }
}
