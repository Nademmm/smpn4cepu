<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use App\Models\ActivityLog;
use App\Models\User;
use App\Support\PermanentDeleteActionHelper;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

/**
 * @property User $record
 */
class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    protected function getHeaderActions(): array
    {
        return [
            PermanentDeleteActionHelper::guardPermanentDelete(
                DeleteAction::make(),
                'Akun Pengguna',
            ),
        ];
    }

    protected function afterSave(): void
    {
        // Bila ada kolom atribut User yang berubah, AuditActivityObserver sudah mencatat diff lengkapnya.
        // Catat khusus ketika hanya relasi peran (roles) yang diperbarui.
        if ($this->record->wasChanged()) {
            return;
        }

        $roles = $this->record->roles()->pluck('name')->implode(', ') ?: '-';

        ActivityLog::record(
            action: 'update_user_account',
            description: "Super Admin memperbarui peran akun {$this->record->name} (Peran: {$roles}).",
            reason: 'Pembaruan hak akses peran pengguna',
            subject: $this->record,
            properties: [
                'email' => $this->record->email,
                'roles' => $roles,
            ],
            module: 'Keamanan & Akun'
        );
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
