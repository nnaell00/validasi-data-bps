<section class="space-y-4" aria-labelledby="vpkrt-summary-heading">
    <div>
        <h2 id="vpkrt-summary-heading" class="text-lg font-bold text-slate-800">
            Ringkasan Informasi Petugas Olah VPKRT
        </h2>
        <p class="mt-1 text-xs text-slate-500">
            Distribusi dihitung dari {{ $vpkrtInformationSummary['total_rows'] }} baris VPKRT terbaru yang tersimpan.
            Kategori yang belum dikonfirmasi tidak diperlakukan sebagai aturan resmi.
        </p>
    </div>

    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <div class="app-card p-4">
            <span class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Total Baris</span>
            <div class="mt-1 text-2xl font-black text-slate-800">{{ $stats['total_rows'] }}</div>
            <span class="text-xs text-slate-500">Baris pada batch ini</span>
        </div>

        <div class="rounded-xl border border-emerald-200 bg-emerald-50/30 p-4">
            <span class="text-[11px] font-bold uppercase tracking-wider text-emerald-700">Baris Valid</span>
            @if(in_array($batch->status, ['validated', 'completed'], true))
                <div class="mt-1 text-2xl font-black text-emerald-700">{{ $stats['valid_rows'] }}</div>
                <span class="text-xs font-medium text-emerald-700">
                    {{ $stats['total_rows'] > 0 ? round(($stats['valid_rows'] / $stats['total_rows']) * 100, 1) : 0 }}% dari baris data
                </span>
            @else
                <div class="mt-1 text-lg font-bold text-slate-500">Belum divalidasi</div>
                <span class="text-xs text-slate-500">Jalankan validasi untuk mendapatkan jumlah</span>
            @endif
        </div>

        <div class="rounded-xl border border-amber-200 bg-amber-50/30 p-4">
            <span class="text-[11px] font-bold uppercase tracking-wider text-amber-700">Baris Anomali</span>
            @if(in_array($batch->status, ['validated', 'completed'], true))
                <div class="mt-1 text-2xl font-black text-amber-700">{{ $stats['anomalous_rows'] }}</div>
                <span class="text-xs text-amber-800">Baris dengan temuan pada validasi terakhir</span>
            @else
                <div class="mt-1 text-lg font-bold text-slate-500">Belum diketahui</div>
                <span class="text-xs text-slate-500">Jalankan validasi untuk menemukan anomali</span>
            @endif
        </div>

        <div class="rounded-xl border border-rose-200 bg-rose-50/30 p-4">
            <span class="text-[11px] font-bold uppercase tracking-wider text-rose-700">Total Temuan Anomali</span>
            @if(in_array($batch->status, ['validated', 'completed'], true))
                <div class="mt-1 text-2xl font-black text-rose-700">{{ $stats['total_anomalies'] }}</div>
                <span class="text-xs text-rose-700">Temuan belum selesai; satu baris dapat memiliki beberapa temuan</span>
            @else
                <div class="mt-1 text-lg font-bold text-slate-500">Belum diketahui</div>
                <span class="text-xs text-slate-500">Jalankan validasi untuk mendapatkan jumlah</span>
            @endif
        </div>
    </div>

    <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
        <div class="app-card min-w-0 p-4">
            <h3 class="text-sm font-bold text-slate-800">Distribusi Jenis Kelamin</h3>
            @if(! $vpkrtInformationSummary['gender']['available'])
                <p class="mt-2 text-xs text-slate-500">
                    {{ $vpkrtInformationSummary['gender']['ambiguous'] ? 'Header JK ganda; kategori tidak dapat dipetakan secara aman.' : 'Kolom JK tidak tersedia pada batch ini.' }}
                </p>
            @else
                @if($vpkrtInformationSummary['gender']['recognized_count'] > 0)
                    <div class="mt-3 grid grid-cols-2 gap-3">
                        <div class="rounded-lg bg-slate-50 p-3">
                            <div class="text-xs text-slate-500">Laki-laki</div>
                            <div class="text-xl font-bold text-slate-800">
                                {{ $vpkrtInformationSummary['gender']['male'] }}
                                <span class="text-xs font-medium text-slate-500">({{ number_format($vpkrtInformationSummary['gender']['male_percentage'], 1, ',', '.') }}%)</span>
                            </div>
                        </div>
                        <div class="rounded-lg bg-slate-50 p-3">
                            <div class="text-xs text-slate-500">Perempuan</div>
                            <div class="text-xl font-bold text-slate-800">
                                {{ $vpkrtInformationSummary['gender']['female'] }}
                                <span class="text-xs font-medium text-slate-500">({{ number_format($vpkrtInformationSummary['gender']['female_percentage'], 1, ',', '.') }}%)</span>
                            </div>
                        </div>
                    </div>
                @else
                    <p class="mt-2 text-xs text-slate-500">Belum ada nilai JK yang dapat dikelompokkan sebagai Lk/L atau Pr/P.</p>
                @endif

                @if($vpkrtInformationSummary['gender']['unrecognized_categories'])
                    <div class="mt-3 border-t border-amber-100 pt-2">
                        <p class="text-[11px] font-semibold text-amber-800">
                            Kategori tidak dikenal: {{ array_sum(array_column($vpkrtInformationSummary['gender']['unrecognized_categories'], 'count')) }} nilai
                        </p>
                        <div class="mt-1 space-y-1">
                            @foreach(array_slice($vpkrtInformationSummary['gender']['unrecognized_categories'], 0, 5) as $category)
                                <div class="flex justify-between gap-2 text-[11px] text-amber-800">
                                    <span class="min-w-0 break-words">{{ $category['label'] }}</span>
                                    <span class="shrink-0 font-semibold">{{ $category['count'] }}</span>
                                </div>
                            @endforeach
                        </div>
                        @if(count($vpkrtInformationSummary['gender']['unrecognized_categories']) > 5)
                            <details class="mt-2 text-xs">
                                <summary class="w-fit cursor-pointer font-semibold text-amber-800 hover:text-amber-950">
                                    Lihat kategori tidak dikenal lainnya
                                </summary>
                                <div class="mt-2 space-y-1">
                                    @foreach(array_slice($vpkrtInformationSummary['gender']['unrecognized_categories'], 5) as $category)
                                        <div class="flex justify-between gap-2 text-[11px] text-amber-800">
                                            <span class="min-w-0 break-words">{{ $category['label'] }}</span>
                                            <span class="shrink-0 font-semibold">{{ $category['count'] }}</span>
                                        </div>
                                    @endforeach
                                </div>
                            </details>
                        @endif
                    </div>
                @endif
                <p class="mt-2 text-[11px] text-slate-500">
                    Persentase berdasarkan {{ $vpkrtInformationSummary['gender']['recognized_count'] }} nilai yang dikenali; nilai kosong: {{ $vpkrtInformationSummary['gender']['missing_count'] }}.
                    Pengelompokan tidak menetapkan kategori tambahan sebagai ketentuan resmi.
                </p>
            @endif
        </div>

        @include('validation.distribution-card', [
            'title' => 'Distribusi Status Perkawinan',
            'distribution' => $vpkrtInformationSummary['marital_status'],
        ])
        @include('validation.distribution-card', [
            'title' => 'Distribusi Pendidikan',
            'distribution' => $vpkrtInformationSummary['education'],
        ])
        @include('validation.distribution-card', [
            'title' => 'Distribusi Pekerjaan',
            'distribution' => $vpkrtInformationSummary['occupation'],
        ])

        <div class="app-card min-w-0 p-4">
            <h3 class="text-sm font-bold text-slate-800">Ringkasan Usia</h3>
            @if(! $vpkrtInformationSummary['age']['available'])
                <p class="mt-2 text-xs text-slate-500">
                    {{ $vpkrtInformationSummary['age']['ambiguous'] ? 'Header Umur ganda; nilai tidak dapat dipetakan secara aman.' : 'Kolom Umur tidak tersedia pada batch ini.' }}
                </p>
            @else
                <p class="mt-2 text-xs text-slate-500">Rata-rata dihitung hanya dari bilangan bulat positif.</p>
                <div class="mt-1 text-xl font-bold text-slate-800">
                    {{ $vpkrtInformationSummary['age']['average'] === null ? '—' : number_format($vpkrtInformationSummary['age']['average'], 1, ',', '.').' tahun' }}
                </div>
                <p class="text-[11px] text-slate-500">Data umur valid: {{ $vpkrtInformationSummary['age']['valid_count'] }}.</p>
                <div class="mt-3 grid grid-cols-2 gap-x-4 gap-y-1">
                    @foreach($vpkrtInformationSummary['age']['groups'] as $label => $count)
                        <div class="flex justify-between gap-2 text-[11px] text-slate-600">
                            <span>{{ $label }} tahun</span>
                            <span class="font-semibold">{{ $count }}</span>
                        </div>
                    @endforeach
                </div>
                <p class="mt-2 text-[11px] text-slate-500">
                    Umur kosong: {{ $vpkrtInformationSummary['age']['missing_count'] }};
                    tidak terbaca/tidak valid: {{ $vpkrtInformationSummary['age']['unreadable_count'] }}.
                </p>
            @endif
        </div>

        @include('validation.distribution-card', [
            'title' => 'Distribusi Kecamatan',
            'distribution' => $vpkrtInformationSummary['district'],
        ])
        @include('validation.distribution-card', [
            'title' => 'Distribusi Desa/Kelurahan',
            'distribution' => $vpkrtInformationSummary['village'],
        ])

        <div class="app-card min-w-0 p-4">
            <h3 class="text-sm font-bold text-slate-800">Ringkasan Informasi Kontak</h3>
            <div class="mt-3 grid grid-cols-1 gap-2 sm:grid-cols-2">
                @foreach([
                    'telephone' => 'Nomor telepon',
                    'email' => 'Email',
                    'bank_account' => 'Nomor rekening',
                    'bank_name' => 'Nama bank',
                ] as $field => $label)
                    <div class="rounded-lg border border-slate-200 bg-slate-50/70 p-3">
                        <div class="text-xs font-semibold text-slate-700">{{ $label }}</div>
                        @if($vpkrtInformationSummary['contacts'][$field]['available'])
                            <div class="mt-1 flex justify-between gap-2 text-[11px] text-slate-600">
                                <span>Terisi</span>
                                <span class="font-bold text-slate-800">{{ $vpkrtInformationSummary['contacts'][$field]['filled_count'] }}</span>
                            </div>
                            <div class="flex justify-between gap-2 text-[11px] text-slate-600">
                                <span>Kosong</span>
                                <span class="font-bold text-slate-800">{{ $vpkrtInformationSummary['contacts'][$field]['missing_count'] }}</span>
                            </div>
                        @else
                            <p class="mt-1 text-[11px] text-slate-500">Kolom tidak tersedia.</p>
                        @endif
                    </div>
                @endforeach
            </div>
        </div>
    </div>

    <p class="text-[11px] text-slate-500">
        Distribusi memakai nilai terbaru setelah koreksi. Baris valid/anomali dan total temuan mengikuti hasil validasi tersimpan; jalankan validasi ulang setelah koreksi untuk memperbaruinya.
    </p>
</section>
