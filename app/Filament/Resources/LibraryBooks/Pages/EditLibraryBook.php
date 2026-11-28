<?php

namespace App\Filament\Resources\LibraryBooks\Pages;

use App\Filament\Resources\LibraryBooks\LibraryBookResource;
use App\Support\PermanentDeleteActionHelper;
use Filament\Actions\DeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Resources\Pages\EditRecord;

class EditLibraryBook extends EditRecord
{
    protected static string $resource = LibraryBookResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
            PermanentDeleteActionHelper::pageAction('Koleksi Buku'),
            RestoreAction::make(),
        ];
    }
}
