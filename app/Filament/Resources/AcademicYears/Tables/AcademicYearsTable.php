<?php

namespace App\Filament\Resources\AcademicYears\Tables;

use App\Models\AcademicYear;
use App\Models\User;
use App\Services\AcademicYearService;
use App\Support\ClassroomOptions;
use App\Support\PermanentDeleteActionHelper;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;

class AcademicYearsTable
{
    public static function canManageAcademicYears(): bool
    {
        /** @var User|null $user */
        $user = Auth::user();

        return $user instanceof User && $user->hasAnyRole(['super_admin', 'operator_sekolah']);
    }

    public static function isSuperAdmin(): bool
    {
        /** @var User|null $user */
        $user = Auth::user();

        return $user instanceof User && $user->hasRole('super_admin');
    }

    public static function configure(Table $table): Table
    {
        $allRombelOptions = ClassroomOptions::selectOptions();

        $targetActionOptions = array_merge($allRombelOptions, [
            'lulus' => 'Lulus Sekolah (Menjadi Alumni)',
        ]);

        return $table
            ->columns([
                TextColumn::make('name')
                    ->label('Tahun Ajaran')
                    ->searchable()
                    ->sortable()
                    ->weight('black'),

                TextColumn::make('semester')
                    ->label('Semester')
                    ->badge()
                    ->formatStateUsing(fn ($state): string => ucfirst((string) $state))
                    ->color('info')
                    ->sortable(),

                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'aktif' => 'Aktif Berjalan',
                        'persiapan' => 'Dalam Persiapan',
                        'ditutup' => 'Ditutup / Arsip',
                        default => ucfirst($state),
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'aktif' => 'success',
                        'persiapan' => 'warning',
                        'ditutup' => 'gray',
                        default => 'secondary',
                    })
                    ->sortable(),

                TextColumn::make('student_histories_count')
                    ->label('Siswa Terdata')
                    ->counts('studentHistories')
                    ->badge()
                    ->color('primary')
                    ->formatStateUsing(fn ($state): string => "{$state} Siswa"),

                TextColumn::make('start_date')
                    ->label('Tanggal Mulai')
                    ->date('d M Y')
                    ->placeholder('-'),

                TextColumn::make('end_date')
                    ->label('Tanggal Selesai')
                    ->date('d M Y')
                    ->placeholder('-'),

                TextColumn::make('description')
                    ->label('Keterangan')
                    ->limit(40)
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('name', 'desc')
            ->filters([
                SelectFilter::make('status')
                    ->label('Filter Status')
                    ->options([
                        'aktif' => 'Aktif Berjalan',
                        'persiapan' => 'Dalam Persiapan',
                        'ditutup' => 'Ditutup / Arsip',
                    ]),
            ])
            ->recordActions([
                // 1. Atur Kenaikan Kelas Massal & Pengecualian
                Action::make('planClassPromotion')
                    ->label('Atur Kenaikan Kelas')
                    ->icon('heroicon-o-arrows-right-left')
                    ->color('primary')
                    ->visible(fn (AcademicYear $record): bool => $record->isPlanning())
                    ->modalHeading(fn (AcademicYear $record): string => "Atur Kenaikan Kelas - Tahun Ajaran {$record->name}")
                    ->modalDescription('Pilih rombel asal siswa saat ini, tentukan rombel tujuan utama, dan tentukan pengecualian per siswa (tinggal kelas, pindah sekolah, atau lulus).')
                    ->modalWidth('4xl')
                    ->form([
                        Select::make('source_class')
                            ->label('Rombel Asal (Siswa Tahun Berjalan)')
                            ->options($allRombelOptions)
                            ->required()
                            ->reactive()
                            ->searchable()
                            ->helperText('Pilih kelas siswa saat ini yang akan dinaikkan / dipindahkan.'),

                        Select::make('default_action')
                            ->label('Rombel / Tindakan Tujuan Default')
                            ->options($targetActionOptions)
                            ->required()
                            ->searchable()
                            ->helperText('Seluruh siswa di rombel asal akan diarahkan ke tujuan ini, kecuali siswa yang diatur di bawah.'),

                        Repeater::make('student_overrides')
                            ->label('Pengecualian Per Siswa (Opsional)')
                            ->schema([
                                Select::make('student_id')
                                    ->label('Pilih Siswa')
                                    ->options(function (callable $get) use ($allRombelOptions): array {
                                        $sourceClass = $get('../../source_class');
                                        if (! $sourceClass) {
                                            return [];
                                        }

                                        return User::where('student_class', $sourceClass)
                                            ->where(fn ($q) => $q->whereNull('status')->orWhere('status', 'aktif'))
                                            ->orderBy('name')
                                            ->pluck('name', 'id')
                                            ->toArray();
                                    })
                                    ->required()
                                    ->searchable(),

                                Select::make('action')
                                    ->label('Status / Tindakan Pengecualian')
                                    ->options([
                                        'naik_kelas' => 'Naik Kelas ke Rombel Lain',
                                        'tinggal_kelas' => 'Tinggal Kelas (Tetap di Tingkat Ini)',
                                        'mutasi_keluar' => 'Pindah Sekolah / Mutasi Keluar',
                                        'lulus' => 'Lulus (Menjadi Alumni)',
                                    ])
                                    ->required()
                                    ->default('tinggal_kelas'),

                                Select::make('custom_class')
                                    ->label('Pilihan Rombel Khusus (Jika Naik ke Rombel Lain)')
                                    ->options($allRombelOptions)
                                    ->searchable()
                                    ->helperText('Kosongkan jika tinggal kelas di rombel lama atau jika mutasi/lulus.'),

                                TextInput::make('notes')
                                    ->label('Alasan / Catatan Pengecualian')
                                    ->placeholder('Misal: Pindah domisili ke luar kota'),
                            ])
                            ->columns(2)
                            ->addActionLabel('+ Tambah Pengecualian Siswa')
                            ->defaultItems(0)
                            ->collapsible(),
                    ])
                    ->action(function (AcademicYear $record, array $data, AcademicYearService $service): void {
                        $sourceClass = $data['source_class'];
                        $defaultAction = $data['default_action'];

                        $overrides = [];
                        foreach ($data['student_overrides'] ?? [] as $item) {
                            if (! empty($item['student_id'])) {
                                $overrides[$item['student_id']] = [
                                    'action' => $item['action'] ?? 'tinggal_kelas',
                                    'class' => $item['custom_class'] ?? null,
                                    'notes' => $item['notes'] ?? null,
                                ];
                            }
                        }

                        try {
                            $res = $service->saveClassPromotionDraft(
                                $record->id,
                                $sourceClass,
                                $defaultAction,
                                $overrides
                            );

                            Notification::make()
                                ->title("Pemetaan Rombel {$sourceClass} Berhasil Disimpan")
                                ->body("Sebanyak {$res['total_students']} siswa dari {$sourceClass} telah berhasil dipetakan ke draf tahun ajaran {$record->name}.")
                                ->success()
                                ->send();
                        } catch (\InvalidArgumentException|\RuntimeException $e) {
                            Notification::make()
                                ->title('Gagal Menyimpan Pemetaan Kenaikan')
                                ->body($e->getMessage())
                                ->danger()
                                ->send();
                        }
                    }),

                // 2. Pratinjau & Validasi Kenaikan
                Action::make('previewTransition')
                    ->label('Pratinjau Kenaikan')
                    ->icon('heroicon-o-eye')
                    ->color('info')
                    ->visible(fn (AcademicYear $record): bool => $record->isPlanning())
                    ->modalHeading(fn (AcademicYear $record): string => "Pratinjau Kenaikan Siswa - {$record->name}")
                    ->modalWidth('4xl')
                    ->modalContent(function (AcademicYear $record, AcademicYearService $service): View {
                        $preview = $service->previewYearTransition($record->id);
                        return view('filament.academic-years.preview-modal', ['preview' => $preview]);
                    })
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Tutup Pratinjau'),

                EditAction::make()
                    ->visible(fn (): bool => static::canManageAcademicYears()),

                PermanentDeleteActionHelper::moreMenu([
                    // 3. Aktivasi Tahun Ajaran Baru
                    Action::make('activateYear')
                        ->label('Aktifkan Tahun Ajaran')
                        ->icon('heroicon-o-check-circle')
                        ->color('success')
                        ->visible(fn (AcademicYear $record): bool => $record->isPlanning())
                        ->requiresConfirmation()
                        ->modalHeading(fn (AcademicYear $record): string => "Aktifkan Tahun Ajaran {$record->name}?")
                        ->modalDescription('PERHATIAN: Mengaktifkan tahun ajaran baru akan menutup tahun berjalan dan menerapkan rombel baru ke seluruh akun siswa. Siswa kelas 9 yang lulus akan menjadi alumni, materi kuis dan pinjaman buku perpustakaan tetap aman tersimpan.')
                        ->action(function (AcademicYear $record, AcademicYearService $service): void {
                            try {
                                $res = $service->activateYear($record->id);

                                Notification::make()
                                    ->title("Tahun Ajaran {$record->name} Berhasil Diaktifkan!")
                                    ->body("Tahun lama ditutup. {$res['students_updated']} siswa naik kelas, {$res['alumni_count']} siswa lulus menjadi alumni, dan statistik rombel telah disinkronkan.")
                                    ->success()
                                    ->send();
                            } catch (\InvalidArgumentException|\RuntimeException $e) {
                                Notification::make()
                                    ->title('Gagal Mengaktifkan Tahun Ajaran')
                                    ->body($e->getMessage())
                                    ->danger()
                                    ->send();
                            }
                        }),

                    PermanentDeleteActionHelper::guardPermanentDelete(
                        DeleteAction::make()
                            ->visible(fn (AcademicYear $record): bool => ! $record->isActive() && static::isSuperAdmin()),
                        'Tahun Ajaran',
                    ),
                ]),
            ]);
    }
}

