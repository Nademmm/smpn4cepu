<?php

use App\Models\Achievement;
use App\Models\Extracurricular;
use App\Models\GalleryPhoto;
use App\Models\SchoolDocument;
use App\Models\SchoolFacility;
use App\Models\StaffMember;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        foreach ([
            StaffMember::class,
            Achievement::class,
            Extracurricular::class,
            GalleryPhoto::class,
            SchoolDocument::class,
            SchoolFacility::class,
        ] as $modelClass) {
            $modelClass::resequenceDisplayOrder();
        }
    }

    public function down(): void
    {
        // Penyeragaman urutan bersifat perbaikan data non-destruktif
    }
};
