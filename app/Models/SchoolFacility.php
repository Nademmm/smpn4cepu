<?php

namespace App\Models;

use App\Models\Concerns\HasUniqueDisplayOrder;
use Illuminate\Database\Eloquent\Model;

class SchoolFacility extends Model
{
    use HasUniqueDisplayOrder;
    protected $fillable = [
        'name',
        'description',
        'photo_path',
        'display_order',
    ];

    protected function casts(): array
    {
        return [
            'display_order' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::saved(function () {
            \App\Support\PublicAssetResolver::flush();
            \Illuminate\Support\Facades\Cache::forget('public_home_data_v1');
            \Illuminate\Support\Facades\Cache::forget('public_facilities_v1');
        });
        static::deleted(function () {
            \App\Support\PublicAssetResolver::flush();
            \Illuminate\Support\Facades\Cache::forget('public_home_data_v1');
            \Illuminate\Support\Facades\Cache::forget('public_facilities_v1');
        });
    }

    public function getPhotoUrlAttribute(): ?string
    {
        return \App\Support\PublicAssetResolver::resolve(
            $this->photo_path,
            ['storage/', '', 'images/assets/', 'images/facilities/']
        );
    }
}
