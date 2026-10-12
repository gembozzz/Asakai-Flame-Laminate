<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class EmployeeController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        return view('employee.employee', [
            'employees' => Employee::query()->latest()->get(),
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        return view('employee.create');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'nik' => ['required', 'string', 'max:255'],
            'employee_name' => ['required', 'string', 'max:255'],
            'departement' => ['required', 'string', 'max:255'],
            'employee_photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ]);

        $photoPath = $request->file('employee_photo') ? $request->file('employee_photo')->store('employees', 'public') : null;

        Employee::create([
            'nik' => $validated['nik'],
            'employee_name' => $validated['employee_name'],
            'departement' => $validated['departement'],
            'employee_photo' => $photoPath,
        ]);

        return redirect()->route('employee')->with('success', 'Employee berhasil dibuat.');
    }

    /**
     * Display the specified resource.
     */
    public function show(Employee $employee)
    {
        return view('employee.show', compact('employee'));
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Employee $employee)
    {
        return view('employee.edit', compact('employee'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Employee $employee)
    {
        $validated = $request->validate([
            'nik' => ['required', 'string', 'max:255'],
            'employee_name' => ['required', 'string', 'max:255'],
            'departement' => ['required', 'string', 'max:255'],
            'employee_photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ]);

        // Jika user mengupload foto baru
        if ($request->hasFile('employee_photo')) {

            // Hapus foto lama dari storage/public
            if ($employee->employee_photo && Storage::disk('public')->exists($employee->employee_photo)) {
                Storage::disk('public')->delete($employee->employee_photo);
            }

            // Simpan foto baru
            $photoPath = $request->file('employee_photo')
                ->store('employees', 'public');

            $validated['employee_photo'] = $photoPath;
        }

        // Update data employee
        $employee->update($validated);

        return redirect()->route('employee')->with('success', 'Employee berhasil diperbarui.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Employee $employee)
    {
        if ($employee->employee_photo) {
            Storage::disk('public')->delete($employee->employee_photo);
        }

        $employee->delete();

        return redirect()->route('employee')->with('success', 'Employee berhasil dihapus.');
    }
}
