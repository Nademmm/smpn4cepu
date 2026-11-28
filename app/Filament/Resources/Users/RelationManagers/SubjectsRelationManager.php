<?php

namespace App\Filament\Resources\Users\RelationManagers;

use App\Models\Subject;
use App\Models\User;
use App\Support\PermanentDeleteActionHelper;
use App\Support\TeacherAssignmentUiHelper;
use Filament\Actions\AttachAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DetachAction;
use Filament\Actions\DetachBulkAction;
use Filament\Actions\EditAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class SubjectsRelationManager extends RelationManager
{
    protected static string $relationship = 'subjects';

    protected static ?string $title = 'Mata Pelajaran & Rombel Mengajar';

    protected static ?string $modelLabel = 'Penugasan Mapel';

    protected static ?string $pluralModelLabel = 'Penugasan Mapel';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return $ownerRecord instanceof User
            && ($ownerRecord->hasRole('guru') || ! empty($ownerRecord->nip));
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components(TeacherAssignmentUiHelper::pivotFormFields());
    }

    public function table(Table $table): Table
    {
        return $table
            ->inverseRelationship('teachers')
            ->recordTitleAttribute('name')
            ->columns([
                TextColumn::make('code')
                    ->label('Kode')
                    ->badge()
                    ->color('warning')
                    ->sortable(),

                TextColumn::make('name')
                    ->label('Mata Pelajaran')
                    ->searchable()
                    ->sortable()
                    ->weight('bold'),

                TextColumn::make('pivot.allowed_grades')
                    ->label('Tingkat Kelas')
                    ->badge()
                    ->color('info')
                    ->formatStateUsing(fn (mixed $state): string => TeacherAssignmentUiHelper::formatGrades($state)),

                TextColumn::make('pivot.allowed_classes')
                    ->label('Rombel Diampu')
                    ->badge()
                    ->color('success')
                    ->formatStateUsing(fn (mixed $state): string => TeacherAssignmentUiHelper::formatClasses($state))
                    ->wrap(),
            ])
            ->defaultSort('name')
            ->headerActions([
                AttachAction::make()
                    ->label('Tambah Mapel Mengajar')
                    ->icon('heroicon-o-plus-circle')
                    ->color('primary')
                    ->preloadRecordSelect()
                    ->schema(fn (AttachAction $action): array => [
                        $action->getRecordSelect()->label('Pilih Mata Pelajaran'),
                        ...TeacherAssignmentUiHelper::pivotFormFields(),
                    ])
                    ->mutateDataUsing(fn (array $data): array => TeacherAssignmentUiHelper::normalizePivotPayload($data))
                    ->after(function (Subject $record, array $data): void {
                        /** @var User $teacher */
                        $teacher = $this->getOwnerRecord();
                        TeacherAssignmentUiHelper::recordAssignmentChange(
                            'menugaskan',
                            $record,
                            $teacher,
                            $data['allowed_grades'] ?? null,
                            $data['allowed_classes'] ?? null,
                        );
                    }),
            ])
            ->recordActions([
                EditAction::make()
                    ->label('Atur Kelas')
                    ->modalHeading(fn (Subject $record): string => "Atur Kelas Mengajar - {$record->name}")
                    ->mutateDataUsing(fn (array $data): array => TeacherAssignmentUiHelper::normalizePivotPayload($data))
                    ->after(function (Subject $record, array $data): void {
                        /** @var User $teacher */
                        $teacher = $this->getOwnerRecord();
                        TeacherAssignmentUiHelper::recordAssignmentChange(
                            'memperbarui',
                            $record,
                            $teacher,
                            $data['allowed_grades'] ?? null,
                            $data['allowed_classes'] ?? null,
                        );
                    }),

                PermanentDeleteActionHelper::moreMenu([
                    DetachAction::make()
                        ->label('Lepas Mapel')
                        ->modalHeading(fn (Subject $record): string => "Lepas Mapel {$record->name}?")
                        ->after(function (Subject $record): void {
                            /** @var User $teacher */
                            $teacher = $this->getOwnerRecord();
                            TeacherAssignmentUiHelper::recordAssignmentChange('melepas', $record, $teacher);
                        }),
                ]),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DetachBulkAction::make()->label('Lepas Mapel Terpilih'),
                ]),
            ]);
    }
}
