<?php

namespace App\Filament\Resources\Users\Tables;

use App\Support\PermanentDeleteActionHelper;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;

class UsersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label('Nama Pengguna')
                    ->searchable()
                    ->sortable()
                    ->weight('bold'),

                TextColumn::make('nisn')
                    ->label('NISN')
                    ->searchable()
                    ->badge()
                    ->color('info')
                    ->placeholder('-'),

                TextColumn::make('nis')
                    ->label('NIS')
                    ->searchable()
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('student_class')
                    ->label('Kelas / Rombel')
                    ->searchable()
                    ->sortable()
                    ->badge()
                    ->color('warning')
                    ->placeholder('-'),

                TextColumn::make('gender')
                    ->label('L/P')
                    ->badge()
                    ->color(fn (?string $state): string => match ($state) {
                        'L' => 'info',
                        'P' => 'success',
                        default => 'gray',
                    })
                    ->placeholder('-')
                    ->toggleable(),

                TextColumn::make('email')
                    ->label('Email')
                    ->searchable()
                    ->icon('heroicon-m-envelope'),

                TextColumn::make('roles.name')
                    ->label('Peran / Role')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'super_admin' => 'danger',
                        'operator_sekolah' => 'warning',
                        'guru' => 'success',
                        'wali_kelas' => 'info',
                        'siswa' => 'primary',
                        'staf_perpus' => 'warning',
                        'panitia_pilketos' => 'info',
                        default => 'gray',
                    }),

                TextColumn::make('created_at')
                    ->label('Terdaftar')
                    ->dateTime('d M Y')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('roles')
                    ->label('Filter Peran / Role')
                    ->relationship('roles', 'name')
                    ->preload(),

                SelectFilter::make('student_class')
                    ->label('Filter Kelas / Rombel')
                    ->options(fn (): array => \App\Support\ClassroomOptions::selectOptions()),
            ])
            ->recordActions([
                EditAction::make(),
                PermanentDeleteActionHelper::deleteMenu(
                    DeleteAction::make()
                        ->hidden(fn ($record): bool => (int) $record->id === (int) Auth::id())
                        ->before(function ($record): void {
                            \App\Models\ActivityLog::record(
                                action: 'delete_user_account',
                                description: "Super Admin menghapus akun pengguna {$record->name} ({$record->email}).",
                                reason: 'Penghapusan akun melalui manajemen pengguna',
                                subject: $record,
                                module: 'Pengaturan'
                            );
                        }),
                    entityLabel: 'Akun Pengguna',
                    requirePhrase: true,
                ),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    PermanentDeleteActionHelper::guardPermanentBulkDelete(
                        DeleteBulkAction::make()
                            ->action(function (\Illuminate\Database\Eloquent\Collection $records): void {
                                $records->reject(fn ($record): bool => (int) $record->id === (int) Auth::id())
                                    ->each
                                    ->delete();
                            }),
                        'Akun Pengguna',
                    ),
                ]),
            ]);
    }
}
