<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('book_copies')) {
            Schema::create('book_copies', function (Blueprint $table) {
                $table->id();
                $table->foreignId('book_id')->constrained('books')->cascadeOnDelete();
                $table->unsignedInteger('copy_number');
                $table->string('barcode', 60)->unique();
                $table->string('status', 20)->default('tersedia')->index();
                $table->string('condition', 20)->default('baik');
                $table->text('notes')->nullable();
                $table->timestamps();

                $table->unique(['book_id', 'copy_number']);
            });
        }

        if (Schema::hasTable('book_reservations')) {
            Schema::table('book_reservations', function (Blueprint $table) {
                if (! Schema::hasColumn('book_reservations', 'book_copy_id')) {
                    $table->unsignedBigInteger('book_copy_id')->nullable()->index();
                }
                if (! Schema::hasColumn('book_reservations', 'return_condition')) {
                    $table->string('return_condition', 20)->nullable();
                }
            });
        }

        // Backfill eksemplar fisik unik untuk seluruh buku yang sudah ada di database.
        if (Schema::hasTable('books')) {
            $books = DB::table('books')->whereNull('deleted_at')->get();
            $now = now();

            foreach ($books as $book) {
                $existingCount = DB::table('book_copies')->where('book_id', $book->id)->count();
                if ($existingCount > 0) {
                    continue;
                }

                $baseCode = trim((string) ($book->isbn ?? ''));
                if ($baseCode === '') {
                    $baseCode = sprintf('SMP4-BK-%04d', $book->id);
                }

                // Cek apakah baseCode dipakai lebih dari satu buku agar kode eksemplar tetap unik global.
                $duplicateBase = $book->isbn
                    ? DB::table('books')->where('isbn', $book->isbn)->where('id', '!=', $book->id)->exists()
                    : false;
                if ($duplicateBase) {
                    $baseCode = sprintf('%s-B%d', $baseCode, $book->id);
                }

                $borrowedReservations = DB::table('book_reservations')
                    ->where('book_id', $book->id)
                    ->where('status', 'diambil')
                    ->orderBy('id')
                    ->get();

                $pendingCount = DB::table('book_reservations')
                    ->where('book_id', $book->id)
                    ->where('status', 'menunggu')
                    ->count();

                // Stok tersedia pada buku = (eksemplar tersedia - tiket menunggu).
                $availableCopiesNeeded = max(0, (int) $book->physical_stock + $pendingCount);
                $totalToCreate = $borrowedReservations->count() + $availableCopiesNeeded;

                $copyNum = 1;
                foreach ($borrowedReservations as $res) {
                    $barcode = sprintf('%s-%02d', substr($baseCode, 0, 50), $copyNum);
                    $copyId = DB::table('book_copies')->insertGetId([
                        'book_id' => $book->id,
                        'copy_number' => $copyNum,
                        'barcode' => $barcode,
                        'status' => 'dipinjam',
                        'condition' => 'baik',
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);

                    DB::table('book_reservations')
                        ->where('id', $res->id)
                        ->update(['book_copy_id' => $copyId]);

                    $copyNum++;
                }

                for ($i = 0; $i < $availableCopiesNeeded; $i++) {
                    $barcode = sprintf('%s-%02d', substr($baseCode, 0, 50), $copyNum);
                    DB::table('book_copies')->insert([
                        'book_id' => $book->id,
                        'copy_number' => $copyNum,
                        'barcode' => $barcode,
                        'status' => 'tersedia',
                        'condition' => 'baik',
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                    $copyNum++;
                }
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('book_reservations')) {
            Schema::table('book_reservations', function (Blueprint $table) {
                $drops = array_filter(
                    ['book_copy_id', 'return_condition'],
                    fn ($col) => Schema::hasColumn('book_reservations', $col)
                );
                if (! empty($drops)) {
                    $table->dropColumn($drops);
                }
            });
        }

        Schema::dropIfExists('book_copies');
    }
};
