<?php

namespace App\Filament\Resources\Books\RelationManagers;

use App\Models\Book;
use App\Models\BookCopy;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\HtmlString;

class CopiesRelationManager extends RelationManager
{
    protected static string $relationship = 'copies';

    protected static ?string $title = 'Eksemplar & Barcode Fisik';

    protected static ?string $modelLabel = 'Eksemplar Buku';

    protected static ?string $pluralModelLabel = 'Eksemplar Buku';

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('copy_number')
                    ->label('Nomor Eksemplar')
                    ->numeric()
                    ->minValue(1)
                    ->required()
                    ->default(function (): int {
                        /** @var Book $book */
                        $book = $this->getOwnerRecord();

                        return ((int) $book->copies()->max('copy_number')) + 1;
                    }),

                TextInput::make('barcode')
                    ->label('Kode Barcode Permanen')
                    ->required()
                    ->maxLength(60)
                    ->unique(table: BookCopy::class, column: 'barcode', ignoreRecord: true)
                    ->default(function (): string {
                        /** @var Book $book */
                        $book = $this->getOwnerRecord();
                        $nextNumber = ((int) $book->copies()->max('copy_number')) + 1;

                        return BookCopy::buildUniqueBarcode($book, $nextNumber);
                    })
                    ->helperText('Barcode ini bersifat permanen dan ditempel pada buku fisik untuk scan peminjaman & pengembalian.'),

                Select::make('status')
                    ->label('Status Eksemplar')
                    ->options(BookCopy::statusOptions())
                    ->default(BookCopy::STATUS_AVAILABLE)
                    ->native(false)
                    ->required(),

                Select::make('condition')
                    ->label('Kondisi Fisik')
                    ->options(BookCopy::conditionOptions())
                    ->default(BookCopy::CONDITION_GOOD)
                    ->native(false)
                    ->required(),

                Textarea::make('notes')
                    ->label('Catatan Eksemplar / Kerusakan')
                    ->rows(2)
                    ->columnSpanFull(),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('barcode')
            ->defaultSort('copy_number')
            ->columns([
                TextColumn::make('copy_number')
                    ->label('Eks #')
                    ->formatStateUsing(fn ($state): string => 'Eks #' . (int) $state)
                    ->badge()
                    ->color('gray')
                    ->sortable(),

                TextColumn::make('barcode')
                    ->label('Barcode Permanen')
                    ->searchable()
                    ->copyable()
                    ->weight('bold')
                    ->fontFamily('mono'),

                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => BookCopy::statusOptions()[$state] ?? ucfirst($state))
                    ->color(fn (string $state): string => BookCopy::statusBadgeColor($state)),

                TextColumn::make('condition')
                    ->label('Kondisi Fisik')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => BookCopy::conditionOptions()[$state] ?? ucfirst($state))
                    ->color(fn (string $state): string => match ($state) {
                        BookCopy::CONDITION_GOOD => 'success',
                        BookCopy::CONDITION_MINOR_DAMAGE => 'warning',
                        BookCopy::CONDITION_HEAVY_DAMAGE, BookCopy::CONDITION_LOST => 'danger',
                        default => 'gray',
                    }),

                TextColumn::make('activeReservation.borrower_name')
                    ->label('Sedang Dipinjam Oleh')
                    ->placeholder('Di Rak Perpustakaan')
                    ->description(fn (BookCopy $record): ?string => $record->activeReservation
                        ? $record->activeReservation->borrower_class . ' · Tiket ' . $record->activeReservation->reservation_code
                        : null),

                TextColumn::make('notes')
                    ->label('Catatan')
                    ->limit(35)
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('Status')
                    ->options(BookCopy::statusOptions()),
                SelectFilter::make('condition')
                    ->label('Kondisi')
                    ->options(BookCopy::conditionOptions()),
            ])
            ->headerActions([
                Action::make('syncCopies')
                    ->label('Sinkronkan Eksemplar Stok')
                    ->icon('heroicon-o-arrow-path')
                    ->color('gray')
                    ->action(function () {
                        /** @var Book $book */
                        $book = $this->getOwnerRecord();
                        $added = $book->syncCopiesToStock();

                        Notification::make()
                            ->title($added > 0 ? "{$added} Eksemplar Baru Dibuat" : 'Seluruh Eksemplar Sudah Sinkron')
                            ->body($added > 0
                                ? "Kode barcode permanen telah dihasilkan otomatis sesuai stok fisik buku."
                                : 'Jumlah kode eksemplar sudah sesuai dengan stok buku saat ini.')
                            ->success()
                            ->send();
                    }),

                Action::make('printAllCopies')
                    ->label('Cetak Semua Barcode Eksemplar')
                    ->icon('heroicon-o-printer')
                    ->color('success')
                    ->url(fn (): string => route('admin.books.barcode-print', [
                        'books' => $this->getOwnerRecord()->id,
                        'copies_mode' => 'stock',
                        'format' => 'both',
                        'copy_number' => 1,
                    ]))
                    ->openUrlInNewTab(),

                CreateAction::make()
                    ->label('Tambah Eksemplar'),
            ])
            ->recordActions([
                Action::make('previewBarcode')
                    ->label('Barcode')
                    ->icon('heroicon-o-qr-code')
                    ->color('info')
                    ->modalHeading(fn (BookCopy $record): string => "Barcode Eksemplar #{$record->copy_number}")
                    ->modalSubmitAction(false)
                    ->modalContent(function (BookCopy $record): HtmlString {
                        $downloadUrl = route('admin.book-copies.barcode-svg', $record);
                        $printUrl = route('admin.books.barcode-print', [
                            'copy_ids' => $record->id,
                            'format' => 'both',
                            'copy_number' => 1,
                        ]);

                        return new HtmlString(
                            '<div style="background:#f8fafc;border:1px solid #cbd5e1;border-radius:12px;padding:16px;text-align:center;">'
                            . '<div style="max-width:340px;margin:0 auto;background:#ffffff;border:1px dashed #64748b;border-radius:8px;padding:12px 14px;">'
                            . '<div style="font-size:11px;font-weight:800;color:#1e293b;margin-bottom:4px;">' . e($record->book?->title ?? 'Buku') . ' · Eks #' . (int) $record->copy_number . '</div>'
                            . '<div style="margin:8px 0;">' . $record->barcode_svg . '</div>'
                            . '<div style="font-size:12px;font-weight:700;color:#0f172a;font-family:monospace;">' . e($record->barcode) . '</div>'
                            . '</div>'
                            . '<div style="display:flex;justify-content:center;gap:8px;margin-top:12px;">'
                            . '<a href="' . $downloadUrl . '" style="padding:7px 12px;border-radius:8px;border:1px solid #cbd5e1;background:#ffffff;color:#0f172a;font-size:12px;font-weight:700;text-decoration:none;">Unduh .SVG</a>'
                            . '<a href="' . $printUrl . '" target="_blank" style="padding:7px 12px;border-radius:8px;background:#1d4ed8;color:#ffffff;font-size:12px;font-weight:700;text-decoration:none;">Cetak Stiker Ini</a>'
                            . '</div>'
                            . '</div>'
                        );
                    }),

                EditAction::make()
                    ->label('Ubah'),

                DeleteAction::make()
                    ->label('Hapus')
                    ->visible(fn (BookCopy $record): bool => $record->status !== BookCopy::STATUS_BORROWED),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('printSelectedCopies')
                        ->label('Cetak Stiker Eksemplar Terpilih')
                        ->icon('heroicon-o-printer')
                        ->color('success')
                        ->action(function (Collection $records) {
                            $copyIds = $records->pluck('id')->filter()->implode(',');

                            return redirect()->away(route('admin.books.barcode-print', [
                                'copy_ids' => $copyIds,
                                'format' => 'both',
                                'copy_number' => 1,
                            ]));
                        }),
                ]),
            ]);
    }
}
