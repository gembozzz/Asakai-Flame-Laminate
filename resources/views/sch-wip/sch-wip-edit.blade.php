@extends('layouts.app')

@section('title', 'Edit Jadwal WIP | Asakai Flame Laminate')

@section('content')
<div class="mb-6 flex flex-wrap items-center justify-between gap-3">
    <div>
        <h2 class="text-xl font-semibold text-gray-800 dark:text-white/90">Edit Jadwal WIP</h2>
        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Ubah rencana WIP dan keterangannya.</p>
    </div>
    <a href="{{ route('sch-wip.index') }}"
        class="inline-flex items-center gap-2 rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 transition hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 dark:hover:bg-gray-800">
        Kembali ke Jadwal
    </a>
</div>

<div class="rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/3">
    <form method="POST" action="{{ route('sch-wip.update', $schWip) }}">
        @csrf
        @method('PUT')
        <input type="hidden" name="wip_type" value="{{ $schWip->wip_type }}">
        <div class="space-y-5 p-5 sm:p-6">
            <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
                <div>
                    <label for="schedule_date"
                        class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">Tanggal Jadwal</label>
                    <input id="schedule_date" name="schedule_date" type="date"
                        value="{{ old('schedule_date', $schWip->header->schedule_date->toDateString()) }}" required
                        class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                    @error('schedule_date')
                    <p class="mt-1.5 text-xs text-error-500">{{ $message }}</p>
                    @enderror
                </div>
                <div>
                    <label for="wip_code" class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">WIP
                        Code</label>
                    <input id="wip_code" name="wip_code" type="text" value="{{ old('wip_code', $schWip->wip_code) }}"
                        required autocomplete="off"
                        class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                    @error('wip_code')
                    <p class="mt-1.5 text-xs text-error-500">{{ $message }}</p>
                    @enderror
                </div>
                <div>
                    <label for="foam_code"
                        class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">Foam Code</label>
                    <input id="foam_code" name="foam_code" type="text" value="{{ $schWip->foam_code }}" readonly
                        class="h-11 w-full rounded-lg border border-gray-200 bg-gray-50 px-4 text-sm text-gray-600 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-300">
                </div>
                @php($foamAltLocked = $schWip->scans()->exists() || $schWip->trialUsages()->exists())
                <div>
                    <label for="foam_alt"
                        class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">Foam Alt</label>
                    <input id="foam_alt" name="foam_alt" type="text" maxlength="255"
                        value="{{ old('foam_alt', $schWip->foam_alt) }}"
                        @disabled($foamAltLocked)
                        class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 disabled:bg-gray-50 disabled:text-gray-500 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90 dark:disabled:bg-gray-800 dark:disabled:text-gray-400">
                    @if ($foamAltLocked)
                    <input type="hidden" name="foam_alt" value="{{ $schWip->foam_alt }}">
                    @endif
                    @error('foam_alt')
                    <p class="mt-1.5 text-xs text-error-500">{{ $message }}</p>
                    @enderror
                </div>
                <div>
                    <label for="type_foam"
                        class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">Type Foam</label>
                    <input id="type_foam" type="text" value="{{ $schWip->type_foam }}" readonly
                        class="h-11 w-full rounded-lg border border-gray-200 bg-gray-50 px-4 text-sm text-gray-600 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-300">
                </div>
                <div>
                    <label for="qty_foam" class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">Qty
                        Foam (Roll)</label>
                    <input id="qty_foam" type="text" value="{{ $schWip->qty_foam }}" readonly
                        class="h-11 w-full rounded-lg border border-gray-200 bg-gray-50 px-4 text-sm text-gray-600 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-300">
                </div>
                <div>
                    <label for="width" class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">Width
                        (mm)</label>
                    <input id="width" type="text" value="{{ $schWip->width }}" readonly
                        class="h-11 w-full rounded-lg border border-gray-200 bg-gray-50 px-4 text-sm text-gray-600 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-300">
                </div>
                <div>
                    <label for="thickness"
                        class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">Thickness (mm)</label>
                    <input id="thickness" type="text" value="{{ $schWip->thickness }}" readonly
                        class="h-11 w-full rounded-lg border border-gray-200 bg-gray-50 px-4 text-sm text-gray-600 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-300">
                </div>
                <div>
                    <label for="scrim"
                        class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">Scrim</label>
                    <input id="scrim" type="text" value="{{ $schWip->scrim }}" readonly
                        class="h-11 w-full rounded-lg border border-gray-200 bg-gray-50 px-4 text-sm text-gray-600 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-300">
                </div>
                <div>
                    <label for="scrim_width"
                        class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">Scrim Width</label>
                    <input id="scrim_width" type="text" value="{{ $schWip->scrim_width }}" readonly
                        class="h-11 w-full rounded-lg border border-gray-200 bg-gray-50 px-4 text-sm text-gray-600 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-300">
                </div>
                <div>
                    <label for="wip_ft"
                        class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">FT</label>
                    <input id="wip_ft" type="text" value="{{ $schWip->wip_ft }}" readonly
                        class="h-11 w-full rounded-lg border border-gray-200 bg-gray-50 px-4 text-sm text-gray-600 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-300">
                </div>
                <div>
                    <label for="roll"
                        class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">Roll</label>
                    <input id="roll" name="roll" type="number" min="0" step="1" value="{{ old('roll', $schWip->roll) }}"
                        class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                    @error('roll')
                    <p class="mt-1.5 text-xs text-error-500">{{ $message }}</p>
                    @enderror
                </div>
                <div>
                    <label for="meter"
                        class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">Meter</label>
                    <input id="meter" name="meter" type="number" min="0" step="any"
                        value="{{ old('meter', $schWip->meter) }}"
                        class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                    @error('meter')
                    <p class="mt-1.5 text-xs text-error-500">{{ $message }}</p>
                    @enderror
                </div>
                <div>
                    <label for="actual"
                        class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">Aktual</label>
                    <input id="actual" name="actual" type="number" min="0" step="any"
                        value="{{ old('actual', $schWip->actual) }}"
                        class="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                    @error('actual')
                    <p class="mt-1.5 text-xs text-error-500">{{ $message }}</p>
                    @enderror
                </div>
                <div class="sm:col-span-2">
                    <label for="keterangan"
                        class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">Keterangan</label>
                    <textarea id="keterangan" name="keterangan" rows="3"
                        class="w-full rounded-lg border border-gray-300 bg-transparent px-4 py-3 text-sm text-gray-800 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">{{ old('keterangan', $schWip->keterangan) }}</textarea>
                    @error('keterangan')
                    <p class="mt-1.5 text-xs text-error-500">{{ $message }}</p>
                    @enderror
                </div>
            </div>
            <div class="flex justify-end gap-3 border-t border-gray-100 pt-5 dark:border-gray-800">
                <a href="{{ route('sch-wip.index') }}"
                    class="inline-flex items-center rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 dark:border-gray-700 dark:text-gray-300">Batal</a>
                <button type="submit"
                    class="inline-flex items-center rounded-lg bg-brand-500 px-4 py-2 text-sm font-medium text-white transition hover:bg-brand-600">Simpan
                    Perubahan</button>
            </div>
        </div>
    </form>
</div>

<script>
    (() => {
    const wipCodeInput = document.getElementById('wip_code');
    const itemMasterUrl = @json(route('item-masters.show', ['wipCode' => '__WIP_CODE__']));
    const fields = ['foam_code', 'foam_alt', 'type_foam', 'qty_foam', 'width', 'thickness', 'scrim', 'scrim_width', 'wip_ft'];

    wipCodeInput.addEventListener('change', async () => {
        const code = wipCodeInput.value.trim();
        wipCodeInput.setCustomValidity('');
        wipCodeInput.removeAttribute('title');
        fields.forEach((field) => {
            document.getElementById(field).value = '';
        });
        if (!code) return;

        try {
            const lookupUrl = itemMasterUrl.replace('__WIP_CODE__', encodeURIComponent(code));
            const response = await fetch(lookupUrl, {
                headers: { Accept: 'application/json' },
            });
            const data = await response.json();
            if (wipCodeInput.value.trim() !== code) return;
            if (!response.ok) {
                const errorMessage = data.message || 'WIP code tidak ditemukan.';
                wipCodeInput.setCustomValidity(errorMessage);
                wipCodeInput.title = errorMessage;
                return;
            }
            fields.forEach((field) => {
                document.getElementById(field).value = data[field] ?? '';
            });
        } catch {
            if (wipCodeInput.value.trim() === code) {
                const errorMessage = 'Gagal mengambil detail item master.';
                wipCodeInput.setCustomValidity(errorMessage);
                wipCodeInput.title = errorMessage;
            }
        }
    });
})();
</script>
@endsection