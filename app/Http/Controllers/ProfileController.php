<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfileUpdateRequest;
use App\Services\ImageUploadService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ProfileController extends Controller
{
    /**
     * Display the user's profile form.
     */
    public function edit(Request $request): View
    {
        return view('profile.profile', [
            'user' => $request->user()->loadMissing('roles'),
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(Request $request, ImageUploadService $images)
    {
        $user = $request->user();

        $validated = $request->validateWithBag('updateProfile', [
            'name'     => ['required', 'string', 'max:255'],
            'username' => ['required', 'string', 'max:255', Rule::unique('users', 'username')->ignore($user->id)],
            'email'    => ['nullable', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'photo'    => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
        ], $this->imageValidationMessages(['photo' => 'Foto']));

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
            $user->update($validated);
        } catch (\Throwable $exception) {
            $images->deleteIfUnreferenced($newPhotoPath);
            throw $exception;
        }
        if ($newPhotoPath && $oldPhotoPath !== $newPhotoPath) {
            $images->deleteIfUnreferenced($oldPhotoPath);
        }

        return redirect()->back()->with('success', 'Profil berhasil diperbarui.');
    }

    public function updatePassword(Request $request)
    {
        $validated = $request->validateWithBag('updatePassword', [
            'current_password' => ['required', 'current_password'],
            'password'         => ['required', 'confirmed', Password::min(8)],
        ]);

        $request->user()->update([
            'password' => Hash::make($validated['password']),
        ]);

        return redirect()->back()->with('success', 'Password berhasil diganti.');
    }

    /**
     * Delete the user's account.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $request->validateWithBag('userDeletion', [
            'password' => ['required', 'current_password'],
        ]);

        $user = $request->user();

        Auth::logout();

        $user->delete();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return Redirect::to('/');
    }
}
