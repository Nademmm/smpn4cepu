<?php

use App\Enums\PostCategory;
use App\Models\Achievement;
use App\Models\Book;
use App\Models\Extracurricular;
use App\Models\LearningMaterial;
use App\Models\LibraryBook;
use App\Models\Post;
use App\Models\QuestionBank;
use App\Models\SchoolFacility;
use App\Models\StaffMember;
use App\Http\Controllers\Auth\LoginController;
use App\Models\StudentStatistic;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

// Rute Autentikasi Masuk Portal Terpadu (Untuk Siswa, Guru, dan Admin)
// Throttle 300/menit per IP agar aman bagi 600+ siswa dalam 1 Wi-Fi NAT sekolah (proteksi brute-force per akun ditangani di LoginController)
Route::get('/login', [LoginController::class, 'showLoginForm'])->name('login');
Route::post('/login', [LoginController::class, 'login'])->middleware('throttle:300,1')->name('login.post');
Route::post('/logout', [LoginController::class, 'logout'])->name('logout');
Route::redirect('/admin/login', '/login');

// 1. Beranda
Route::get('/', function () {
    try {
        $homeData = Cache::remember('public_home_data_v1', 600, function () {
            return [
                'recentPosts' => Post::published()
                    ->where('category', '!=', PostCategory::AGENDA)
                    ->orderByDesc('published_at')
                    ->limit(3)
                    ->get(),
                'agendas' => Post::published()
                    ->where('category', PostCategory::AGENDA)
                    ->orderByDesc('event_date')
                    ->limit(4)
                    ->get(),
                'featuredFacilities' => SchoolFacility::orderBy('display_order')
                    ->limit(4)
                    ->get(),
                'totalStaff' => StaffMember::where('is_active', true)->count(),
                'totalFacilities' => SchoolFacility::count(),
                'featuredAchievements' => Achievement::orderBy('display_order')->orderByDesc('event_date')->limit(3)->get(),
                'featuredExtracurriculars' => Extracurricular::where('is_active', true)->orderBy('display_order')->limit(4)->get(),
            ];
        });
    } catch (\Throwable $e) {
        $homeData = [
            'recentPosts' => collect(),
            'agendas' => collect(),
            'featuredFacilities' => collect(),
            'totalStaff' => 33,
            'totalFacilities' => 11,
            'featuredAchievements' => collect(),
            'featuredExtracurriculars' => collect(),
        ];
    }

    return view('pages.home', $homeData);
})->name('home');

// 2. Profil Sekolah
Route::get('/profil', function () {
    return view('pages.profile');
})->name('profile');

// 2b. Prestasi & Penghargaan Sekolah
Route::get('/profil/prestasi', function () {
    $achievements = Cache::remember('public_achievements_v1', 600, function () {
        return Achievement::orderBy('display_order')
            ->orderByDesc('event_date')
            ->get();
    });
    return view('pages.achievements', compact('achievements'));
})->name('achievements');

// 2c. Ekstrakurikuler Sekolah (Kesiswaan)
Route::get('/kesiswaan/ekstrakurikuler', function () {
    $extracurriculars = Cache::remember('public_extracurriculars_v1', 600, function () {
        return Extracurricular::where('is_active', true)
            ->orderBy('display_order')
            ->get();
    });
    return view('pages.extracurriculars', compact('extracurriculars'));
})->name('extracurriculars');

// 3. Fasilitas Sekolah
Route::get('/profil/fasilitas', function () {
    $facilities = Cache::remember('public_facilities_v1', 600, function () {
        return SchoolFacility::orderBy('display_order')->get();
    });
    return view('pages.facilities', compact('facilities'));
})->name('facilities');

// 4. Direktori Guru & Tendik (Livewire)
Route::get('/profil/guru-staf', function () {
    return view('pages.staff');
})->name('staff');

// Pengalihan ramah SEO (301) dari URL lama ke rute kanonikal /profil/guru-staf
Route::redirect('/guru-staf', '/profil/guru-staf', 301);
Route::redirect('/guru-dan-staf', '/profil/guru-staf', 301);

// 5. Statistik Rombel Siswa
Route::get('/profil/rekap-siswa', function () {
    $data = Cache::remember('public_student_stats_v1', 600, function () {
        $latestYear = StudentStatistic::max('academic_year');
        $stats = StudentStatistic::when($latestYear, fn ($q) => $q->where('academic_year', $latestYear))
            ->orderBy('grade_level')
            ->orderBy('class_name')
            ->get();

        $activeStaff = StaffMember::where('is_active', true)->get();
        $isTendik = fn (StaffMember $s): bool => str_contains(strtolower($s->position), 'staf')
            || str_contains(strtolower($s->position), 'tata usaha')
            || str_contains(strtolower($s->position), 'tenaga kependidikan')
            || str_contains(strtolower($s->position), 'administrasi')
            || (str_contains(strtolower($s->position), 'pustakawan') && ! str_contains(strtolower($s->position), 'guru'));

        $tendik = $activeStaff->filter($isTendik);
        $guru = $activeStaff->reject($isTendik);

        $staffStats = [
            'total' => $activeStaff->count(),
            'guru_total' => $guru->count(),
            'guru_pns' => $guru->filter(fn ($s) => $s->employment_status?->value === 'PNS')->count(),
            'guru_pppk' => $guru->filter(fn ($s) => $s->employment_status?->value === 'PPPK')->count(),
            'guru_honorer' => $guru->filter(fn ($s) => $s->employment_status?->value === 'Honorer')->count(),
            'tendik_total' => $tendik->count(),
            'tendik_pns' => $tendik->filter(fn ($s) => $s->employment_status?->value === 'PNS')->count(),
            'tendik_pppk' => $tendik->filter(fn ($s) => $s->employment_status?->value === 'PPPK')->count(),
            'tendik_honorer' => $tendik->filter(fn ($s) => $s->employment_status?->value === 'Honorer')->count(),
            'pns' => $activeStaff->filter(fn ($s) => $s->employment_status?->value === 'PNS')->count(),
            'pppk' => $activeStaff->filter(fn ($s) => $s->employment_status?->value === 'PPPK')->count(),
            'honorer' => $activeStaff->filter(fn ($s) => $s->employment_status?->value === 'Honorer')->count(),
        ];

        return compact('stats', 'staffStats');
    });

    return view('pages.student-stats', $data);
})->name('student-stats');

// Pengalihan ramah SEO (301) dari URL lama ke rute kanonikal /profil/rekap-siswa
Route::redirect('/rekap-siswa', '/profil/rekap-siswa', 301);
Route::redirect('/statistik-siswa', '/profil/rekap-siswa', 301);

// 6. Bilik Suara E-Voting Pilketos (Livewire)
Route::get('/pilketos', function () {
    return view('pages.pilketos');
})->middleware('throttle:600,1')->name('pilketos');

// 7. Quick Count Real-Time Pilketos (Livewire Polling)
Route::get('/pilketos/live-count', function () {
    return view('pages.pilketos-live');
})->name('pilketos.live');

// Index Ruang Belajar (Otomatis diarahkan ke materi pembelajaran)
Route::redirect('/belajar', '/belajar/materi', 301);

// 8. Perpustakaan Digital (Katalog OPAC Modern di bawah /belajar/perpustakaan)
Route::get('/belajar/perpustakaan', function () {
    return view('pages.library');
})->name('library');

$reservationHandler = function (Request $request, \App\Services\LibraryLoanService $loanService) {
    /** @var \App\Models\User|null $authUser */
    $authUser = $request->user();
    if (! $authUser) {
        return response()->json([
            'success' => false,
            'message' => 'Silakan masuk menggunakan akun sekolah terlebih dahulu untuk melakukan reservasi buku fisik.',
        ], 401);
    }

    $isStaff = $authUser->hasAnyRole(['super_admin', 'operator_sekolah', 'guru', 'wali_kelas', 'staf_perpus']);

    $validated = $request->validate([
        'book_id' => 'required|integer',
        'borrower_name' => $isStaff ? 'required|string|min:3|max:100' : 'nullable|string|max:100',
        'borrower_class' => $isStaff ? 'required|string|min:2|max:50' : 'nullable|string|max:50',
        'borrower_nisn' => 'nullable|string|max:20',
        'pickup_date' => 'required|date|after_or_equal:today',
        'notes' => 'nullable|string|max:500',
    ]);

    $borrowerName = $isStaff ? $validated['borrower_name'] : $authUser->name;
    $borrowerClass = $isStaff ? $validated['borrower_class'] : ($authUser->student_class ?: 'Siswa SMPN 4 Cepu');
    $borrowerNisn = $isStaff ? ($validated['borrower_nisn'] ?? null) : ($authUser->nisn ?? null);

    try {
        $reservation = $loanService->reserve(
            bookId: (int) $validated['book_id'],
            name: $borrowerName,
            class: $borrowerClass,
            nisn: $borrowerNisn,
            pickupDate: $validated['pickup_date'],
            notes: $validated['notes'] ?? null,
            userId: $authUser->id,
        );

        return response()->json([
            'success' => true,
            'reservation_code' => $reservation->reservation_code,
            'barcode_svg' => $reservation->barcode_svg,
            'qr_svg' => $reservation->qr_svg,
            'ticket_url' => route('library.ticket', $reservation->reservation_code),
            'message' => 'Tiket reservasi berhasil dibuat dan terdaftar di sistem sirkulasi perpustakaan.',
        ]);
    } catch (\DomainException $e) {
        return response()->json([
            'success' => false,
            'message' => $e->getMessage(),
        ], 422);
    } catch (\Throwable $e) {
        report($e);

        return response()->json([
            'success' => false,
            'message' => 'Gagal memproses tiket reservasi. Silakan periksa kembali data Anda.',
        ], 500);
    }
};

Route::post('/belajar/perpustakaan/reservasi', $reservationHandler)->middleware(['auth', 'throttle:120,1'])->name('library.reserve');
Route::post('/perpustakaan/reservasi', $reservationHandler)->middleware(['auth', 'throttle:120,1']);

// Halaman Bukti Tiket Sirkulasi Ber-Barcode (Siap Cetak)
Route::get('/belajar/perpustakaan/tiket/{code}', function (string $code, \App\Services\LibraryLoanService $loanService) {
    $ticket = $loanService->findByCode($code);
    if (! $ticket) {
        abort(404, 'Tiket sirkulasi perpustakaan tidak ditemukan.');
    }

    return view('pages.library-ticket', compact('ticket'));
})->name('library.ticket');

// Unduh Langsung Berkas Vektor QR Code SVG
Route::get('/belajar/perpustakaan/tiket/{code}/unduh-barcode', function (string $code, \App\Services\LibraryLoanService $loanService) {
    $ticket = $loanService->findByCode($code);
    if (! $ticket) {
        abort(404, 'Tiket sirkulasi perpustakaan tidak ditemukan.');
    }
    if (! $ticket->has_active_qr) {
        abort(410, 'QR Code tidak lagi tersedia karena tiket peminjaman sudah selesai atau tidak aktif.');
    }

    return response($ticket->qr_svg, 200, [
        'Content-Type' => 'image/svg+xml',
        'Content-Disposition' => 'attachment; filename="qr-' . $ticket->reservation_code . '.svg"',
        'Cache-Control' => 'no-cache, private',
    ]);
})->name('library.ticket.download-barcode');

// Pengalihan ramah SEO (301) dari URL lama perpustakaan ke /belajar/perpustakaan/...
Route::redirect('/perpustakaan', '/belajar/perpustakaan', 301);
Route::redirect('/perpustakaan/tiket/{code}', '/belajar/perpustakaan/tiket/{code}', 301);
Route::redirect('/perpustakaan/tiket/{code}/unduh-barcode', '/belajar/perpustakaan/tiket/{code}/unduh-barcode', 301);
Route::redirect('/perpustakaan/riwayat', '/belajar/perpustakaan/riwayat', 301);

// Pengalihan ramah SEO (301) dari URL lama ke rute kanonikal /belajar/...
Route::redirect('/materi', '/belajar/materi', 301);
Route::redirect('/latihan-soal', '/belajar/latihan-soal', 301);
Route::get('/latihan-soal/{id}', fn ($id) => redirect('/belajar/latihan-soal/' . $id, 301));

// 9, 10, 11: Ruang Belajar Mandiri (Wajib Masuk Akun Terlebih Dahulu)
Route::middleware('auth')->group(function () {
    // 9. Materi Pelajaran
    Route::get('/belajar/materi', function () {
        $allMaterials = Cache::remember('public_active_materials_v1', 300, function () {
            return LearningMaterial::with(['subject', 'author'])
                ->where('is_active', true)
                ->orderBy('grade_level')
                ->get();
        });
        /** @var \App\Models\User|null $currentUser */
        $currentUser = Auth::user();
        $materials = $allMaterials->filter(fn (LearningMaterial $m): bool => $m->isVisibleToStudent($currentUser))->values();

        return view('pages.materials', compact('materials'));
    })->name('materials');

    // 10. Daftar Kuis Bank Soal
    Route::get('/belajar/latihan-soal', function () {
        $allQuestionBanks = Cache::remember('public_active_question_banks_v1', 300, function () {
            return QuestionBank::with('subject')
                ->withCount('questions')
                ->where('is_active', true)
                ->orderBy('grade_level')
                ->get();
        });
        /** @var \App\Models\User|null $currentUser */
        $currentUser = Auth::user();
        $questionBanks = $allQuestionBanks->filter(fn (QuestionBank $b): bool => $b->isVisibleToStudent($currentUser))->values();

        $allAttempts = collect();
        $myAttempts = collect();
        if (Auth::check()) {
            $allAttempts = \App\Models\QuizAttempt::with('bank.subject')
                ->where('user_id', Auth::id())
                ->orderByDesc('created_at')
                ->get();
            $myAttempts = $allAttempts->take(6);
        }

        return view('pages.quizzes', compact('questionBanks', 'myAttempts', 'allAttempts'));
    })->name('quizzes');

    // 10b. Akses Cepat Riwayat Belajar Siswa
    Route::get('/belajar/riwayat-belajar', function () {
        return redirect()->to(route('quizzes') . '#riwayat');
    })->name('learning.history');

    // 11. Pengerjaan Kuis
    Route::get('/belajar/latihan-soal/{id}', function (int $id) {
        $bank = QuestionBank::with('subject')
            ->where('is_active', true)
            ->findOrFail($id);

        /** @var \App\Models\User|null $currentUser */
        $currentUser = Auth::user();
        if (! $bank->isVisibleToStudent($currentUser)) {
            abort(403, 'Paket soal ini dikhususkan untuk rombel kelas lain.');
        }

        return view('pages.quiz-play', compact('bank'));
    })->name('quiz.play');

    // 11b. Riwayat Sirkulasi Peminjaman Buku Akun Siswa
    Route::get('/belajar/perpustakaan/riwayat', function (\App\Services\LibraryLoanService $loanService) {
        /** @var \App\Models\User $user */
        $user = Auth::user();
        $history = $loanService->getBorrowerHistory(userId: $user->id, nisn: $user->nisn ?? null);
        return view('pages.library-history', compact('history', 'user'));
    })->name('library.history');

    // 11b-2. Pembatalan Reservasi Mandiri oleh Peminjam (Khusus Status Menunggu)
    Route::post('/belajar/perpustakaan/tiket/{code}/batal', function (string $code, \App\Services\LibraryLoanService $loanService) {
        /** @var \App\Models\User|null $user */
        $user = Auth::user();
        $ticket = $loanService->findByCode($code, \App\Models\BookReservation::STATUS_PENDING);

        if (! $ticket) {
            return back()->with('library_error', 'Tiket peminjaman tidak ditemukan.');
        }

        $isOwner = ($user && (int) $ticket->user_id === (int) $user->id)
            || ($user && ! empty($user->nisn) && $ticket->borrower_nisn === $user->nisn);

        if (! $isOwner) {
            abort(403, 'Anda tidak berwenang membatalkan tiket peminjaman ini.');
        }

        try {
            $loanService->cancel($ticket, 'Dibatalkan mandiri oleh peminjam melalui halaman Riwayat Peminjaman.');

            return back()->with('library_status', "Tiket {$ticket->reservation_code} berhasil dibatalkan dan stok buku telah dikembalikan.");
        } catch (\DomainException $e) {
            return back()->with('library_error', $e->getMessage());
        }
    })->middleware('throttle:30,1')->name('library.ticket.cancel');

    // 11c. Pembaruan Kata Sandi Mandiri oleh Pengguna (Siswa / Guru)
    Route::match(['post', 'put'], '/profil/ganti-password', [\App\Http\Controllers\Auth\PasswordController::class, 'update'])
        ->middleware('throttle:10,1')
        ->name('password.update');

    // 11d. Endpoint Pemrosesan Scan QR Code Sirkulasi Buku (Khusus Super Admin & Staf Perpus)
    Route::post('/admin/circulation/process-scan', function (Request $request, \App\Services\LibraryLoanService $loanService) {
        /** @var \App\Models\User|null $user */
        $user = $request->user();
        if (! $user || ! $user->hasAnyRole(['super_admin', 'staf_perpus'])) {
            return response()->json([
                'success' => false,
                'message' => 'Akses ditolak: Hanya Petugas Perpustakaan dan Super Admin yang berwenang memproses sirkulasi.',
            ], 403);
        }

        $code = trim((string) $request->input('code'));
        $bookBarcode = trim((string) $request->input('book_barcode', ''));
        $condition = trim((string) $request->input('condition', \App\Models\BookCopy::CONDITION_GOOD));
        $conditionNote = trim((string) $request->input('condition_note', ''));
        $action = (string) $request->input('circulation_action', 'auto');

        if (empty($code)) {
            return response()->json([
                'success' => false,
                'message' => 'Kode tiket sirkulasi atau barcode buku wajib diisi.',
            ], 422);
        }

        $preferredStatus = match ($action) {
            'hand_over' => \App\Models\BookReservation::STATUS_PENDING,
            'return' => \App\Models\BookReservation::STATUS_BORROWED,
            default => null,
        };

        $ticket = $loanService->findByCode($code, $preferredStatus);
        if (! $ticket) {
            $copy = $loanService->findCopyByBarcode($code);
            if ($copy) {
                return response()->json([
                    'success' => false,
                    'message' => "Barcode buku \"{$copy->barcode}\" ({$copy->book?->title}) berstatus \"{$copy->status_label}\" dan tidak sedang dipinjam pada transaksi aktif.",
                ], 422);
            }

            return response()->json([
                'success' => false,
                'message' => "Tiket sirkulasi atau barcode buku '{$code}' tidak ditemukan di sistem perpustakaan.",
            ], 404);
        }

        $buildTicketPayload = function (\App\Models\BookReservation $r): array {
            return [
                'code' => $r->reservation_code,
                'borrower_name' => $r->borrower_name,
                'borrower_class' => $r->borrower_class,
                'borrower_nisn' => $r->borrower_nisn,
                'book_title' => $r->book?->title,
                'copy_barcode' => $r->bookCopy?->barcode,
                'copy_number' => $r->bookCopy?->copy_number,
                'return_condition' => $r->return_condition,
                'status' => $r->status,
                'status_label' => $r->status_label,
                'status_color' => $r->status_color,
                'pickup_date' => $r->pickup_date?->format('d M Y'),
                'due_date' => $r->due_date?->format('d M Y'),
                'is_overdue' => $r->is_overdue,
                'days_late' => $r->days_late,
            ];
        };

        try {
            $message = '';
            $actionDone = '';

            if ($action === 'auto') {
                if ($ticket->status === \App\Models\BookReservation::STATUS_PENDING) {
                    $loanService->handOver($ticket, $user->id, $bookBarcode !== '' ? $bookBarcode : null);
                    $ticket->refresh();
                    $copyInfo = $ticket->bookCopy ? " (Eksemplar {$ticket->bookCopy->barcode})" : '';
                    $message = "Buku fisik '{$ticket->book?->title}'{$copyInfo} berhasil diserahkan kepada {$ticket->borrower_name} ({$ticket->borrower_class}).";
                    $actionDone = 'diserahkan';
                } elseif ($ticket->status === \App\Models\BookReservation::STATUS_BORROWED) {
                    $loanService->receiveReturn(
                        $ticket,
                        $user->id,
                        $conditionNote !== '' ? $conditionNote : null,
                        $condition !== '' ? $condition : \App\Models\BookCopy::CONDITION_GOOD,
                    );
                    $message = "Buku fisik '{$ticket->book?->title}' dari {$ticket->borrower_name} telah diterima kembali ke rak.";
                    $actionDone = 'dikembalikan';
                } else {
                    return response()->json([
                        'success' => false,
                        'message' => "Tiket {$ticket->reservation_code} saat ini berstatus '{$ticket->status_label}'. Tidak ada aksi otomatis yang dijalankan.",
                        'ticket' => $buildTicketPayload($ticket),
                    ]);
                }
            } elseif ($action === 'hand_over') {
                $loanService->handOver($ticket, $user->id, $bookBarcode !== '' ? $bookBarcode : null);
                $ticket->refresh();
                $copyInfo = $ticket->bookCopy ? " (Eks #{$ticket->bookCopy->copy_number}: {$ticket->bookCopy->barcode})" : '';
                $message = "Buku fisik{$copyInfo} berhasil diserahkan kepada {$ticket->borrower_name}.";
                $actionDone = 'diserahkan';
            } elseif ($action === 'return') {
                $loanService->receiveReturn(
                    $ticket,
                    $user->id,
                    $conditionNote !== '' ? $conditionNote : null,
                    $condition !== '' ? $condition : \App\Models\BookCopy::CONDITION_GOOD,
                );
                $message = "Buku fisik berhasil diterima kembali dari {$ticket->borrower_name}.";
                $actionDone = 'dikembalikan';
            } elseif ($action === 'renew') {
                $loanService->renew($ticket);
                $message = "Masa peminjaman tiket {$ticket->reservation_code} berhasil diperpanjang +7 hari.";
                $actionDone = 'diperpanjang';
            } else {
                $overdueText = $ticket->is_overdue ? " (Terlambat {$ticket->days_late} hari)" : '';
                $message = "Data transaksi ditemukan: {$ticket->borrower_name} ({$ticket->borrower_class}) [{$ticket->status_label}]{$overdueText}";
                $actionDone = 'info';
            }

            $ticket->refresh();
            $ticket->loadMissing(['book', 'bookCopy']);

            return response()->json([
                'success' => true,
                'message' => $message,
                'action_done' => $actionDone,
                'ticket' => $buildTicketPayload($ticket),
            ]);
        } catch (\DomainException $e) {
            $ticket->refresh();
            $ticket->loadMissing(['book', 'bookCopy']);

            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
                'ticket' => $buildTicketPayload($ticket),
            ], 422);
        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Terjadi kendala internal saat memproses sirkulasi. Silakan muat ulang halaman dan coba kembali.',
            ], 500);
        }
    })->name('admin.circulation.process-scan');

    // 11e. Generator & Lembar Cetak Stiker Barcode Buku Fisik per Eksemplar (Khusus Super Admin & Staf Perpus)
    Route::get('/admin/books/barcode-print', function (Request $request) {
        /** @var \App\Models\User|null $user */
        $user = $request->user();
        if (! $user || ! $user->hasAnyRole(['super_admin', 'staf_perpus'])) {
            abort(403, 'Hanya Petugas Perpustakaan dan Super Admin yang berwenang mencetak label barcode.');
        }

        $format = $request->query('format') === 'both' ? 'both' : 'barcode';
        $showCopyNumber = (bool) ((int) $request->query('copy_number', 1));
        $labels = [];
        $maxLabels = 300;
        $isCapped = false;

        $rawCopyIds = array_values(array_unique(array_filter(
            array_map('intval', explode(',', (string) $request->query('copy_ids', ''))),
            fn (int $id): bool => $id > 0
        )));

        if (! empty($rawCopyIds)) {
            $selectedCopies = \App\Models\BookCopy::with('book')
                ->whereIn('id', array_slice($rawCopyIds, 0, $maxLabels))
                ->orderBy('book_id')
                ->orderBy('copy_number')
                ->get();

            foreach ($selectedCopies as $copy) {
                if (! $copy->book) {
                    continue;
                }
                if (count($labels) >= $maxLabels) {
                    $isCapped = true;
                    break;
                }

                $labels[] = [
                    'title' => $copy->book->title,
                    'author' => $copy->book->author ?: 'Perpustakaan SMPN 4 Cepu',
                    'category' => $copy->book->category_label,
                    'code' => $copy->barcode,
                    'barcode_svg' => $copy->barcode_svg,
                    'qr_svg' => $format === 'both' ? $copy->book->barcode_qr_svg : null,
                    'copy_label' => $showCopyNumber ? 'Eks #' . $copy->copy_number : null,
                ];
            }

            $booksCount = $selectedCopies->pluck('book_id')->unique()->count();

            return view('admin.books.barcode-print', [
                'labels' => $labels,
                'booksCount' => $booksCount,
                'isCapped' => $isCapped,
            ]);
        }

        $rawIds = array_values(array_unique(array_filter(
            array_map('intval', explode(',', (string) $request->query('books', ''))),
            fn (int $id): bool => $id > 0
        )));

        $books = empty($rawIds)
            ? collect()
            : Book::whereIn('id', array_slice($rawIds, 0, 100))->orderBy('title')->get();

        $copiesMode = in_array($request->query('copies_mode'), ['one', 'stock', 'custom'], true)
            ? (string) $request->query('copies_mode')
            : 'one';
        $customCopies = max(1, min(100, (int) $request->query('copies', 1)));

        foreach ($books as $book) {
            // Pastikan eksemplar unik sudah terbuat minimal sejumlah stok fisik saat ini.
            if ((int) $book->physical_stock > 0) {
                $book->syncCopiesToStock();
            }

            $allCopies = $book->copies()
                ->whereNotIn('status', [\App\Models\BookCopy::STATUS_LOST])
                ->orderBy('copy_number')
                ->get();

            $targetCount = match ($copiesMode) {
                'stock' => max(1, $allCopies->count(), (int) $book->physical_stock),
                'custom' => $customCopies,
                default => 1,
            };

            $qrSvg = $format === 'both' ? $book->barcode_qr_svg : null;

            for ($i = 0; $i < $targetCount; $i++) {
                if (count($labels) >= $maxLabels) {
                    $isCapped = true;
                    break 2;
                }

                $copy = $allCopies->get($i);
                if ($copy) {
                    $code = $copy->barcode;
                    $barcodeSvg = $copy->barcode_svg;
                    $copyNumber = (int) $copy->copy_number;
                } else {
                    // Fallback aman bila jumlah custom melebihi jumlah eksemplar di DB.
                    $copyNumber = $i + 1;
                    $code = $targetCount === 1
                        ? $book->barcode_code
                        : sprintf('%s-%02d', substr($book->barcode_code, 0, 48), $copyNumber);
                    $barcodeSvg = \App\Services\BarcodeService::generateCode128Svg($code, 54, 2, true);
                }

                $labels[] = [
                    'title' => $book->title,
                    'author' => $book->author ?: 'Perpustakaan SMPN 4 Cepu',
                    'category' => $book->category_label,
                    'code' => $code,
                    'barcode_svg' => $barcodeSvg,
                    'qr_svg' => $qrSvg,
                    'copy_label' => ($showCopyNumber && ($targetCount > 1 || $copy !== null)) ? "Eks #{$copyNumber}" : null,
                ];
            }
        }

        return view('admin.books.barcode-print', [
            'labels' => $labels,
            'booksCount' => $books->count(),
            'isCapped' => $isCapped,
        ]);
    })->name('admin.books.barcode-print');

    Route::get('/admin/books/{book}/barcode-svg', function (Request $request, Book $book) {
        /** @var \App\Models\User|null $user */
        $user = $request->user();
        if (! $user || ! $user->hasAnyRole(['super_admin', 'staf_perpus'])) {
            abort(403, 'Hanya Petugas Perpustakaan dan Super Admin yang berwenang mengunduh barcode buku.');
        }

        $filename = 'barcode-' . ($book->slug ?: $book->id) . '.svg';

        return response($book->barcode_svg, 200, [
            'Content-Type' => 'image/svg+xml; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ]);
    })->name('admin.books.barcode-svg');

    Route::get('/admin/book-copies/{copy}/barcode-svg', function (Request $request, \App\Models\BookCopy $copy) {
        /** @var \App\Models\User|null $user */
        $user = $request->user();
        if (! $user || ! $user->hasAnyRole(['super_admin', 'staf_perpus'])) {
            abort(403, 'Hanya Petugas Perpustakaan dan Super Admin yang berwenang mengunduh barcode eksemplar.');
        }

        $safeCode = preg_replace('/[^A-Za-z0-9\-_]/', '-', (string) $copy->barcode);
        $filename = 'barcode-' . $safeCode . '.svg';

        return response($copy->barcode_svg, 200, [
            'Content-Type' => 'image/svg+xml; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ]);
    })->name('admin.book-copies.barcode-svg');
});

// 12. Berita & Informasi
Route::get('/berita', function (Request $request) {
    $query = Post::published()->orderByDesc('published_at');

    $search = trim((string) $request->input('q'));
    if ($search !== '') {
        $keywords = array_filter(explode(' ', $search));
        $query->where(function ($q) use ($search, $keywords) {
            $q->where('title', 'like', "%{$search}%")
              ->orWhere('excerpt', 'like', "%{$search}%")
              ->orWhere('content', 'like', "%{$search}%");

            foreach ($keywords as $kw) {
                $q->orWhere('title', 'like', "%{$kw}%")
                  ->orWhere('excerpt', 'like', "%{$kw}%");
            }
        });
    }

    $posts = $query->paginate(6)->withQueryString();
    
    // Jika pencarian tidak menemukan data, ambil rekomendasi berita terbaru agar pengunjung tetap mendapat konten bermanfaat
    $suggestedPosts = collect();
    if ($search !== '' && $posts->isEmpty()) {
        $suggestedPosts = Post::published()
            ->orderByDesc('published_at')
            ->limit(3)
            ->get();
    }

    $announcements = Post::published()
        ->where('category', PostCategory::PENGUMUMAN)
        ->orderByDesc('published_at')
        ->limit(4)
        ->get();

    return view('pages.posts', compact('posts', 'announcements', 'suggestedPosts', 'search'));
})->name('posts');

// 13. Detail Berita
Route::get('/berita/{slug}', function (string $slug) {
    $post = Post::published()
        ->where('slug', $slug)
        ->firstOrFail();
    return view('pages.post-detail', compact('post'));
})->name('post.detail');

// 14. Galeri Foto (Dinamis dari Database)
Route::get('/galeri', function () {
    $photos = Cache::remember('public_gallery_photos_v1', 600, function () {
        return \App\Models\GalleryPhoto::where('is_active', true)
            ->orderBy('display_order')
            ->orderByDesc('created_at')
            ->get();
    });

    return view('pages.gallery', compact('photos'));
})->name('gallery');

// 15. Pusat Unduhan Berkas (Dinamis dari Database)
Route::get('/unduhan', function () {
    $documents = Cache::remember('public_downloads_v1', 600, function () {
        return \App\Models\SchoolDocument::where('is_active', true)
            ->orderBy('display_order')
            ->orderByDesc('created_at')
            ->get();
    });

    return view('pages.downloads', compact('documents'));
})->name('downloads');

Route::get('/unduhan/{document}/download', function (\App\Models\SchoolDocument $document) {
    if (! $document->is_active) {
        abort(404);
    }

    $document->increment('download_count');

    /** @var \Illuminate\Filesystem\FilesystemAdapter $disk */
    $disk = Storage::disk('public');
    if ($document->file_path && $disk->exists($document->file_path)) {
        return $disk->download(
            $document->file_path,
            Str::slug($document->title) . '.' . ($document->file_extension ?: 'pdf')
        );
    }

    // Fallback berkas digital resmi jika dokumen sedang sinkronisasi
    return response(
        "DOKUMEN RESMI SMP NEGERI 4 CEPU\n" .
        "Judul: {$document->title}\n" .
        "Kategori: {$document->category}\n" .
        "Keterangan: {$document->description}\n\n" .
        "Arsip digital terdaftar pada Sistem Administrasi Terpadu SMPN 4 Cepu.",
        200,
        [
            'Content-Type' => 'text/plain',
            'Content-Disposition' => 'attachment; filename="' . \Illuminate\Support\Str::slug($document->title) . '.txt"',
        ]
    );
})->middleware('throttle:300,1')->name('downloads.file');

// 16. Kontak
Route::get('/kontak', function () {
    return view('pages.contact');
})->name('contact');

// 17. Sitemap XML, robots.txt, dan RSS berita untuk SEO.
// Dilayani tanpa session/cookie agar respons bersih dan bisa di-cache CDN maupun crawler.
Route::withoutMiddleware([
    \Illuminate\Cookie\Middleware\EncryptCookies::class,
    \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
    \Illuminate\Session\Middleware\StartSession::class,
    \Illuminate\View\Middleware\ShareErrorsFromSession::class,
    \Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class,
])->group(function () {
    Route::get('/sitemap.xml', [\App\Http\Controllers\SeoController::class, 'sitemap'])->name('sitemap');
    Route::get('/robots.txt', [\App\Http\Controllers\SeoController::class, 'robots'])->name('robots');
    Route::get('/feed.xml', [\App\Http\Controllers\SeoController::class, 'feed'])->name('feed');
});


