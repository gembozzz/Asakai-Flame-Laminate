<?php

namespace App\Services;

use App\Models\SchWip;
use App\Models\SchWipHeader;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SchWipScheduleService
{
    public function create(array $validated, array $details): SchWipHeader
    {
        return DB::transaction(fn (): SchWipHeader => $this->saveRevision($validated, $details));
    }

    public function revise(SchWipHeader $source, array $validated, array $details): SchWipHeader
    {
        return DB::transaction(function () use ($source, $validated, $details): SchWipHeader {
            if ($details === []) {
                throw ValidationException::withMessages([
                    'items' => 'Tambahkan minimal satu baris WIP.',
                ]);
            }

            $lockedSource = SchWipHeader::query()
                ->lockForUpdate()
                ->findOrFail($source->wip_id);
            if ($lockedSource->archived_at !== null) {
                throw ValidationException::withMessages([
                    'schedule' => 'Jadwal yang diarsipkan harus dipulihkan sebelum dapat direvisi.',
                ]);
            }
            $sourceItems = $lockedSource->items()
                ->lockForUpdate()
                ->get()
                ->keyBy('id');
            $submittedIds = collect($details)
                ->pluck('id')
                ->filter()
                ->map(fn ($id): int => (int) $id);

            if ($submittedIds->diff($sourceItems->keys())->isNotEmpty()) {
                throw ValidationException::withMessages([
                    'items' => 'Baris WIP yang dipilih tidak termasuk dalam jadwal ini.',
                ]);
            }

            foreach ($sourceItems as $item) {
                if ($this->hasActivity($item) && ! $submittedIds->contains((int) $item->id)) {
                    throw ValidationException::withMessages([
                        'items' => 'Baris WIP yang sudah memiliki aktivitas Join Foam atau stok WIP tidak dapat dihapus.',
                    ]);
                }
            }

            foreach ($details as $index => $detail) {
                if ($detail['id'] === null) {
                    continue;
                }

                $existing = $sourceItems->get((int) $detail['id']);
                if (! $existing) {
                    throw ValidationException::withMessages([
                        'items' => 'Baris WIP yang dipilih tidak termasuk dalam jadwal ini.',
                    ]);
                }

                $this->assertActivityUnchanged($existing, $detail['attributes'], $index);
            }

            $sameSchedule = $lockedSource->schedule_date->toDateString() === $validated['schedule_date']
                && $lockedSource->shift === $validated['shift'];
            if (! $sameSchedule && $sourceItems->contains(fn (SchWip $item): bool => $this->hasActivity($item))) {
                throw ValidationException::withMessages([
                    'shift' => 'Tanggal atau shift tidak dapat dipindahkan karena jadwal memiliki aktivitas Join Foam atau stok WIP.',
                ]);
            }

            return $this->saveRevision($validated, $details, $sourceItems);
        });
    }

    private function saveRevision(array $validated, array $details, ?Collection $sourceItems = null): SchWipHeader
    {
        $date = $validated['schedule_date'];
        $shift = trim($validated['shift']);
        $headers = SchWipHeader::query()
            ->whereDate('schedule_date', $date)
            ->where('shift', $shift)
            ->lockForUpdate();
        $latestRevision = (clone $headers)->max('revisi');
        $revision = $latestRevision === null ? 0 : (int) $latestRevision + 1;
        $shiftSlug = Str::slug($shift) ?: 'shift';
        $wipId = 'wip-'.str_replace('-', '', substr($date, 2, 8)).'-'.$shiftSlug.'-r'.$revision;

        $header = new SchWipHeader;
        $header->forceFill([
            'wip_id' => $wipId,
            'schedule_date' => $date,
            'shift' => $shift,
            'revisi' => $revision,
        ]);
        $header->save();

        foreach (array_values($details) as $detail) {
            $attributes = $detail['attributes'];
            $sourceItem = $detail['id'] !== null ? $sourceItems?->get((int) $detail['id']) : null;
            if ($sourceItem) {
                $attributes['start'] = $sourceItem->start;
                $attributes['finish'] = $sourceItem->finish;
                $attributes['no_setting'] = $sourceItem->no_setting;
            }

            $header->items()->create($attributes);
        }

        return $header;
    }

    private function assertActivityUnchanged(SchWip $existing, array $attributes, int $index): void
    {
        if (! $this->hasActivity($existing)) {
            return;
        }

        $line = $index + 1;
        $lockedFields = [
            'wip_type' => 'Tipe tidak dapat diubah karena baris ini sudah memiliki pemakaian Join Foam.',
            'wip_code' => 'WIP Code tidak dapat diubah karena baris ini sudah memiliki aktivitas.',
            'foam_code' => 'Foam Code tidak dapat diubah karena baris ini sudah memiliki scan atau input trial Join Foam.',
            'foam_alt' => 'Foam Alt tidak dapat diubah karena baris ini sudah memiliki scan atau input trial Join Foam.',
            'scrim_code' => 'Scrim Code tidak dapat diubah karena baris ini sudah memiliki scan atau input trial Join Foam.',
        ];

        foreach ($lockedFields as $field => $message) {
            if ($this->normalized($existing->{$field}) !== $this->normalized($attributes[$field] ?? null)) {
                throw ValidationException::withMessages([
                    "items.$index.$field" => "Baris $line: $message",
                ]);
            }
        }

        foreach ([
            'qty_foam' => 'Qty Foam tidak dapat diubah karena baris ini sudah memiliki scan atau input trial Join Foam.',
            'qty_foam_alt' => 'Qty Foam Alt tidak dapat diubah karena baris ini sudah memiliki scan atau input trial Join Foam.',
        ] as $field => $message) {
            $existingValue = $existing->{$field};
            $submittedValue = $attributes[$field] ?? null;
            $unchanged = is_numeric($existingValue) && is_numeric($submittedValue)
                ? (float) $existingValue === (float) $submittedValue
                : $this->normalized($existingValue) === $this->normalized($submittedValue);
            if (! $unchanged) {
                throw ValidationException::withMessages([
                    "items.$index.$field" => "Baris $line: $message",
                ]);
            }
        }

        if ((int) ($attributes['roll'] ?? 0) < (int) $existing->actual_roll) {
            throw ValidationException::withMessages([
                "items.$index.roll" => "Baris $line: Roll tidak boleh kurang dari jumlah scan aktual.",
            ]);
        }

        if ((int) ($attributes['roll_alt'] ?? 0) < (int) $existing->actual_roll_alt) {
            throw ValidationException::withMessages([
                "items.$index.roll_alt" => "Baris $line: Roll Alt tidak boleh kurang dari jumlah scan foam alt aktual.",
            ]);
        }
    }

    private function hasActivity(SchWip $item): bool
    {
        return $item->scans()->exists()
            || $item->trialUsages()->exists()
            || $item->warehouseWips()->exists();
    }

    private function normalized(mixed $value): string
    {
        return mb_strtolower(trim((string) $value));
    }
}
