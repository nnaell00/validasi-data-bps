<?php

namespace Tests\Unit;

use App\Models\ValidationProfile;
use App\Models\ValidationRule;
use App\Services\ValidationEngine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ValidationEngineTest extends TestCase
{
    use RefreshDatabase;

    public function test_valid_dates_in_configured_formats_are_accepted(): void
    {
        $profile = $this->createDateValidationProfile();
        $engine = new ValidationEngine;

        $result = $engine->validate($profile, [
            [0 => '2024-02-29'],
            [0 => '29/02/2024'],
            [0 => '2024/02/29'],
        ]);

        $this->assertSame(0, $result['anomalies_count']);
        $this->assertSame(3, $result['valid_rows_count']);
    }

    public function test_indonesian_month_name_dates_remain_outside_non_vpkrt_profiles(): void
    {
        $profile = $this->createDateValidationProfile();

        $result = (new ValidationEngine)->validate(
            $profile,
            [[0 => 'PURWAKARTA, 14 Februari 1992']],
        );

        $this->assertSame(1, $result['anomalies_count']);
        $this->assertSame('date_format', $result['anomalies'][0]['anomaly_type']);
    }

    public function test_empty_required_date_is_recorded_as_an_anomaly(): void
    {
        $profile = $this->createDateValidationProfile();
        $engine = new ValidationEngine;

        $result = $engine->validate($profile, [[0 => '']]);

        $this->assertSame(1, $result['anomalies_count']);
        $this->assertSame('', $result['anomalies'][0]['original_value']);
        $this->assertSame('Tanggal harus berupa tanggal yang valid.', $result['anomalies'][0]['error_message']);
    }

    public function test_invalid_dates_are_recorded_as_anomalies_without_throwing(): void
    {
        $profile = $this->createDateValidationProfile();
        $engine = new ValidationEngine;

        $result = $engine->validate($profile, [
            [0 => '31/02/2024'],
            [0 => 'bukan-tanggal'],
        ]);

        $this->assertSame(2, $result['anomalies_count']);
        $this->assertSame('31/02/2024', $result['anomalies'][0]['original_value']);
        $this->assertSame('bukan-tanggal', $result['anomalies'][1]['original_value']);
    }

    public function test_valid_excel_date_serial_is_accepted(): void
    {
        $profile = $this->createDateValidationProfile();
        $engine = new ValidationEngine;

        $result = $engine->validate($profile, [[0 => 45352]]);

        $this->assertSame(0, $result['anomalies_count']);
        $this->assertSame(1, $result['valid_rows_count']);
    }

    public function test_operator_layanan_operasional_may_have_empty_rank_and_grade(): void
    {
        $profile = $this->createEmployeeRankAndGradeValidationProfile();

        $result = (new ValidationEngine)->validate(
            $profile,
            [[0 => '  oPeRaToR   LaYaNaN OpErAsIoNaL  ', 1 => '', 2 => null]],
            ['Stat.Jabatan', 'Pangkat', 'Gol.Akhir'],
        );

        $this->assertSame(0, $result['anomalies_count']);
        $this->assertSame(1, $result['valid_rows_count']);
    }

    public function test_other_employee_positions_still_require_rank_and_grade(): void
    {
        $profile = $this->createEmployeeRankAndGradeValidationProfile();

        $result = (new ValidationEngine)->validate(
            $profile,
            [[0 => 'Fungsional Statistisi', 1 => '', 2 => '']],
            ['Stat.Jabatan', 'Pangkat', 'Gol.Akhir'],
        );

        $this->assertSame(2, $result['anomalies_count']);
        $this->assertSame(['Pangkat', 'Gol.Akhir'], array_column($result['anomalies'], 'column_name'));
    }

    public function test_empty_whatsapp_values_are_anomalies_through_a_header_alias(): void
    {
        $profile = $this->createWhatsAppValidationProfile();

        $result = (new ValidationEngine)->validate(
            $profile,
            [[0 => ''], [0 => '   '], [0 => null]],
            ['No WA'],
        );

        $this->assertSame(3, $result['anomalies_count']);
        $this->assertSame(['', '   ', null], array_column($result['anomalies'], 'original_value'));
        $this->assertSame([0, 0, 0], array_column($result['anomalies'], 'column_index'));
    }

    public function test_whatsapp_remains_required_when_rule_metadata_is_stale(): void
    {
        $profile = $this->createWhatsAppValidationProfile();
        $profile->rules()->firstOrFail()->update(['is_required' => false]);

        $result = (new ValidationEngine)->validate(
            $profile,
            [[19 => null]],
        );

        $this->assertSame(1, $result['anomalies_count']);
        $this->assertSame('No. WA', $result['anomalies'][0]['column_name']);
    }

    public function test_nonempty_whatsapp_values_still_follow_the_phone_format_rule(): void
    {
        $profile = $this->createWhatsAppValidationProfile();

        $result = (new ValidationEngine)->validate(
            $profile,
            [[0 => '081234567890'], [0 => '12345']],
            ['Nomor WhatsApp'],
        );

        $this->assertSame(1, $result['anomalies_count']);
        $this->assertSame('12345', $result['anomalies'][0]['original_value']);
        $this->assertSame(0, $result['anomalies'][0]['column_index']);
    }

    public function test_invalid_nip_and_required_name_detected_as_anomalies(): void
    {
        $profile = ValidationProfile::create([
            'name' => 'Test Profile',
            'slug' => 'test-profile',
        ]);

        ValidationRule::create([
            'validation_profile_id' => $profile->id,
            'column_name' => 'Nama',
            'column_index' => 1,
            'data_type' => 'string',
            'is_required' => true,
            'validation_type' => 'none',
            'error_message' => 'Nama pegawai wajib diisi.',
            'is_active' => true,
        ]);

        ValidationRule::create([
            'validation_profile_id' => $profile->id,
            'column_name' => 'NIP',
            'column_index' => 2,
            'data_type' => 'string',
            'is_required' => true,
            'validation_type' => 'regex',
            'parameters' => ['pattern' => '/^\d{18}$/'],
            'error_message' => 'NIP harus 18 digit angka.',
            'needs_confirmation' => true,
            'is_active' => true,
        ]);

        $rows = [
            // Baris 1: Nama kosong & NIP hanya 10 digit (2 anomali)
            [1 => '', 2 => '1234567890'],
            // Baris 2: Valid
            [1 => 'Ahmad Dahlan', 2 => '198501012010011001'],
        ];

        $engine = new ValidationEngine;
        $result = $engine->validate($profile, $rows);

        $this->assertEquals(2, $result['anomalies_count']);
        $this->assertEquals(1, $result['valid_rows_count']);
        $this->assertEquals(1, $result['anomalous_rows_count']);

        // Pastikan flag needs_confirmation tercatat
        $nipAnomaly = collect($result['anomalies'])->firstWhere('column_name', 'NIP');
        $this->assertNotNull($nipAnomaly);
        $this->assertTrue($nipAnomaly['needs_confirmation']);
    }

    public function test_nip_accepts_exact_digits_and_whitespace_normalized_strings(): void
    {
        $profile = $this->createNipValidationProfile();
        $engine = new ValidationEngine;
        $values = [
            '000123456789012345',
            '00012345 6789012345',
            ' 000123456789012345 ',
        ];

        $result = $engine->validate($profile, array_map(
            static fn (string $value): array => [2 => $value],
            $values,
        ));

        $this->assertSame(0, $result['anomalies_count']);
        $this->assertSame(3, $result['valid_rows_count']);
    }

    public function test_combined_legacy_and_new_nip_is_normalized_to_new_nip(): void
    {
        $profile = $this->createNipValidationProfile();
        $engine = new ValidationEngine;
        $values = [
            '340015525 197601101997122001',
            '340015525197601101997122001',
        ];

        $result = $engine->validate($profile, array_map(
            static fn (string $value): array => [2 => $value],
            $values,
        ));

        $this->assertSame(0, $result['anomalies_count']);
        $this->assertSame([
            '197601101997122001',
            '197601101997122001',
        ], array_column($result['normalized_nips'], 2));
    }

    public function test_invalid_nip_without_confident_candidate_remains_an_anomaly(): void
    {
        $profile = $this->createNipValidationProfile();
        $engine = new ValidationEngine;
        $values = [
            '3400155251976011019971220010',
            '340015525 invalid-nip',
            '340015525 19760110199712200',
        ];

        $result = $engine->validate($profile, array_map(
            static fn (string $value): array => [2 => $value],
            $values,
        ));

        $this->assertSame(3, $result['anomalies_count']);
        $this->assertSame($values, array_column($result['anomalies'], 'original_value'));
        $this->assertStringContainsString('28', $result['anomalies'][0]['error_message']);
        $this->assertStringContainsString('digit angka', $result['anomalies'][1]['error_message']);
        $this->assertStringContainsString('27 digit', $result['anomalies'][2]['error_message']);
    }

    public function test_nip_whitespace_is_removed_for_validation_and_normalized_value_is_returned(): void
    {
        $profile = $this->createNipValidationProfile();
        $engine = new ValidationEngine;

        $result = $engine->validate($profile, [[2 => ' 19760110 1997122001 ']]);

        $this->assertSame(0, $result['anomalies_count']);
        $this->assertSame('197601101997122001', $result['normalized_nips'][0][2]);
    }

    public function test_recognized_gender_values_are_case_and_whitespace_insensitive(): void
    {
        $profile = $this->createGenderValidationProfile();
        $engine = new ValidationEngine;
        $values = [
            'L',
            'LK',
            'Laki-laki',
            ' l ',
            ' lk ',
            ' LAKI-LAKI ',
            'P',
            'PR',
            'Perempuan',
            ' p ',
            ' pr ',
            ' PEREMPUAN ',
            'Wanita',
            ' WANITA ',
        ];

        $result = $engine->validate($profile, array_map(
            static fn (string $value): array => [9 => $value],
            $values,
        ));

        $this->assertSame(0, $result['anomalies_count']);
        $this->assertSame(count($values), $result['valid_rows_count']);
    }

    public function test_unrecognized_gender_values_remain_anomalies_without_changing_originals(): void
    {
        $profile = $this->createGenderValidationProfile();
        $engine = new ValidationEngine;
        $values = ['Pria', ' Tidak diketahui '];

        $result = $engine->validate($profile, array_map(
            static fn (string $value): array => [9 => $value],
            $values,
        ));

        $this->assertSame(2, $result['anomalies_count']);
        $this->assertSame($values, array_column($result['anomalies'], 'original_value'));
    }

    public function test_employee_rules_read_reordered_alias_columns_from_their_headers(): void
    {
        $profile = ValidationProfile::create([
            'name' => 'Data Kepegawaian',
            'slug' => 'data-kepegawaian',
        ]);
        ValidationRule::create([
            'validation_profile_id' => $profile->id,
            'column_name' => 'NIP',
            'column_index' => 2,
            'data_type' => 'string',
            'is_required' => true,
            'validation_type' => 'regex',
            'parameters' => ['pattern' => '/^[0-9]{18}$/D'],
            'error_message' => 'NIP harus terdiri tepat dari 18 digit angka.',
            'is_active' => true,
        ]);
        ValidationRule::create([
            'validation_profile_id' => $profile->id,
            'column_name' => 'Jenis Kelamin',
            'column_index' => 9,
            'data_type' => 'enum',
            'is_required' => true,
            'validation_type' => 'in_list',
            'parameters' => ['options' => ['L', 'P']],
            'error_message' => 'Jenis kelamin tidak valid.',
            'is_active' => true,
        ]);

        $result = (new ValidationEngine)->validate(
            $profile,
            [
                [0 => 'X', 1 => 'Pegawai Sintetis', 2 => '12345'],
                [0 => 'P', 1 => 'Pegawai Sintetis', 2 => '198801152011011002'],
            ],
            ['Gender', 'Nama', 'NIP'],
        );

        $this->assertSame(1, $result['valid_rows_count']);
        $this->assertSame(1, $result['anomalous_rows_count']);
        $this->assertSame(2, $result['anomalies_count']);
        $this->assertSame([2, 0], array_column($result['anomalies'], 'column_index'));
    }

    public function test_missing_employee_header_does_not_read_an_unrelated_column_by_its_old_index(): void
    {
        $profile = ValidationProfile::create([
            'name' => 'Data Kepegawaian',
            'slug' => 'data-kepegawaian',
        ]);
        ValidationRule::create([
            'validation_profile_id' => $profile->id,
            'column_name' => 'Pendidikan (SK)',
            'column_index' => 7,
            'data_type' => 'string',
            'is_required' => true,
            'validation_type' => 'none',
            'error_message' => 'Pendidikan wajib diisi.',
            'is_active' => true,
        ]);

        $result = (new ValidationEngine)->validate(
            $profile,
            [[0 => 'Pegawai Sintetis', 1 => 'nilai kolom lain']],
            ['Nama', 'Kolom Tambahan'],
        );

        $this->assertSame(1, $result['anomalies_count']);
        $this->assertSame(null, $result['anomalies'][0]['original_value']);
        $this->assertSame(-1, $result['anomalies'][0]['column_index']);
    }

    private function createNipValidationProfile(): ValidationProfile
    {
        $profile = ValidationProfile::create([
            'name' => 'Profil NIP Uji',
            'slug' => 'profil-nip-uji',
        ]);

        ValidationRule::create([
            'validation_profile_id' => $profile->id,
            'column_name' => 'NIP',
            'column_index' => 2,
            'data_type' => 'string',
            'is_required' => true,
            'validation_type' => 'regex',
            'parameters' => ['pattern' => '/^[0-9]{18}$/D'],
            'error_message' => 'NIP harus terdiri tepat dari 18 digit angka.',
            'needs_confirmation' => true,
            'is_active' => true,
        ]);

        return $profile;
    }

    private function createGenderValidationProfile(): ValidationProfile
    {
        $profile = ValidationProfile::create([
            'name' => 'Profil Gender Uji',
            'slug' => 'profil-gender-uji',
        ]);

        ValidationRule::create([
            'validation_profile_id' => $profile->id,
            'column_name' => 'Jenis Kelamin',
            'column_index' => 9,
            'data_type' => 'enum',
            'is_required' => true,
            'validation_type' => 'in_list',
            'parameters' => ['options' => ['L', 'LK', 'Laki-laki', 'P', 'PR', 'Perempuan', 'Wanita']],
            'error_message' => 'Jenis kelamin harus L, LK, Laki-laki, P, PR, Perempuan, atau Wanita.',
            'is_active' => true,
        ]);

        return $profile;
    }

    private function createDateValidationProfile(): ValidationProfile
    {
        $profile = ValidationProfile::create([
            'name' => 'Profil Tanggal Uji',
            'slug' => 'profil-tanggal-uji',
        ]);

        ValidationRule::create([
            'validation_profile_id' => $profile->id,
            'column_name' => 'Tanggal',
            'column_index' => 0,
            'data_type' => 'date',
            'is_required' => true,
            'validation_type' => 'date_format',
            'parameters' => ['format' => 'Y-m-d|d/m/Y|Y/m/d'],
            'error_message' => 'Tanggal harus berupa tanggal yang valid.',
            'is_active' => true,
        ]);

        return $profile;
    }

    private function createEmployeeRankAndGradeValidationProfile(): ValidationProfile
    {
        $profile = ValidationProfile::create([
            'name' => 'Data Kepegawaian',
            'slug' => 'data-kepegawaian',
        ]);

        foreach ([
            ['Stat.Jabatan', 0, 'none', null],
            ['Pangkat', 1, 'none', null],
            ['Gol.Akhir', 2, 'regex', ['pattern' => '/^(I|II|III|IV)\/[a-e]$/i']],
        ] as [$columnName, $columnIndex, $validationType, $parameters]) {
            ValidationRule::create([
                'validation_profile_id' => $profile->id,
                'column_name' => $columnName,
                'column_index' => $columnIndex,
                'data_type' => 'string',
                'is_required' => true,
                'validation_type' => $validationType,
                'parameters' => $parameters,
                'error_message' => "{$columnName} wajib diisi.",
                'is_active' => true,
            ]);
        }

        return $profile;
    }

    private function createWhatsAppValidationProfile(): ValidationProfile
    {
        $profile = ValidationProfile::create([
            'name' => 'Data Kepegawaian',
            'slug' => 'data-kepegawaian',
        ]);

        ValidationRule::create([
            'validation_profile_id' => $profile->id,
            'column_name' => 'No. WA',
            'column_index' => 19,
            'data_type' => 'string',
            'is_required' => true,
            'validation_type' => 'phone',
            'parameters' => ['pattern' => '/^(\+?62|08)\d{8,13}$/'],
            'error_message' => 'Nomor WhatsApp wajib diisi dan harus berformat nomor Indonesia yang valid.',
            'is_active' => true,
        ]);

        return $profile;
    }
}
