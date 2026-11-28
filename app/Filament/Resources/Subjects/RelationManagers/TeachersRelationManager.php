<?php

namespace App\Filament\Resources\Subjects\RelationManagers;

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
use Illuminate\Database\Eloquent\Builder;

class TeachersRelationManager extends RelationManager
{
    protected static string $relationship = 'teachers';

    protected static ?string $title = 'Penugasan Guru & Rombel Mengajar';

    protected static ?string $modelLabel = 'Guru Pengampu';

    protected static ?string $pluralModelLabel = 'Guru Pengampu';

    public function form(Schema $schema): Schema
    {
        return $schema->components(TeacherAssignmentUiHelper::pivotFormFields());
    }

    public function table(Table $table): Table
    {
        return $table
            ->inverseRelationship('subjects')
            ->recordTitleAttribute('name')
            ->columns([
                TextColumn::make('name')
                    ->label('Nama Guru')
                    ->searchable()
                    ->sortable()
                    ->weight('bold')
                    ->description(fn (User $record): string => $record->nip ? "NIP: {$record->nip}" : $record->email),

                TextColumn::make('pivot.allowed_grades')
                    ->label('Tingkat Kelas')
                    ->badge()
                    ->color('info')
                    ->formatStateUsing(fn (mixed $state): string => TeacherAssignmentUiHelper::formatGrades($state)),

                TextColumn::make('pivot.allowed_classes')
                    ->label('Rombel Diampu')
                    ->badge()
                    ->color('warning')
                    ->formatStateUsing(fn (mixed $state): string => TeacherAssignmentUiHelper::formatClasses($state))
                    ->wrap(),
            ])
            ->defaultSort('name')
            ->headerActions([
                AttachAction::make()
                    ->label('Tambah / Tugaskan Guru')
                    ->icon('heroicon-o-user-plus')
                    ->color('primary')
                    ->preloadRecordSelect()
                    ->recordSelectOptionsQuery(
                        fn (Builder $query): Builder => $query
                            ->where(fn (Builder $q): Builder => $q
                                ->whereHas('roles', fn (Builder $r): Builder => $r->where('name', 'guru'))
                                ->orWhereNotNull('nip'))
                            ->orderBy('name')
                    )
                    ->schema(fn (AttachAction $action): array => [
                        $action->getRecordSelect()->label('Pilih Guru Pengampu'),
                        ...TeacherAssignmentUiHelper::pivotFormFields(),
                    ])
                    ->mutateDataUsing(fn (array $data): array => TeacherAssignmentUiHelper::normalizePivotPayload($data))
                    ->after(function (User $record, array $data): void {
                        /** @var Subject $subject */
                        $subject = $this->getOwnerRecord();
                        TeacherAssignmentUiHelper::recordAssignmentChange(
                            'menugaskan',
                            $subject,
                            $record,
                            $data['allowed_grades'] ?? null,
                            $data['allowed_classes'] ?? null,
                        );
                    }),
            ])
            ->recordActions([
                EditAction::make()
                    ->label('Atur Kelas')
                    ->modalHeading(fn (User $record): string => "Atur Kelas Mengajar - {$record->name}")
                    ->mutateDataUsing(fn (array $data): array => TeacherAssignmentUiHelper::normalizePivotPayload($data))
                    ->after(function (User $record, array $data): void {
                        /** @var Subject $subject */
                        $subject = $this->getOwnerRecord();
                        TeacherAssignmentUiHelper::recordAssignmentChange(
                            'memperbarui',
                            $subject,
                            $record,
                            $data['allowed_grades'] ?? null,
                            $data['allowed_classes'] ?? null,
                        );
                    }),

                PermanentDeleteActionHelper::moreMenu([
                    DetachAction::make()
                        ->label('Lepas Penugasan')
                        ->modalHeading(fn (User $record): string => "Lepas Penugasan {$record->name}?")
                        ->after(function (User $record): void {
                            /** @var Subject $subject */
                            $subject = $this->getOwnerRecord();
                            TeacherAssignmentUiHelper::recordAssignmentChange('melepas', $subject, $record);
                        }),
                ]),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DetachBulkAction::make()->label('Lepas Penugasan Terpilih'),
                ]),
            ]);
    }
}
