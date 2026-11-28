<?php

namespace App\Models;

use App\Models\Concerns\NotifiesDashboard;
use App\Support\ProductionRealtimeNotifier;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Downtime extends Model
{
    use NotifiesDashboard, SoftDeletes;

    public string $dashboardChart = 'downtime';

    public const MACHINES = [
        'join kain',
        'join foam',
        'burner',
        'auto trimming',
        'join wip',
        'maketory',
    ];

    public const FAKTOR_4M1E = [
        'Man',
        'Machine',
        'Material',
        'Method',
        'Environment',
    ];

    public const STATUS_PENDING = 'PENDING';

    public const STATUS_RESOLVED = 'RESOLVED';

    protected $fillable = [
        'report_no',
        'tanggal',
        'machine',
        'faktor_4m1e',
        'problem',
        'start_time',
        'end_time',
        'duration_minutes',
        'status',
        'action_taken',
        'loss_meter',
        'reported_by',
    ];

    protected function casts(): array
    {
        return [
            'tanggal' => 'date',
            'duration_minutes' => 'integer',
            'loss_meter' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        $notifyProduction = function (self $downtime): void {
            $dates = array_unique(array_filter([
                $downtime->getRawOriginal('tanggal'),
                $downtime->tanggal?->toDateString(),
            ]));

            foreach ($dates as $date) {
                ProductionRealtimeNotifier::dispatchAfterCommit((string) $date, 'downtime');
            }
        };

        static::saved($notifyProduction);
        static::deleted($notifyProduction);
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reported_by');
    }
}
