<?php

namespace App\Support;

use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Forms\Components\TextInput;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * Pengaman aksi hapus & aksi berisiko di seluruh tabel admin Filament:
 * - Membungkus aksi destruktif / sekunder di dalam menu titik tiga vertikal (⋮).
 * - Mewajibkan ketik frasa konfirmasi pada aksi hapus permanen data krusial.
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
     * Bungkus satu atau beberapa aksi sekunder/berisiko ke dalam ikon titik tiga vertikal (⋮).
     *
     * @param  array<int, Action|ActionGroup>  $actions
     */
    public static function moreMenu(array $actions, string $tooltip = 'Opsi lainnya'): ActionGroup
    {
        return ActionGroup::make($actions)
            ->icon('heroicon-m-ellipsis-vertical')
            ->color('gray')
            ->tooltip($tooltip)
            ->iconButton();
    }

    /**
     * Menu titik tiga (⋮) khusus tabel dengan SoftDelete:
     * memuat Hapus (pindah ke Tong Sampah) dan Hapus Permanen (wajib ketik frasa, khusus data terhapus & Super Admin).
     */
    public static function softDeleteMenu(DeleteAction $deleteAction, string $entityLabel = 'Data'): ActionGroup
    {
        return self::moreMenu([
            $deleteAction,
            self::makeForceDeleteAction($entityLabel),
        ]);
    }

    /**
     * Menu titik tiga (⋮) untuk tabel non-SoftDelete (hanya berisi aksi Hapus).
     */
    public static function deleteMenu(
        ?DeleteAction $deleteAction = null,
        string $entityLabel = 'Data',
        bool $requirePhrase = false,
        ?string $modalHeading = null,
        ?string $modalDescription = null,
        string $submitLabel = 'Ya, Hapus Permanen',
    ): ActionGroup {
        $action = $deleteAction ?? DeleteAction::make();

        if ($requirePhrase) {
            $action = self::guardPermanentDelete(
                action: $action,
                entityLabel: $entityLabel,
                modalHeading: $modalHeading,
                modalDescription: $modalDescription,
                submitLabel: $submitLabel,
            );
        }

        return self::moreMenu([$action]);
    }

    /**
     * Pasang pengaman ketik frasa konfirmasi pada DeleteAction data krusial (non-SoftDelete).
     */
    public static function guardPermanentDelete(
        DeleteAction $action,
        string $entityLabel = 'Data',
        ?string $modalHeading = null,
        ?string $modalDescription = null,
        string $submitLabel = 'Ya, Hapus Permanen',
    ): DeleteAction {
        return $action
            ->modalHeading($modalHeading ?? "Hapus Permanen {$entityLabel}?")
            ->modalDescription($modalDescription ?? "Tindakan ini TIDAK DAPAT DIBATALKAN. {$entityLabel} ini akan dihapus selamanya dari sistem.")
            ->modalWidth('md')
            ->modalSubmitActionLabel($submitLabel)
            ->schema(self::confirmationSchema());
    }

    /**
     * Pasang pengaman ketik frasa konfirmasi pada DeleteBulkAction data krusial (non-SoftDelete).
     */
    public static function guardPermanentBulkDelete(
        DeleteBulkAction $action,
        string $entityLabel = 'Data',
        ?string $modalHeading = null,
        ?string $modalDescription = null,
        string $submitLabel = 'Ya, Hapus Permanen Semua',
    ): DeleteBulkAction {
        return $action
            ->modalHeading($modalHeading ?? "Hapus Permanen Banyak {$entityLabel}?")
            ->modalDescription($modalDescription ?? "Tindakan ini TIDAK DAPAT DIBATALKAN. Seluruh {$entityLabel} terpilih akan dihapus selamanya dari sistem.")
            ->modalWidth('md')
            ->modalSubmitActionLabel($submitLabel)
            ->schema(self::confirmationSchema());
    }

    /**
     * Bungkus aksi Hapus Permanen pada baris tabel di dalam menu titik tiga vertikal (⋮).
     */
    public static function tableAction(string $entityLabel = 'Data'): ActionGroup
    {
        return self::moreMenu([
            self::makeForceDeleteAction($entityLabel),
        ], 'Opsi lainnya (Hapus Permanen)');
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
