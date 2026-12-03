<?php

namespace App\Models;

use App\Observers\AuditActivityObserver;
use App\Services\BarcodeService;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Representasi fisik per eksemplar buku perpustakaan.
 * Setiap eksemplar memiliki barcode permanen unik yang ditempel di buku fisik.
 */
class BookCopy extends Model
{
    use HasFactory;

    public const STATUS_AVAILABLE = 'tersedia';
    public const STATUS_BORROWED = 'dipinjam';
    public const STATUS_DAMAGED = 'rusak';
    public const STATUS_LOST = 'hilang';

    public const CONDITION_GOOD = 'baik';
    public const CONDITION_MINOR_DAMAGE = 'rusak_ringan';
    public const CONDITION_HEAVY_DAMAGE = 'rusak_berat';
    public const CONDITION_LOST = 'hilang';

    public static int $stockSyncMuteDepth = 0;

    protected $fillable = [
        'book_id',
        'copy_number',
        'barcode',
        'status',
        'condition',
        'notes',
    ];

    /**
     * Jalankan mutasi eksemplar tanpa memicu penghitungan ulang stok berulang.
     *
     * @template TReturn
     *
     * @param  callable(): TReturn  $callback
     * @return TReturn
     */
    public static function withoutStockSync(callable $callback): mixed
    {
        static::$stockSyncMuteDepth++;

        try {
            return $callback();
        } finally {
            static::$stockSyncMuteDepth = max(0, static::$stockSyncMuteDepth - 1);
        }
    }

    protected $casts = [
        'book_id' => 'integer',
        'copy_number' => 'integer',
    ];

    public static function statusOptions(): array
    {
        return [
            self::STATUS_AVAILABLE => 'Tersedia',
            self::STATUS_BORROWED => 'Dipinjam',
            self::STATUS_DAMAGED => 'Rusak',
            self::STATUS_LOST => 'Hilang',
        ];
    }

    public static function conditionOptions(): array
    {
        return [
            self::CONDITION_GOOD => 'Baik',
            self::CONDITION_MINOR_DAMAGE => 'Rusak Ringan (Bisa Dipinjam)',
            self::CONDITION_HEAVY_DAMAGE => 'Rusak Berat (Tarik dari Sirkulasi)',
            self::CONDITION_LOST => 'Hilang',
        ];
    }

    public static function statusBadgeColor(string $status): string
    {
        return match ($status) {
            self::STATUS_AVAILABLE => 'success',
            self::STATUS_BORROWED => 'info',
            self::STATUS_DAMAGED => 'warning',
            self::STATUS_LOST => 'danger',
            default => 'gray',
        };
    }

    public function getStatusLabelAttribute(): string
    {
        return self::statusOptions()[$this->status] ?? ucfirst((string) $this->status);
    }

    public function getConditionLabelAttribute(): string
    {
        return self::conditionOptions()[$this->condition] ?? ucfirst((string) $this->condition);
    }

    public function getBarcodeSvgAttribute(): string
    {
        return BarcodeService::generateCode128Svg((string) $this->barcode);
    }

    public function getBarcodeQrSvgAttribute(): string
    {
        return BarcodeService::generateQrCodeSvg((string) $this->barcode, 140);
    }

    public function book(): BelongsTo
    {
        return $this->belongsTo(Book::class);
    }

    public function reservations(): HasMany
    {
        return $this->hasMany(BookReservation::class, 'book_copy_id');
    }

    public function activeReservation(): HasOne
    {
        return $this->hasOne(BookReservation::class, 'book_copy_id')
            ->where('status', BookReservation::STATUS_BORROWED);
    }

    /**
     * Hasilkan barcode unik permanen untuk nomor eksemplar tertentu.
     */
    public static function buildUniqueBarcode(Book $book, int $copyNumber): string
    {
        $prefix = trim((string) $book->barcode_code);
        if ($prefix === '') {
            $prefix = sprintf('SMP4-BK-%04d', $book->id);
        }

        $prefix = substr($prefix, 0, 48);
        $candidate = sprintf('%s-%02d', $prefix, $copyNumber);

        // Pastikan unik secara global meskipun ada dua judul memakai ISBN sama atau edit manual.
        if (static::where('barcode', $candidate)->where('book_id', '!=', $book->id)->exists()) {
            $candidate = sprintf('%s-B%d-%02d', substr($prefix, 0, 40), $book->id, $copyNumber);
        }

        $salt = 1;
        while (static::where('barcode', $candidate)->exists()) {
            $candidate = sprintf('%s-B%d-%02d-%d', substr($prefix, 0, 36), $book->id, $copyNumber, $salt);
            $salt++;
        }

        return $candidate;
    }

    /**
     * Sinkronkan ulang stok tersedia buku induk berdasarkan jumlah eksemplar tersedia dikurangi tiket menunggu.
     */
    public function syncParentStock(bool $allowZeroWhenNoCopies = false, ?int $previousBookId = null): void
    {
        $book = $this->book()->first();
        if ($book) {
            $book->recalculateStockFromCopies($allowZeroWhenNoCopies);
        }

        if ($previousBookId && $previousBookId !== (int) $this->book_id) {
            $previousBook = Book::find($previousBookId);
            if ($previousBook) {
                $previousBook->recalculateStockFromCopies(true);
            }
        }
    }

    protected static function booted(): void
    {
        static::saved(function (BookCopy $copy) {
            if (static::$stockSyncMuteDepth > 0) {
                return;
            }

            if ($copy->wasRecentlyCreated || $copy->wasChanged(['status', 'book_id'])) {
                $previousBookId = $copy->wasChanged('book_id') ? (int) $copy->getOriginal('book_id') : null;
                AuditActivityObserver::withoutAudit(function () use ($copy, $previousBookId) {
                    $copy->syncParentStock(false, $previousBookId);
                });
            }
        });

        static::deleted(function (BookCopy $copy) {
            if (static::$stockSyncMuteDepth > 0) {
                return;
            }

            AuditActivityObserver::withoutAudit(function () use ($copy) {
                $copy->syncParentStock(true);
            });
        });
    }
}
