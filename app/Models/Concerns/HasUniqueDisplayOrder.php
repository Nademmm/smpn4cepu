<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Menjaga kolom `display_order` selalu unik berurutan (1..N) dan otomatis menggeser
 * urutan item lain turun ketika ada data baru/ubah yang disisipkan pada nomor yang sudah terpakai.
 *
 * @mixin Model
 */
trait HasUniqueDisplayOrder
{
    protected static bool $resequencingDisplayOrder = false;

    public static function bootHasUniqueDisplayOrder(): void
    {
        static::saved(function (Model $model): void {
            if (self::$resequencingDisplayOrder) {
                return;
            }

            if (! $model->wasRecentlyCreated && ! $model->wasChanged('display_order')) {
                return;
            }

            static::placeRecordAtDisplayOrder($model);
        });

        static::deleted(function (): void {
            if (self::$resequencingDisplayOrder) {
                return;
            }

            static::resequenceDisplayOrder();
        });
    }

    public static function nextDisplayOrder(): int
    {
        return ((int) static::query()->max('display_order')) + 1;
    }

    /**
     * Rapikan seluruh urutan tampil agar unik berurutan 1..N.
     */
    public static function resequenceDisplayOrder(): void
    {
        self::$resequencingDisplayOrder = true;

        try {
            /** @var Model $instance */
            $instance = new static();
            $table = $instance->getTable();
            $keyName = $instance->getKeyName();

            $rows = DB::table($table)
                ->orderByRaw('CASE WHEN display_order <= 0 THEN 2147483647 ELSE display_order END ASC')
                ->orderBy($keyName, 'asc')
                ->get([$keyName, 'display_order']);

            $position = 1;
            foreach ($rows as $row) {
                if ((int) $row->display_order !== $position) {
                    DB::table($table)
                        ->where($keyName, $row->{$keyName})
                        ->update(['display_order' => $position]);
                }
                $position++;
            }
        } finally {
            self::$resequencingDisplayOrder = false;
        }
    }

    private static function placeRecordAtDisplayOrder(Model $model): void
    {
        self::$resequencingDisplayOrder = true;

        try {
            DB::transaction(function () use ($model): void {
                $table = $model->getTable();
                $keyName = $model->getKeyName();
                $targetId = $model->getKey();
                $requestedOrder = (int) $model->getAttribute('display_order');

                $others = DB::table($table)
                    ->where($keyName, '!=', $targetId)
                    ->orderByRaw('CASE WHEN display_order <= 0 THEN 2147483647 ELSE display_order END ASC')
                    ->orderBy($keyName, 'asc')
                    ->get([$keyName])
                    ->pluck($keyName)
                    ->all();

                $total = count($others) + 1;
                $desiredPosition = $requestedOrder <= 0
                    ? $total
                    : max(1, min($requestedOrder, $total));

                array_splice($others, $desiredPosition - 1, 0, [$targetId]);

                foreach ($others as $index => $rowId) {
                    $newPosition = $index + 1;
                    DB::table($table)
                        ->where($keyName, $rowId)
                        ->update(['display_order' => $newPosition]);
                }

                $model->setAttribute('display_order', $desiredPosition);
                $model->syncOriginalAttribute('display_order');
            });
        } finally {
            self::$resequencingDisplayOrder = false;
        }
    }
}
