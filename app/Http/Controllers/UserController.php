<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\ImageUploadService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;

class UserController extends Controller
{
    public function index()
    {
        return view('user.user', [
            'users' => User::with('roles')->latest()->get(),
            'roles' => Role::orderBy('name')->get(),
            'editingUser' => User::find(session()->get('_old_input.user_id')),
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        return view('user.create');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request, ImageUploadService $images)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'username' => [
                'required',
                'string',
                'max:255',
                'unique:users,username',
            ],
            'nip' => [
                'required',
                'string',
                'max:255',
                'unique:users,nip',
            ],
            'email' => [
                'nullable',
                'string',
                'email',
                'max:255',
                'unique:users,email',
            ],
            'password' => [
                'required',
                'string',
                'min:5',
                'confirmed',
            ],
            'role' => [
                'required',
                'exists:roles,name',
            ],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
        ], $this->imageValidationMessages(['photo' => 'Foto']));

        // Simpan role untuk assignment Spatie
        $role = $validated['role'];

        $validated['nip'] = trim($validated['nip']);
        $validated['email'] = filled($validated['email'] ?? null)
            ? strtolower(trim($validated['email']))
            : null;

        // Role tidak disimpan ke tabel users
        unset($validated['role']);

        // Hash password sebelum disimpan
        $validated['password'] = Hash::make($validated['password']);

        // Simpan foto jika diunggah
        $photoPath = $request->hasFile('photo')
            ? $this->storeImage($request->file('photo'), 'users', 'photo', ['max_dimension' => 512])
            : null;
        if ($photoPath) {
            $validated['photo'] = $photoPath;
        }

        try {
            DB::transaction(function () use ($validated, $role) {
                $user = User::create($validated);
                $user->assignRole($role);
            });
        } catch (\Throwable $exception) {
            $images->deleteIfUnreferenced($photoPath);
            throw $exception;
        }

        return redirect()
            ->route('user')
            ->with('success', 'User berhasil dibuat.');
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit($id)
    {
        $user = User::findOrFail($id);

        return view('user.user', [
            'users' => User::with('roles')->latest()->get(),
            'roles' => Role::orderBy('name')->get(),
            'editingUser' => $user->load('roles'),
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, User $user, ImageUploadService $images)
    {
        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:255',
            ],

            'username' => [
                'required',
                'string',
                'max:255',
                'unique:users,username,' . $user->id,
            ],

            'nip' => [
                'required',
                'string',
                'max:255',
                'unique:users,nip,' . $user->id,
            ],

            'email' => [
                'nullable',
                'string',
                'email',
                'max:255',
                'unique:users,email,' . $user->id,
            ],

            'password' => [
                'nullable',
                'string',
                'min:5',
                'confirmed',
            ],

            'role' => [
                'required',
                'exists:roles,name',
            ],

            'photo' => [
                'nullable',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:10240',
            ],
        ], $this->imageValidationMessages(['photo' => 'Foto']));

        // Ambil role dari request
        $role = $request->input('role');
        $validated['nip'] = trim($validated['nip']);
        $validated['email'] = filled($validated['email'] ?? null)
            ? strtolower(trim($validated['email']))
            : null;

        // Jangan masukkan role ke tabel users
        unset($validated['role']);

        // Password
        if (blank($validated['password'] ?? null)) {
            unset($validated['password']);
        } else {
            $validated['password'] = Hash::make(
                $validated['password']
            );
        }

        // Photo
        $oldPhotoPath = $user->photo;
        $newPhotoPath = null;
        if ($request->hasFile('photo')) {
            $newPhotoPath = $this->storeImage(
                $request->file('photo'),
                'users',
                'photo',
                ['max_dimension' => 512]
            );
            $validated['photo'] = $newPhotoPath;
        } else {
            unset($validated['photo']);
        }

        try {
            DB::transaction(function () use ($user, $validated, $role) {
                $user->update($validated);
                $user->syncRoles([$role]);
            });
        } catch (\Throwable $exception) {
            $images->deleteIfUnreferenced($newPhotoPath);
            throw $exception;
        }
        if ($newPhotoPath && $oldPhotoPath !== $newPhotoPath) {
            $images->deleteIfUnreferenced($oldPhotoPath);
        }

        return redirect()
            ->route('user')
            ->with('success', 'User berhasil diperbarui.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy($id)
    {
        if (auth()->id() == $id) {
            return redirect()
                ->route('user')
                ->with(
                    'error',
                    'Anda tidak dapat menghapus akun Anda sendiri.'
                );
        }
        $user = User::findOrFail($id);
        $photoPath = $user->photo;
        $user->delete();
        $this->deleteImageIfUnreferenced($photoPath);

        return redirect()->route('user')->with('success', 'User berhasil dihapus.');
    }
}
