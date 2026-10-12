<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\Employee;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AttendanceController extends Controller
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

        $attendances = Attendance::with('employee')
            ->when($start && $end, fn($q) =>
            $q->whereDate('attendance_date', '>=', $start)
                ->whereDate('attendance_date', '<=', $end))
            ->when($start && !$end, fn($q) =>
            $q->whereDate('attendance_date', $start))
            ->when(!$start && $end, fn($q) =>
            $q->whereDate('attendance_date', $end))
            ->latest('attendance_date')
            ->get();

        $employees = Employee::orderBy('employee_name')
            ->get([
                'id',
                'nik',
                'employee_name',
                'departement',
                'employee_photo',
            ]);

        return view('attendance.attendance', [
            'attendances' => $attendances,
            'employees' => $employees,
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        $employees = Employee::orderBy('employee_name')
            ->get([
                'id',
                'nik',
                'employee_name',
                'departement',
                'employee_photo',
            ]);

        return view('attendance.attendance-create', [
            'employees' => $employees,
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'employee_id' => [
                'required',
                'exists:employees,id',
                Rule::unique('attendances')
                    ->where(function ($query) use ($request) {
                        return $query->where(
                            'attendance_date',
                            $request->attendance_date
                        );
                    }),
            ],
            'attendance_date' => ['required', 'date'],
            'status' => ['required', 'in:present,absent,sick,dispense'],
            'notes' => ['nullable', 'string'],
        ]);

        Attendance::create($validated);

        return redirect()
            ->route('attendance')
            ->with('success', 'Absensi berhasil dibuat.');
    }

    /**
     * Display the specified resource.
     */
    public function show(Attendance $attendance)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Attendance $attendance)
    {
        $employees = Employee::orderBy('employee_name')
            ->get([
                'id',
                'nik',
                'employee_name',
                'departement',
                'employee_photo',
            ]);

        return view('attendance.attendance-edit', [
            'attendance' => $attendance,
            'employees' => $employees,
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Attendance $attendance)
    {
        $validated = $request->validate([
            'employee_id' => ['required', 'exists:employees,id'],
            'attendance_date' => ['required', 'date'],
            'status' => ['required', 'in:present,absent,sick,dispense'],
            'notes' => ['nullable', 'string'],
        ]);

        $attendance->update($validated);

        return redirect()
            ->route('attendance')
            ->with('success', 'Absensi berhasil diperbarui.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Attendance $attendance)
    {
        $attendance->delete();

        return redirect()
            ->route('attendance')
            ->with('success', 'Absensi berhasil dihapus.');
    }
}
