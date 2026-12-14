<?php

namespace App\Services;

use App\Models\JoinFabricTrialQrLog;
use App\Models\SchProdHeader;
use App\Support\ProductionRealtimeNotifier;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class JoinFabricTrialQrService
{
    private const QR_FIELD_COUNT = 11;

    public function __construct(
        private readonly JoinFabricScheduleResolver $scheduleResolver,
        private readonly JoinFabricSlotBuilder $slotBuilder,
    ) {}

    public function add(SchProdHeader $header, string $qrPayload, int $userId): array
    {
        $fields = $this->parsePayload($qrPayload);

        return DB::transaction(function () use ($header, $fields, $userId): array {
            $lockedHeader = $this->scheduleResolver->assertLatestForUpdate($header);
            $scheduleIdentity = hash('sha256', implode("\0", [
                $lockedHeader->schedule_date->toDateString(),
                mb_strtolower(trim((string) $lockedHeader->shift)),
            ]));
            $payloadHash = hash('sha256', implode('|', $fields));

            if (JoinFabricTrialQrLog::query()
                ->where('schedule_identity', $scheduleIdentity)
                ->where('payload_hash', $payloadHash)
                ->exists()) {
                throw ValidationException::withMessages([
                    'qr' => 'QR Trial ini sudah pernah ditambahkan ke jadwal tersebut.',
                ]);
            }

            $productUid = (string) Str::uuid();
            $nextOrder = ((int) $lockedHeader->products()->max('no_urut')) + 1;
            $product = $lockedHeader->items()->create([
                'schprod_id' => $lockedHeader->prod_id,
                'product_uid' => $productUid,
                'no_urut' => $nextOrder,
                'row_type' => 'product',
                'time_status' => 'scheduled',
                'production_type' => 'trial',
                'id_barang' => null,
                'no_setting' => 'TRIAL',
                'customer' => $fields[1],
                'model' => $fields[2],
                'fabric' => $fields[3],
                'color' => $fields[4],
                'ft' => $fields[5],
                'foam' => $fields[6],
                'size_foam' => $fields[7],
                'tricot' => $fields[8],
                'preparation_menit' => 0,
                'is_urgent' => false,
                'is_pending_urgent' => false,
                'created_by' => $userId,
            ]);

            JoinFabricTrialQrLog::query()->create([
                'schedule_identity' => $scheduleIdentity,
                'payload_hash' => $payloadHash,
                'sch_prod_header_id' => $lockedHeader->getKey(),
                'product_uid' => $productUid,
                'qr_lot' => $fields[9],
                'qr_qty' => $fields[10],
                'user_id' => $userId,
            ]);

            $lockedHeader->forceFill([
                'schedule_version' => (int) $lockedHeader->schedule_version + 1,
            ])->save();
            ProductionRealtimeNotifier::dispatchAfterCommit(
                $lockedHeader->schedule_date->toDateString(),
                'schedule',
            );

            $viewModel = $this->slotBuilder->build($lockedHeader->fresh());
            $trialItem = collect($viewModel['items'])->firstWhere('product_uid', $productUid);
            if (! $trialItem) {
                throw new \LogicException('Trial hasil scan QR tidak muncul pada jadwal Join Fabric.');
            }

            return [
                'header' => $lockedHeader->fresh(),
                'product' => $product,
                'item' => $trialItem,
                'items' => $viewModel['items'],
                'summary' => $viewModel['summary'],
                'manual_history' => $viewModel['manual_history'],
                'message' => 'Trial berhasil ditambahkan. Lanjutkan Input Manual untuk mencatat pemakaian.',
            ];
        }, attempts: 3);
    }

    /**
     * @return array<int, string>
     */
    private function parsePayload(string $qrPayload): array
    {
        $fields = array_map('trim', explode('|', trim($qrPayload)));
        if (count($fields) !== self::QR_FIELD_COUNT || mb_strtoupper($fields[0] ?? '') !== 'TRIAL') {
            throw ValidationException::withMessages([
                'qr' => 'Format QR Trial tidak valid. Gunakan 11 field: TRIAL|customer|model|fabric|color|ft|foam|size_foam|scrim|lot|qty.',
            ]);
        }

        foreach (array_slice($fields, 1) as $value) {
            if ($value === '') {
                throw ValidationException::withMessages([
                    'qr' => 'Semua field QR Trial wajib terisi.',
                ]);
            }
            if (mb_strlen($value) > 255) {
                throw ValidationException::withMessages([
                    'qr' => 'Nilai field QR Trial terlalu panjang.',
                ]);
            }
        }

        $quantity = str_replace(',', '.', $fields[10]);
        if (! is_numeric($quantity) || ! is_finite((float) $quantity) || (float) $quantity <= 0) {
            throw ValidationException::withMessages([
                'qr' => 'Qty pada QR Trial harus berupa angka lebih dari 0.',
            ]);
        }

        return $fields;
    }
}
