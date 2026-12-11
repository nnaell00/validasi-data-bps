<div class="app-card min-w-0 p-4">
    <h3 class="text-sm font-bold text-slate-800">{{ $title }}</h3>

    @if(! $distribution['available'])
        <p class="mt-2 text-xs text-slate-500">
            {{ $distribution['ambiguous'] ? 'Header kolom ganda; kategori tidak dapat dipetakan secara aman.' : 'Kolom tidak tersedia pada batch ini.' }}
        </p>
    @else
        @if($distribution['categories'])
            <div class="mt-3 grid grid-cols-1 gap-x-4 gap-y-2 sm:grid-cols-2">
                @foreach(array_slice($distribution['categories'], 0, 8) as $category)
                    <div class="flex items-center justify-between gap-2 border-b border-slate-100 pb-1 text-xs">
                        <span class="min-w-0 break-words text-slate-600">{{ $category['label'] }}</span>
                        <span class="shrink-0 text-right font-bold text-slate-800">
                            {{ $category['count'] }}
                            @if($category['percentage'] !== null)
                                <span class="font-medium text-slate-500">({{ number_format($category['percentage'], 1, ',', '.') }}%)</span>
                            @endif
                        </span>
                    </div>
                @endforeach
            </div>
            @if(count($distribution['categories']) > 8)
                <details class="mt-2 text-xs">
                    <summary class="w-fit cursor-pointer font-semibold text-blue-700 hover:text-blue-900">
                        Lihat {{ count($distribution['categories']) - 8 }} kategori lainnya
                    </summary>
                    <div class="mt-2 grid grid-cols-1 gap-x-4 gap-y-2 sm:grid-cols-2">
                        @foreach(array_slice($distribution['categories'], 8) as $category)
                            <div class="flex items-center justify-between gap-2 border-b border-slate-100 pb-1">
                                <span class="min-w-0 break-words text-slate-600">{{ $category['label'] }}</span>
                                <span class="shrink-0 text-right font-bold text-slate-800">
                                    {{ $category['count'] }}
                                    @if($category['percentage'] !== null)
                                        <span class="font-medium text-slate-500">({{ number_format($category['percentage'], 1, ',', '.') }}%)</span>
                                    @endif
                                </span>
                            </div>
                        @endforeach
                    </div>
                </details>
            @endif
        @elseif($distribution['unrecognized_categories'])
            <p class="mt-2 text-xs text-slate-500">Tidak ada nilai yang cocok dengan daftar kategori yang dikonfigurasi.</p>
        @else
            <p class="mt-2 text-xs text-slate-500">Kolom tersedia, tetapi seluruh nilainya kosong.</p>
        @endif

        @if($distribution['unrecognized_categories'])
            <div class="mt-3 border-t border-amber-100 pt-2">
                <p class="text-[11px] font-semibold text-amber-800">
                    Kategori tidak dikenal: {{ $distribution['unrecognized_count'] }} nilai
                </p>
                <div class="mt-1 space-y-1">
                    @foreach(array_slice($distribution['unrecognized_categories'], 0, 5) as $category)
                        <div class="flex justify-between gap-2 text-[11px] text-amber-800">
                            <span class="min-w-0 break-words">{{ $category['label'] }}</span>
                            <span class="shrink-0 font-semibold">{{ $category['count'] }}</span>
                        </div>
                    @endforeach
                </div>
                @if(count($distribution['unrecognized_categories']) > 5)
                    <details class="mt-2 text-xs">
                        <summary class="w-fit cursor-pointer font-semibold text-amber-800 hover:text-amber-950">
                            Lihat {{ count($distribution['unrecognized_categories']) - 5 }} kategori tidak dikenal lainnya
                        </summary>
                        <div class="mt-2 space-y-1">
                            @foreach(array_slice($distribution['unrecognized_categories'], 5) as $category)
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

        @if($distribution['classification_note'])
            <p class="mt-2 text-[11px] text-slate-500">{{ $distribution['classification_note'] }}</p>
        @endif

        <p class="mt-2 text-[11px] text-slate-500">
            Nilai dikenali: {{ $distribution['recognized_count'] }}; nilai kosong: {{ $distribution['missing_count'] }}.
        </p>
    @endif
</div>
