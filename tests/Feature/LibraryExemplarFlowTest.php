<?php

namespace Tests\Feature;

use App\Enums\BookCategory;
use App\Filament\Resources\Books\Pages\EditBook;
use App\Filament\Resources\Books\RelationManagers\CopiesRelationManager;
use App\Models\Book;
use App\Models\BookCopy;
use App\Models\BookReservation;
use App\Models\User;
use App\Services\LibraryLoanService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;
use Tests\TestCase;

class LibraryExemplarFlowTest extends TestCase
{
    use DatabaseTransactions;

    public function test_book_creation_generates_unique_permanent_exemplar_barcodes_and_prints_each_copy(): void
    {
        /** @var User $librarian */
        $librarian = User::factory()->create();
        $librarian->assignRole('staf_perpus');

        $book = Book::create([
            'title' => 'Informatika SMPN 4 Cepu',
            'slug' => 'informatika-uji-' . uniqid(),
            'isbn' => '978-602-999-001-1',
            'category' => BookCategory::KELAS_7->value,
            'author' => 'Tim Informatika',
            'physical_stock' => 3,
            'is_active' => true,
        ]);

        $copies = $book->copies()->orderBy('copy_number')->get();
        $this->assertCount(3, $copies);
        $this->assertSame(['978-602-999-001-1-01', '978-602-999-001-1-02', '978-602-999-001-1-03'], $copies->pluck('barcode')->all());
        $this->assertSame([BookCopy::STATUS_AVAILABLE, BookCopy::STATUS_AVAILABLE, BookCopy::STATUS_AVAILABLE], $copies->pluck('status')->all());

        // Cetak massal per stok menampilkan ketiga kode barcode unik dan nomor eksemplar masing-masing
        $printResponse = $this->actingAs($librarian)->get(route('admin.books.barcode-print', [
            'books' => $book->id,
            'copies_mode' => 'stock',
            'format' => 'both',
            'copy_number' => 1,
        ]));

        $printResponse->assertOk()
            ->assertSee('978-602-999-001-1-01')
            ->assertSee('978-602-999-001-1-02')
            ->assertSee('978-602-999-001-1-03')
            ->assertSee('Eks #1')
            ->assertSee('Eks #3');

        // Unduh SVG per eksemplar bekerja dengan aman
        $firstCopy = $copies->first();
        $this->actingAs($librarian)
            ->get(route('admin.book-copies.barcode-svg', $firstCopy))
            ->assertOk()
            ->assertSee('<svg', false);

        // Relation Manager Eksemplar tampil langsung di dalam halaman EditBook (tanpa menu sidebar baru)
        $this->actingAs($librarian);
        Livewire::test(CopiesRelationManager::class, [
            'ownerRecord' => $book,
            'pageClass' => EditBook::class,
        ])->assertCanSeeTableRecords($copies);
    }

    public function test_two_step_handover_validates_book_match_prevents_double_loan_and_returns_by_book_barcode(): void
    {
        /** @var User $librarian */
        $librarian = User::factory()->create();
        $librarian->assignRole('staf_perpus');

        /** @var User $studentA */
        $studentA = User::factory()->create([
            'student_class' => '8A',
            'nisn' => '88' . str_pad((string) random_int(10000000, 99999999), 8, '0', STR_PAD_LEFT),
            'status' => 'aktif',
        ]);
        $studentA->assignRole('siswa');

        /** @var User $studentB */
        $studentB = User::factory()->create([
            'student_class' => '8B',
            'nisn' => '87' . str_pad((string) random_int(10000000, 99999999), 8, '0', STR_PAD_LEFT),
            'status' => 'aktif',
        ]);
        $studentB->assignRole('siswa');

        $bookTarget = Book::create([
            'title' => 'Matematika Lanjut',
            'slug' => 'matematika-lanjut-' . uniqid(),
            'category' => BookCategory::KELAS_8->value,
            'author' => 'Tim Matematika',
            'physical_stock' => 2,
            'is_active' => true,
        ]);

        $bookOther = Book::create([
            'title' => 'Bahasa Indonesia',
            'slug' => 'bahasa-indonesia-' . uniqid(),
            'category' => BookCategory::KELAS_8->value,
            'author' => 'Tim Bahasa',
            'physical_stock' => 1,
            'is_active' => true,
        ]);

        $loanService = app(LibraryLoanService::class);
        $pickupDate = (now()->isWeekend() ? now()->nextWeekday() : now())->toDateString();

        $resA = $loanService->reserve($bookTarget->id, $studentA->name, '8A', $studentA->nisn, $pickupDate, null, $studentA->id);
        $resB = $loanService->reserve($bookTarget->id, $studentB->name, '8B', $studentB->nisn, $pickupDate, null, $studentB->id);

        $bookTarget->refresh();
        $this->assertSame(0, (int) $bookTarget->physical_stock);

        $copyTarget1 = $bookTarget->copies()->orderBy('copy_number')->firstOrFail();
        $copyOther = $bookOther->copies()->firstOrFail();

        // 1. Scan barcode buku dari judul lain harus ditolak saat serah terima
        $this->actingAs($librarian)
            ->postJson(route('admin.circulation.process-scan'), [
                'code' => $resA->reservation_code,
                'circulation_action' => 'hand_over',
                'book_barcode' => $copyOther->barcode,
            ])
            ->assertStatus(422)
            ->assertJson(['success' => false]);

        $resA->refresh();
        $this->assertSame(BookReservation::STATUS_PENDING, $resA->status);

        // 2. Scan QR tiket siswa A + barcode eksemplar #1 yang valid -> berhasil Dipinjam
        $this->actingAs($librarian)
            ->postJson(route('admin.circulation.process-scan'), [
                'code' => $resA->reservation_code,
                'circulation_action' => 'hand_over',
                'book_barcode' => $copyTarget1->barcode,
            ])
            ->assertStatus(200)
            ->assertJson([
                'success' => true,
                'action_done' => 'diserahkan',
                'ticket' => [
                    'code' => $resA->reservation_code,
                    'copy_barcode' => $copyTarget1->barcode,
                    'status' => BookReservation::STATUS_BORROWED,
                ],
            ]);

        $copyTarget1->refresh();
        $this->assertSame(BookCopy::STATUS_BORROWED, $copyTarget1->status);

        // 3. Barcode eksemplar #1 yang sedang dipinjam Siswa A tidak boleh dipinjamkan ganda ke Siswa B
        $this->actingAs($librarian)
            ->postJson(route('admin.circulation.process-scan'), [
                'code' => $resB->reservation_code,
                'circulation_action' => 'hand_over',
                'book_barcode' => $copyTarget1->barcode,
            ])
            ->assertStatus(422)
            ->assertJson(['success' => false]);

        // 4. Pengembalian cukup memindai barcode permanen eksemplar buku #1 (tanpa tiket QR)
        $this->actingAs($librarian)
            ->postJson(route('admin.circulation.process-scan'), [
                'code' => $copyTarget1->barcode,
                'circulation_action' => 'return',
                'condition' => BookCopy::CONDITION_GOOD,
            ])
            ->assertStatus(200)
            ->assertJson([
                'success' => true,
                'action_done' => 'dikembalikan',
                'ticket' => [
                    'code' => $resA->reservation_code,
                    'copy_barcode' => $copyTarget1->barcode,
                    'status' => BookReservation::STATUS_RETURNED,
                    'return_condition' => BookCopy::CONDITION_GOOD,
                ],
            ]);

        $bookTarget->refresh();
        $copyTarget1->refresh();
        $this->assertSame(1, (int) $bookTarget->physical_stock);
        $this->assertSame(BookCopy::STATUS_AVAILABLE, $copyTarget1->status);

        // 5. Pemindaian ulang pada eksemplar atau tiket yang sudah kembali tidak menambah stok ganda
        $this->actingAs($librarian)
            ->postJson(route('admin.circulation.process-scan'), [
                'code' => $copyTarget1->barcode,
                'circulation_action' => 'return',
            ])
            ->assertStatus(422)
            ->assertJson(['success' => false]);

        $this->actingAs($librarian)
            ->postJson(route('admin.circulation.process-scan'), [
                'code' => $resA->reservation_code,
                'circulation_action' => 'return',
            ])
            ->assertStatus(422);

        $bookTarget->refresh();
        $this->assertSame(1, (int) $bookTarget->physical_stock);
    }

    public function test_heavy_damage_or_lost_return_marks_copy_unavailable_without_inflating_stock(): void
    {
        /** @var User $librarian */
        $librarian = User::factory()->create();
        $librarian->assignRole('staf_perpus');

        /** @var User $student */
        $student = User::factory()->create([
            'student_class' => '9A',
            'nisn' => '86' . str_pad((string) random_int(10000000, 99999999), 8, '0', STR_PAD_LEFT),
            'status' => 'aktif',
        ]);
        $student->assignRole('siswa');

        $book = Book::create([
            'title' => 'IPS Sejarah Indonesia',
            'slug' => 'ips-sejarah-' . uniqid(),
            'category' => BookCategory::KELAS_9->value,
            'author' => 'Tim IPS',
            'physical_stock' => 2,
            'is_active' => true,
        ]);

        $loanService = app(LibraryLoanService::class);
        $pickupDate = (now()->isWeekend() ? now()->nextWeekday() : now())->toDateString();

        $res = $loanService->reserve($book->id, $student->name, '9A', $student->nisn, $pickupDate, null, $student->id);
        $copy = $book->copies()->firstOrFail();

        $loanService->handOver($res, $librarian->id, $copy->barcode);

        $book->refresh();
        $this->assertSame(1, (int) $book->physical_stock);

        // Pengembalian dengan kondisi Rusak Berat: eksemplar berstatus 'rusak', stok tersedia tetap 1 (tidak bertambah).
        $this->actingAs($librarian)
            ->postJson(route('admin.circulation.process-scan'), [
                'code' => $copy->barcode,
                'circulation_action' => 'return',
                'condition' => BookCopy::CONDITION_HEAVY_DAMAGE,
                'condition_note' => 'Halaman bab 3 terlepas seluruhnya',
            ])
            ->assertStatus(200)
            ->assertJson([
                'success' => true,
                'ticket' => [
                    'return_condition' => BookCopy::CONDITION_HEAVY_DAMAGE,
                    'status' => BookReservation::STATUS_RETURNED,
                ],
            ]);

        $book->refresh();
        $copy->refresh();
        $this->assertSame(1, (int) $book->physical_stock);
        $this->assertSame(BookCopy::STATUS_DAMAGED, $copy->status);
        $this->assertSame(BookCopy::CONDITION_HEAVY_DAMAGE, $copy->condition);
    }
}
