<?php

namespace App\Http\Controllers;

use App\Models\Duty;
use App\Models\DutySubmission;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class DutyController extends Controller
{
    public function upload(Request $request, $id)
    {
        $request->validate([
            'file' => 'required|file|max:10240', // max 10MB
        ]);

        $duty = Duty::findOrFail($id);

        if ($duty->isDeadlinePassed()) {
            return redirect()->back()
                ->with('error', 'Maaf, deadline pengumpulan tugas sudah lewat.')
                ->withFragment('tab-tugas');
        }

        $file = $request->file('file');
        $originalName = $file->getClientOriginalName();

        $filename = time() . '_' . Str::random(6) . '_' . preg_replace('/[^A-Za-z0-9._-]/', '_', $originalName);
        $path = $file->storeAs("duties/{$duty->id}", $filename, 'public');

        DutySubmission::updateOrCreate(
            ['user_id' => Auth::id(), 'duty_id' => $duty->id],
            ['path_file' => $path, 'nama_file_asli' => $originalName]
        );

        return redirect()->back()
            ->with('success', 'File berhasil diupload.')
            ->withFragment('tab-tugas');
    }

    /**
     * Download file tugas yang diupload admin.
     */
    public function downloadAttachment(Duty $duty)
    {
        $disk = Storage::disk('public');

        abort_unless($duty->path_lampiran && $disk->exists($duty->path_lampiran), 404);

        return $disk->download($duty->path_lampiran);
    }

    /**
     * Download file submission (hanya pemilik file atau admin).
     */
    public function downloadSubmission(DutySubmission $submission)
    {
        $user = Auth::user();

        abort_if($submission->user_id != $user->id && ! $user->is_admin, 403, 'Anda tidak memiliki akses ke file ini.');

        $disk = Storage::disk('public');

        abort_unless($submission->path_file && $disk->exists($submission->path_file), 404, 'File fisik tidak ditemukan di server.');

        return $disk->download($submission->path_file, $submission->nama_file_asli ?: basename($submission->path_file));
    }
}
