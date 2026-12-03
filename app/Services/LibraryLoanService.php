<?php

namespace App\Services;

use App\Models\Book;
use App\Models\BookCopy;
use App\Models\BookReservation;
use Carbon\Carbon;
use DomainException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Satu-satunya pintu untuk seluruh perubahan status sirkulasi buku fisik.
 *
 * Model stok: Book.physical_stock = eksemplar yang masih bisa dipesan.
 *  - Tiket dibuat (menunggu): stok -1 (eksemplar ditahan, mencegah pemesanan ganda)
 *  - Tiket batal / kadaluarsa / buku kembali: stok +1
 *  - Serah terima (menunggu -> diambil): stok tetap (sudah ditahan)
 * Semua mutasi berjalan di dalam transaksi dengan row lock agar aman dari balapan data.
 */
class LibraryLoanService
{
    public const LOAN_DAYS = 7;
    public const MAX_ACTIVE_LOANS = 3;
    public const MAX_RENEWALS = 1;
    public const MAX_ADVANCE_DAYS = 7;
    /** Tiket tetap valid sampai N hari setelah tanggal rencana ambil. */
    public const PICKUP_GRACE_DAYS = 2;

    /**
     * Buat tiket reservasi dan tahan 1 eksemplar.
     *
     * @throws DomainException jika tidak memenuhi aturan peminjaman
     */
    public function reserve(
        int $bookId,
        string $name,
        string $class,
        ?string $nisn,
        string $pickupDate,
        ?string $notes = null,
        ?int $userId = null,
    ): BookReservation {
        $name = trim($name);
        $class = trim($class);
        $nisn = $nisn !== null && trim($nisn) !== '' ? trim($nisn) : null;
        $pickup = Carbon::parse($pickupDate)->startOfDay();

        if ($pickup->lt(Carbon::today())) {
            throw new DomainException('Tanggal pengambilan tidak boleh lewat dari hari ini.');
        }
        if ($pickup->gt(Carbon::today()->addDays(self::MAX_ADVANCE_DAYS))) {
            throw new DomainException('Tanggal pengambilan maksimal ' . self::MAX_ADVANCE_DAYS . ' hari dari sekarang.');
        }
        if ($pickup->isWeekend()) {
            throw new DomainException('Perpustakaan tutup pada hari Sabtu dan Minggu. Pilih hari Senin sampai Jumat.');
        }

        return DB::transaction(function () use ($bookId, $name, $class, $nisn, $pickup, $notes, $userId) {
            /** @var Book|null $book */
            $book = Book::active()->lockForUpdate()->find($bookId);
            if (! $book) {
                throw new DomainException('Buku tidak ditemukan di katalog perpustakaan.');
            }

            // Lepaskan eksemplar dari tiket basi milik buku ini sebelum menghitung stok.
            $this->expireStale($book->id);
            $book->refresh();

            if ((int) $book->physical_stock <= 0) {
                throw new DomainException('Mohon maaf, seluruh eksemplar buku fisik ini sedang dipinjam atau sudah dipesan.');
            }

            $borrowerQuery = fn ($q) => $q->where(function ($sub) use ($userId, $nisn, $name, $class) {
                if ($userId) {
                    $sub->where('user_id', $userId);
                }
                if ($nisn) {
                    $sub->orWhere('borrower_nisn', $nisn);
                }
                if (! $userId && ! $nisn) {
                    $sub->where('borrower_name', $name)->where('borrower_class', $class);
                }
            });

            $active = BookReservation::holdingStock()->where($borrowerQuery)->get();

            if ($active->contains('book_id', $book->id)) {
                throw new DomainException('Anda sudah memiliki tiket aktif untuk buku ini. Selesaikan peminjaman sebelumnya di perpustakaan.');
            }
            if ($active->contains(fn (BookReservation $r) => $r->is_overdue)) {
                throw new DomainException('Anda masih memiliki buku yang terlambat dikembalikan. Kembalikan terlebih dahulu ke perpustakaan.');
            }
            if ($active->count() >= self::MAX_ACTIVE_LOANS) {
                throw new DomainException('Batas peminjaman aktif adalah ' . self::MAX_ACTIVE_LOANS . ' buku sekaligus.');
            }

            $book->decrement('physical_stock');
            $this->flushLibraryStatsCache();

            return BookReservation::create([
                'book_id' => $book->id,
                'user_id' => $userId,
                'reservation_code' => $this->generateCode(),
                'borrower_nisn' => $nisn,
                'borrower_name' => $name,
                'borrower_class' => $class,
                'pickup_date' => $pickup->toDateString(),
                'due_date' => $pickup->copy()->addDays(self::LOAN_DAYS)->toDateString(),
                'status' => BookReservation::STATUS_PENDING,
                'notes' => $notes ? trim($notes) : null,
            ]);
        });
    }

    /**
     * Dapatkan histori seluruh riwayat peminjaman buku per akun siswa atau nomor NISN.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, BookReservation>
     */
    public function getBorrowerHistory(?int $userId = null, ?string $nisn = null)
    {
        if (! $userId && ! $nisn) {
            return collect();
        }

        return BookReservation::with('book')
            ->where(function ($q) use ($userId, $nisn) {
                if ($userId) {
                    $q->where('user_id', $userId);
                }
                if ($nisn) {
                    $q->orWhere('borrower_nisn', $nisn);
                }
            })
            ->orderByDesc('created_at')
            ->get();
    }

    /**
     * Cari tiket dari hasil scan QR atau ketik manual.
     * Toleran terhadap spasi, URL lengkap, huruf kecil, asteris, dan akhiran kode saja.
     */
    public function findByCode(?string $raw, ?string $preferredStatus = null): ?BookReservation
    {
        $raw = trim((string) $raw);
        if ($raw === '') {
            return null;
        }

        // 1. Ekstrak pola kanonik LIB-YYYY-XXXXX dari string apa pun (URL, teks, JSON)
        if (preg_match('/LIB-\d{4}-[A-Z0-9]{4,6}/i', $raw, $matches)) {
            $cleanCode = strtoupper($matches[0]);
            $ticket = BookReservation::with(['book', 'bookCopy'])->where('reservation_code', $cleanCode)->first();
            if ($ticket) {
                return $ticket;
            }
        }

        // 2. Jika kode berupa pembersihan alphanumeric standar
        $clean = strtoupper(preg_replace('/[^A-Za-z0-9\-]/', '', $raw));
        if ($clean !== '') {
            $ticket = BookReservation::with(['book', 'bookCopy'])->where('reservation_code', $clean)->first();
            if ($ticket) {
                return $ticket;
            }
        }

        // 3. Pencarian toleran jika yang diketik hanya akhiran suffix 4 sampai 6 karakter
        $suffix = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $raw));
        if (strlen($suffix) >= 4 && strlen($suffix) <= 6) {
            $ticket = BookReservation::with(['book', 'bookCopy'])
                ->where('reservation_code', 'like', "%-{$suffix}")
                ->latest()
                ->first();
            if ($ticket) {
                return $ticket;
            }
        }

        // 4. Pencarian toleran dengan nomor NISN siswa jika menunjukkan kartu pelajar
        if (preg_match('/^\d{6,16}$/', $suffix)) {
            if ($preferredStatus !== null) {
                $preferredTicket = BookReservation::with(['book', 'bookCopy'])
                    ->where('borrower_nisn', $suffix)
                    ->where('status', $preferredStatus)
                    ->latest()
                    ->first();
                if ($preferredTicket) {
                    return $preferredTicket;
                }
            }

            $ticket = BookReservation::with(['book', 'bookCopy'])
                ->where('borrower_nisn', $suffix)
                ->whereIn('status', [BookReservation::STATUS_PENDING, BookReservation::STATUS_BORROWED])
                ->latest()
                ->first();
            if ($ticket) {
                return $ticket;
            }
        }

        // 5. Pencarian berdasarkan barcode permanen eksemplar buku fisik (umumnya saat pengembalian)
        $loanByCopy = $this->findActiveLoanByBookBarcode($raw);
        if ($loanByCopy) {
            return $loanByCopy;
        }

        return null;
    }

    /**
     * Cari eksemplar buku fisik berdasarkan kode barcode permanennya.
     */
    public function findCopyByBarcode(?string $raw): ?BookCopy
    {
        $clean = strtoupper(trim((string) $raw));
        if ($clean === '') {
            return null;
        }

        $copy = BookCopy::with('book')
            ->whereRaw('UPPER(barcode) = ?', [$clean])
            ->first();

        if ($copy) {
            return $copy;
        }

        $sanitized = strtoupper(preg_replace('/[^A-Za-z0-9\-]/', '', $clean));
        if ($sanitized !== '' && $sanitized !== $clean) {
            return BookCopy::with('book')
                ->whereRaw('UPPER(barcode) = ?', [$sanitized])
                ->first();
        }

        return null;
    }

    /**
     * Cari transaksi pinjaman aktif (Sedang Dipinjam) dari barcode buku fisik yang diserahkan siswa.
     */
    public function findActiveLoanByBookBarcode(?string $raw): ?BookReservation
    {
        $copy = $this->findCopyByBarcode($raw);
        if (! $copy) {
            return null;
        }

        return BookReservation::with(['book', 'bookCopy'])
            ->where('book_copy_id', $copy->id)
            ->where('status', BookReservation::STATUS_BORROWED)
            ->latest()
            ->first();
    }

    /**
     * Serah terima buku ke siswa (menunggu -> diambil).
     * Bila barcode eksemplar fisik disediakan, validasi kecocokan judul & cegah peminjaman ganda.
     */
    public function handOver(BookReservation $reservation, ?int $staffId = null, ?string $bookBarcode = null): BookReservation
    {
        // Kadaluarsa diproses di luar transaksi serah terima agar pelepasan stok tidak ikut di-rollback.
        $fresh = BookReservation::find($reservation->id);
        if ($fresh && $fresh->is_pickup_expired) {
            $this->expireStale($fresh->book_id);
            throw new DomainException('Batas pengambilan tiket sudah lewat. Tiket otomatis kadaluarsa dan stok dilepas. Siswa perlu membuat tiket baru.');
        }

        $cleanBarcode = $bookBarcode !== null ? trim($bookBarcode) : null;
        $cleanBarcode = $cleanBarcode === '' ? null : $cleanBarcode;

        return DB::transaction(function () use ($reservation, $staffId, $cleanBarcode) {
            $r = $this->lock($reservation);

            if ($r->status !== BookReservation::STATUS_PENDING) {
                throw new DomainException("Tiket berstatus \"{$r->status_label}\" dan tidak dapat diserahterimakan.");
            }

            /** @var BookCopy|null $chosenCopy */
            $chosenCopy = null;

            if ($cleanBarcode !== null) {
                $chosenCopy = BookCopy::lockForUpdate()
                    ->whereRaw('UPPER(barcode) = ?', [strtoupper($cleanBarcode)])
                    ->first();

                if (! $chosenCopy) {
                    throw new DomainException("Barcode buku fisik \"{$cleanBarcode}\" tidak ditemukan di inventaris perpustakaan.");
                }

                if ((int) $chosenCopy->book_id !== (int) $r->book_id) {
                    $bookTitle = $r->book?->title ?? 'Buku Reservasi';
                    throw new DomainException("Barcode buku \"{$chosenCopy->barcode}\" tidak cocok dengan buku pada tiket reservasi (\"{$bookTitle}\").");
                }

                $alreadyBorrowedOnAnotherTicket = BookReservation::where('book_copy_id', $chosenCopy->id)
                    ->where('status', BookReservation::STATUS_BORROWED)
                    ->where('id', '!=', $r->id)
                    ->exists();

                if ($chosenCopy->status === BookCopy::STATUS_BORROWED || $alreadyBorrowedOnAnotherTicket) {
                    throw new DomainException("Eksemplar dengan barcode \"{$chosenCopy->barcode}\" sedang dipinjam pada transaksi aktif lain dan tidak dapat dipinjamkan ganda.");
                }

                if (in_array($chosenCopy->status, [BookCopy::STATUS_DAMAGED, BookCopy::STATUS_LOST], true)) {
                    throw new DomainException("Eksemplar \"{$chosenCopy->barcode}\" berstatus {$chosenCopy->status_label} dan tidak dapat dipinjamkan.");
                }
            } else {
                $chosenCopy = BookCopy::lockForUpdate()
                    ->where('book_id', $r->book_id)
                    ->where('status', BookCopy::STATUS_AVAILABLE)
                    ->orderBy('copy_number')
                    ->first();

                if (! $chosenCopy && BookCopy::where('book_id', $r->book_id)->exists()) {
                    throw new DomainException('Tidak ada eksemplar fisik buku berstatus Tersedia untuk diserahterimakan.');
                }
            }

            if ($chosenCopy) {
                BookCopy::withoutStockSync(function () use ($chosenCopy) {
                    $chosenCopy->update(['status' => BookCopy::STATUS_BORROWED]);
                });
            }

            $r->update([
                'book_copy_id' => $chosenCopy?->id,
                'status' => BookReservation::STATUS_BORROWED,
                'borrowed_at' => now(),
                'due_date' => Carbon::today()->addDays(self::LOAN_DAYS)->toDateString(),
                'handed_over_by' => $staffId,
            ]);

            return $r;
        });
    }

    /**
     * Terima pengembalian (diambil -> selesai), perbarui status kondisi eksemplar, dan kembalikan stok jika layak edar.
     */
    public function receiveReturn(
        BookReservation $reservation,
        ?int $staffId = null,
        ?string $conditionNote = null,
        string $condition = BookCopy::CONDITION_GOOD,
    ): BookReservation {
        $condition = array_key_exists($condition, BookCopy::conditionOptions())
            ? $condition
            : throw new DomainException("Kondisi pengembalian \"{$condition}\" tidak dikenal.");

        return DB::transaction(function () use ($reservation, $staffId, $conditionNote, $condition) {
            $r = $this->lock($reservation);

            if ($r->status !== BookReservation::STATUS_BORROWED) {
                throw new DomainException("Tiket berstatus \"{$r->status_label}\", bukan buku yang sedang dipinjam.");
            }

            $restoreStock = ! in_array($condition, [BookCopy::CONDITION_HEAVY_DAMAGE, BookCopy::CONDITION_LOST], true);

            if ($r->book_copy_id) {
                /** @var BookCopy|null $copy */
                $copy = BookCopy::lockForUpdate()->find($r->book_copy_id);
                if ($copy) {
                    if ($copy->status === BookCopy::STATUS_AVAILABLE) {
                        // Eksemplar sudah dikembalikan ke status Tersedia secara manual sebelumnya, hindari penambahan stok ganda.
                        $restoreStock = false;
                    }

                    $newCopyStatus = match ($condition) {
                        BookCopy::CONDITION_HEAVY_DAMAGE => BookCopy::STATUS_DAMAGED,
                        BookCopy::CONDITION_LOST => BookCopy::STATUS_LOST,
                        default => BookCopy::STATUS_AVAILABLE,
                    };

                    BookCopy::withoutStockSync(function () use ($copy, $newCopyStatus, $condition, $conditionNote) {
                        $copy->update([
                            'status' => $newCopyStatus,
                            'condition' => $condition,
                            'notes' => $conditionNote
                                ? trim(($copy->notes ? $copy->notes . "\n" : '') . $conditionNote)
                                : $copy->notes,
                        ]);
                    });
                }
            }

            $r->returned_to_by = $staffId;
            $r->return_condition = $condition;
            $conditionLabel = BookCopy::conditionOptions()[$condition] ?? $condition;
            $noteWithCondition = $condition !== BookCopy::CONDITION_GOOD
                ? trim('[Kondisi kembali: ' . $conditionLabel . '] ' . (string) $conditionNote)
                : $conditionNote;

            $this->release($r, BookReservation::STATUS_RETURNED, $noteWithCondition, $restoreStock);

            return $r;
        });
    }

    /**
     * Batalkan tiket yang belum diambil dan lepaskan eksemplar yang ditahan.
     */
    public function cancel(BookReservation $reservation, ?string $reason = null): BookReservation
    {
        return DB::transaction(function () use ($reservation, $reason) {
            $r = $this->lock($reservation);

            if ($r->status !== BookReservation::STATUS_PENDING) {
                throw new DomainException('Hanya tiket yang belum diambil yang dapat dibatalkan.');
            }

            $this->release($r, BookReservation::STATUS_CANCELLED, $reason);

            return $r;
        });
    }

    /**
     * Perpanjang masa pinjam satu kali, hanya jika belum terlambat.
     */
    public function renew(BookReservation $reservation): BookReservation
    {
        return DB::transaction(function () use ($reservation) {
            $r = $this->lock($reservation);

            if ($r->status !== BookReservation::STATUS_BORROWED) {
                throw new DomainException('Hanya buku yang sedang dipinjam yang dapat diperpanjang.');
            }
            if ($r->is_overdue) {
                throw new DomainException('Buku sudah terlambat, tidak dapat diperpanjang. Terima pengembalian terlebih dahulu.');
            }
            if ($r->renew_count >= self::MAX_RENEWALS) {
                throw new DomainException('Perpanjangan sudah mencapai batas maksimal (' . self::MAX_RENEWALS . ' kali).');
            }

            $baseDueDate = $r->due_date ?? Carbon::today();
            $r->update([
                'due_date' => $baseDueDate->copy()->addDays(self::LOAN_DAYS)->toDateString(),
                'renew_count' => $r->renew_count + 1,
            ]);

            return $r;
        });
    }

    /**
     * Tandai tiket menunggu yang lewat batas ambil sebagai kadaluarsa dan lepaskan stoknya.
     *
     * @return int jumlah tiket yang dikadaluarsakan
     */
    public function expireStale(?int $bookId = null): int
    {
        $query = BookReservation::stalePending()->when($bookId, fn ($q) => $q->where('book_id', $bookId));

        $count = 0;
        foreach ($query->get() as $stale) {
            DB::transaction(function () use ($stale, &$count) {
                $r = $this->lock($stale);
                if ($r->status === BookReservation::STATUS_PENDING) {
                    $this->release($r, BookReservation::STATUS_EXPIRED);
                    $count++;
                }
            });
        }

        return $count;
    }

    private function lock(BookReservation $reservation): BookReservation
    {
        return BookReservation::lockForUpdate()->findOrFail($reservation->id);
    }

    /**
     * Ubah ke status akhir dan kembalikan 1 eksemplar ke stok bila buku masih layak edar.
     */
    private function release(BookReservation $r, string $finalStatus, ?string $note = null, bool $restoreStock = true): void
    {
        $attributes = ['status' => $finalStatus];

        if ($finalStatus === BookReservation::STATUS_RETURNED) {
            $attributes['returned_at'] = now();
        }
        if ($note) {
            $attributes['notes'] = trim(($r->notes ? $r->notes . "\n" : '') . $note);
        }

        $r->forceFill($attributes)->save();

        if ($restoreStock) {
            Book::whereKey($r->book_id)->increment('physical_stock');
        }
        $this->flushLibraryStatsCache();
    }

    private function flushLibraryStatsCache(): void
    {
        Cache::forget('public_books_stats_v1');
        Cache::forget('admin_school_overview_stats');
    }

    private function generateCode(): string
    {
        // Tanpa karakter ambigu (0/O, 1/I) agar mudah diketik manual jika scanner tidak tersedia.
        $alphabet = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

        do {
            $suffix = '';
            for ($i = 0; $i < 5; $i++) {
                $suffix .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
            $code = 'LIB-' . date('Y') . '-' . $suffix;
        } while (BookReservation::where('reservation_code', $code)->exists());

        return $code;
    }
}
