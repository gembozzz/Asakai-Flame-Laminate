<?php

namespace App\Http\Controllers;

use App\Models\ItemMaster;
use App\Models\JoinFoamScan;
use App\Models\SchWip;
use App\Models\SchWipHeader;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class JoinFoamController extends Controller
{
    public function index(): View
    {
        return view('production.join-foam');
    }

    public function schedule(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'schedule_code' => ['required', 'string', 'max:255'],
        ]);
        $scheduleCode = mb_strtolower(trim($validated['schedule_code']));

        $header = SchWipHeader::query()
            ->whereRaw('LOWER(TRIM(wip_id)) = ?', [$scheduleCode])
            ->with(['items.scans' => fn ($query) => $query->orderByDesc('scanned_at')->orderByDesc('id')])
            ->first();

        if (! $header) {
            return response()->json(['message' => 'Schedule WIP tidak ditemukan.'], 404);
        }

        return response()->json([
            'schedule' => [
                'wip_id' => $header->wip_id,
                'schedule_date' => $header->schedule_date?->format('Y-m-d'),
                'schedule_title' => $header->schedule_date?->translatedFormat('l, d F Y'),
            ],
            'items' => $header->items
                ->sortBy('id')
                ->values()
                ->map(fn (SchWip $item): array => $this->formatItem($item))
                ->all(),
            'summary' => $this->formatSummary($header->items),
        ]);
    }

    public function scan(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'schedule_code' => ['required', 'string', 'max:255'],
            'barcode' => ['required', 'string'],
        ]);
        $barcode = trim($validated['barcode']);
        $segments = explode('|', $barcode);

        if (count($segments) !== 8) {
            return response()->json(['message' => 'Format barcode tidak valid.'], 422);
        }

        if (! is_numeric($segments[6]) || (float) $segments[6] <= 0) {
            return response()->json(['message' => 'Nilai aktual tidak valid.'], 422);
        }

        if (JoinFoamScan::query()->where('barcode_raw', $barcode)->exists()) {
            return response()->json(['message' => 'Barcode ini sudah pernah di-scan.'], 422);
        }

        $scheduleCode = mb_strtolower(trim($validated['schedule_code']));
        $header = SchWipHeader::query()
            ->whereRaw('LOWER(TRIM(wip_id)) = ?', [$scheduleCode])
            ->first();

        if (! $header) {
            return response()->json(['message' => 'Schedule WIP tidak ditemukan.'], 404);
        }

        try {
            return DB::transaction(function () use ($header, $barcode, $segments, $request): JsonResponse {
                $itemIds = $header->items()->orderBy('id')->pluck('id');
                $matchingItemFound = false;
                $item = null;

                foreach ($itemIds as $itemId) {
                    $candidate = SchWip::query()->lockForUpdate()->find($itemId);

                    if (! $candidate) {
                        continue;
                    }

                    $foamCode = $this->resolveFoamCode($candidate);

                    if ($foamCode === '') {
                        continue;
                    }

                    if (mb_strtoupper(trim($segments[2])) !== mb_strtoupper($foamCode)) {
                        continue;
                    }

                    $matchingItemFound = true;

                    if (! is_numeric($candidate->roll) || (int) $candidate->roll <= 0) {
                        return response()->json(['message' => 'Target roll WIP belum diisi.'], 422);
                    }

                    if ($candidate->scans()->count() < (int) $candidate->roll) {
                        $item = $candidate;
                        break;
                    }
                }

                if (! $matchingItemFound) {
                    return response()->json(['message' => 'Foam code barcode tidak ada di jadwal ini.'], 422);
                }

                if (! $item) {
                    return response()->json(['message' => 'Semua WIP dengan foam ini sudah terpenuhi.'], 422);
                }

                $item->scans()->create([
                    'barcode_raw' => $barcode,
                    'foam_code_scan' => trim($segments[2]),
                    'aktual' => (float) $segments[6],
                    'lot_produksi' => trim($segments[7]),
                    'scanned_by' => $request->user()->getKey(),
                    'scanned_at' => now(),
                ]);

                $this->refreshTotals($item);
                $header->load('items.scans');

                return response()->json([
                    'message' => 'Scan berhasil disimpan.',
                    'item' => $this->loadAndFormatItem($item),
                    'summary' => $this->formatSummary($header->items),
                ]);
            }, attempts: 3);
        } catch (QueryException $exception) {
            if ($this->isDuplicateBarcodeViolation($exception)) {
                return response()->json(['message' => 'Barcode ini sudah pernah di-scan.'], 422);
            }

            throw $exception;
        }
    }

    public function destroyScan(JoinFoamScan $scan): JsonResponse
    {
        $itemId = $scan->wip_schedule_item_id;

        $item = DB::transaction(function () use ($scan, $itemId): SchWip {
            $item = SchWip::query()->lockForUpdate()->findOrFail($itemId);
            $lockedScan = JoinFoamScan::query()->lockForUpdate()->findOrFail($scan->getKey());
            $lockedScan->delete();

            $this->refreshTotals($item);

            return $item;
        }, attempts: 3);
        $header = $item->header()->with('items.scans')->firstOrFail();

        return response()->json([
            'message' => 'Scan berhasil dihapus.',
            'item' => $this->loadAndFormatItem($item),
            'summary' => $this->formatSummary($header->items),
        ]);
    }

    private function refreshTotals(SchWip $item): void
    {
        $item->forceFill([
            'actual_roll' => $item->scans()->count(),
            'actual_meter' => $item->scans()->sum('aktual'),
        ])->save();
    }

    private function loadAndFormatItem(SchWip $item): array
    {
        $item->load([
            'header',
            'scans' => fn ($query) => $query->orderByDesc('scanned_at')->orderByDesc('id'),
        ]);

        return $this->formatItem($item);
    }

    private function formatItem(SchWip $item): array
    {
        $foamCode = $this->resolveFoamCode($item);

        $actualRoll = (int) $item->actual_roll;
        $targetRoll = is_numeric($item->roll) ? (int) $item->roll : 0;
        $status = $targetRoll > 0 && $actualRoll >= $targetRoll
            ? 'Selesai'
            : ($actualRoll > 0 ? 'Berjalan' : 'Belum mulai');

        return [
            'id' => $item->getKey(),
            'wip_type' => $item->wip_type,
            'wip_code' => $item->wip_code,
            'foam_code' => $foamCode,
            'type_foam' => $item->type_foam,
            'qty_foam' => $item->qty_foam,
            'width' => $item->width,
            'thickness' => $item->thickness,
            'scrim' => $item->scrim,
            'scrim_width' => $item->scrim_width,
            'ft' => $item->wip_ft,
            'target_roll' => $targetRoll,
            'target_meter' => $item->meter,
            'actual_roll' => $actualRoll,
            'actual_meter' => $item->actual_meter,
            'status' => $status,
            'keterangan' => $item->keterangan,
            'scans' => $item->scans->map(fn (JoinFoamScan $scan): array => [
                'id' => $scan->getKey(),
                'lot_produksi' => $scan->lot_produksi,
                'aktual' => $scan->aktual,
                'scanned_at' => $scan->scanned_at?->format('H:i:s'),
            ])->values(),
        ];
    }

    private function resolveFoamCode(SchWip $item): string
    {
        $foamCode = trim((string) $item->foam_code);

        if ($foamCode !== '') {
            return $foamCode;
        }

        if ($item->isTrial()) {
            return '';
        }

        $wipCode = mb_strtolower(trim((string) $item->wip_code));

        return trim((string) (ItemMaster::query()
            ->whereRaw('LOWER(TRIM(wip_code)) = ?', [$wipCode])
            ->orderByDesc('id_barang')
            ->value('foam_code') ?? ''));
    }

    private function formatSummary(iterable $items): array
    {
        $items = collect($items);

        return [
            'wip_count' => $items->count(),
            'target_roll' => $items->sum(fn (SchWip $item): int => is_numeric($item->roll) ? (int) $item->roll : 0),
            'actual_roll' => $items->sum(fn (SchWip $item): int => (int) $item->actual_roll),
            'target_meter' => $items->sum(fn (SchWip $item): float => (float) $item->meter),
            'actual_meter' => $items->sum(fn (SchWip $item): float => (float) $item->actual_meter),
        ];
    }

    private function isDuplicateBarcodeViolation(QueryException $exception): bool
    {
        $sqlState = $exception->errorInfo[0] ?? null;
        $driverCode = $exception->errorInfo[1] ?? null;

        return $sqlState === '23505'
            || ($sqlState === '23000'
                && (in_array($driverCode, [19, 1062], true)
                    || str_contains(mb_strtolower($exception->getMessage()), 'join_foam_scans.barcode_raw')));
    }
}
