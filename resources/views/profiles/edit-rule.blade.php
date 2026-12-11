@extends('layouts.app')

@section('title', 'Ubah Aturan: ' . $rule->column_name)

@section('content')
<div class="max-w-2xl mx-auto space-y-6">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h1 class="text-2xl font-bold text-slate-800 tracking-tight">Ubah Aturan Validasi</h1>
            <p class="text-sm text-slate-500 mt-0.5">Kolom: <strong class="text-slate-900">{{ $rule->column_name }}</strong> (Profil: {{ $profile->name }})</p>
        </div>
        <a href="{{ route('profiles.show', $profile) }}" class="app-button-secondary text-sm">
            &larr; Kembali
        </a>
    </div>

    <div class="app-card p-6 sm:p-8">
        @if($errors->any())
            <div class="p-4 mb-6 text-xs text-red-800 rounded-lg bg-red-50 border border-red-200">
                <div class="font-bold mb-1">Terdapat kesalahan pengisian:</div>
                <ul class="list-disc list-inside space-y-0.5">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form action="{{ route('profiles.rules.update', [$profile, $rule]) }}" method="POST" class="space-y-5">
            @csrf
            @method('PUT')

            <div class="grid grid-cols-1 gap-4 rounded-lg border border-slate-200 bg-slate-50 p-3.5 text-xs sm:grid-cols-2">
                <div>
                    <span class="text-slate-500 block">Indeks Posisi Kolom:</span>
                    <span class="font-bold text-slate-800 font-mono text-sm">#{{ $rule->column_index }}</span>
                </div>
                <div>
                    <span class="text-slate-500 block">Tipe Validasi:</span>
                    <span class="font-bold text-slate-800 uppercase">{{ $rule->validation_type }}</span>
                </div>
            </div>

            <div>
                <label for="rule_name" class="block text-xs font-semibold text-slate-700 mb-1.5">Nama Aturan <span class="text-red-500">*</span></label>
                <input type="text" id="rule_name" name="rule_name" value="{{ old('rule_name', $rule->rule_name ?: $rule->column_name) }}" required class="app-input">
            </div>

            <div>
                <label for="description" class="block text-xs font-semibold text-slate-700 mb-1.5">Deskripsi Aturan</label>
                <textarea id="description" name="description" rows="2" class="app-input">{{ old('description', $rule->description) }}</textarea>
            </div>

            <div>
                <label for="error_message" class="block text-xs font-semibold text-slate-700 mb-1.5">Pesan Kesalahan Anomali <span class="text-red-500">*</span></label>
                <input type="text" id="error_message" name="error_message" value="{{ old('error_message', $rule->error_message) }}" required
                    class="app-input"
                    placeholder="Contoh: NIP harus berupa 18 digit angka valid">
                <p class="text-[11px] text-slate-500 mt-1">Pesan ini akan ditampilkan kepada Petugas BPS saat anomali data terdeteksi.</p>
            </div>

            @if(in_array($rule->validation_type, ['regex', 'phone'], true))
                <div>
                    <label for="pattern" class="block text-xs font-semibold text-slate-700 mb-1.5">Pola Format Regular Expression (Regex)</label>
                    <input type="text" id="pattern" name="pattern" value="{{ old('pattern', $rule->parameters['pattern'] ?? '') }}"
                        class="app-input font-mono">
                </div>
            @endif

            @if($rule->validation_type === 'in_list')
                <div>
                    <label for="options" class="block text-xs font-semibold text-slate-700 mb-1.5">Kategori yang Diperbolehkan</label>
                    <textarea id="options" name="options" rows="5" class="app-input" placeholder="Satu kategori per baris">{{ old('options', implode("\n", $rule->parameters['options'] ?? [])) }}</textarea>
                    <p class="mt-1 text-[11px] text-slate-500">Kategori belum dikonfigurasi dianggap belum siap untuk diaktifkan.</p>
                </div>
            @endif

            @if($rule->validation_type === 'date_format')
                <div>
                    <label for="formats" class="block text-xs font-semibold text-slate-700 mb-1.5">Format Tanggal yang Diterima</label>
                    <textarea id="formats" name="formats" rows="3" class="app-input font-mono" placeholder="Y-m-d&#10;d/m/Y">{{ old('formats', str_replace('|', "\n", $rule->parameters['format'] ?? '')) }}</textarea>
                </div>
            @endif

            @if(in_array($rule->validation_type, ['numeric', 'integer'], true))
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label for="min" class="block text-xs font-semibold text-slate-700 mb-1.5">Nilai Minimum</label>
                        <input type="number" id="min" name="min" value="{{ old('min', $rule->parameters['min'] ?? '') }}" class="app-input">
                    </div>
                    <div>
                        <label for="max" class="block text-xs font-semibold text-slate-700 mb-1.5">Nilai Maksimum</label>
                        <input type="number" id="max" name="max" value="{{ old('max', $rule->parameters['max'] ?? '') }}" class="app-input">
                    </div>
                </div>
            @endif

            @if(in_array($rule->validation_type, ['text', 'none'], true))
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label for="min_length" class="block text-xs font-semibold text-slate-700 mb-1.5">Panjang Minimum</label>
                        <input type="number" min="0" id="min_length" name="min_length" value="{{ old('min_length', $rule->parameters['min_length'] ?? '') }}" class="app-input">
                    </div>
                    @if($rule->validation_type === 'text')
                        <label class="flex items-center self-end pb-2 text-xs text-slate-700">
                            <input type="checkbox" name="not_numeric_only" value="1" {{ old('not_numeric_only', $rule->parameters['not_numeric_only'] ?? false) ? 'checked' : '' }}
                                class="w-4 h-4 text-blue-600 border-slate-300 rounded focus:ring-blue-500">
                            <span class="ml-2">Tolak nilai yang hanya berupa angka</span>
                        </label>
                    @endif
                </div>
            @endif

            @if($rule->validation_type === 'age_matches_date')
                <div>
                    <label for="reference_date" class="block text-xs font-semibold text-slate-700 mb-1.5">Tanggal Acuan Tetap</label>
                    <input type="date" id="reference_date" name="reference_date" value="{{ old('reference_date', $rule->parameters['reference_date'] ?? '') }}" class="app-input">
                    <p class="mt-1 text-[11px] text-amber-700">Aturan ini tidak dapat diaktifkan tanpa tanggal acuan.</p>
                </div>
            @endif

            @if($rule->validation_type === 'paired_required')
                @php($pairedColumns = array_values($rule->parameters['columns'] ?? ['Nomor Rekening', 'Nama Bank']))
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    @foreach($pairedColumns as $index => $column)
                        <div>
                            <label for="paired_column_{{ $index }}" class="block text-xs font-semibold text-slate-700 mb-1.5">Kolom Pasangan {{ $index + 1 }}</label>
                            <input type="text" id="paired_column_{{ $index }}" name="paired_columns[]" value="{{ old("paired_columns.{$index}", $column) }}" class="app-input">
                        </div>
                    @endforeach
                </div>
            @endif

            @if($rule->validation_type === 'wilayah_match')
                <div>
                    <label for="wilayah_mapping" class="block text-xs font-semibold text-slate-700 mb-1.5">Referensi Wilayah (JSON Desa/Kel → Kecamatan)</label>
                    <textarea id="wilayah_mapping" name="wilayah_mapping" rows="6" class="app-input font-mono text-xs" placeholder='{"Desa Contoh":"Kecamatan Contoh"}'>{{ old('wilayah_mapping', json_encode($rule->parameters['mapping'] ?? [], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) }}</textarea>
                    <p class="mt-1 text-[11px] text-amber-700">Gunakan hanya referensi resmi yang sudah diverifikasi BPS.</p>
                </div>
            @endif

            <div>
                <label for="suggestion" class="block text-xs font-semibold text-slate-700 mb-1.5">Saran Perbaikan (Opsional)</label>
                <textarea id="suggestion" name="suggestion" rows="2" class="app-input">{{ old('suggestion', $rule->parameters['suggestion'] ?? '') }}</textarea>
            </div>

            @php($isRequiredWhatsapp = $profile->slug === 'data-kepegawaian' && $rule->column_name === 'No. WA')
            @php($isCrossFieldRule = in_array($rule->validation_type, ['unique', 'age_matches_date', 'paired_required', 'wilayah_match'], true))
            @if(! $isCrossFieldRule)
            <div class="pt-1">
                <label class="flex items-center text-xs text-slate-700 cursor-pointer">
                    <input type="checkbox" name="is_required" value="1" {{ $isRequiredWhatsapp || old('is_required', $rule->is_required) ? 'checked' : '' }}
                        {{ $isRequiredWhatsapp ? 'disabled' : '' }}
                        class="w-4 h-4 text-blue-600 border-slate-300 rounded focus:ring-blue-500">
                    <span class="ml-2 font-medium">Kolom wajib diisi (tidak boleh kosong)</span>
                </label>
                @if($isRequiredWhatsapp)
                    <input type="hidden" name="is_required" value="1">
                    <p class="text-[11px] text-slate-600 mt-0.5 ml-6">No. WA wajib diisi untuk semua pegawai dan tidak dapat diubah menjadi opsional.</p>
                @endif
            </div>
            @endif

            <div class="p-4 bg-amber-50/60 rounded-lg border border-amber-200/80 space-y-3">
                <label class="flex items-center text-xs text-amber-900 cursor-pointer">
                    <input type="checkbox" name="needs_confirmation" value="1" {{ old('needs_confirmation', $rule->needs_confirmation) ? 'checked' : '' }}
                        class="w-4 h-4 text-amber-600 border-amber-300 rounded focus:ring-amber-500">
                    <span class="ml-2 font-bold">Tandai aturan ini masih perlu dikonfirmasi ke BPS</span>
                </label>

                <div>
                    <label for="confirmation_note" class="block text-xs font-semibold text-amber-900 mb-1">Catatan Konfirmasi BPS</label>
                    <textarea id="confirmation_note" name="confirmation_note" rows="2"
                        class="app-input border-amber-300 text-xs focus:border-amber-500 focus:ring-amber-500/10"
                        placeholder="Contoh: Perlu kepastian dari Kasubag Umum apakah NIP menggunakan spasi atau murni 18 digit">{{ old('confirmation_note', $rule->confirmation_note) }}</textarea>
                </div>
            </div>

            <div class="flex items-center justify-end space-x-3 pt-4 border-t border-slate-200">
                <a href="{{ route('profiles.show', $profile) }}" class="app-button-secondary">
                    Batal
                </a>
                <button type="submit" class="app-button-primary">
                    Simpan Perubahan Aturan
                </button>
            </div>
        </form>
    </div>
</div>
@endsection
