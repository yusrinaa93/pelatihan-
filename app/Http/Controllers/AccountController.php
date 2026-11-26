<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

class AccountController extends Controller
{
    /** Field profil yang bisa diubah user dari halaman Akun. */
    private const PROFILE_FIELDS = [
        'name', 'tempat_lahir', 'tanggal_lahir', 'nomor_wa', 'alamat',
        'nik', 'provinsi', 'kabupaten', 'kecamatan', 'kodepos',
    ];

    public function index()
    {
        return view('account');
    }

    public function updateProfile(Request $request)
    {
        $user = Auth::user();

        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email', 
            'tempat_lahir' => 'required|string|max:255',
            'tanggal_lahir' => 'required|date',
            'nomor_wa' => 'required|string|max:20',
            'alamat' => 'required|string|max:500',
            'nik' => 'nullable|string|max:32',
            'provinsi' => 'nullable|string|max:100',
            'kabupaten' => 'nullable|string|max:100',
            'kecamatan' => 'nullable|string|max:100',
            'kodepos' => 'nullable|string|max:10',
            'avatar' => 'nullable|image|mimes:jpg,jpeg,png,gif|max:2048',
        ]);

        if ($request->hasFile('avatar')) {
            $disk = Storage::disk('public');

            // Hapus foto lama jika ada, lalu simpan yang baru
            if ($user->avatar_path && $disk->exists($user->avatar_path)) {
                $disk->delete($user->avatar_path);
            }

            $user->avatar_path = $request->file('avatar')->store('avatars', 'public');
        }

        foreach (self::PROFILE_FIELDS as $field) {
            $user->{$field} = $request->input($field);
        }
        $user->profile_completed = true;
        $user->save();

        return back()->with('status', 'Profil berhasil diperbarui.');
    }

    public function updatePassword(Request $request)
    {
        $request->validate([
            'current_password' => 'required',
            'new_password' => 'required|min:8|confirmed',
        ]);

        if (!Hash::check($request->current_password, Auth::user()->password)) {
            return back()->withErrors(['current_password' => 'Password saat ini salah.']);
        }

        Auth::user()->update([
            'password' => Hash::make($request->new_password)
        ]);

        return back()->with('status', 'Password berhasil diperbarui.');
    }
}