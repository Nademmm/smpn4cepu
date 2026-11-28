<?php

namespace Tests\Feature;

use App\Enums\BookCategory;
use App\Filament\Resources\Books\Pages\EditBook;
use App\Filament\Resources\Books\Pages\ListBooks;
use App\Models\Book;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;
use Tests\TestCase;

class BookBarcodePrintTest extends TestCase
{
    use DatabaseTransactions;

    public function test_book_resolves_barcode_code_and_inventory_generator(): void
    {
        $withIsbn = Book::create([
            'title' => 'Matematika ISBN Uji',
            'slug' => 'matematika-isbn-uji-' . uniqid(),
            'isbn' => '978-602-244-123-4',
            'category' => BookCategory::KELAS_7->value,
            'author' => 'Penulis Uji',
            'physical_stock' => 3,
            'is_active' => true,
        ]);

        $withoutIsbn = Book::create([
            'title' => 'Buku Tanpa ISBN Uji',
            'slug' => 'buku-tanpa-isbn-uji-' . uniqid(),
            'isbn' => null,
            'category' => BookCategory::LITERASI_UMUM->value,
            'author' => 'Penulis Uji',
            'physical_stock' => 2,
            'is_active' => true,
        ]);

        $this->assertSame('978-602-244-123-4', $withIsbn->barcode_code);
        $this->assertSame(sprintf('SMP4-BK-%04d', $withoutIsbn->id), $withoutIsbn->barcode_code);
        $this->assertStringContainsString('<svg', $withIsbn->barcode_svg);
        $this->assertStringContainsString('<svg', $withIsbn->barcode_qr_svg);
        $this->assertStringStartsWith('SMP4-BK-', Book::generateInventoryCode());
    }

    public function test_staf_perpus_and_super_admin_can_print_stickers_and_download_svg_while_other_roles_are_blocked(): void
    {
        /** @var User $perpus */
        $perpus = User::factory()->create();
        $perpus->assignRole('staf_perpus');

        /** @var User $admin */
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');

        /** @var User $guru */
        $guru = User::factory()->create();
        $guru->assignRole('guru');

        /** @var User $siswa */
        $siswa = User::factory()->create(['student_class' => '7A', 'status' => 'aktif']);
        $siswa->assignRole('siswa');

        $book = Book::create([
            'title' => 'IPA Terpadu SMPN 4 Cepu',
            'slug' => 'ipa-terpadu-uji-' . uniqid(),
            'isbn' => '9786022449999',
            'category' => BookCategory::KELAS_8->value,
            'author' => 'Tim Sains',
            'physical_stock' => 3,
            'is_active' => true,
        ]);

        // Role lain wajib diblokir (403)
        $this->actingAs($guru)
            ->get(route('admin.books.barcode-print', ['books' => $book->id]))
            ->assertStatus(403);
        $this->actingAs($siswa)
            ->get(route('admin.books.barcode-svg', $book))
            ->assertStatus(403);

        // Staf perpus cetak sesuai stok fisik (3 stiker) + QR Code
        $this->actingAs($perpus)
            ->get(route('admin.books.barcode-print', [
                'books' => $book->id,
                'copies_mode' => 'stock',
                'format' => 'both',
                'copy_number' => 1,
            ]))
            ->assertOk()
            ->assertSee('IPA Terpadu SMPN 4 Cepu')
            ->assertSee('9786022449999')
            ->assertSee('Eks #1')
            ->assertSee('Eks #3')
            ->assertSee('<svg', false);

        // Unduh file SVG barcode murni
        $svgResponse = $this->actingAs($admin)
            ->get(route('admin.books.barcode-svg', $book));
        $svgResponse->assertOk();
        $this->assertStringContainsString('image/svg+xml', (string) $svgResponse->headers->get('Content-Type'));
        $this->assertStringContainsString('<svg', $svgResponse->getContent());
    }

    public function test_filament_books_table_and_edit_page_generate_barcode_actions(): void
    {
        /** @var User $perpus */
        $perpus = User::factory()->create();
        $perpus->assignRole('staf_perpus');

        $book = Book::create([
            'title' => 'Buku Uji Aksi Barcode',
            'slug' => 'buku-uji-aksi-barcode-' . uniqid(),
            'isbn' => 'SMP4-BK-UJI99',
            'category' => BookCategory::KARYA_SEKOLAH->value,
            'author' => 'Penulis Uji',
            'physical_stock' => 2,
            'is_active' => true,
        ]);

        $this->actingAs($perpus);

        Livewire::test(ListBooks::class)
            ->assertTableActionVisible('barcodeLabel', $book)
            ->callTableAction('barcodeLabel', $book, data: [
                'copies' => 4,
                'format' => 'both',
                'copy_number' => true,
            ])
            ->assertRedirectContains('/admin/books/barcode-print');

        Livewire::test(ListBooks::class)
            ->callTableBulkAction('printBarcodes', [$book], data: [
                'copies_mode' => 'custom',
                'copies' => 2,
                'format' => 'barcode',
                'copy_number' => true,
            ])
            ->assertRedirectContains('/admin/books/barcode-print');

        Livewire::test(EditBook::class, ['record' => $book->getKey()])
            ->callAction('barcodeLabel', data: [
                'copies' => 2,
                'format' => 'barcode',
                'copy_number' => false,
            ])
            ->assertRedirectContains('/admin/books/barcode-print');
    }
}
