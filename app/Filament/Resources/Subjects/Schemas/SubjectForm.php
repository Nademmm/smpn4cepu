<?php

namespace App\Filament\Resources\Subjects\Schemas;

use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;

class SubjectForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('code')
                    ->label('Kode Mata Pelajaran')
                    ->required()
                    ->placeholder('Contoh: MTK, IPA, BIND, BING')
                    ->unique(ignoreRecord: true),

                TextInput::make('name')
                    ->label('Nama Mata Pelajaran')
                    ->required()
                    ->placeholder('Contoh: Matematika, Ilmu Pengetahuan Alam'),

                Select::make('teachers')
                    ->label('Guru Pengampu Mata Pelajaran')
                    ->visibleOn('create')
                    ->relationship(
                        'teachers',
                        'name',
                        fn (Builder $query) => $query
                            ->where(fn (Builder $q): Builder => $q
                                ->whereHas('roles', fn (Builder $r): Builder => $r->where('name', 'guru'))
                                ->orWhereNotNull('nip'))
                            ->distinct()
                            ->orderBy('name')
                    )
                    ->multiple()
                    ->searchable()
                    ->preload()
                    ->helperText('Pilih guru awal saat membuat mapel. Pengaturan rombel detail (misal 8A, 8C) diatur pada tab di halaman Ubah.'),

                Placeholder::make('teacher_assignment_hint')
                    ->label('Penugasan Guru & Rombel Mengajar')
                    ->visibleOn('edit')
                    ->columnSpanFull()
                    ->content(new HtmlString('Atur daftar guru pengampu beserta pembagian tingkat & rombel kelas (misalnya <strong>Kelas 8 -> 8A, 8C</strong>) pada tabel <strong>Penugasan Guru & Rombel Mengajar</strong> di bawah formulir ini.')),
            ]);
    }
}
