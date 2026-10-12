<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\WorkAccident;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class WorkAccidentController extends Controller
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

        $workAccidents = WorkAccident::with('employee')
            ->when($start && $end, fn($q) =>
            $q->whereDate('date_of_accident', '>=', $start)
                ->whereDate('date_of_accident', '<=', $end))
            ->when($start && !$end, fn($q) =>
            $q->whereDate('date_of_accident', $start))
            ->when(!$start && $end, fn($q) =>
            $q->whereDate('date_of_accident', $end))
            ->latest('date_of_accident')
            ->get();

        $employees = Employee::orderBy('employee_name')
            ->get([
                'id',
                'nik',
                'employee_name',
                'departement',
                'employee_photo',
            ]);
        return view('work-accident.work-accident', compact('workAccidents', 'employees'));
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

        return view('work-accident.create');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'employee_id' => ['required', 'exists:employees,id',],
            'date_of_accident' => ['required', 'date'],
            'types_of_accident' => ['required', 'in:work_accident,traffic_accident', 'string', 'max:255'],
            'location_of_accident' => ['required', 'string', 'max:255'],
            'chronology' => ['nullable', 'string'],
            'type_of_injury' => ['nullable', 'string', 'max:255'],
            'treatment' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', 'string', 'max:255'],
            'accident_photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ]);

        if ($request->hasFile('accident_photo')) {
            $validated['accident_photo'] = $request->file('accident_photo')->store('accident-photos', 'public');
        }

        $validated['user_id'] = auth()->id();

        WorkAccident::create($validated);

        return redirect()->route('work-accident')->with('success', 'Work accident report created successfully.');
    }

    /**
     * Display the specified resource.
     */
    public function show(WorkAccident $workAccident)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(WorkAccident $workAccident)
    {
        return view('work-accident.edit', compact('workAccident'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, WorkAccident $workAccident)
    {
        $validated = $request->validate([
            'employee_id' => ['required', 'exists:employees,id',],
            'date_of_accident' => ['required', 'date'],
            'types_of_accident' => ['required', 'in:work_accident,traffic_accident', 'string', 'max:255'],
            'location_of_accident' => ['required', 'string', 'max:255'],
            'chronology' => ['nullable', 'string'],
            'type_of_injury' => ['nullable', 'string', 'max:255'],
            'treatment' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', 'string', 'max:255'],
            'accident_photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ]);

        if ($request->hasFile('accident_photo')) {
            if ($workAccident->accident_photo && Storage::disk('public')->exists($workAccident->accident_photo)) {
                Storage::disk('public')->delete($workAccident->accident_photo);
            }

            $validated['accident_photo'] = $request->file('accident_photo')->store('accident-photos', 'public');
        }

        $workAccident->update($validated);

        return redirect()->route('work-accident')->with('success', 'Work accident report updated successfully.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(WorkAccident $workAccident)
    {
        $workAccident->accident_photo && Storage::disk('public')->delete($workAccident->accident_photo);
        $workAccident->delete();

        return redirect()->route('work-accident')->with('success', 'Work accident report deleted successfully.');
    }
}
