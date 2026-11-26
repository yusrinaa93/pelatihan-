<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\CourseRegistration;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class CourseRegistrationController extends Controller
{
    /**
     * Form pendaftaran pelatihan (route dilindungi auth + ensureProfileCompleted).
     */
    public function create($course = null)
    {
        return view('pendaftaran-kursus', [
            'user' => Auth::user(),
            'selected_course_id' => $course,
            'courses' => Course::all(['id', 'judul']),
        ]);
    }

    /**
     * Simpan pendaftaran (dipanggil via fetch, balasan JSON).
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'nama' => 'required|string|max:255',
            'email' => 'required|email',
            'pelatihan_id' => 'required|exists:pelatihan,id',
        ]);

        try {
            CourseRegistration::firstOrCreate([
                'user_id' => Auth::id(),
                'pelatihan_id' => $validated['pelatihan_id'],
            ]);

            return response()->json(['status' => 'success', 'message' => 'Pendaftaran berhasil!']);
        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'status' => 'error',
                'message' => 'Gagal menyimpan data. Silakan coba beberapa saat lagi.',
            ], 500);
        }
    }
}
