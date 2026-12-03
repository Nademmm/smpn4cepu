<?php

namespace Tests\Feature;

use App\Enums\BookCategory;
use App\Filament\Resources\Students\Pages\EditStudent;
use App\Filament\Resources\Students\RelationManagers\AcademicHistoriesRelationManager;
use App\Filament\Resources\Students\RelationManagers\QuizAttemptsRelationManager;
use App\Livewire\Public\DigitalLibrary;
use App\Models\Book;
use App\Models\BookCopy;
use App\Models\BookReservation;
use App\Models\StudentAcademicHistory;
use App\Models\User;
use App\Services\AcademicYearService;
use App\Services\LibraryLoanService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

class DeepAuditFixesTest extends TestCase
{
    use DatabaseTransactions;

    public function test_student_relation_managers_render_without_academic_year_sql_error(): void
    {
        /** @var User $admin */
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');

        /** @var User $student */
        $student = User::factory()->create([
            'student_class' => '8A',
            'nisn' => '70' . str_pad((string) random_int(10000000, 99999999), 8, '0', STR_PAD_LEFT),
            'status' => 'aktif',
        ]);
        $student->assignRole('siswa');

        $this->actingAs($admin);

        Livewire::test(QuizAttemptsRelationManager::class, [
            'ownerRecord' => $student,
            'pageClass' => EditStudent::class,
        ])->assertSuccessful();

        Livewire::test(AcademicHistoriesRelationManager::class, [
            'ownerRecord' => $student,
            'pageClass' => EditStudent::class,
        ])->assertSuccessful();
    }

    public function test_cross_role_url_intended_does_not_trap_student_in_admin_403_and_blocks_alumni_login(): void
    {
        /** @var User $student */
        $student = User::factory()->create([
            'student_class' => '7A',
            'nisn' => '71' . str_pad((string) random_int(10000000, 99999999), 8, '0', STR_PAD_LEFT),
            'status' => 'aktif',
            'password' => Hash::make('secret1234'),
        ]);
        $student->assignRole('siswa');

        // Tamu sempat buka /admin sehingga session url.intended terisi /admin
        $this->get('/admin')->assertRedirect(route('login'));

        // Siswa login -> harus diarahkan ke portal kuis, bukan /admin (403)
        $this->post('/login', [
            'login_id' => $student->nisn,
            'password' => 'secret1234',
        ])->assertRedirect(route('quizzes'));

        // Siswa berstatus alumni tidak boleh login dan tidak boleh akses konten kelas
        /** @var User $alumni */
        $alumni = User::factory()->create([
            'student_class' => null,
            'nisn' => '72' . str_pad((string) random_int(10000000, 99999999), 8, '0', STR_PAD_LEFT),
            'status' => 'alumni',
            'password' => Hash::make('secret1234'),
        ]);
        $alumni->assignRole('siswa');

        $this->assertFalse($alumni->canAccessGradeContent(7));

        $this->flushSession();
        $this->post('/logout');

        $this->post('/login', [
            'login_id' => $alumni->nisn,
            'password' => 'secret1234',
        ])->assertSessionHasErrors('login_id');
    }

    public function test_unauthenticated_guests_cannot_enumerate_students_or_reserve_books(): void
    {
        $book = Book::create([
            'title' => 'Buku Uji Proteksi Tamu',
            'slug' => 'buku-uji-proteksi-tamu-' . uniqid(),
            'category' => BookCategory::KELAS_7->value,
            'author' => 'Tim Perpus',
            'physical_stock' => 3,
            'is_active' => true,
        ]);

        // POST reservasi wajib auth
        $this->postJson(route('library.reserve'), [
            'book_id' => $book->id,
            'borrower_name' => 'Tamu Asing',
            'borrower_class' => '7A',
            'pickup_date' => (now()->isWeekend() ? now()->nextWeekday() : now())->toDateString(),
        ])->assertStatus(401);

        // Livewire DigitalLibrary tidak menampilkan daftar siswa/NISN ke tamu & menolak submitBorrow
        $component = Livewire::test(DigitalLibrary::class)
            ->call('openBorrowModal', $book->id)
            ->set('selectedClassFilter', '7A');

        $this->assertCount(0, $component->get('studentsInSelectedClass'));

        $component->call('submitBorrow')
            ->assertSet('showTicketModal', false);

        $this->assertNotEmpty($component->get('borrowErrorMessage'));
    }

    public function test_deleting_borrowed_reservation_releases_copy_without_phantom_copy_and_deleting_last_copy_zeroes_stock(): void
    {
        /** @var User $student */
        $student = User::factory()->create([
            'student_class' => '8A',
            'nisn' => '73' . str_pad((string) random_int(10000000, 99999999), 8, '0', STR_PAD_LEFT),
            'status' => 'aktif',
        ]);
        $student->assignRole('siswa');

        $book = Book::create([
            'title' => 'Buku Uji Sinkron Copy',
            'slug' => 'buku-uji-sinkron-copy-' . uniqid(),
            'category' => BookCategory::KELAS_8->value,
            'author' => 'Penulis Uji',
            'physical_stock' => 1,
            'is_active' => true,
        ]);

        $this->assertSame(1, $book->copies()->count());

        $loanService = app(LibraryLoanService::class);
        $pickup = (now()->isWeekend() ? now()->nextWeekday() : now())->toDateString();

        $res = $loanService->reserve($book->id, $student->name, '8A', $student->nisn, $pickup, null, $student->id);
        $loanService->handOver($res);

        $res->refresh();
        $copyId = $res->book_copy_id;
        $this->assertNotNull($copyId);

        // Hapus tiket yang sedang dipinjam -> copy kembali tersedia, TIDAK muncul copy hantu #2
        $res->delete();

        $book->refresh();
        $copy = BookCopy::findOrFail($copyId);
        $this->assertSame(BookCopy::STATUS_AVAILABLE, $copy->status);
        $this->assertSame(1, $book->copies()->count());
        $this->assertSame(1, (int) $book->physical_stock);

        // Hapus satu-satunya eksemplar -> physical_stock turun ke 0
        $copy->delete();
        $book->refresh();
        $this->assertSame(0, (int) $book->physical_stock);
    }

    public function test_academic_year_preserves_tinggal_kelas_and_honors_naik_kelas_override_on_lulus_class(): void
    {
        $service = app(AcademicYearService::class);
        $service->getActiveYear();

        $sStay = User::factory()->create(['student_class' => '9F', 'gender' => 'L', 'status' => 'aktif']);
        $sSpecial = User::factory()->create(['student_class' => '9F', 'gender' => 'P', 'status' => 'aktif']);

        $planningYear = $service->createPlanningYear(['name' => '2029/2030']);
        $service->saveClassPromotionDraft($planningYear->id, '9F', 'lulus', [
            $sStay->id => ['action' => 'tinggal_kelas', 'class' => '9F'],
            $sSpecial->id => ['action' => 'naik_kelas', 'class' => '9A'],
        ]);

        $specialHistory = StudentAcademicHistory::where('academic_year_id', $planningYear->id)
            ->where('student_id', $sSpecial->id)
            ->firstOrFail();
        $this->assertSame('9A', $specialHistory->student_class);
        $this->assertSame('persiapan', $specialHistory->status);

        $service->activateYear($planningYear->id);

        $stayHistory = StudentAcademicHistory::where('academic_year_id', $planningYear->id)
            ->where('student_id', $sStay->id)
            ->firstOrFail();
        $this->assertSame('tinggal_kelas', $stayHistory->status);
    }

    public function test_password_change_keeps_admin_session_valid_for_filament_panel(): void
    {
        /** @var User $admin */
        $admin = User::factory()->create([
            'password' => Hash::make('OldPassword123!'),
        ]);
        $admin->assignRole('super_admin');

        // Masuk ke /admin agar AuthenticateSession menyimpan password_hash_web
        $this->actingAs($admin)->get('/admin')->assertStatus(200);

        // Ganti password melalui modal navbar depan
        $this->post('/profil/ganti-password', [
            'current_password' => 'OldPassword123!',
            'password' => 'NewPassword2026!',
            'password_confirmation' => 'NewPassword2026!',
        ])->assertSessionHas('password_status');

        // Membuka /admin kembali tetap 200 (tidak tertendang logout)
        $this->get('/admin')->assertStatus(200);
    }
}
