<?php

namespace App\Support;

use App\Models\Book;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\HtmlString;

/**
 * Helper bersama untuk pratinjau, unduh SVG, dan cetak stiker label barcode buku perpustakaan.
 */
class BookBarcodeHelper
{
    public static function makeSingleLabelAction(): Action
    {
        return Action::make('barcodeLabel')
            ->label('Label Barcode')
            ->icon('heroicon-o-qr-code')
            ->color('success')
            ->modalHeading(fn (Book $record): string => 'Label Barcode Buku: ' . $record->title)
            ->modalDescription('Pratinjau stiker barcode siap tempel untuk koleksi buku fisik perpustakaan.')
            ->modalWidth('lg')
            ->modalContent(function (Book $record): HtmlString {
                $title = e($record->title);
                $author = e($record->author ?: 'Tim Perpustakaan');
                $category = e($record->category_label);
                $code = e($record->barcode_code);
                $stock = max(0, (int) $record->physical_stock);
                $downloadUrl = route('admin.books.barcode-svg', $record);

                return new HtmlString(
                    '<div style="background:#f8fafc;border:1px solid #cbd5e1;border-radius:12px;padding:16px;">'
                    . '<div style="max-width:340px;margin:0 auto;background:#ffffff;border:1px dashed #64748b;border-radius:8px;padding:12px 14px;text-align:center;">'
                    . '<div style="display:flex;justify-content:space-between;align-items:center;border-bottom:1px solid #e2e8f0;padding-bottom:6px;margin-bottom:8px;font-size:10px;font-weight:800;color:#1e293b;text-transform:uppercase;">'
                    . '<span>Perpus SMPN 4 Cepu</span>'
                    . '<span style="background:#e2e8f0;padding:2px 8px;border-radius:999px;">' . $category . '</span>'
                    . '</div>'
                    . '<div style="font-size:13px;font-weight:800;color:#0f172a;margin-bottom:2px;">' . $title . '</div>'
                    . '<div style="font-size:11px;color:#475569;margin-bottom:10px;">' . $author . ' · Stok: ' . $stock . ' Eks</div>'
                    . '<div style="margin:6px 0;">' . $record->barcode_svg . '</div>'
                    . '<div style="margin-top:8px;font-size:11px;color:#334155;">Kode: <strong>' . $code . '</strong></div>'
                    . '</div>'
                    . '<div style="text-align:center;margin-top:12px;">'
                    . '<a href="' . $downloadUrl . '" style="display:inline-block;padding:6px 12px;border-radius:8px;border:1px solid #cbd5e1;background:#ffffff;color:#0f172a;font-size:12px;font-weight:700;text-decoration:none;">Unduh File Barcode (.SVG)</a>'
                    . '</div>'
                    . '</div>'
                );
            })
            ->schema([
                TextInput::make('copies')
                    ->label('Jumlah Stiker yang Dicetak')
                    ->numeric()
                    ->minValue(1)
                    ->maxValue(100)
                    ->default(fn (Book $record): int => max(1, min(100, (int) $record->physical_stock)))
                    ->required()
                    ->helperText('Otomatis mengikuti stok fisik buku, atau ubah sesuai jumlah eksemplar yang ingin ditempel.'),

                Select::make('format')
                    ->label('Format Label')
                    ->options([
                        'barcode' => 'Barcode Batang (Code 128)',
                        'both' => 'Barcode Batang + QR Code Halaman Buku',
                    ])
                    ->default('barcode')
                    ->native(false)
                    ->required(),

                Toggle::make('copy_number')
                    ->label('Tampilkan Nomor Eksemplar (Eks #1, #2, ...)')
                    ->default(true),
            ])
            ->modalSubmitActionLabel('Buka Halaman Cetak Stiker')
            ->action(function (Book $record, array $data) {
                $url = route('admin.books.barcode-print', [
                    'books' => $record->id,
                    'copies_mode' => 'custom',
                    'copies' => max(1, min(100, (int) ($data['copies'] ?? 1))),
                    'format' => $data['format'] ?? 'barcode',
                    'copy_number' => ! empty($data['copy_number']) ? 1 : 0,
                ]);

                return redirect()->away($url);
            });
    }

    public static function makeBulkPrintAction(): BulkAction
    {
        return BulkAction::make('printBarcodes')
            ->label('Cetak Label Barcode Terpilih')
            ->icon('heroicon-o-printer')
            ->color('success')
            ->modalHeading('Cetak Massal Label Barcode Buku')
            ->modalDescription('Hasilkan lembar stiker A4 siap cetak & tempel untuk seluruh judul buku yang dipilih.')
            ->schema([
                Select::make('copies_mode')
                    ->label('Jumlah Stiker Per Judul Buku')
                    ->options([
                        'one' => '1 Stiker per Judul Buku',
                        'stock' => 'Sesuai Jumlah Stok Fisik Buku',
                        'custom' => 'Jumlah Kustom Sama Rata',
                    ])
                    ->default('stock')
                    ->native(false)
                    ->live()
                    ->required(),

                TextInput::make('copies')
                    ->label('Jumlah Stiker per Buku (Kustom)')
                    ->numeric()
                    ->minValue(1)
                    ->maxValue(50)
                    ->default(1)
                    ->visible(fn ($get): bool => $get('copies_mode') === 'custom'),

                Select::make('format')
                    ->label('Format Label')
                    ->options([
                        'barcode' => 'Barcode Batang (Code 128)',
                        'both' => 'Barcode Batang + QR Code Halaman Buku',
                    ])
                    ->default('barcode')
                    ->native(false)
                    ->required(),

                Toggle::make('copy_number')
                    ->label('Tampilkan Nomor Eksemplar (Eks #1, #2, ...)')
                    ->default(true),
            ])
            ->modalSubmitActionLabel('Buka Halaman Cetak Stiker')
            ->action(function (Collection $records, array $data) {
                $ids = $records->pluck('id')->filter()->implode(',');

                $url = route('admin.books.barcode-print', [
                    'books' => $ids,
                    'copies_mode' => $data['copies_mode'] ?? 'stock',
                    'copies' => max(1, min(50, (int) ($data['copies'] ?? 1))),
                    'format' => $data['format'] ?? 'barcode',
                    'copy_number' => ! empty($data['copy_number']) ? 1 : 0,
                ]);

                return redirect()->away($url);
            });
    }
}
