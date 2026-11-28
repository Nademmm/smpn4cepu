<?php

namespace Tests\Feature;

use App\Enums\BookCategory;
use App\Models\ActivityLog;
use App\Models\Book;
use App\Models\LearningMaterial;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class ActivityLogTest extends TestCase
{
    use DatabaseTransactions;
    public function test_activity_log_records_important_events_accurately(): void
    {
        $operator = User::where('email', 'operator@smpn4cepu.sch.id')->first();
        $this->assertNotNull($operator);

        $student = User::whereNotNull('nisn')->first();
        $this->assertNotNull($student);

        $log = ActivityLog::record(
            action: 'move_class',
            description: "{$operator->name} memindahkan Siswa {$student->name} dari rombel 7A ke 7B.",
            reason: 'penyesuaian pembagian kelas.',
            subject: $student,
            properties: [
                'from_class' => '7A',
                'to_class' => '7B',
            ],
            module: 'Kesiswaan',
            actor: $operator
        );

        $this->assertDatabaseHas('activity_logs', [
            'id' => $log->id,
            'actor_name' => $operator->name,
            'actor_role' => 'operator_sekolah',
            'action' => 'move_class',
            'reason' => 'penyesuaian pembagian kelas.',
            'module' => 'Kesiswaan',
        ]);

        $this->assertNotEmpty($log->formatted_created_at);
        $this->assertEquals($student->id, $log->subject_id);
    }

    public function test_activity_log_is_strictly_super_admin_only(): void
    {
        $superAdmin = User::where('email', 'admin@smpn4cepu.sch.id')->first();
        $this->assertNotNull($superAdmin);
        $this->actingAs($superAdmin)->get('/admin/activity-logs')->assertStatus(200);

        $operator = User::where('email', 'operator@smpn4cepu.sch.id')->first();
        $this->assertNotNull($operator);
        $this->flushSession();
        $this->actingAs($operator)->get('/admin/activity-logs')->assertStatus(403);

        $guru = User::where('email', 'guru@smpn4cepu.sch.id')->first();
        $this->assertNotNull($guru);
        $this->flushSession();
        $this->actingAs($guru)->get('/admin/activity-logs')->assertStatus(403);

        $waliKelas = User::where('email', 'walikelas@smpn4cepu.sch.id')->first();
        $this->assertNotNull($waliKelas);
        $this->flushSession();
        $this->actingAs($waliKelas)->get('/admin/activity-logs')->assertStatus(403);

        $perpus = User::where('email', 'perpus@smpn4cepu.sch.id')->first();
        $this->assertNotNull($perpus);
        $this->flushSession();
        $this->actingAs($perpus)->get('/admin/activity-logs')->assertStatus(403);

        $pilketos = User::where('email', 'pilketos@smpn4cepu.sch.id')->first();
        $this->assertNotNull($pilketos);
        $this->flushSession();
        $this->actingAs($pilketos)->get('/admin/activity-logs')->assertStatus(403);

        $student = User::whereNotNull('nisn')->first();
        $this->assertNotNull($student);
        $this->flushSession();
        $this->actingAs($student)->get('/admin/activity-logs')->assertStatus(403);
    }

    public function test_crud_mutations_by_guru_and_staff_are_automatically_audited_with_diff(): void
    {
        $guru = User::where('email', 'guru@smpn4cepu.sch.id')->firstOrFail();
        $subject = Subject::firstOrFail();

        $this->actingAs($guru);

        $material = LearningMaterial::create([
            'subject_id' => $subject->id,
            'grade_level' => 7,
            'title' => 'Materi Audit Uji',
            'slug' => 'materi-audit-uji-' . uniqid(),
            'summary' => 'Ringkasan awal',
            'is_active' => true,
            'created_by' => $guru->id,
        ]);

        $this->assertDatabaseHas('activity_logs', [
            'actor_id' => $guru->id,
            'actor_role' => 'guru',
            'module' => 'Akademik',
            'action' => 'created',
            'subject_type' => LearningMaterial::class,
            'subject_id' => $material->id,
        ]);

        $material->update(['title' => 'Materi Audit Revisi', 'grade_level' => 8]);

        $updateLog = ActivityLog::where('action', 'updated')
            ->where('subject_type', LearningMaterial::class)
            ->where('subject_id', $material->id)
            ->latest('id')
            ->first();

        $this->assertNotNull($updateLog);
        $this->assertSame($guru->id, $updateLog->actor_id);
        $this->assertSame('Materi Audit Uji -> Materi Audit Revisi', $updateLog->properties['ubah_title'] ?? null);
        $this->assertSame('7 -> 8', $updateLog->properties['ubah_grade_level'] ?? null);

        $material->delete();
        $this->assertDatabaseHas('activity_logs', [
            'actor_id' => $guru->id,
            'action' => 'soft_deleted',
            'subject_type' => LearningMaterial::class,
            'subject_id' => $material->id,
        ]);

        $material->restore();
        $this->assertDatabaseHas('activity_logs', [
            'actor_id' => $guru->id,
            'action' => 'restored',
            'subject_type' => LearningMaterial::class,
            'subject_id' => $material->id,
        ]);

        // Pastikan staf_perpus juga otomatis tercatat saat mengubah data perpustakaan
        $perpus = User::where('email', 'perpus@smpn4cepu.sch.id')->firstOrFail();
        $this->actingAs($perpus);

        $book = Book::create([
            'title' => 'Buku Audit Perpus',
            'slug' => 'buku-audit-perpus-' . uniqid(),
            'category' => BookCategory::KELAS_7->value,
            'author' => 'Penulis Uji',
            'physical_stock' => 5,
            'is_active' => true,
        ]);
        $book->update(['physical_stock' => 7]);

        $this->assertDatabaseHas('activity_logs', [
            'actor_id' => $perpus->id,
            'actor_role' => 'staf_perpus',
            'module' => 'Perpustakaan',
            'action' => 'updated',
            'subject_type' => Book::class,
            'subject_id' => $book->id,
        ]);

        // Aktivitas baca publik oleh siswa (views_count / non-staff) tidak memenuhi log dengan noise
        $this->actingAs($student = User::whereNotNull('nisn')->firstOrFail());
        $logsBefore = ActivityLog::count();
        $book->increment('views_count');
        $this->assertSame($logsBefore, ActivityLog::count());

        // Super admin tetap dapat membuka halaman /admin/activity-logs termasuk detail metadata array
        $admin = User::where('email', 'admin@smpn4cepu.sch.id')->firstOrFail();
        $this->actingAs($admin)->get('/admin/activity-logs')->assertOk();
    }
}

