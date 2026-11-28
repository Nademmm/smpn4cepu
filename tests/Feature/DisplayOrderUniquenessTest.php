<?php

namespace Tests\Feature;

use App\Enums\EmploymentStatus;
use App\Models\Achievement;
use App\Models\Extracurricular;
use App\Models\GalleryPhoto;
use App\Models\SchoolDocument;
use App\Models\SchoolFacility;
use App\Models\StaffMember;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DisplayOrderUniquenessTest extends TestCase
{
    use DatabaseTransactions;

    public function test_staff_members_have_no_duplicate_display_orders_and_resequence_fixes_existing_ties(): void
    {
        // Simulasikan data dengan urutan kembar (3, 3, 4, 4) seperti laporan sebelumnya
        DB::table('staff_members')->delete();

        $ids = [];
        foreach ([1, 2, 3, 3, 4, 4] as $index => $order) {
            $ids[] = DB::table('staff_members')->insertGetId([
                'name' => 'Pegawai ' . ($index + 1),
                'position' => 'Guru',
                'employment_status' => EmploymentStatus::PNS->value,
                'display_order' => $order,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        StaffMember::resequenceDisplayOrder();

        $orders = StaffMember::whereIn('id', $ids)->orderBy('id')->pluck('display_order')->all();
        $this->assertSame([1, 2, 3, 4, 5, 6], $orders);
    }

    public function test_inserting_or_moving_into_occupied_display_order_shifts_subsequent_items_down(): void
    {
        DB::table('staff_members')->delete();

        $a = StaffMember::create(['name' => 'Pegawai A', 'position' => 'Kepala', 'employment_status' => EmploymentStatus::PNS, 'display_order' => 1, 'is_active' => true]);
        $b = StaffMember::create(['name' => 'Pegawai B', 'position' => 'Waka 1', 'employment_status' => EmploymentStatus::PNS, 'display_order' => 2, 'is_active' => true]);
        $c = StaffMember::create(['name' => 'Pegawai C', 'position' => 'Waka 2', 'employment_status' => EmploymentStatus::PNS, 'display_order' => 3, 'is_active' => true]);
        $d = StaffMember::create(['name' => 'Pegawai D', 'position' => 'Waka 3', 'employment_status' => EmploymentStatus::PNS, 'display_order' => 4, 'is_active' => true]);

        // Sisipkan data baru ke urutan 2 -> B(2), C(3), D(4) harus turun ke 3, 4, 5
        $inserted = StaffMember::create(['name' => 'Pegawai Sisip', 'position' => 'Guru', 'employment_status' => EmploymentStatus::PNS, 'display_order' => 2, 'is_active' => true]);

        $this->assertSame(1, $a->fresh()->display_order);
        $this->assertSame(2, $inserted->fresh()->display_order);
        $this->assertSame(3, $b->fresh()->display_order);
        $this->assertSame(4, $c->fresh()->display_order);
        $this->assertSame(5, $d->fresh()->display_order);

        // Pindahkan D dari urutan 5 ke urutan 1 -> semua item di bawahnya bergeser turun
        $d->update(['display_order' => 1]);
        $this->assertSame(1, $d->fresh()->display_order);
        $this->assertSame(2, $a->fresh()->display_order);
        $this->assertSame(3, $inserted->fresh()->display_order);
        $this->assertSame(4, $b->fresh()->display_order);
        $this->assertSame(5, $c->fresh()->display_order);

        // Pindahkan D turun ke urutan 4 -> item 2, 3, 4 bergeser naik menjadi 1, 2, 3
        $d->update(['display_order' => 4]);
        $this->assertSame(1, $a->fresh()->display_order);
        $this->assertSame(2, $inserted->fresh()->display_order);
        $this->assertSame(3, $b->fresh()->display_order);
        $this->assertSame(4, $d->fresh()->display_order);
        $this->assertSame(5, $c->fresh()->display_order);

        // Hapus item di tengah (urutan 2) -> urutan tersisa dirapatkan menjadi 1..4 tanpa lompat
        $inserted->delete();
        $remaining = StaffMember::orderBy('display_order')->pluck('display_order')->all();
        $this->assertSame([1, 2, 3, 4], $remaining);
    }

    public function test_other_ordered_models_prevent_duplicate_display_order(): void
    {
        DB::table('achievements')->delete();
        $a1 = Achievement::create(['title' => 'Prestasi 1', 'category' => 'Akademik', 'level' => 'Kabupaten', 'winner_name' => 'Siswa 1', 'display_order' => 1]);
        $a2 = Achievement::create(['title' => 'Prestasi 2', 'category' => 'Akademik', 'level' => 'Provinsi', 'winner_name' => 'Siswa 2', 'display_order' => 1]);
        $this->assertSame(1, $a2->fresh()->display_order);
        $this->assertSame(2, $a1->fresh()->display_order);

        DB::table('extracurriculars')->delete();
        $e1 = Extracurricular::create(['name' => 'Pramuka Uji', 'category' => 'Wajib', 'display_order' => 1, 'is_active' => true]);
        $e2 = Extracurricular::create(['name' => 'PMR Uji', 'category' => 'Kemanusiaan', 'display_order' => 1, 'is_active' => true]);
        $this->assertSame(1, $e2->fresh()->display_order);
        $this->assertSame(2, $e1->fresh()->display_order);

        DB::table('gallery_photos')->delete();
        $g1 = GalleryPhoto::create(['title' => 'Foto 1', 'tag' => 'Kegiatan', 'photo_path' => 'gallery/1.jpg', 'display_order' => 1, 'is_active' => true]);
        $g2 = GalleryPhoto::create(['title' => 'Foto 2', 'tag' => 'Kegiatan', 'photo_path' => 'gallery/2.jpg', 'display_order' => 1, 'is_active' => true]);
        $this->assertSame(1, $g2->fresh()->display_order);
        $this->assertSame(2, $g1->fresh()->display_order);

        DB::table('school_documents')->delete();
        $d1 = SchoolDocument::create(['title' => 'Dok 1', 'category' => 'Umum', 'file_path' => 'docs/1.pdf', 'display_order' => 1, 'is_active' => true]);
        $d2 = SchoolDocument::create(['title' => 'Dok 2', 'category' => 'Umum', 'file_path' => 'docs/2.pdf', 'display_order' => 1, 'is_active' => true]);
        $this->assertSame(1, $d2->fresh()->display_order);
        $this->assertSame(2, $d1->fresh()->display_order);

        DB::table('school_facilities')->delete();
        $f1 = SchoolFacility::create(['name' => 'Fasilitas 1', 'description' => 'Deskripsi 1', 'display_order' => 1]);
        $f2 = SchoolFacility::create(['name' => 'Fasilitas 2', 'description' => 'Deskripsi 2', 'display_order' => 1]);
        $this->assertSame(1, $f2->fresh()->display_order);
        $this->assertSame(2, $f1->fresh()->display_order);
    }
}
