<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\CourseRegistration;
use App\Models\DutySubmission;
use App\Models\ExamResult;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Satu-satunya sumber aturan kelulusan sertifikat.
 *
 * Syarat lulus: rata-rata nilai ujian >= 50, rata-rata nilai tugas (yang sudah dinilai) >= 50,
 * dan presensi minimal 3 kali pada pelatihan terkait.
 */
class CertificateEligibility
{
    public const MIN_EXAM_SCORE = 50;
    public const MIN_DUTY_SCORE = 50;
    public const MIN_ATTENDANCE = 3;

    /**
     * Hitung skor peserta untuk satu pelatihan.
     *
     * @return array{exam: float, duty: float, attendance: int}
     */
    public static function scores(int $userId, int $courseId): array
    {
        $exam = ExamResult::where('user_id', $userId)
            ->whereHas('exam', fn ($q) => $q->where('pelatihan_id', $courseId))
            ->avg('nilai');

        $duty = DutySubmission::where('user_id', $userId)
            ->whereNotNull('nilai')
            ->whereHas('duty', fn ($q) => $q->where('pelatihan_id', $courseId))
            ->avg('nilai');

        $attendance = Attendance::where('user_id', $userId)
            ->whereHas('schedule', fn ($q) => $q->where('pelatihan_id', $courseId))
            ->count();

        return self::normalize($exam, $duty, $attendance);
    }

    /**
     * Skor untuk satu pendaftaran. Memakai kolom hasil {@see withScores()} jika sudah dimuat,
     * sehingga tabel admin tidak perlu query tambahan per baris.
     *
     * @return array{exam: float, duty: float, attendance: int}
     */
    public static function forRegistration(CourseRegistration $registration): array
    {
        $attributes = $registration->getAttributes();

        if (array_key_exists('attendance_count', $attributes)) {
            return self::normalize(
                $attributes['exam_score'] ?? null,
                $attributes['duty_score'] ?? null,
                $attributes['attendance_count'] ?? 0,
            );
        }

        return self::scores((int) $registration->user_id, (int) $registration->pelatihan_id);
    }

    /**
     * Tambahkan kolom exam_score, duty_score, attendance_count (subquery) ke query
     * pendaftaran_pelatihan agar skor semua baris diambil dalam satu query.
     */
    public static function withScores(Builder $query): Builder
    {
        return $query->addSelect([
            'exam_score' => DB::table('hasil_ujian')
                ->selectRaw('avg(hasil_ujian.nilai)')
                ->join('ujian', 'ujian.id', '=', 'hasil_ujian.exam_id')
                ->whereColumn('hasil_ujian.user_id', 'pendaftaran_pelatihan.user_id')
                ->whereColumn('ujian.pelatihan_id', 'pendaftaran_pelatihan.pelatihan_id'),

            'duty_score' => DB::table('pengumpulan_tugas')
                ->selectRaw('avg(pengumpulan_tugas.nilai)')
                ->join('tugas', 'tugas.id', '=', 'pengumpulan_tugas.duty_id')
                ->whereNotNull('pengumpulan_tugas.nilai')
                ->whereColumn('pengumpulan_tugas.user_id', 'pendaftaran_pelatihan.user_id')
                ->whereColumn('tugas.pelatihan_id', 'pendaftaran_pelatihan.pelatihan_id'),

            'attendance_count' => DB::table('presensi')
                ->selectRaw('count(*)')
                ->join('jadwal', 'jadwal.id', '=', 'presensi.schedule_id')
                ->whereColumn('presensi.user_id', 'pendaftaran_pelatihan.user_id')
                ->whereColumn('jadwal.pelatihan_id', 'pendaftaran_pelatihan.pelatihan_id'),
        ]);
    }

    /**
     * @param  array{exam: float, duty: float, attendance: int}  $scores
     */
    public static function passes(array $scores): bool
    {
        return self::failureReasons($scores) === [];
    }

    /**
     * Daftar alasan tidak lulus (kosong jika lulus).
     *
     * @param  array{exam: float, duty: float, attendance: int}  $scores
     * @return list<string>
     */
    public static function failureReasons(array $scores): array
    {
        $reasons = [];

        if ($scores['exam'] < self::MIN_EXAM_SCORE) {
            $reasons[] = 'Nilai ujian minimum ' . self::MIN_EXAM_SCORE . ' (Nilai Anda: ' . self::format($scores['exam']) . ')';
        }
        if ($scores['duty'] < self::MIN_DUTY_SCORE) {
            $reasons[] = 'Nilai tugas minimum ' . self::MIN_DUTY_SCORE . ' (Nilai Anda: ' . self::format($scores['duty']) . ')';
        }
        if ($scores['attendance'] < self::MIN_ATTENDANCE) {
            $reasons[] = 'Presensi minimum ' . self::MIN_ATTENDANCE . " kali (Presensi Anda: {$scores['attendance']})";
        }

        return $reasons;
    }

    /**
     * Ringkasan untuk panel admin, contoh: "Ujian: 80, Tugas: 75, Presensi: 4".
     *
     * @param  array{exam: float, duty: float, attendance: int}  $scores
     */
    public static function summary(array $scores): string
    {
        return 'Ujian: ' . self::format($scores['exam'])
            . ', Tugas: ' . self::format($scores['duty'])
            . ', Presensi: ' . $scores['attendance'];
    }

    private static function format(float $score): string
    {
        return number_format($score, 0);
    }

    /**
     * @return array{exam: float, duty: float, attendance: int}
     */
    private static function normalize(mixed $exam, mixed $duty, mixed $attendance): array
    {
        return [
            'exam' => (float) ($exam ?? 0),
            'duty' => (float) ($duty ?? 0),
            'attendance' => (int) ($attendance ?? 0),
        ];
    }
}
