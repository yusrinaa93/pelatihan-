<?php

namespace App\Http\Controllers;

use App\Models\Exam;
use App\Models\ExamResult;
use App\Models\Option;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ExamController extends Controller
{
    /**
     * Halaman pengerjaan soal.
     */
    public function show(Exam $exam)
    {
        $exam->load('questions.options');

        return view('exam-show', compact('exam'));
    }

    /**
     * Proses jawaban dan hitung skor.
     */
    public function submit(Request $request, Exam $exam)
    {
        // Deadline juga dicek di server (sebelumnya hanya tombol di UI yang dinonaktifkan)
        if ($exam->is_deadline_passed) {
            return redirect()->route('my-courses.show', $exam->pelatihan_id)
                ->with('error', 'Deadline ujian sudah lewat, jawaban tidak dapat dikumpulkan.')
                ->withFragment('tab-ujian');
        }

        $answers = (array) $request->input('answers', []); // [question_id => option_id]
        $questionIds = $exam->questions()->pluck('id');

        // [question_id => [option_id benar, ...]]
        $correctOptions = Option::whereIn('question_id', $questionIds)
            ->where('benar', true)
            ->get(['id', 'question_id'])
            ->groupBy('question_id')
            ->map(fn ($options) => $options->pluck('id')->map(fn ($id) => (int) $id)->all());

        // Hanya hitung jawaban untuk soal milik ujian ini (cegah skor > 100 dari request yang dimanipulasi)
        $correctAnswers = collect($answers)
            ->filter(fn ($optionId, $questionId) => in_array((int) $optionId, $correctOptions->get($questionId, []), true))
            ->count();

        $totalQuestions = $questionIds->count();
        $nilai = $totalQuestions > 0 ? round(($correctAnswers / $totalQuestions) * 100) : 0;

        $result = ExamResult::create([
            'user_id' => Auth::id(),
            'exam_id' => $exam->id,
            'nilai' => $nilai,
        ]);

        return redirect()->route('exams.result', $result->id);
    }

    /**
     * Halaman hasil ujian (hanya pemilik nilai).
     */
    public function result(ExamResult $examResult)
    {
        abort_if($examResult->user_id != Auth::id(), 403, 'Anda tidak diizinkan mengakses halaman ini.');

        $examResult->loadMissing('exam');

        return view('exam-result', ['result' => $examResult]);
    }
}
