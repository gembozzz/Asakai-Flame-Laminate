<?php

namespace App\Http\Controllers;

use App\Models\PPE;
use App\Services\ImageUploadService;
use Illuminate\Http\Request;

class PPEController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $ppest = PPE::latest()->get();
        return view('ppe.ppe', compact('ppest'));
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        return view('ppe.ppe-create');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request, ImageUploadService $images)
    {
        $validatedData = $request->validate([
            'ppe_name' => 'required|string|max:255',
            'ppe_type' => 'required|string|max:255',
            'ppe_description' => 'nullable|string',
            'ppe_photo' => ['nullable', 'mimetypes:image/jpeg,image/png,image/gif,image/webp,image/svg+xml', 'max:10240'],
        ], [
            'ppe_photo.mimetypes' => 'Format foto APD harus JPG, JPEG, PNG, WebP, GIF, atau SVG.',
            'ppe_photo.max' => 'Ukuran foto APD maksimal 10 MB.',
        ]);

        $photoPath = $request->hasFile('ppe_photo')
            ? $this->storeImage($request->file('ppe_photo'), 'ppe', 'ppe_photo')
            : null;

        try {
            PPE::create([
                'ppe_name' => $validatedData['ppe_name'],
                'ppe_type' => $validatedData['ppe_type'],
                'ppe_description' => $validatedData['ppe_description'] ?? null,
                'ppe_photo' => $photoPath,
            ]);
        } catch (\Throwable $exception) {
            $images->deleteIfUnreferenced($photoPath);
            throw $exception;
        }

        return redirect()->route('ppe')->with('success', 'APD berhasil dibuat.');
    }

    /**
     * Display the specified resource.
     */
    public function show(PPE $ppe) {}

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(PPE $ppe)
    {
        return view('ppe.ppe-edit', compact('ppe'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, PPE $ppe, ImageUploadService $images)
    {
        $validatedData = $request->validate([
            'ppe_name' => 'required|string|max:255',
            'ppe_type' => 'required|string|max:255',
            'ppe_description' => 'nullable|string',
            'ppe_photo' => ['nullable', 'mimetypes:image/jpeg,image/png,image/gif,image/webp,image/svg+xml', 'max:10240'],
        ], [
            'ppe_photo.mimetypes' => 'Format foto APD harus JPG, JPEG, PNG, WebP, GIF, atau SVG.',
            'ppe_photo.max' => 'Ukuran foto APD maksimal 10 MB.',
        ]);

        $oldPhotoPath = $ppe->ppe_photo;
        $newPhotoPath = null;
        if ($request->hasFile('ppe_photo')) {
            $newPhotoPath = $this->storeImage($request->file('ppe_photo'), 'ppe', 'ppe_photo');
            $validatedData['ppe_photo'] = $newPhotoPath;
        }

        try {
            $ppe->update($validatedData);
        } catch (\Throwable $exception) {
            $images->deleteIfUnreferenced($newPhotoPath);
            throw $exception;
        }
        if ($newPhotoPath && $oldPhotoPath !== $newPhotoPath) {
            $images->deleteIfUnreferenced($oldPhotoPath);
        }

        return redirect()
            ->route('ppe')
            ->with('success', 'APD berhasil diperbarui.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(PPE $ppe)
    {
        $photoPath = $ppe->ppe_photo;
        $ppe->delete();
        $this->deleteImageIfUnreferenced($photoPath);

        return redirect()->route('ppe')->with('success', 'APD berhasil dihapus.');
    }
}
