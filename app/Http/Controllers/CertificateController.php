<?php

namespace App\Http\Controllers;

use App\Models\Certificate;
use App\Models\Course;
use App\Models\CourseRegistration;
use App\Models\RekeningBank;
use App\Models\User;
use App\Services\CertificateEligibility;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class CertificateController extends Controller
{
    /**
     * Daftar pelatihan yang diikuti user beserta status cetak sertifikatnya.
     */
    public function index()
    {
        $userId = Auth::id();

        $courses = CourseRegistration::with('pelatihan')
            ->where('user_id', $userId)
            ->get()
            ->pluck('pelatihan');

        // Satu query untuk semua status "Sudah Cetak" (sebelumnya 1 query per baris di view)
        $printedCourseIds = Certificate::where('user_id', $userId)->pluck('pelatihan_id');

        return view('certificate.index', [
            'courses' => $courses,
            'printedCourseIds' => $printedCourseIds,
        ]);
    }

    /**
     * Cek syarat kelulusan lalu tampilkan form konfirmasi data.
     */
    public function check(Course $course)
    {
        if (! $course->sertifikat_aktif) {
            return view('certificate.gagal', ['reasons' => ['Sertifikat untuk pelatihan ini belum diluncurkan oleh Admin.']]);
        }

        $user = Auth::user();
        $reasons = CertificateEligibility::failureReasons(
            CertificateEligibility::scores($user->id, $course->id)
        );

        if ($reasons !== []) {
            return view('certificate.gagal', ['reasons' => $reasons]);
        }

        return view('certificate.form', [
            'user' => $user,
            'course' => $course,
        ]);
    }

    /**
     * Simpan data, buat nomor sertifikat, dan tampilkan PDF.
     */
    public function generate(Request $request, Course $course)
    {
        $user = Auth::user();

        // Batasi hanya 1x cetak
        if (Certificate::where('user_id', $user->id)->where('pelatihan_id', $course->id)->exists()) {
            return redirect()->route('certificate.index')
                ->withErrors(['msg' => 'Sertifikat sudah pernah dicetak. Anda tidak dapat mencetak ulang.']);
        }

        // Recheck kelulusan di server
        if (! CertificateEligibility::passes(CertificateEligibility::scores($user->id, $course->id))) {
            return redirect()->route('certificate.index')
                ->withErrors(['msg' => 'Anda tidak memenuhi syarat kelulusan.']);
        }

        $validated = $request->validate([
            'nama' => 'required|string|max:255',
            'tempat_lahir' => 'required|string|max:100',
            'tanggal_lahir' => 'required|date',
            'nomor_wa' => 'required|string|max:25',
            'bank_name' => 'required|string|max:100',
            'bank_account_name' => 'required|string|max:150',
            'bank_account_number' => 'required|string|max:50',
        ]);

        $certificate = DB::transaction(function () use ($user, $course, $validated) {
            // Data identitas disimpan ke profil user (sertifikat membaca dari users)
            $user->forceFill([
                'name' => $validated['nama'],
                'tempat_lahir' => $validated['tempat_lahir'],
                'tanggal_lahir' => $validated['tanggal_lahir'],
                'nomor_wa' => $validated['nomor_wa'],
            ])->save();

            RekeningBank::updateOrCreate(
                ['user_id' => $user->id],
                [
                    'nama_bank' => $validated['bank_name'],
                    'nama_rekening' => $validated['bank_account_name'],
                    'nomor_rekening' => $validated['bank_account_number'],
                ]
            );
            $user->unsetRelation('rekeningBank');

            return Certificate::create([
                'user_id' => $user->id,
                'pelatihan_id' => $course->id,
                'judul' => $course->judul,
                'nomor_sertifikat' => $this->generateSerialNumber($course, $user),
            ]);
        });

        $pdf = Pdf::loadView('certificate.template', [
            'nama' => $user->name,
            'tempat_tanggal_lahir' => trim(($user->tempat_lahir ?? '') . ', ' . Carbon::parse($user->tanggal_lahir)->format('d-m-Y')),
            'no_hp' => $user->nomor_wa,
            'serial_number' => $certificate->nomor_sertifikat,
        ])->setPaper('letter', 'portrait');

        // Ditampilkan inline agar user bisa kembali ke halaman sebelumnya dengan mudah.
        $filename = 'Sertifikat-PPH-' . str_replace(' ', '-', $user->name) . '.pdf';

        return response($pdf->output(), 200)
            ->header('Content-Type', 'application/pdf')
            ->header('Content-Disposition', 'inline; filename="' . $filename . '"');
    }

    /**
     * Format: D-13/PPH/IX/2023/{id pelatihan 2 digit}/{id user 4 digit}
     */
    private function generateSerialNumber(Course $course, User $user): string
    {
        return sprintf(
            'D-13/PPH/IX/2023/%s/%s',
            str_pad((string) $course->id, 2, '0', STR_PAD_LEFT),
            str_pad((string) $user->id, 4, '0', STR_PAD_LEFT),
        );
    }
}
