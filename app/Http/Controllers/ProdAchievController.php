<?php

namespace App\Http\Controllers;

use App\Models\ProdAchiev;
use Illuminate\Http\Request;

class ProdAchievController extends Controller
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

        $prodAchievs = ProdAchiev::with('user')
            ->when($start && $end, fn($q) =>
            $q->whereDate('prod_date', '>=', $start)
                ->whereDate('prod_date', '<=', $end))
            ->when($start && !$end, fn($q) =>
            $q->whereDate('prod_date', $start))
            ->when(!$start && $end, fn($q) =>
            $q->whereDate('prod_date', $end))
            ->latest('prod_date')
            ->get();

        return view('prod-achiev.prod-achiev', compact('prodAchievs'));
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        return view('prod-achiev.create');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'prod_date' => ['required', 'date'],
            'prod_target' => ['required', 'integer', 'min:0'],
            'prod_realization' => ['required', 'integer', 'min:0'],
        ]);

        // Variance = Realisasi - Target
        $validated['prod_variance'] =
            $validated['prod_realization'] - $validated['prod_target'];

        // User yang sedang login
        $validated['user_id'] = auth()->id();

        ProdAchiev::create($validated);

        return redirect()
            ->route('prod-achiev')
            ->with('success', 'Production Achievement berhasil dibuat.');
    }

    /**
     * Display the specified resource.
     */
    public function show(ProdAchiev $prodAchiev)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(ProdAchiev $prodAchiev)
    {
        return view('prod-achiev.edit', compact('prodAchiev'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, ProdAchiev $prodAchiev)
    {
        $validated = $request->validate([
            'prod_date' => ['required', 'date'],
            'prod_target' => ['required', 'integer', 'min:0'],
            'prod_realization' => ['required', 'integer', 'min:0'],
        ]);

        // Hitung ulang variance dari data terbaru
        $validated['prod_variance'] =
            $validated['prod_realization'] - $validated['prod_target'];

        $prodAchiev->update($validated);

        return redirect()
            ->route('prod-achiev')
            ->with('success', 'Production Achievement berhasil diperbarui.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(ProdAchiev $prodAchiev)
    {
        $prodAchiev->delete();

        return redirect()
            ->route('prod-achiev')
            ->with('success', 'Production Achievement berhasil dihapus.');
    }
}
