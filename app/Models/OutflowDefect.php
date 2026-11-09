<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\Notifiable;
use App\Models\Concerns\HasItemSpecificationSnapshot;
use App\Models\Concerns\NotifiesDashboard;

/**
 * @property string $production_type
 * @property-read ItemMaster|null $itemMaster
 */
class OutflowDefect extends Model
{
    use HasFactory, Notifiable, NotifiesDashboard, HasItemSpecificationSnapshot;

    public string $dashboardChart = 'flow';

    protected $table = 'outflow_defects';

    protected $fillable = [
        'user_id',
        'id_barang',
        'production_type',
        'item_customer',
        'item_model',
        'item_fabric_code',
        'item_fabric',
        'item_color',
        'item_ft',
        'item_foam',
        'item_backing',
        'item_wip_code',
        'lot_production',
        'finding_date',
        'defect_type',
        'defect_qty',
        'defect_photo',
        'location',
        'status',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'defect_qty' => 'float',
        ];
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function photos()
    {
        return $this->hasMany(DefectPhoto::class);
    }

    public function itemMaster()
    {
        return $this->belongsTo(ItemMaster::class, 'id_barang');
    }
}
