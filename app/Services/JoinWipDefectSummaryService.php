<?php

namespace App\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class JoinWipDefectSummaryService
{
    public function byDefectType(): Collection
    {
        return DB::table('join_wip_entry_defects')
            ->join('join_wip_entries', 'join_wip_entries.id', '=', 'join_wip_entry_defects.join_wip_entry_id')
            ->leftJoin('defect_types', 'defect_types.id', '=', 'join_wip_entry_defects.defect_type_id')
            ->whereNull('join_wip_entries.canceled_at')
            ->selectRaw('COALESCE(defect_types.name, join_wip_entry_defects.defect_name_other) as defect_name')
            ->select('join_wip_entry_defects.needs_review')
            ->selectRaw('COUNT(*) as entry_defect_count')
            ->selectRaw('SUM(join_wip_entry_defects.meter) as defect_meter')
            ->groupBy('defect_name', 'join_wip_entry_defects.needs_review')
            ->orderBy('defect_name')
            ->get();
    }
}
