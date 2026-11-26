<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\CourseRegistration;
use App\Models\Duty;
use App\Models\Exam;
use App\Models\Schedule;
use Illuminate\Support\Facades\Auth;

class MyCourseController extends Controller
{
    public function index()
    {
        $userId = Auth::id();
        $forUser = fn (string $table) => fn ($q) => $q->where("{$table}.user_id", $userId);

        // Semua hitungan progress diambil dalam satu query (subquery withCount),
        // bukan 6 query per kursus seperti sebelumnya.
        $courses = CourseRegistration::where('user_id', $userId)
            ->with(['pelatihan' => fn ($q) => $q->withCount([
                'schedules',
                'duties',
                'exams',
                'attendances as attended_count' => $forUser('presensi'),
                'dutySubmissions as submitted_duty_count' => $forUser('pengumpulan_tugas'),
                'examResults as completed_exam_count' => $forUser('hasil_ujian'),
            ])])
            ->get()
            ->pluck('pelatihan')
            ->filter()
            ->values();

        foreach ($courses as $course) {
            // Total materi = Jadwal + Tugas + Ujian
            $totalItems = $course->schedules_count + $course->duties_count + $course->exams_count;
            // Selesai = Presensi + Tugas dikumpulkan + Ujian dikerjakan
            $completedItems = $course->attended_count + $course->submitted_duty_count + $course->completed_exam_count;

            $course->progress_percent = $totalItems > 0
                ? min(100, round(($completedItems / $totalItems) * 100))
                : 0;
            $course->completed_items = $completedItems;
            $course->total_items = $totalItems;
        }

        return view('my_courses', ['courses' => $courses]);
    }

    public function show(Course $course)
    {
        $userId = Auth::id();

        // Presensi user ikut di-eager-load → accessor has_attended tidak query per baris
        $schedules = Schedule::with(['attendances' => fn ($q) => $q->where('user_id', $userId)])
            ->where('pelatihan_id', $course->id)
            ->get();

        $duties = Duty::with(['submissions' => fn ($q) => $q->where('user_id', $userId)])
            ->where('pelatihan_id', $course->id)
            ->latest()
            ->get();

        foreach ($duties as $duty) {
            $duty->submission = $duty->submissions->first();
            $duty->can_submit = $duty->canSubmit();
            $duty->is_deadline_passed = $duty->isDeadlinePassed();
        }

        $exams = Exam::where('pelatihan_id', $course->id)
            ->withCount('questions')
            ->withExists(['results as is_completed' => fn ($q) => $q->where('user_id', $userId)])
            ->get();

        return view('my_course_detail', [
            'course' => $course,
            'schedules' => $schedules,
            'duties' => $duties,
            'exams' => $exams,
        ]);
    }
}
