<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('validation_rules', 'rule_name')) {
            Schema::table('validation_rules', function (Blueprint $table): void {
                $table->string('rule_name', 150)->nullable();
            });
        }
        if (! Schema::hasColumn('validation_rules', 'description')) {
            Schema::table('validation_rules', function (Blueprint $table): void {
                $table->text('description')->nullable();
            });
        }

        if (! Schema::hasColumn('row_anomalies', 'anomaly_type')) {
            Schema::table('row_anomalies', function (Blueprint $table): void {
                $table->string('anomaly_type', 50)->nullable();
            });
        }
        if (! Schema::hasColumn('row_anomalies', 'suggestion')) {
            Schema::table('row_anomalies', function (Blueprint $table): void {
                $table->text('suggestion')->nullable();
            });
        }

        $now = now();
        DB::table('validation_profiles')->updateOrInsert(
            ['slug' => 'petugas-olah-vpkrt'],
            [
                'name' => 'Petugas Olah VPKRT',
                'description' => 'Profil validasi data petugas olah VPKRT dengan struktur 15 kolom sesuai spesifikasi BPS.',
                'is_active' => true,
                'created_by' => null,
                'updated_at' => $now,
                'created_at' => $now,
            ],
        );

        $profileId = DB::table('validation_profiles')
            ->where('slug', 'petugas-olah-vpkrt')
            ->value('id');

        $rules = [
            ['Nama Lengkap', 0, 'string', 'text', ['min_length' => 2, 'not_numeric_only' => true], 'Nama Lengkap tidak boleh hanya berisi angka.', true, false, null, 'Nama Lengkap berupa teks dan tidak hanya angka.', 'Gunakan nama dalam bentuk teks.'],
            ['Alamat Detail', 1, 'string', 'text', [], 'Alamat Detail harus berupa teks.', true, false, null, 'Alamat rinci disimpan sebagai teks.', null],
            ['Alamat Kecamatan', 2, 'string', 'text', [], 'Alamat Kecamatan harus berupa teks.', true, false, null, 'Nama kecamatan disimpan sebagai teks.', null],
            ['Alamat Desa/Kel', 3, 'string', 'text', [], 'Alamat Desa/Kel harus berupa teks.', true, false, null, 'Nama desa/kelurahan disimpan sebagai teks.', null],
            ['Tempat, Tanggal Lahir', 4, 'date', 'date_format', ['format' => 'Y-m-d|d/m/Y|d-m-Y|Y/m/d'], 'Tempat, Tanggal Lahir harus memiliki tanggal yang dapat dibaca.', true, false, null, 'Tanggal lahir harus sesuai format tanggal yang didukung.', 'Gunakan format YYYY-MM-DD atau DD/MM/YYYY.'],
            ['Umur', 5, 'integer', 'integer', ['min' => 1], 'Umur harus berupa bilangan bulat positif.', true, false, null, 'Umur berupa bilangan bulat positif.', 'Masukkan umur sebagai bilangan bulat positif tanpa desimal.'],
            ['JK', 6, 'enum', 'in_list', ['options' => []], 'Kategori JK belum sesuai daftar yang dikonfigurasi.', false, true, 'Daftar kategori JK perlu dikonfirmasi BPS sebelum aturan ini diaktifkan.', 'Kategori JK mengikuti daftar yang dikonfigurasi setelah dikonfirmasi.', null],
            ['Status Kawin', 7, 'enum', 'in_list', ['options' => []], 'Kategori Status Kawin belum sesuai daftar yang dikonfigurasi.', false, true, 'Daftar kategori Status Kawin perlu dikonfirmasi BPS sebelum aturan ini diaktifkan.', 'Kategori Status Kawin mengikuti daftar yang dikonfigurasi setelah dikonfirmasi.', null],
            ['Pendidikan', 8, 'enum', 'in_list', ['options' => []], 'Kategori Pendidikan belum sesuai daftar yang dikonfigurasi.', false, true, 'Daftar kategori Pendidikan perlu dikonfirmasi BPS sebelum aturan ini diaktifkan.', 'Kategori Pendidikan mengikuti daftar yang dikonfigurasi setelah dikonfirmasi.', null],
            ['Pekerjaan', 9, 'string', 'text', [], 'Pekerjaan harus berupa teks.', true, false, null, 'Pekerjaan disimpan sebagai teks.', null],
            ['No Telp', 10, 'string', 'phone', ['pattern' => '/^(?:\+62|08)[0-9]{8,13}$/'], 'No Telp tidak sesuai format nomor telepon yang dikonfigurasi.', true, false, null, 'Nomor telepon diperiksa dengan format dasar yang menerima awalan 08 atau +62.', 'Periksa nomor dan gunakan awalan 08 atau +62.'],
            ['SOBAT ID', 11, 'string', 'regex', ['pattern' => ''], 'SOBAT ID tidak sesuai format yang dikonfigurasi.', false, true, 'Panjang dan format SOBAT ID perlu dikonfirmasi BPS.', 'Atur panjang atau pola SOBAT ID setelah ketentuan dikonfirmasi.', null],
            ['Email', 12, 'string', 'email', [], 'Email harus memiliki format alamat email yang valid.', true, false, null, 'Email diperiksa menggunakan format alamat email.', 'Periksa kembali penulisan alamat email.'],
            ['Nomor Rekening', 13, 'string', 'text', ['min_length' => 1], 'Nomor Rekening harus disimpan sebagai teks.', true, false, null, 'Nomor rekening dipertahankan sebagai teks, termasuk angka nol di awal.', 'Simpan kolom Nomor Rekening sebagai teks agar angka nol di awal tetap ada.'],
            ['Nama Bank', 14, 'string', 'text', ['not_numeric_only' => true], 'Nama Bank harus berupa teks.', true, false, null, 'Nama Bank diperiksa sebagai teks.', 'Masukkan nama bank dalam bentuk teks.'],
            ['SOBAT ID', 15, 'string', 'unique', ['target_column' => 'SOBAT ID'], 'SOBAT ID terduplikasi.', false, true, 'Ketentuan keunikan SOBAT ID perlu dikonfirmasi BPS.', 'Aktifkan pemeriksaan duplikat hanya setelah keunikan SOBAT ID dikonfirmasi.', null],
            ['Umur', 16, 'integer', 'age_matches_date', ['age_column' => 'Umur', 'birth_date_column' => 'Tempat, Tanggal Lahir', 'reference_date' => ''], 'Umur tidak sesuai dengan tanggal lahir pada tanggal acuan.', false, true, 'Tanggal acuan dan aturan perhitungan umur perlu dikonfirmasi BPS.', 'Tetapkan tanggal acuan tetap sebelum mengaktifkan pemeriksaan konsistensi umur.', null],
            ['Nomor Rekening', 17, 'string', 'paired_required', ['columns' => ['Nomor Rekening', 'Nama Bank']], 'Nomor Rekening dan Nama Bank harus diisi berpasangan.', false, true, 'Kewajiban pengisian Nomor Rekening dan Nama Bank perlu dikonfirmasi BPS.', 'Konfigurasikan kewajiban kedua kolom setelah dikonfirmasi.', null],
            ['Alamat Desa/Kel', 18, 'string', 'wilayah_match', ['village_column' => 'Alamat Desa/Kel', 'district_column' => 'Alamat Kecamatan', 'mapping' => []], 'Alamat Kecamatan dan Alamat Desa/Kel tidak sesuai referensi wilayah.', false, true, 'Referensi resmi kecamatan dan desa/kelurahan belum tersedia.', 'Tambahkan referensi wilayah resmi sebelum mengaktifkan pemeriksaan ini.', null],
        ];

        foreach ($rules as [$columnName, $columnIndex, $dataType, $validationType, $parameters, $errorMessage, $isActive, $needsConfirmation, $confirmationNote, $description, $suggestion]) {
            $ruleName = match ($validationType) {
                'text' => "Format teks: {$columnName}",
                'date_format' => 'Format Tempat, Tanggal Lahir',
                'integer' => 'Umur bilangan bulat positif',
                'in_list' => "Kategori {$columnName}",
                'phone' => 'Format dasar No Telp',
                'regex' => 'Format SOBAT ID',
                'email' => 'Format Email',
                'unique' => 'Keunikan SOBAT ID',
                'age_matches_date' => 'Konsistensi Umur dan Tanggal Lahir',
                'paired_required' => 'Pasangan Nomor Rekening dan Nama Bank',
                'wilayah_match' => 'Kesesuaian Kecamatan dan Desa/Kel',
                default => $columnName,
            };

            DB::table('validation_rules')->updateOrInsert(
                [
                    'validation_profile_id' => $profileId,
                    'column_name' => $columnName,
                    'validation_type' => $validationType,
                ],
                [
                    'column_index' => $columnIndex,
                    'data_type' => $dataType,
                    'is_required' => false,
                    'parameters' => json_encode($parameters),
                    'error_message' => $errorMessage,
                    'needs_confirmation' => $needsConfirmation,
                    'confirmation_note' => $confirmationNote,
                    'is_active' => $isActive,
                    'rule_name' => $ruleName,
                    'description' => $description,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
            );
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $profileId = DB::table('validation_profiles')
            ->where('slug', 'petugas-olah-vpkrt')
            ->value('id');

        if ($profileId !== null && DB::table('validation_batches')->where('validation_profile_id', $profileId)->exists()) {
            throw new RuntimeException('Profil VPKRT memiliki riwayat batch; migrasi tidak dibatalkan agar riwayat tetap aman.');
        }

        if ($profileId !== null) {
            DB::table('validation_rules')->where('validation_profile_id', $profileId)->delete();
            DB::table('validation_profiles')->where('id', $profileId)->delete();
        }

        $ruleColumns = array_values(array_filter(
            ['rule_name', 'description'],
            static fn (string $column): bool => Schema::hasColumn('validation_rules', $column),
        ));
        if ($ruleColumns !== []) {
            Schema::table('validation_rules', function (Blueprint $table) use ($ruleColumns): void {
                $table->dropColumn($ruleColumns);
            });
        }

        $anomalyColumns = array_values(array_filter(
            ['anomaly_type', 'suggestion'],
            static fn (string $column): bool => Schema::hasColumn('row_anomalies', $column),
        ));
        if ($anomalyColumns !== []) {
            Schema::table('row_anomalies', function (Blueprint $table) use ($anomalyColumns): void {
                $table->dropColumn($anomalyColumns);
            });
        }
    }
};
