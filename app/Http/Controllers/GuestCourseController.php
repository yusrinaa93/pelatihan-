<?php

namespace App\Http\Controllers;

use App\Models\Course;

class GuestCourseController extends Controller
{
    /**
     * Menampilkan halaman daftar pelatihan untuk user yang belum login (guest)
     */
    public function index()
    {
        $courses = Course::all();

        return view('guest-courses', [
            'activeNav' => 'courses',
            'courses' => $courses,
        ]);
    }

    /**
     * Menampilkan Halaman Utama (Home).
     */
    public function home()
    {
        // Mengambil 6 kursus terbaru untuk ditampilkan di beranda
        $courses = Course::latest()->take(6)->get();

        return view('home', [
            'activeNav' => 'home',
            'courses' => $courses,
        ]);
    }
    /**
     * Menampilkan Halaman About.
     */
    public function about()
    {
        return view('about', ['activeNav' => 'about']);
    }
}
