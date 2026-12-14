<?php

namespace App\Services;

use App\Models\SchProdHeader;

class SchProdRevisionHistoryService
{
    /**
     * @return array<int, array{prod_id: string, revision: int, user: string|null, created_at: string|null, reason: string|null, urgent_events: array<int, array<string, string|null>>}>
     */
    public function forHeader(SchProdHeader $header): array
    {
        return SchProdHeader::query()
            ->with(['creator', 'urgentLogs.user'])
            ->whereDate('schedule_date', $header->schedule_date->toDateString())
            ->whereRaw('LOWER(TRIM(shift)) = ?', [mb_strtolower(trim($header->shift))])
            ->orderBy('id')
            ->get()
            ->map(fn (SchProdHeader $revision): array => [
                'prod_id' => $revision->prod_id,
                'revision' => (int) $revision->revisi,
                'user' => $revision->creator?->name,
                'created_at' => $revision->created_at?->format('d/m/Y H:i'),
                'reason' => $revision->revision_reason,
                'urgent_events' => $revision->urgentLogs
                    ->map(fn ($log): array => [
                        'event_type' => $log->event_type,
                        'user' => $log->user?->name,
                        'created_at' => $log->created_at?->format('d/m/Y H:i'),
                        'note' => $log->note,
                    ])
                    ->all(),
            ])
            ->all();
    }
}
