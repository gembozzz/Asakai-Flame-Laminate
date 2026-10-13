<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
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
    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'username' => [
                'required',
                'string',
                'max:255',
                'unique:users,username',
            ],
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                'unique:users,email',
            ],
            'password' => [
                'required',
                'string',
                'min:8',
                'confirmed',
            ],
            'role' => [
                'required',
                'exists:roles,name',
            ],
            'photo' => ['nullable', 'image', 'max:2048'],
        ]);

        // Simpan role untuk assignment Spatie
        $role = $validated['role'];

        // Role tidak disimpan ke tabel users
        unset($validated['role']);

        // Hash password sebelum disimpan
        $validated['password'] = Hash::make($validated['password']);

        // Simpan foto jika diunggah
        if ($request->hasFile('photo')) {
            $validated['photo'] = $request
                ->file('photo')
                ->store('users', 'public');
        }

        // Buat user
        $user = User::create($validated);

        // Tetapkan role menggunakan Spatie
        $user->assignRole($role);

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
            'users' => User::query()->latest()->get(),
            'editingUser' => $user,
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, User $user)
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

            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                'unique:users,email,' . $user->id,
            ],

            'password' => [
                'nullable',
                'string',
                'min:8',
                'confirmed',
            ],

            'role' => [
                'required',
                'exists:roles,name',
            ],

            'photo' => [
                'nullable',
                'image',
                'max:2048',
            ],
        ]);

        // Ambil role dari request
        $role = $request->input('role');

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
        if ($request->hasFile('photo')) {
            if ($user->photo) {
                Storage::disk('public')->delete($user->photo);
            }

            $validated['photo'] = $request
                ->file('photo')
                ->store('users', 'public');
        } else {
            unset($validated['photo']);
        }

        // Update data user
        $user->update($validated);

        // Update role menggunakan Spatie
        $user->syncRoles([$role]);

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
        if ($user = User::find($id)) {
            if ($user->photo) {
                Storage::disk('public')->delete($user->photo);
            }
        }

        $user = User::findOrFail($id);
        $user->delete();

        return redirect()->route('user')->with('success', 'User berhasil dihapus.');
    }
}
