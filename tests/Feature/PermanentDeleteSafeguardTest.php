<?php

namespace Tests\Feature;

use App\Enums\BookCategory;
use App\Enums\PostCategory;
use App\Filament\Resources\Books\Pages\EditBook;
use App\Filament\Resources\Books\Pages\ListBooks;
use App\Filament\Resources\LearningMaterials\Pages\ListLearningMaterials;
use App\Filament\Resources\Posts\Pages\ListPosts;
use App\Filament\Resources\QuestionBanks\Pages\ListQuestionBanks;
use App\Filament\Resources\Subjects\Pages\ListSubjects;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Models\Book;
use App\Models\LearningMaterial;
use App\Models\Post;
use App\Models\QuestionBank;
use App\Models\Subject;
use App\Models\User;
use Filament\Actions\ForceDeleteAction;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;
use Tests\TestCase;

class PermanentDeleteSafeguardTest extends TestCase
{
    use DatabaseTransactions;

    public function test_force_delete_is_hidden_on_active_books_and_wrapped_in_ellipsis_group_with_phrase_guard_when_trashed(): void
    {
        /** @var User $admin */
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');

        $activeBook = Book::create([
            'title' => 'Buku Aktif Uji Pengaman',
            'slug' => 'buku-aktif-uji-pengaman-' . uniqid(),
            'category' => BookCategory::KELAS_7->value,
            'author' => 'Penulis Uji',
            'physical_stock' => 3,
            'is_active' => true,
        ]);

        $trashedBook = Book::create([
            'title' => 'Buku Terhapus Uji Pengaman',
            'slug' => 'buku-terhapus-uji-pengaman-' . uniqid(),
            'category' => BookCategory::LITERASI_UMUM->value,
            'author' => 'Penulis Uji',
            'physical_stock' => 2,
            'is_active' => true,
        ]);
        $trashedBook->delete();

        $this->actingAs($admin);

        // 1. Pada daftar aktif, Hapus Permanen tidak boleh muncul langsung pada baris
        Livewire::test(ListBooks::class)
            ->assertTableActionHidden('forceDelete', $activeBook)
            ->assertDontSee('Hapus Permanen');

        // 2. Saat membuka daftar terhapus, tombol Hapus Permanen muncul di dalam ActionGroup
        // dan membutuhkan ketikan persis "HAPUS PERMANEN" agar tidak mudah kepencet
        Livewire::test(ListBooks::class)
            ->filterTable('trashed', false)
            ->assertTableActionVisible('forceDelete', $trashedBook)
            ->callTableAction('forceDelete', $trashedBook, data: [
                'confirmation_phrase' => 'hapus',
            ])
            ->assertHasTableActionErrors(['confirmation_phrase']);

        $this->assertSoftDeleted('books', ['id' => $trashedBook->id]);

        Livewire::test(ListBooks::class)
            ->filterTable('trashed', false)
            ->callTableAction('forceDelete', $trashedBook, data: [
                'confirmation_phrase' => 'HAPUS PERMANEN',
            ])
            ->assertHasNoTableActionErrors();

        $this->assertDatabaseMissing('books', ['id' => $trashedBook->id]);
    }

    public function test_edit_book_force_delete_also_requires_exact_confirmation_phrase(): void
    {
        /** @var User $admin */
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');

        $activeBook = Book::create([
            'title' => 'Buku Edit Aktif',
            'slug' => 'buku-edit-aktif-' . uniqid(),
            'category' => BookCategory::KELAS_8->value,
            'author' => 'Penulis Uji',
            'physical_stock' => 1,
            'is_active' => true,
        ]);

        $trashedBook = Book::create([
            'title' => 'Buku Edit Terhapus',
            'slug' => 'buku-edit-terhapus-' . uniqid(),
            'category' => BookCategory::KELAS_9->value,
            'author' => 'Penulis Uji',
            'physical_stock' => 1,
            'is_active' => true,
        ]);
        $trashedBook->delete();

        $this->actingAs($admin);

        Livewire::test(EditBook::class, ['record' => $activeBook->getKey()])
            ->assertActionHidden(ForceDeleteAction::class);

        Livewire::test(EditBook::class, ['record' => $trashedBook->getKey()])
            ->callAction(ForceDeleteAction::class, data: [
                'confirmation_phrase' => 'SALAH',
            ])
            ->assertHasActionErrors(['confirmation_phrase']);

        $this->assertSoftDeleted('books', ['id' => $trashedBook->id]);

        Livewire::test(EditBook::class, ['record' => $trashedBook->getKey()])
            ->callAction(ForceDeleteAction::class, data: [
                'confirmation_phrase' => 'HAPUS PERMANEN',
            ])
            ->assertHasNoActionErrors();

        $this->assertDatabaseMissing('books', ['id' => $trashedBook->id]);
    }

    public function test_other_soft_deleting_tables_hide_force_delete_for_active_rows_and_non_super_admins(): void
    {
        /** @var User $admin */
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');

        /** @var User $guru */
        $guru = User::factory()->create();
        $guru->assignRole('guru');

        $subject = Subject::firstOrCreate(['code' => 'SAFE-' . uniqid()], ['name' => 'Mapel Safeguard']);
        $guru->subjects()->sync([$subject->id]);

        $post = Post::create([
            'author_id' => $admin->id,
            'title' => 'Berita Uji Safeguard',
            'slug' => 'berita-uji-safeguard-' . uniqid(),
            'category' => PostCategory::BERITA,
            'excerpt' => 'Ringkasan berita uji',
            'content' => 'Konten berita uji',
            'is_published' => true,
            'published_at' => now(),
        ]);

        $material = LearningMaterial::create([
            'subject_id' => $subject->id,
            'grade_level' => 7,
            'title' => 'Materi Uji Safeguard',
            'slug' => 'materi-uji-safeguard-' . uniqid(),
            'summary' => 'Ringkasan',
            'is_active' => true,
            'created_by' => $guru->id,
        ]);

        $bank = QuestionBank::create([
            'subject_id' => $subject->id,
            'grade_level' => 7,
            'title' => 'Bank Uji Safeguard',
            'duration_minutes' => 20,
            'passing_grade' => 75,
            'is_active' => true,
            'created_by' => $guru->id,
        ]);

        $this->actingAs($admin);
        Livewire::test(ListPosts::class)->assertTableActionHidden('forceDelete', $post);
        Livewire::test(ListLearningMaterials::class)->assertTableActionHidden('forceDelete', $material);
        Livewire::test(ListQuestionBanks::class)->assertTableActionHidden('forceDelete', $bank);

        // Bahkan setelah dihapus sementara, guru biasa tetap tidak melihat Hapus Permanen
        $material->delete();
        $bank->delete();

        $this->actingAs($guru);
        Livewire::test(ListLearningMaterials::class)
            ->filterTable('trashed', false)
            ->assertTableActionHidden('forceDelete', $material);

        Livewire::test(ListQuestionBanks::class)
            ->filterTable('trashed', false)
            ->assertTableActionHidden('forceDelete', $bank);
    }

    public function test_crucial_non_soft_delete_tables_require_confirmation_phrase_inside_ellipsis_menu(): void
    {
        /** @var User $admin */
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');

        /** @var User $targetUser */
        $targetUser = User::factory()->create(['name' => 'Target Hapus Uji']);
        $subject = Subject::create(['code' => 'DEL-' . uniqid(), 'name' => 'Mapel Uji Hapus']);

        $this->actingAs($admin);

        // Hapus pengguna tanpa ketik "HAPUS PERMANEN" harus ditolak
        Livewire::test(ListUsers::class)
            ->callTableAction('delete', $targetUser, data: [
                'confirmation_phrase' => 'salah',
            ])
            ->assertHasTableActionErrors(['confirmation_phrase']);

        $this->assertDatabaseHas('users', ['id' => $targetUser->id]);

        Livewire::test(ListUsers::class)
            ->callTableAction('delete', $targetUser, data: [
                'confirmation_phrase' => 'HAPUS PERMANEN',
            ])
            ->assertHasNoTableActionErrors();

        $this->assertDatabaseMissing('users', ['id' => $targetUser->id]);

        // Hapus mata pelajaran juga wajib ketik "HAPUS PERMANEN"
        Livewire::test(ListSubjects::class)
            ->callTableAction('delete', $subject, data: [
                'confirmation_phrase' => '',
            ])
            ->assertHasTableActionErrors(['confirmation_phrase']);

        $this->assertDatabaseHas('subjects', ['id' => $subject->id]);

        Livewire::test(ListSubjects::class)
            ->callTableAction('delete', $subject, data: [
                'confirmation_phrase' => 'HAPUS PERMANEN',
            ])
            ->assertHasNoTableActionErrors();

        $this->assertDatabaseMissing('subjects', ['id' => $subject->id]);
    }
}
