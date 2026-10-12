<?php

namespace App\Http\Controllers;

use App\Models\PPE;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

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
    public function store(Request $request)
    {
        $validatedData = $request->validate([
            'ppe_name' => 'required|string|max:255',
            'ppe_type' => 'required|string|max:255',
            'ppe_description' => 'nullable|string',
            'ppe_photo' => 'nullable|image|mimes:jpeg,png,jpg,gif,svg|max:2048',
        ]);

        $photoPath = $request->file('ppe_photo') ? $request->file('ppe_photo')->store('ppe', 'public') : null;

        PPE::create([
            'ppe_name' => $validatedData['ppe_name'],
            'ppe_type' => $validatedData['ppe_type'],
            'ppe_description' => $validatedData['ppe_description'] ?? null,
            'ppe_photo' => $photoPath,
        ]);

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
    public function update(Request $request, PPE $ppe)
    {
        $validatedData = $request->validate([
            'ppe_name' => 'required|string|max:255',
            'ppe_type' => 'required|string|max:255',
            'ppe_description' => 'nullable|string',
            'ppe_photo' => 'nullable|image|mimes:jpeg,png,jpg,gif,svg|max:2048',
        ]);

        // Jika user mengupload foto baru
        if ($request->hasFile('ppe_photo')) {

            // Hapus foto lama dari storage/public
            if ($ppe->ppe_photo && Storage::disk('public')->exists($ppe->ppe_photo)) {
                Storage::disk('public')->delete($ppe->ppe_photo);
            }

            // Simpan foto baru
            $photoPath = $request->file('ppe_photo')
                ->store('ppe', 'public');

            // Masukkan path foto baru ke data update
            $validatedData['ppe_photo'] = $photoPath;
        }

        // Update data PPE
        $ppe->update($validatedData);

        return redirect()
            ->route('ppe')
            ->with('success', 'APD berhasil diperbarui.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(PPE $ppe)
    {
        if ($ppe->ppe_photo) {
            Storage::disk('public')->delete($ppe->ppe_photo);
        }

        $ppe->delete();

        return redirect()->route('ppe')->with('success', 'APD berhasil dihapus.');
    }
}
