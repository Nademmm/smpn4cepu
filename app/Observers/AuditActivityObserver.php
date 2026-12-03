<?php

namespace App\Observers;

use App\Models\AcademicYear;
use App\Models\Achievement;
use App\Models\ActivityLog;
use App\Models\Book;
use App\Models\BookCopy;
use App\Models\BookReservation;
use App\Models\ContactMessage;
use App\Models\ElectionCandidate;
use App\Models\ElectionVote;
use App\Models\Extracurricular;
use App\Models\GalleryPhoto;
use App\Models\LearningMaterial;
use App\Models\LibraryBook;
use App\Models\Post;
use App\Models\Question;
use App\Models\QuestionBank;
use App\Models\QuizAttempt;
use App\Models\SchoolDocument;
use App\Models\SchoolFacility;
use App\Models\SchoolSetting;
use App\Models\StaffMember;
use App\Models\StudentStatistic;
use App\Models\Subject;
use App\Models\SystemBackup;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * Mencatat setiap operasi CRUD model panel admin (tambah, ubah, hapus, pulihkan, hapus permanen)
 * oleh akun berwenang (Super Admin, Operator, Guru, Wali Kelas, Staf Perpus, Panitia Pilketos)
 * secara otomatis ke tabel activity_logs.
 */
class AuditActivityObserver
{
    public static int $muteDepth = 0;

    private const PANEL_ROLES = [
        'super_admin',
        'operator_sekolah',
        'guru',
        'wali_kelas',
        'staf_perpus',
        'panitia_pilketos',
    ];

    private const IGNORED_FIELDS = [
        'updated_at',
        'created_at',
        'deleted_at',
        'remember_token',
        'email_verified_at',
        'views_count',
        'downloads_count',
        'download_count',
    ];

    private const SENSITIVE_FIELDS = [
        'password',
        'remember_token',
    ];

    /**
     * @var array<class-string<Model>, array{module: string, label: string}>
     */
    public const MODEL_META = [
        LearningMaterial::class => ['module' => 'Akademik', 'label' => 'Materi Pelajaran'],
        QuestionBank::class => ['module' => 'Akademik', 'label' => 'Bank Soal'],
        Question::class => ['module' => 'Akademik', 'label' => 'Butir Soal'],
        Subject::class => ['module' => 'Akademik', 'label' => 'Mata Pelajaran'],
        QuizAttempt::class => ['module' => 'Akademik', 'label' => 'Nilai & Pengerjaan Kuis'],
        Book::class => ['module' => 'Perpustakaan', 'label' => 'Buku Perpustakaan'],
        BookCopy::class => ['module' => 'Perpustakaan', 'label' => 'Eksemplar & Barcode Buku'],
        LibraryBook::class => ['module' => 'Perpustakaan', 'label' => 'Koleksi Buku Fisik'],
        BookReservation::class => ['module' => 'Perpustakaan', 'label' => 'Tiket Peminjaman Buku'],
        User::class => ['module' => 'Keamanan & Akun', 'label' => 'Akun Pengguna'],
        StudentStatistic::class => ['module' => 'Kesiswaan', 'label' => 'Statistik Rombel'],
        AcademicYear::class => ['module' => 'Tahun Ajaran', 'label' => 'Tahun Ajaran'],
        Post::class => ['module' => 'Informasi & Profil', 'label' => 'Berita & Pengumuman'],
        StaffMember::class => ['module' => 'Informasi & Profil', 'label' => 'Data Guru & Staf'],
        Achievement::class => ['module' => 'Informasi & Profil', 'label' => 'Prestasi Sekolah'],
        Extracurricular::class => ['module' => 'Informasi & Profil', 'label' => 'Ekstrakurikuler'],
        GalleryPhoto::class => ['module' => 'Informasi & Profil', 'label' => 'Foto Galeri'],
        SchoolDocument::class => ['module' => 'Informasi & Profil', 'label' => 'Dokumen Sekolah'],
        SchoolFacility::class => ['module' => 'Informasi & Profil', 'label' => 'Fasilitas Sekolah'],
        ContactMessage::class => ['module' => 'Informasi & Profil', 'label' => 'Pesan Pengunjung'],
        ElectionCandidate::class => ['module' => 'Kesiswaan', 'label' => 'Kandidat Pilketos'],
        ElectionVote::class => ['module' => 'Kesiswaan', 'label' => 'Suara Pilketos'],
        SchoolSetting::class => ['module' => 'Pengaturan', 'label' => 'Pengaturan Sekolah'],
        SystemBackup::class => ['module' => 'Pengaturan', 'label' => 'Arsip Backup'],
    ];

    /**
     * @template TReturn
     *
     * @param  callable(): TReturn  $callback
     * @return TReturn
     */
    public static function withoutAudit(callable $callback): mixed
    {
        self::$muteDepth++;

        try {
            return $callback();
        } finally {
            self::$muteDepth = max(0, self::$muteDepth - 1);
        }
    }

    public function created(Model $model): void
    {
        $actor = $this->resolvePanelActor();
        if (! $actor) {
            return;
        }

        [$module, $entityLabel] = $this->resolveMeta($model);
        $subjectLabel = $this->resolveSubjectLabel($model);

        $this->safeRecord(
            action: 'created',
            description: "{$actor->name} menambahkan {$entityLabel} \"{$subjectLabel}\".",
            reason: 'Penambahan data melalui panel admin',
            subject: $model,
            properties: [
                'aksi' => 'Tambah Data',
                'entitas' => $entityLabel,
                'target' => $subjectLabel,
            ],
            module: $module,
            actor: $actor,
        );
    }

    public function updated(Model $model): void
    {
        $actor = $this->resolvePanelActor();
        if (! $actor) {
            return;
        }

        $changes = $model->getChanges();
        $meaningfulChanges = [];

        foreach ($changes as $field => $newValue) {
            if (in_array($field, self::IGNORED_FIELDS, true)) {
                continue;
            }

            $oldValue = $model->getOriginal($field);
            if ($oldValue === $newValue) {
                continue;
            }

            $meaningfulChanges[$field] = [
                'old' => $oldValue,
                'new' => $newValue,
            ];
        }

        if (empty($meaningfulChanges)) {
            return;
        }

        [$module, $entityLabel] = $this->resolveMeta($model);
        $subjectLabel = $this->resolveSubjectLabel($model);
        $changedFields = array_keys($meaningfulChanges);

        $properties = [
            'kolom_diubah' => implode(', ', $changedFields),
        ];

        $count = 0;
        foreach ($meaningfulChanges as $field => $diff) {
            if ($count >= 8) {
                break;
            }

            if (in_array($field, self::SENSITIVE_FIELDS, true)) {
                $properties['ubah_' . $field] = '(diperbarui)';
            } else {
                $oldFormatted = $this->formatScalarValue($diff['old']);
                $newFormatted = $this->formatScalarValue($diff['new']);
                $properties['ubah_' . $field] = "{$oldFormatted} -> {$newFormatted}";
            }

            $count++;
        }

        $fieldsSummary = implode(', ', array_slice($changedFields, 0, 5));
        if (count($changedFields) > 5) {
            $fieldsSummary .= ' (+' . (count($changedFields) - 5) . ' lainnya)';
        }

        $this->safeRecord(
            action: 'updated',
            description: "{$actor->name} mengubah {$entityLabel} \"{$subjectLabel}\" (kolom: {$fieldsSummary}).",
            reason: 'Pembaruan data melalui panel admin',
            subject: $model,
            properties: $properties,
            module: $module,
            actor: $actor,
        );
    }

    public function deleted(Model $model): void
    {
        if (method_exists($model, 'isForceDeleting') && $model->isForceDeleting()) {
            return;
        }

        $actor = $this->resolvePanelActor();
        if (! $actor) {
            return;
        }

        [$module, $entityLabel] = $this->resolveMeta($model);
        $subjectLabel = $this->resolveSubjectLabel($model);
        $isSoftDelete = method_exists($model, 'trashed');

        $this->safeRecord(
            action: $isSoftDelete ? 'soft_deleted' : 'deleted',
            description: $isSoftDelete
                ? "{$actor->name} memindahkan {$entityLabel} \"{$subjectLabel}\" ke Tong Sampah."
                : "{$actor->name} menghapus {$entityLabel} \"{$subjectLabel}\".",
            reason: $isSoftDelete ? 'Penghapusan sementara ke Tong Sampah' : 'Penghapusan data melalui panel admin',
            subject: $model,
            properties: [
                'aksi' => $isSoftDelete ? 'Pindah ke Tong Sampah' : 'Hapus Data',
                'entitas' => $entityLabel,
                'target' => $subjectLabel,
            ],
            module: $module,
            actor: $actor,
        );
    }

    public function restored(Model $model): void
    {
        $actor = $this->resolvePanelActor();
        if (! $actor) {
            return;
        }

        [$module, $entityLabel] = $this->resolveMeta($model);
        $subjectLabel = $this->resolveSubjectLabel($model);

        $this->safeRecord(
            action: 'restored',
            description: "{$actor->name} memulihkan {$entityLabel} \"{$subjectLabel}\" dari Tong Sampah.",
            reason: 'Pemulihan data dari Daftar Terhapus',
            subject: $model,
            properties: [
                'aksi' => 'Pulihkan Data',
                'entitas' => $entityLabel,
                'target' => $subjectLabel,
            ],
            module: $module,
            actor: $actor,
        );
    }

    public function forceDeleted(Model $model): void
    {
        $actor = $this->resolvePanelActor();
        if (! $actor) {
            return;
        }

        [$module, $entityLabel] = $this->resolveMeta($model);
        $subjectLabel = $this->resolveSubjectLabel($model);

        $this->safeRecord(
            action: 'force_deleted',
            description: "{$actor->name} menghapus permanen {$entityLabel} \"{$subjectLabel}\".",
            reason: 'Penghapusan permanen data dari Tong Sampah',
            subject: $model,
            properties: [
                'aksi' => 'Hapus Permanen',
                'entitas' => $entityLabel,
                'target' => $subjectLabel,
            ],
            module: $module,
            actor: $actor,
        );
    }

    private function resolvePanelActor(): ?User
    {
        if (self::$muteDepth > 0) {
            return null;
        }

        $actor = Auth::user();
        if (! ($actor instanceof User)) {
            return null;
        }

        if (! $actor->hasAnyRole(self::PANEL_ROLES)) {
            return null;
        }

        return $actor;
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function resolveMeta(Model $model): array
    {
        if ($model instanceof User) {
            if (! empty($model->nisn) || ! empty($model->student_class)) {
                return ['Kesiswaan', 'Data Siswa'];
            }

            return ['Keamanan & Akun', 'Akun Pengguna'];
        }

        $meta = self::MODEL_META[$model::class] ?? ['Pengaturan', class_basename($model)];

        return [$meta['module'], $meta['label']];
    }

    private function resolveSubjectLabel(Model $model): string
    {
        foreach (['title', 'name', 'reservation_code', 'barcode', 'class_name', 'candidate_name', 'key', 'filename', 'participant_identifier'] as $attr) {
            $value = $model->getAttribute($attr);
            if (is_string($value) && trim($value) !== '') {
                return Str::limit(trim($value), 80);
            }
        }

        $questionText = $model->getAttribute('question_text');
        if (is_string($questionText) && trim($questionText) !== '') {
            return Str::limit(trim(strip_tags($questionText)), 60);
        }

        $key = $model->getKey();

        return $key !== null ? '#' . $key : 'Data';
    }

    private function formatScalarValue(mixed $value): string
    {
        if ($value === null) {
            return '(kosong)';
        }
        if (is_bool($value)) {
            return $value ? 'Ya' : 'Tidak';
        }
        if (is_array($value)) {
            return Str::limit(json_encode($value, JSON_UNESCAPED_UNICODE) ?: '[]', 80);
        }
        if ($value instanceof \BackedEnum) {
            return (string) $value->value;
        }
        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d H:i');
        }

        return Str::limit(trim((string) $value), 80);
    }

    /**
     * @param  array<string, string>  $properties
     */
    private function safeRecord(
        string $action,
        string $description,
        string $reason,
        Model $subject,
        array $properties,
        string $module,
        User $actor,
    ): void {
        try {
            ActivityLog::record(
                action: $action,
                description: $description,
                reason: $reason,
                subject: $subject,
                properties: $properties,
                module: $module,
                actor: $actor,
                subjectLabel: $this->resolveSubjectLabel($subject),
            );
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
