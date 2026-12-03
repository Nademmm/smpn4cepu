<div class="space-y-4 text-xs text-gray-900 dark:text-gray-100">
    {{-- Header Status --}}
    <div class="p-3.5 rounded-xl bg-amber-50 dark:bg-amber-950/40 border border-amber-200 dark:border-amber-800/60 flex items-center justify-between gap-3">
        <div>
            <h4 class="font-bold text-sm text-gray-950 dark:text-white">Tahun Ajaran: {{ $preview['target_year']->name }}</h4>
            <p class="text-gray-600 dark:text-gray-400 text-[11px] mt-0.5">
                Tahun Ajaran Berjalan Saat Ini: <span class="font-bold text-gray-900 dark:text-white">{{ $preview['active_year']->name }}</span>
            </p>
        </div>
        <div class="text-right shrink-0">
            <span class="inline-flex items-center px-2.5 py-1 rounded-full text-[11px] font-bold {{ $preview['can_activate'] ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/50 dark:text-emerald-200' : 'bg-amber-100 text-amber-800 dark:bg-amber-900/50 dark:text-amber-200' }}">
                {{ $preview['can_activate'] ? 'Siap Diaktifkan' : 'Perlu Validasi' }}
            </span>
        </div>
    </div>

    {{-- Ringkasan Angka --}}
    <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5">
        <div class="p-3 bg-white dark:bg-gray-900 rounded-xl border border-gray-200 dark:border-gray-700">
            <span class="text-[10px] text-gray-500 dark:text-gray-400 uppercase font-bold tracking-wider block">Total Siswa Aktif Saat Ini</span>
            <span class="text-base font-bold text-gray-950 dark:text-white">{{ $preview['total_active_students'] }} Siswa</span>
        </div>
        <div class="p-3 bg-white dark:bg-gray-900 rounded-xl border border-gray-200 dark:border-gray-700">
            <span class="text-[10px] text-gray-500 dark:text-gray-400 uppercase font-bold tracking-wider block">Sudah Dipetakan</span>
            <span class="text-base font-bold text-emerald-700 dark:text-emerald-400">{{ $preview['total_mapped'] }} Siswa</span>
        </div>
        <div class="p-3 bg-white dark:bg-gray-900 rounded-xl border border-gray-200 dark:border-gray-700">
            <span class="text-[10px] text-gray-500 dark:text-gray-400 uppercase font-bold tracking-wider block">Belum Dipetakan</span>
            <span class="text-base font-bold {{ $preview['unassigned_count'] > 0 ? 'text-amber-600 dark:text-amber-400' : 'text-emerald-700 dark:text-emerald-400' }}">
                {{ $preview['unassigned_count'] }} Siswa
            </span>
        </div>
        <div class="p-3 bg-white dark:bg-gray-900 rounded-xl border border-gray-200 dark:border-gray-700">
            <span class="text-[10px] text-gray-500 dark:text-gray-400 uppercase font-bold tracking-wider block">Data Ganda / Anomali</span>
            <span class="text-base font-bold {{ $preview['duplicates_count'] > 0 ? 'text-rose-600 dark:text-rose-400' : 'text-emerald-700 dark:text-emerald-400' }}">
                {{ $preview['duplicates_count'] }} Kasus
            </span>
        </div>
    </div>

    {{-- Rekap Rombel Baru --}}
    <div class="space-y-1.5">
        <h5 class="font-bold text-xs text-gray-900 dark:text-gray-100 uppercase tracking-wider">1. Rencana Jumlah Siswa Per Rombel Baru</h5>
        @if (!empty($preview['rombel_summary']))
            <div class="overflow-x-auto rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900">
                <table class="w-full text-left text-xs">
                    <thead class="bg-gray-50 dark:bg-gray-800 text-gray-700 dark:text-gray-200 font-bold border-b border-gray-200 dark:border-gray-700">
                        <tr>
                            <th class="p-2.5">Rombel Tujuan</th>
                            <th class="p-2.5 text-center">Laki-Laki (L)</th>
                            <th class="p-2.5 text-center">Perempuan (P)</th>
                            <th class="p-2.5 text-center">Total Siswa</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-800 font-medium">
                        @foreach ($preview['rombel_summary'] as $rombel)
                            <tr class="hover:bg-gray-50 dark:hover:bg-gray-800/60">
                                <td class="p-2.5 font-bold text-gray-900 dark:text-white">{{ $rombel['class_name'] }}</td>
                                <td class="p-2.5 text-center text-gray-600 dark:text-gray-300">{{ $rombel['male'] }}</td>
                                <td class="p-2.5 text-center text-gray-600 dark:text-gray-300">{{ $rombel['female'] }}</td>
                                <td class="p-2.5 text-center font-bold text-gray-900 dark:text-white">{{ $rombel['total'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <div class="p-4 rounded-xl bg-amber-50 dark:bg-amber-950/40 border border-amber-200 dark:border-amber-800/60 text-amber-800 dark:text-amber-200 text-center text-xs">
                Belum ada rombel tujuan yang dipetakan pada tahun ajaran ini. Silakan gunakan tombol <strong>Atur Kenaikan Kelas</strong>.
            </div>
        @endif
    </div>

    {{-- Pengecualian Siswa --}}
    <div class="space-y-1.5">
        <h5 class="font-bold text-xs text-gray-900 dark:text-gray-100 uppercase tracking-wider">2. Siswa Pengecualian (Tinggal Kelas, Pindah Sekolah, Lulus)</h5>
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
            <div class="p-2.5 rounded-xl bg-amber-50 dark:bg-amber-950/40 border border-amber-200 dark:border-amber-800/60">
                <span class="font-bold text-amber-900 dark:text-amber-200 block">Tinggal Kelas</span>
                <span class="text-sm font-bold text-amber-800 dark:text-amber-100">{{ count($preview['exceptions']['tinggal_kelas']) }} Siswa</span>
            </div>
            <div class="p-2.5 rounded-xl bg-rose-50 dark:bg-rose-950/40 border border-rose-200 dark:border-rose-800/60">
                <span class="font-bold text-rose-900 dark:text-rose-200 block">Pindah / Mutasi Keluar</span>
                <span class="text-sm font-bold text-rose-800 dark:text-rose-100">{{ count($preview['exceptions']['mutasi_keluar']) }} Siswa</span>
            </div>
            <div class="p-2.5 rounded-xl bg-blue-50 dark:bg-blue-950/40 border border-blue-200 dark:border-blue-800/60">
                <span class="font-bold text-blue-900 dark:text-blue-200 block">Lulus (Calon Alumni)</span>
                <span class="text-sm font-bold text-blue-800 dark:text-blue-100">{{ count($preview['exceptions']['lulus']) }} Siswa</span>
            </div>
        </div>
    </div>

    {{-- Peringatan Siswa Belum Dipetakan --}}
    @if ($preview['unassigned_count'] > 0)
        <div class="p-3 rounded-xl bg-amber-50 dark:bg-amber-950/40 border border-amber-300 dark:border-amber-800 text-amber-900 dark:text-amber-200 space-y-1">
            <div class="flex items-center gap-2 font-bold text-xs">
                <svg class="w-4 h-4 text-amber-700 dark:text-amber-300 shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                <span>Perhatian: Masih ada {{ $preview['unassigned_count'] }} siswa aktif yang belum dipetakan.</span>
            </div>
            <p class="text-[11px] text-amber-800 dark:text-amber-300">
                Lengkapi pemetaan rombel mereka melalui aksi <strong>Atur Kenaikan Kelas</strong> sebelum mengaktifkan tahun ajaran baru agar tidak ada siswa yang tertinggal.
            </p>
        </div>
    @endif
</div>
