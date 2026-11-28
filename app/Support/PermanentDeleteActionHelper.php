<?php

namespace App\Support;

use App\Models\User;
use Filament\Actions\ActionGroup;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Forms\Components\TextInput;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * Pengaman aksi "Hapus Permanen" agar tidak mudah terpicu secara tidak sengaja.
 */
class PermanentDeleteActionHelper
{
    public const CONFIRMATION_PHRASE = 'HAPUS PERMANEN';

    public static function isSuperAdmin(): bool
    {
        /** @var User|null $user */
        $user = Auth::user();

        return $user instanceof User && $user->hasRole('super_admin');
    }

    /**
     * Bungkus aksi Hapus Permanen pada baris tabel di dalam menu titik tiga vertikal (⋮).
     */
    public static function tableAction(string $entityLabel = 'Data'): ActionGroup
    {
        return ActionGroup::make([
            self::makeForceDeleteAction($entityLabel),
        ])
            ->icon('heroicon-m-ellipsis-vertical')
            ->color('gray')
            ->tooltip('Opsi lainnya (Hapus Permanen)')
            ->iconButton();
    }

    /**
     * Aksi Hapus Permanen pada header halaman EditRecord.
     */
    public static function pageAction(string $entityLabel = 'Data'): ForceDeleteAction
    {
        return self::makeForceDeleteAction($entityLabel);
    }

    /**
     * Aksi Hapus Permanen massal pada toolbar tabel.
     */
    public static function bulkAction(string $entityLabel = 'Data'): ForceDeleteBulkAction
    {
        return ForceDeleteBulkAction::make()
            ->label('Hapus Permanen Terpilih')
            ->visible(fn (): bool => self::isSuperAdmin())
            ->modalHeading("Hapus Permanen Banyak {$entityLabel}?")
            ->modalDescription("Tindakan ini TIDAK DAPAT DIBATALKAN. Seluruh {$entityLabel} terpilih beserta berkas lampiran terkait akan dihapus selamanya dari server.")
            ->modalWidth('md')
            ->modalSubmitActionLabel('Ya, Hapus Permanen Semua')
            ->schema(self::confirmationSchema());
    }

    private static function makeForceDeleteAction(string $entityLabel): ForceDeleteAction
    {
        return ForceDeleteAction::make()
            ->label('Hapus Permanen')
            ->visible(function (?Model $record): bool {
                if (! self::isSuperAdmin() || $record === null || ! method_exists($record, 'trashed')) {
                    return false;
                }

                return (bool) $record->trashed();
            })
            ->modalHeading("Hapus Permanen {$entityLabel}?")
            ->modalDescription("Tindakan ini TIDAK DAPAT DIBATALKAN. {$entityLabel} dan seluruh berkas lampiran terkait akan dihapus selamanya dan tidak dapat dipulihkan.")
            ->modalWidth('md')
            ->modalSubmitActionLabel('Ya, Hapus Permanen')
            ->schema(self::confirmationSchema());
    }

    /**
     * @return array<int, TextInput>
     */
    private static function confirmationSchema(): array
    {
        return [
            TextInput::make('confirmation_phrase')
                ->label('Ketik "' . self::CONFIRMATION_PHRASE . '" untuk konfirmasi')
                ->placeholder(self::CONFIRMATION_PHRASE)
                ->helperText('Ketik persis dengan huruf kapital agar penghapusan permanen dapat diproses.')
                ->required()
                ->autocomplete(false)
                ->rule('in:' . self::CONFIRMATION_PHRASE)
                ->validationMessages([
                    'required' => 'Kalimat konfirmasi wajib diisi terlebih dahulu.',
                    'in' => 'Ketik persis "' . self::CONFIRMATION_PHRASE . '" (huruf kapital) untuk melanjutkan.',
                ]),
        ];
    }
}
