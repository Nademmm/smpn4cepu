<?php

namespace App\Support;

use App\Models\ActivityLog;
use App\Models\Subject;
use App\Models\User;
use Filament\Forms\Components\CheckboxList;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Support\Facades\Auth;

/**
 * Helper bersama untuk pengaturan penugasan Guru <-> Mata Pelajaran beserta
 * batasan tingkat kelas (allowed_grades) dan rombel (allowed_classes) di panel admin.
 */
class TeacherAssignmentUiHelper
{
    /**
     * @return array<int, CheckboxList>
     */
    public static function pivotFormFields(): array
    {
        return [
            CheckboxList::make('allowed_grades')
                ->label('Tingkat Kelas yang Diampu')
                ->options([
                    7 => 'Kelas VII (7)',
                    8 => 'Kelas VIII (8)',
                    9 => 'Kelas IX (9)',
                ])
                ->columns(3)
                ->live()
                ->helperText('Centang angkatan yang diampu (atau biarkan kosong untuk semua angkatan).')
                ->afterStateHydrated(function (CheckboxList $component, mixed $state): void {
                    $grades = array_values(array_unique(array_filter(
                        array_map('intval', User::parsePivotArray($state)),
                        fn (int $g): bool => in_array($g, [7, 8, 9], true)
                    )));
                    sort($grades);
                    $component->state($grades);
                }),

            CheckboxList::make('allowed_classes')
                ->label('Rombel / Kelas Spesifik (Contoh: 8A, 8C)')
                ->options(function (Get $get): array {
                    $selectedGrades = array_values(array_unique(array_filter(
                        array_map('intval', is_array($get('allowed_grades')) ? $get('allowed_grades') : User::parsePivotArray($get('allowed_grades'))),
                        fn (int $g): bool => in_array($g, [7, 8, 9], true)
                    )));

                    $classes = ClassroomOptions::allClasses();
                    if (! empty($selectedGrades)) {
                        $classes = array_values(array_filter(
                            $classes,
                            fn (string $cls): bool => in_array((int) substr($cls, 0, 1), $selectedGrades, true)
                        ));
                    }

                    $options = [];
                    foreach ($classes as $cls) {
                        $options[$cls] = $cls;
                    }

                    return $options;
                })
                ->columns(4)
                ->bulkToggleable()
                ->searchable()
                ->helperText('Centang rombel yang diampu (misal 8A dan 8C). Kosongkan semua jika guru mengampu seluruh rombel pada tingkat yang dipilih.')
                ->afterStateHydrated(function (CheckboxList $component, mixed $state): void {
                    $classes = array_values(array_unique(array_filter(
                        array_map(fn ($c): string => strtoupper(trim((string) $c)), User::parsePivotArray($state)),
                        fn (string $c): bool => $c !== ''
                    )));
                    sort($classes);
                    $component->state($classes);
                }),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function normalizePivotPayload(array $data): array
    {
        $grades = array_values(array_unique(array_filter(
            array_map('intval', User::parsePivotArray($data['allowed_grades'] ?? [])),
            fn (int $g): bool => in_array($g, [7, 8, 9], true)
        )));
        sort($grades);

        $validClasses = ClassroomOptions::allClasses();
        $classes = array_values(array_unique(array_filter(
            array_map(fn ($c): string => strtoupper(trim((string) $c)), User::parsePivotArray($data['allowed_classes'] ?? [])),
            fn (string $c): bool => $c !== '' && in_array($c, $validClasses, true)
        )));

        if (! empty($grades) && ! empty($classes)) {
            $classes = array_values(array_filter(
                $classes,
                fn (string $cls): bool => in_array((int) substr($cls, 0, 1), $grades, true)
            ));
        } elseif (empty($grades) && ! empty($classes)) {
            $grades = array_values(array_unique(array_filter(
                array_map(fn (string $cls): int => (int) substr($cls, 0, 1), $classes),
                fn (int $g): bool => in_array($g, [7, 8, 9], true)
            )));
            sort($grades);
        }

        sort($classes);

        $data['allowed_grades'] = empty($grades) ? null : json_encode($grades);
        $data['allowed_classes'] = empty($classes) ? null : json_encode($classes);

        return $data;
    }

    public static function formatGrades(mixed $state): string
    {
        $grades = array_values(array_unique(array_filter(
            array_map('intval', User::parsePivotArray($state)),
            fn (int $g): bool => in_array($g, [7, 8, 9], true)
        )));
        sort($grades);

        if (empty($grades)) {
            return 'Semua Tingkat';
        }

        return implode(', ', array_map(fn (int $g): string => "Kelas {$g}", $grades));
    }

    public static function formatClasses(mixed $state): string
    {
        $classes = array_values(array_unique(array_filter(
            array_map(fn ($c): string => strtoupper(trim((string) $c)), User::parsePivotArray($state)),
            fn (string $c): bool => $c !== ''
        )));
        sort($classes);

        if (empty($classes)) {
            return 'Semua Rombel';
        }

        return implode(', ', $classes);
    }

    public static function recordAssignmentChange(string $verb, Subject $subject, User $teacher, mixed $allowedGrades = null, mixed $allowedClasses = null): void
    {
        /** @var User|null $actor */
        $actor = Auth::user();
        $actorName = $actor?->name ?? 'Administrator';

        $gradesLabel = self::formatGrades($allowedGrades);
        $classesLabel = self::formatClasses($allowedClasses);

        ActivityLog::record(
            action: 'update_teacher_subject_scope',
            description: "{$actorName} {$verb} penugasan {$teacher->name} pada mapel {$subject->name} ({$gradesLabel} | Rombel: {$classesLabel}).",
            reason: 'Pengaturan hak mengajar guru per mapel, tingkat, dan rombel',
            subject: $subject,
            properties: [
                'mapel' => $subject->name,
                'guru' => $teacher->name,
                'tingkat' => $gradesLabel,
                'rombel' => $classesLabel,
            ],
            module: 'Akademik'
        );
    }
}
