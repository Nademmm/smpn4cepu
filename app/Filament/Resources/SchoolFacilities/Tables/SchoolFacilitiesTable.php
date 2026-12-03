<?php

namespace App\Filament\Resources\SchoolFacilities\Tables;

use App\Support\PermanentDeleteActionHelper;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class SchoolFacilitiesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                ImageColumn::make('photo_path')
                    ->label('Foto Sarana')
                    ->getStateUsing(fn ($record) => $record->photo_url),
                TextColumn::make('name')
                    ->label('Nama Fasilitas')
                    ->searchable()
                    ->sortable()
                    ->weight('bold'),
                TextColumn::make('description')
                    ->label('Deskripsi')
                    ->limit(60)
                    ->wrap(),
                TextColumn::make('display_order')
                    ->label('Urutan')
                    ->numeric()
                    ->sortable(),
            ])
            ->defaultSort('display_order', 'asc')
            ->reorderable('display_order')
            ->afterReordering(function (): void {
                \Illuminate\Support\Facades\Cache::forget('public_home_data_v1');
                \Illuminate\Support\Facades\Cache::forget('public_facilities_v1');
            })
            ->filters([
                //
            ])
            ->recordActions([
                EditAction::make(),
                PermanentDeleteActionHelper::deleteMenu(DeleteAction::make()),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}

