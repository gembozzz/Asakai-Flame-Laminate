<?php

namespace App\Http\Controllers;

use App\Models\ItemMaster;
use App\Exports\ItemMasterTemplateExport;
use Illuminate\Http\Request;
use App\Imports\ItemMasterImport;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;
use Maatwebsite\Excel\Validators\ValidationException as ExcelValidationException;
use Yajra\DataTables\Facades\DataTables;

class ItemMasterController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        return view('item-master.item-master', ['itemMasters' => collect()]);
    }

    public function data()
    {
        $query = ItemMaster::query()
            ->select([
                'id_barang',
                'customer',
                'model',
                'fabric',
                'color',
                'foam',
                'ft',
                'backing',
                'wip_code',
                'foam_code',
                'foam_alt',
                'foam_width',
                'scrim_code',
                'scrim_width',
                'id_setting',
                'qty_roll',
                'speed',
            ])
            ->latest();

        return DataTables::eloquent($query)
            ->addIndexColumn()
            ->addColumn('action', fn(ItemMaster $itemMaster) => view(
                'item-master.partials.actions',
                compact('itemMaster')
            )->render())
            ->rawColumns(['action'])
            ->toJson();
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        return view('item-master.item-master-create');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validateData = $request->validate([
            'id_barang' => 'required|string|max:50',
            'customer' => 'nullable|string|max:255',
            'model' => 'nullable|string|max:255',
            'fabric' => 'nullable|string|max:255',
            'color' => 'nullable|string|max:255',
            'foam' => 'nullable|string|max:255',
            'ft' => 'nullable|string|max:255',
            'backing' => 'nullable|string|max:255',
            'wip_code' => 'nullable|string|max:255',
            'foam_code' => ['nullable', 'string', 'max:255'],
            'foam_alt' => ['nullable', 'string', 'max:255', 'different:foam_code'],
            'foam_width' => ['nullable', 'numeric', 'min:0'],
            'scrim_code' => ['nullable', 'string', 'max:255'],
            'scrim_width' => ['nullable', 'numeric', 'min:0'],
            'id_setting' => ['nullable', 'string', 'max:255'],
            'qty_roll' => ['nullable', 'numeric', 'gt:0'],
            'speed' => ['nullable', 'numeric', 'gt:0'],
        ]);

        ItemMaster::create($validateData);

        return redirect()->route('item-master')->with('success', 'Item Master berhasil dibuat');
    }

    /**
     * Display the specified resource.
     */
    public function show(ItemMaster $itemMaster)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(ItemMaster $itemMaster)
    {
        return view('item-master.item-master-edit', compact('itemMaster'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, ItemMaster $itemMaster)
    {
        $validateData = $request->validate([
            'id_barang' => 'required|string|max:50',
            'customer' => 'nullable|string|max:255',
            'model' => 'nullable|string|max:255',
            'fabric' => 'nullable|string|max:255',
            'color' => 'nullable|string|max:255',
            'foam' => 'nullable|string|max:255',
            'ft' => 'nullable|string|max:255',
            'backing' => 'nullable|string|max:255',
            'wip_code' => 'nullable|string|max:255',
            'foam_code' => ['nullable', 'string', 'max:255'],
            'foam_alt' => ['nullable', 'string', 'max:255', 'different:foam_code'],
            'foam_width' => ['nullable', 'numeric', 'min:0'],
            'scrim_code' => ['nullable', 'string', 'max:255'],
            'scrim_width' => ['nullable', 'numeric', 'min:0'],
            'id_setting' => ['nullable', 'string', 'max:255'],
            'qty_roll' => ['nullable', 'numeric', 'gt:0'],
            'speed' => ['nullable', 'numeric', 'gt:0'],
        ]);

        $itemMaster->update($validateData);

        return redirect()->route('item-master')->with('success', 'Item Master berhasil diperbarui');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(ItemMaster $itemMaster)
    {
        $itemMaster->delete();

        return redirect()->route('item-master')->with('success', 'Item Master berhasil dihapus');
    }

    public function import(Request $request)
    {
        $request->validate([
            'file' => 'required|file|mimes:xlsx,xls,csv|max:5120',
        ]);

        $import = new ItemMasterImport;

        try {
            DB::transaction(fn() => Excel::import($import, $request->file('file')));
        } catch (ExcelValidationException $e) {
            $pesan = collect($e->failures())
                ->take(5)
                ->map(fn($f) => 'Baris ' . $f->row() . ': ' . implode(', ', $f->errors()))
                ->implode(' | ');

            return back()->withErrors(['file' => $pesan]);
        }

        return redirect()->route('item-master')
            ->with('success', $import->count . ' data item master berhasil diimport.');
    }

    public function downloadTemplate()
    {
        return Excel::download(new ItemMasterTemplateExport, 'template-item-master.xlsx');
    }
}
