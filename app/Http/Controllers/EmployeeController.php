<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Services\ImageUploadService;
use Illuminate\Http\Request;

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
    public function store(Request $request, ImageUploadService $images)
    {
        $validated = $request->validate([
            'nik' => ['required', 'string', 'max:255'],
            'employee_name' => ['required', 'string', 'max:255'],
            'departement' => ['required', 'string', 'max:255'],
            'employee_photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
        ], $this->imageValidationMessages(['employee_photo' => 'Foto karyawan']));

        $photoPath = $request->hasFile('employee_photo')
            ? $this->storeImage($request->file('employee_photo'), 'employees', 'employee_photo')
            : null;

        try {
            Employee::create([
                'nik' => $validated['nik'],
                'employee_name' => $validated['employee_name'],
                'departement' => $validated['departement'],
                'employee_photo' => $photoPath,
            ]);
        } catch (\Throwable $exception) {
            $images->deleteIfUnreferenced($photoPath);
            throw $exception;
        }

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
    public function update(Request $request, Employee $employee, ImageUploadService $images)
    {
        $validated = $request->validate([
            'nik' => ['required', 'string', 'max:255'],
            'employee_name' => ['required', 'string', 'max:255'],
            'departement' => ['required', 'string', 'max:255'],
            'employee_photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
        ], $this->imageValidationMessages(['employee_photo' => 'Foto karyawan']));

        $oldPhotoPath = $employee->employee_photo;
        $newPhotoPath = null;
        if ($request->hasFile('employee_photo')) {
            $newPhotoPath = $this->storeImage($request->file('employee_photo'), 'employees', 'employee_photo');
            $validated['employee_photo'] = $newPhotoPath;
        }

        try {
            $employee->update($validated);
        } catch (\Throwable $exception) {
            $images->deleteIfUnreferenced($newPhotoPath);
            throw $exception;
        }
        if ($newPhotoPath && $oldPhotoPath !== $newPhotoPath) {
            $images->deleteIfUnreferenced($oldPhotoPath);
        }

        return redirect()->route('employee')->with('success', 'Employee berhasil diperbarui.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Employee $employee)
    {
        $photoPath = $employee->employee_photo;
        $employee->delete();
        $this->deleteImageIfUnreferenced($photoPath);

        return redirect()->route('employee')->with('success', 'Employee berhasil dihapus.');
    }
}
