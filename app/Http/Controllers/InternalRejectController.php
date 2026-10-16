<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\InternalReject;
use App\Models\ItemMaster;
use App\Services\ImageUploadService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InternalRejectController extends Controller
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

        $internalRejects = InternalReject::with('employee', 'itemMaster', 'photos')
            ->when($start && $end, fn($q) =>
            $q->whereDate('finding_date', '>=', $start)
                ->whereDate('finding_date', '<=', $end))
            ->when($start && !$end, fn($q) =>
            $q->whereDate('finding_date', $start))
            ->when(!$start && $end, fn($q) =>
            $q->whereDate('finding_date', $end))
            ->latest('finding_date')
            ->get();

        $employees = Employee::orderBy('employee_name')->get([
            'id',
            'nik',
            'employee_name',
            'departement',
            'employee_photo',
        ]);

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
        return view('internal-reject.internal-reject', compact('internalRejects', 'employees', 'itemMasters'));
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        $employees = Employee::orderBy('employee_name')->get([
            'id',
            'nik',
            'employee_name',
            'departement',
            'employee_photo',
        ]);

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

        return view('internal-reject.create', compact('employees', 'itemMasters'));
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
            'id_barang' => ['required', 'exists:item_masters,id_barang'],
            'employee_id' => ['required', 'exists:employees,id'],
            'lot_production' => ['nullable', 'date'],
            'finding_date' => ['required', 'date'],
            'defect_type' => ['required', 'in:curl,deform,dirty,miss process,no bonding,orange skin,foam bantat,wrinkle/fishbone,pin hole,galer,not center,dimensi', 'string', 'max:255'],
            'defect_qty' => ['required', 'numeric', 'min:0'],
            'defect_photos' => ['nullable', 'array', 'max:10'],
            'defect_photos.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
            'location' => ['nullable', 'string'],
            'notes' => ['nullable', 'string'],
        ], array_merge(
            $this->imageValidationMessages(['defect_photos.*' => 'Setiap foto']),
            ['defect_photos.max' => 'Maksimal 10 foto yang dapat diunggah.']
        ));

        $validatedData['user_id'] = auth()->id();
        unset($validatedData['defect_photos']);
        $photoPaths = $this->storeDefectPhotos($request, 'internal-rejects');
        $validatedData['defect_photo'] = $photoPaths[0] ?? '';

        try {
            DB::transaction(function () use ($validatedData, $photoPaths) {
                $internalReject = InternalReject::create($validatedData);
                foreach ($photoPaths as $path) {
                    $internalReject->photos()->create(['path' => $path]);
                }
            });
        } catch (\Throwable $exception) {
            foreach ($photoPaths as $path) {
                $images->deleteIfUnreferenced($path);
            }
            throw $exception;
        }

        return redirect()
            ->route('internal-reject')
            ->with('success', 'Internal Reject berhasil ditambahkan.');
    }

    /**
     * Display the specified resource.
     */
    public function show(InternalReject $internalReject)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(InternalReject $internalReject)
    {
        return view('internal-reject.edit', compact('internalReject'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, InternalReject $internalReject, ImageUploadService $images)
    {
        if (is_string($request->input('defect_qty'))) {
            $request->merge([
                'defect_qty' => str_replace(',', '.', trim($request->input('defect_qty'))),
            ]);
        }

        $validatedData = $request->validate([
            'employee_id' => ['required', 'exists:employees,id'],
            'id_barang' => ['required', 'exists:item_masters,id_barang'],
            'lot_production' => ['nullable', 'date'],
            'finding_date' => ['required', 'date'],
            'defect_type' => ['required', 'in:curl,deform,dirty,miss process,no bonding,orange skin,foam bantat,wrinkle/fishbone,pin hole,galer,not center,dimensi', 'string', 'max:255'],
            'defect_qty' => ['required', 'numeric', 'min:0'],
            'defect_photos' => ['nullable', 'array', 'max:10'],
            'defect_photos.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
            'remove_photos' => ['sometimes', 'array'],
            'remove_photos.*' => ['integer'],
            'location' => ['nullable', 'string'],
            'notes' => ['nullable', 'string'],
        ], array_merge(
            $this->imageValidationMessages(['defect_photos.*' => 'Setiap foto']),
            ['defect_photos.max' => 'Maksimal 10 foto yang dapat diunggah.']
        ));

        $photoPaths = $this->storeDefectPhotos($request, 'internal-rejects');
        $removeIds = $validatedData['remove_photos'] ?? [];
        unset($validatedData['defect_photos'], $validatedData['remove_photos']);
        $photosToRemove = $internalReject->photos()->whereIn('id', $removeIds)->get();
        if ($photosToRemove->count() !== count($removeIds)) {
            foreach ($photoPaths as $path) {
                $images->deleteIfUnreferenced($path);
            }
            throw ValidationException::withMessages([
                'remove_photos' => 'Foto yang dipilih tidak valid.',
            ]);
        }

        $remainingPhotos = $internalReject->photos()
            ->whereNotIn('id', $removeIds)
            ->pluck('path')
            ->all();
        $validatedData['defect_photo'] = $photoPaths[0] ?? ($remainingPhotos[0] ?? '');

        try {
            DB::transaction(function () use ($internalReject, $validatedData, $photoPaths, $photosToRemove) {
                $internalReject->update($validatedData);
                foreach ($photoPaths as $path) {
                    $internalReject->photos()->create(['path' => $path]);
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
            ->route('internal-reject')
            ->with('success', 'Internal Reject berhasil diperbarui.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(InternalReject $internalReject, ImageUploadService $images)
    {
        $paths = $internalReject->photos()->pluck('path')->push($internalReject->defect_photo)->filter()->unique();
        $internalReject->delete();
        foreach ($paths as $path) {
            $images->deleteIfUnreferenced($path);
        }

        return redirect()
            ->route('internal-reject')
            ->with('success', 'Internal Reject berhasil dihapus.');
    }
}
