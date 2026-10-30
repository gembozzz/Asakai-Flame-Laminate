<?php

namespace App\Http\Controllers;

use App\Models\ItemMaster;
use App\Models\OutflowDefect;
use App\Services\ImageUploadService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OutflowDefectController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $request->validate([
            'start_date' => ['nullable', 'date'],
            'end_date'   => ['nullable', 'date', 'after_or_equal:start_date'],
        ]);

        $start = $request->input('start_date');
        $end   = $request->input('end_date');

        $outflowDefects = OutflowDefect::with('user', 'itemMaster', 'photos')
            ->when($start && $end, fn($q) =>
            $q->whereDate('finding_date', '>=', $start)
                ->whereDate('finding_date', '<=', $end))
            ->when($start && !$end, fn($q) =>
            $q->whereDate('finding_date', $start))
            ->when(!$start && $end, fn($q) =>
            $q->whereDate('finding_date', $end))
            ->latest('finding_date')
            ->get();

        $itemMasters = ItemMaster::orderBy('customer')->get([
            'id_barang',
            'customer',
            'model',
            'fabric',
            'color',
            'foam',
            'ft',
            'backing',
            'wip_code',
        ]);

        return view('outflow-defect.outflow-defect', compact('outflowDefects', 'itemMasters'));
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        $itemMasters = ItemMaster::orderBy('customer')->get([
            'id_barang',
            'customer',
            'model',
            'fabric',
            'color',
            'foam',
            'ft',
            'backing',
            'wip_code',
        ]);

        return view('outflow-defect.create', compact('itemMasters'));
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request, ImageUploadService $images)
    {
        if (is_string($request->input('defect_qty'))) {
            $request->merge([
                'defect_qty' => str_replace(',', '.', trim($request->input('defect_qty'))),
            ]);
        }

        $validatedData = $request->validate([
            'lot_production' => ['nullable', 'date'],
            'finding_date' => ['required', 'date'],
            'id_barang' => ['required', 'exists:item_masters,id_barang'],
            'defect_type' => ['required', 'in:curl,deform,dirty,miss process,no bonding,orange skin,foam bantat,wrinkle/fishbone,pin hole,galer,not center,dimensi', 'string', 'max:255'],
            'defect_qty' => ['required', 'numeric', 'min:0'],
            'defect_photos' => ['nullable', 'array', 'max:10'],
            'defect_photos.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
            'location' => ['nullable', 'string'],
            'status' => ['required', 'in:complain,claim'],
            'notes' => ['nullable', 'string'],
        ], array_merge(
            $this->imageValidationMessages(['defect_photos.*' => 'Setiap foto']),
            ['defect_photos.max' => 'Maksimal 10 foto yang dapat diunggah.']
        ));

        $validatedData['user_id'] = auth()->id();
        unset($validatedData['defect_photos']);
        $photoPaths = $this->storeDefectPhotos($request, 'outflow-defects');
        $validatedData['defect_photo'] = $photoPaths[0] ?? '';

        try {
            DB::transaction(function () use ($validatedData, $photoPaths) {
                $outflowDefect = OutflowDefect::create($validatedData);
                foreach ($photoPaths as $path) {
                    $outflowDefect->photos()->create(['path' => $path]);
                }
            });
        } catch (\Throwable $exception) {
            foreach ($photoPaths as $path) {
                $images->deleteIfUnreferenced($path);
            }
            throw $exception;
        }

        return redirect()
            ->route('outflow-defect')
            ->with('success', 'Problem External berhasil dibuat.');
    }

    /**
     * Display the specified resource.
     */
    public function show(OutflowDefect $outflowDefect)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(OutflowDefect $outflowDefect)
    {
        return view('outflow-defect.edit', compact('outflowDefect'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, OutflowDefect $outflowDefect, ImageUploadService $images)
    {
        if (is_string($request->input('defect_qty'))) {
            $request->merge([
                'defect_qty' => str_replace(',', '.', trim($request->input('defect_qty'))),
            ]);
        }

        $validatedData = $request->validate([
            'lot_production' => ['nullable', 'date'],
            'finding_date' => ['required', 'date'],
            'id_barang' => ['required', 'exists:item_masters,id_barang'],
            'defect_type' => ['required', 'in:curl,deform,dirty,miss process,no bonding,orange skin,foam bantat,wrinkle/fishbone,pin hole,galer,not center,dimensi', 'string', 'max:255'],
            'defect_qty' => ['required', 'numeric', 'min:0'],
            'defect_photos' => ['nullable', 'array', 'max:10'],
            'defect_photos.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
            'remove_photos' => ['sometimes', 'array'],
            'remove_photos.*' => ['integer'],
            'location' => ['nullable', 'string'],
            'status' => ['required', 'in:complain,claim'],
            'notes' => ['nullable', 'string'],
        ], array_merge(
            $this->imageValidationMessages(['defect_photos.*' => 'Setiap foto']),
            ['defect_photos.max' => 'Maksimal 10 foto yang dapat diunggah.']
        ));

        $photoPaths = $this->storeDefectPhotos($request, 'outflow-defects');
        $removeIds = $validatedData['remove_photos'] ?? [];
        unset($validatedData['defect_photos'], $validatedData['remove_photos']);
        $photosToRemove = $outflowDefect->photos()->whereIn('id', $removeIds)->get();
        if ($photosToRemove->count() !== count($removeIds)) {
            foreach ($photoPaths as $path) {
                $images->deleteIfUnreferenced($path);
            }
            throw ValidationException::withMessages([
                'remove_photos' => 'Foto yang dipilih tidak valid.',
            ]);
        }

        $remainingPhotos = $outflowDefect->photos()
            ->whereNotIn('id', $removeIds)
            ->pluck('path')
            ->all();
        $validatedData['defect_photo'] = $photoPaths[0] ?? ($remainingPhotos[0] ?? '');

        try {
            DB::transaction(function () use ($outflowDefect, $validatedData, $photoPaths, $photosToRemove) {
                $outflowDefect->update($validatedData);
                foreach ($photoPaths as $path) {
                    $outflowDefect->photos()->create(['path' => $path]);
                }
                $photosToRemove->each->delete();
            });
        } catch (\Throwable $exception) {
            foreach ($photoPaths as $path) {
                $images->deleteIfUnreferenced($path);
            }
            throw $exception;
        }

        foreach ($photosToRemove as $photo) {
            $images->deleteIfUnreferenced($photo->path);
        }

        return redirect()
            ->route('outflow-defect')
            ->with('success', 'Problem External berhasil diperbarui.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(OutflowDefect $outflowDefect, ImageUploadService $images)
    {
        $paths = $outflowDefect->photos()->pluck('path')->push($outflowDefect->defect_photo)->filter()->unique();
        $outflowDefect->delete();
        foreach ($paths as $path) {
            $images->deleteIfUnreferenced($path);
        }

        return redirect()
            ->route('outflow-defect')
            ->with('success', 'Problem External berhasil dihapus.');
    }
}
