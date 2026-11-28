<?php

namespace App\Filament\Resources\Books\Pages;

use App\Filament\Resources\Books\BookResource;
use App\Support\BookBarcodeHelper;
use App\Support\PermanentDeleteActionHelper;
use Filament\Actions\DeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Resources\Pages\EditRecord;

class EditBook extends EditRecord
{
    protected static string $resource = BookResource::class;

    protected function getHeaderActions(): array
    {
        return [
            BookBarcodeHelper::makeSingleLabelAction(),
            DeleteAction::make(),
            PermanentDeleteActionHelper::pageAction('Data Buku'),
            RestoreAction::make(),
        ];
    }
}

