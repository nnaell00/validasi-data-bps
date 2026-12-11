<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\ValidationBatch;
use App\Models\ValidationProfile;
use App\Models\ValidationRule;
use App\Services\DummyDataGenerator;
use App\Services\ExcelDataParser;
use App\Services\ValidationEngine;
use Database\Seeders\ValidationProfileSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class VpkrtProfileWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private const HEADERS = [
        'Nama Lengkap',
        'Alamat Detail',
        'Alamat Kecamatan',
        'Alamat Desa/Kel',
        'Tempat, Tanggal Lahir',
        'Umur',
        'JK',
        'Status Kawin',
        'Pendidikan',
        'Pekerjaan',
        'No Telp',
        'SOBAT ID',
        'Email',
        'Nomor Rekening',
        'Nama Bank',
    ];

    public function test_upload_page_lists_profile_specific_rules_and_column_structures(): void
    {
        $this->seed(ValidationProfileSeeder::class);
        $user = $this->createUser('petugas', 'petugas-vpkrt-page@example.test');

        $response = $this->actingAs($user)->get(route('batches.create'));

        $response->assertOk();
        $response->assertSee('Data Kepegawaian (17 Aturan Validasi Aktif)');
        $response->assertSee('Petugas Olah VPKRT (12 Aturan Validasi Aktif)');
        $response->assertSee('Nama Lengkap, Alamat Detail, Alamat Kecamatan', false);
        $response->assertSee(route('batches.dummy-template', ['profile' => 'petugas-olah-vpkrt']), false);
        $response->assertSee(e(route('batches.dummy-template', [
            'profile' => 'petugas-olah-vpkrt',
            'dataset' => 'anomaly',
        ])), false);
    }

    public function test_vpkrt_upload_rejects_missing_and_unknown_headers_with_their_names(): void
    {
        Storage::fake('local');
        $user = $this->createUser('petugas', 'petugas-vpkrt-header@example.test');
        $profile = ValidationProfile::query()->where('slug', 'petugas-olah-vpkrt')->firstOrFail();
        $headers = self::HEADERS;
        $headers[12] = 'Email Alternatif';
        $filePath = $this->createExcelFile($headers, [$this->validVpkrtRow()]);

        try {
            $uploadedFile = new UploadedFile($filePath, 'vpkrt_header_salah.xlsx', null, null, true);
            $response = $this->actingAs($user)
                ->from(route('batches.create'))
                ->post(route('batches.store'), [
                    'validation_profile_id' => $profile->id,
                    'file' => $uploadedFile,
                ]);
        } finally {
            if (file_exists($filePath)) {
                unlink($filePath);
            }
        }

        $response->assertRedirect(route('batches.create'));
        $response->assertSessionHasErrors('file');
        $headerError = session('errors')->getBag('default')->first('file');
        $this->assertStringContainsString('Email', $headerError);
        $this->assertStringContainsString('Email Alternatif', $headerError);
        $this->assertDatabaseCount('validation_batches', 0);
        $this->assertSame([], Storage::disk('local')->allFiles('excel_uploads'));
    }

    public function test_vpkrt_validation_reports_only_enabled_formats_and_keeps_identifiers_as_text(): void
    {
        Storage::fake('local');
        $user = $this->createUser('petugas', 'petugas-vpkrt-validasi@example.test');
        $profile = ValidationProfile::query()->where('slug', 'petugas-olah-vpkrt')->firstOrFail();
        $rows = [
            $this->validVpkrtRow(),
            $this->validVpkrtRow(['Email' => 'bukan-email']),
            $this->validVpkrtRow(['Tempat, Tanggal Lahir' => 'Tanggal Tidak Valid']),
            $this->validVpkrtRow(['Umur' => 0]),
            $this->validVpkrtRow(['No Telp' => '12345']),
            $this->validVpkrtRow([
                'SOBAT ID' => '000000900001',
                'No Telp' => '+6281200000006',
                'Nama Bank' => '',
            ]),
            $this->validVpkrtRow([
                'SOBAT ID' => '000000900001',
                'Umur' => 18,
                'Tempat, Tanggal Lahir' => 'Purwakarta, 1990-05-20',
                'JK' => 'Kategori Uji',
                'Status Kawin' => 'Kategori Uji',
                'Pendidikan' => 'Kategori Uji',
            ]),
            $this->validVpkrtRow(['Nama Lengkap' => '123456']),
            $this->validVpkrtRow(['SOBAT ID' => '00000090010']),
            $this->validVpkrtRow(['SOBAT ID' => '0000009001001']),
            $this->validVpkrtRow(['SOBAT ID' => '00000090A101']),
            $this->validVpkrtRow(['SOBAT ID' => '00000090-101']),
        ];
        $filePath = $this->createExcelFile(self::HEADERS, $rows);

        try {
            $uploadedFile = new UploadedFile($filePath, 'vpkrt_dummy.xlsx', null, null, true);
            $uploadResponse = $this->actingAs($user)->post(route('batches.store'), [
                'validation_profile_id' => $profile->id,
                'file' => $uploadedFile,
            ]);
        } finally {
            if (file_exists($filePath)) {
                unlink($filePath);
            }
        }

        $uploadResponse->assertRedirect();
        $batch = ValidationBatch::query()->where('file_name', 'vpkrt_dummy.xlsx')->firstOrFail();
        $this->assertSame(self::HEADERS, $batch->headers);
        $this->assertSame('000012345678901', $batch->rows()->firstOrFail()->original_data[13]);

        $this->post(route('validation.execute', $batch))
            ->assertRedirect(route('validation.results', $batch));

        $this->assertSame(9, $batch->refresh()->summary['total_anomalies']);
        $this->assertDatabaseHas('row_anomalies', [
            'validation_batch_id' => $batch->id,
            'column_name' => 'Email',
            'anomaly_type' => 'email',
            'invalid_value' => 'bukan-email',
            'suggestion' => 'Periksa kembali penulisan alamat email.',
        ]);
        $this->assertDatabaseHas('row_anomalies', [
            'validation_batch_id' => $batch->id,
            'column_name' => 'Tempat, Tanggal Lahir',
            'anomaly_type' => 'date_format',
            'invalid_value' => 'Tanggal Tidak Valid',
        ]);
        foreach (['00000090010', '0000009001001', '00000090A101', '00000090-101'] as $invalidSobatId) {
            $this->assertDatabaseHas('row_anomalies', [
                'validation_batch_id' => $batch->id,
                'column_name' => 'SOBAT ID',
                'anomaly_type' => 'regex',
                'invalid_value' => $invalidSobatId,
                'error_message' => 'SOBAT ID harus terdiri tepat dari 12 digit angka.',
            ]);
        }
        $this->assertDatabaseMissing('row_anomalies', [
            'validation_batch_id' => $batch->id,
            'column_name' => 'JK',
        ]);
        $this->assertDatabaseMissing('row_anomalies', [
            'validation_batch_id' => $batch->id,
            'column_name' => 'Nama Bank',
        ]);
        $this->assertDatabaseMissing('row_anomalies', [
            'validation_batch_id' => $batch->id,
            'column_name' => 'SOBAT ID',
            'invalid_value' => '000000900001',
        ]);
        $this->assertDatabaseMissing('row_anomalies', [
            'validation_batch_id' => $batch->id,
            'anomaly_type' => 'age_matches_date',
        ]);

        $results = $this->get(route('validation.results', $batch));
        $results->assertOk();
        $results->assertSee('Nama & SOBAT ID');
        $results->assertSee('Jenis anomali: email');
        $results->assertSee('Saran: Periksa kembali penulisan alamat email.');
        $results->assertSee('bukan-email');

        $emailRow = $batch->rows()->where('row_index', 1)->firstOrFail();
        $correctedData = $emailRow->current_data;
        $correctedData[12] = 'responden2@example.test';
        $this->put(route('validation.update-row', [$batch, $emailRow]), ['data' => $correctedData])
            ->assertRedirect(route('validation.results', $batch));
        $this->assertSame('bukan-email', $emailRow->refresh()->original_data[12]);
        $this->assertSame('responden2@example.test', $emailRow->current_data[12]);
        $this->assertDatabaseHas('audit_logs', [
            'batch_row_id' => $emailRow->id,
            'column_name' => 'Email',
            'old_value' => 'bukan-email',
            'new_value' => 'responden2@example.test',
        ]);
        $this->post(route('validation.revalidate', $batch))
            ->assertRedirect(route('validation.results', $batch));
        $this->assertDatabaseMissing('row_anomalies', [
            'validation_batch_id' => $batch->id,
            'column_name' => 'Email',
            'invalid_value' => 'bukan-email',
        ]);

        $exportResponse = $this->get(route('validation.export.data', $batch));
        $exportResponse->assertStreamed();
        $spreadsheet = $this->spreadsheetFromDownload($exportResponse);
        $this->assertSame('000012345678901', $spreadsheet->getActiveSheet()->getCell('N2')->getValue());
        $this->assertSame(DataType::TYPE_STRING, $spreadsheet->getActiveSheet()->getCell('N2')->getDataType());
        $spreadsheet->disconnectWorksheets();
    }

    public function test_admin_can_configure_a_pending_category_before_activating_it(): void
    {
        $this->seed(ValidationProfileSeeder::class);
        $admin = $this->createUser('admin', 'admin-vpkrt-config@example.test');
        $profile = ValidationProfile::query()->where('slug', 'petugas-olah-vpkrt')->firstOrFail();
        $genderRule = $profile->rules()
            ->where('column_name', 'JK')
            ->where('validation_type', 'in_list')
            ->firstOrFail();

        $updateResponse = $this->actingAs($admin)->put(route('profiles.rules.update', [$profile, $genderRule]), [
            'rule_name' => 'Kategori JK terkonfirmasi',
            'description' => 'Kategori JK yang telah disetujui.',
            'error_message' => 'Kategori JK tidak terdaftar.',
            'options' => "Laki-laki\nPerempuan",
            'needs_confirmation' => false,
            'confirmation_note' => '',
            'suggestion' => 'Pilih kategori yang telah ditetapkan.',
        ]);

        $updateResponse->assertRedirect(route('profiles.show', $profile));
        $genderRule->refresh();
        $this->assertSame(['Laki-laki', 'Perempuan'], $genderRule->parameters['options']);
        $this->assertFalse($genderRule->needs_confirmation);
        $this->assertSame(17, ValidationProfile::query()
            ->where('slug', 'data-kepegawaian')
            ->firstOrFail()
            ->rules()
            ->count());

        $this->actingAs($admin)
            ->patch(route('profiles.rules.toggle-status', [$profile, $genderRule]))
            ->assertRedirect();

        $this->assertTrue($genderRule->refresh()->is_active);

        $row = $this->validVpkrtRow();
        $row[6] = 'Kategori Tidak Terdaftar';
        $result = (new ValidationEngine)->validate($profile->fresh(), [$row], self::HEADERS);
        $this->assertSame(1, $result['anomalies_count']);
        $this->assertSame('JK', $result['anomalies'][0]['column_name']);
        $this->assertSame('in_list', $result['anomalies'][0]['anomaly_type']);
    }

    public function test_admin_configured_consistency_rules_use_a_fixed_date_and_explicit_references(): void
    {
        $admin = $this->createUser('admin', 'admin-vpkrt-consistency@example.test');
        $profile = ValidationProfile::query()->where('slug', 'petugas-olah-vpkrt')->firstOrFail();
        $ageRule = $profile->rules()->where('validation_type', 'age_matches_date')->firstOrFail();
        $pairRule = $profile->rules()->where('validation_type', 'paired_required')->firstOrFail();
        $regionRule = $profile->rules()->where('validation_type', 'wilayah_match')->firstOrFail();

        $this->configureAndActivateRule($admin, $profile, $ageRule, [
            'reference_date' => '2026-01-01',
        ]);
        $this->configureAndActivateRule($admin, $profile, $pairRule, [
            'paired_columns' => ['Nomor Rekening', 'Nama Bank'],
        ]);
        $this->configureAndActivateRule($admin, $profile, $regionRule, [
            'wilayah_mapping' => json_encode(['Desa Contoh' => 'Kecamatan Resmi']),
        ]);

        $validAgeWithWrongDistrict = $this->validVpkrtRow([
            'Umur' => 25,
            'Alamat Kecamatan' => 'Kecamatan Tidak Cocok',
        ]);
        $wrongAgeWithMissingBank = $this->validVpkrtRow([
            'Umur' => 24,
            'Alamat Kecamatan' => 'Kecamatan Resmi',
            'Nama Bank' => '',
        ]);
        $emptyOptionalAccountPair = $this->validVpkrtRow([
            'Umur' => 25,
            'Alamat Kecamatan' => 'Kecamatan Resmi',
            'Nomor Rekening' => '',
            'Nama Bank' => '',
        ]);

        $result = (new ValidationEngine)->validate(
            $profile->fresh(),
            [$validAgeWithWrongDistrict, $wrongAgeWithMissingBank, $emptyOptionalAccountPair],
            self::HEADERS,
        );

        $this->assertSame(3, $result['anomalies_count']);
        $this->assertSame(
            ['Umur', 'Nama Bank', 'Alamat Desa/Kel'],
            array_column($result['anomalies'], 'column_name'),
        );
        $this->assertSame(
            ['age_matches_date', 'paired_required', 'wilayah_match'],
            array_column($result['anomalies'], 'anomaly_type'),
        );
    }

    public function test_vpkrt_normal_dummy_template_has_thirty_valid_rows_and_text_identifiers(): void
    {
        $this->seed(ValidationProfileSeeder::class);
        $filePath = (new DummyDataGenerator)->generateVpkrt();

        try {
            $parsed = (new ExcelDataParser)->parse($filePath, 'petugas-olah-vpkrt');
            $spreadsheet = IOFactory::load($filePath);
            $sheet = $spreadsheet->getActiveSheet();

            $result = (new ValidationEngine)->validate(
                ValidationProfile::query()->where('slug', 'petugas-olah-vpkrt')->firstOrFail(),
                $parsed['rows'],
                $parsed['headers'],
            );

            $this->assertSame(self::HEADERS, $parsed['headers']);
            $this->assertCount(30, $parsed['rows']);
            $this->assertCount(30, array_unique(array_column($parsed['rows'], 0)));
            $this->assertCount(30, array_unique(array_column($parsed['rows'], 11)));
            $this->assertSame('PURWAKARTA, 14 Februari 1992', $parsed['rows'][0][4]);
            $this->assertSame('34', (string) $parsed['rows'][0][5]);
            $this->assertSame(DataType::TYPE_NUMERIC, $sheet->getCell('F4')->getDataType());
            $this->assertSame('(SYN-K01) KECAMATAN SINTETIS 01', $parsed['rows'][0][2]);
            $this->assertSame('(SYN-D01) DESA SINTETIS 01', $parsed['rows'][0][3]);
            $this->assertSame('+62 812-0000-0001', $parsed['rows'][0][10]);
            $this->assertSame('000000900001', $parsed['rows'][0][11]);
            $this->assertSame('000000910137', $parsed['rows'][0][13]);
            $this->assertSame(DataType::TYPE_STRING, $sheet->getCell('K4')->getDataType());
            $this->assertSame(DataType::TYPE_STRING, $sheet->getCell('L4')->getDataType());
            $this->assertSame(DataType::TYPE_STRING, $sheet->getCell('N4')->getDataType());
            $this->assertSame(0, $result['anomalies_count']);
            $this->assertSame(30, $result['valid_rows_count']);
            $spreadsheet->disconnectWorksheets();
        } finally {
            if (file_exists($filePath)) {
                unlink($filePath);
            }
        }
    }

    public function test_vpkrt_anomaly_dummy_template_flags_active_rules_and_leaves_pending_rules_simulated(): void
    {
        $this->seed(ValidationProfileSeeder::class);
        $filePath = (new DummyDataGenerator)->generateVpkrtAnomalyCases();

        try {
            $parsed = (new ExcelDataParser)->parse($filePath, 'petugas-olah-vpkrt');
        } finally {
            if (file_exists($filePath)) {
                unlink($filePath);
            }
        }

        $result = (new ValidationEngine)->validate(
            ValidationProfile::query()->where('slug', 'petugas-olah-vpkrt')->firstOrFail(),
            $parsed['rows'],
            $parsed['headers'],
        );

        $this->assertSame(self::HEADERS, $parsed['headers']);
        $this->assertCount(19, $parsed['rows']);
        $this->assertSame(10, $result['anomalies_count']);
        $this->assertSame(
            ['Email', 'Umur', 'Umur', 'Umur', 'No Telp', 'Nama Lengkap', 'SOBAT ID', 'SOBAT ID', 'SOBAT ID', 'SOBAT ID'],
            array_column($result['anomalies'], 'column_name'),
        );
        $this->assertSame(
            ['email', 'integer', 'integer', 'integer', 'phone', 'text', 'regex', 'regex', 'regex', 'regex'],
            array_column($result['anomalies'], 'anomaly_type'),
        );
        $this->assertNotContains('Nomor Rekening', array_column($result['anomalies'], 'column_name'));
        $this->assertNotContains('Nama Bank', array_column($result['anomalies'], 'column_name'));
        $this->assertNotContains('JK', array_column($result['anomalies'], 'column_name'));
        $this->assertNotContains('Status Kawin', array_column($result['anomalies'], 'column_name'));
        $this->assertNotContains('Pendidikan', array_column($result['anomalies'], 'column_name'));
        $this->assertNotContains('Alamat Kecamatan', array_column($result['anomalies'], 'column_name'));
        $this->assertSame('000000900101', $parsed['rows'][0][11]);
        $this->assertSame('000000900101', $parsed['rows'][9][11]);
        $this->assertSame(
            ['00000090010', '0000009001001', '00000090A101', '00000090-101'],
            array_column(array_slice($parsed['rows'], 10, 4), 11),
        );
    }

    public function test_normal_vpkrt_dummy_upload_and_export_preserve_leading_zeroes(): void
    {
        Storage::fake('local');
        $this->seed(ValidationProfileSeeder::class);
        $user = $this->createUser('petugas', 'petugas-vpkrt-dummy-upload@example.test');
        $profile = ValidationProfile::query()->where('slug', 'petugas-olah-vpkrt')->firstOrFail();
        $filePath = (new DummyDataGenerator)->generateVpkrt();

        try {
            $uploadResponse = $this->actingAs($user)->post(route('batches.store'), [
                'validation_profile_id' => $profile->id,
                'file' => new UploadedFile($filePath, 'petugas_olah_vpkrt_dummy.xlsx', null, null, true),
            ]);
        } finally {
            if (file_exists($filePath)) {
                unlink($filePath);
            }
        }

        $uploadResponse->assertRedirect();
        $batch = ValidationBatch::query()
            ->where('file_name', 'petugas_olah_vpkrt_dummy.xlsx')
            ->firstOrFail();
        $this->assertSame(30, $batch->total_rows);
        $this->assertSame('000000910137', $batch->rows()->firstOrFail()->original_data[13]);
        $this->assertSame('000000900001', $batch->rows()->firstOrFail()->original_data[11]);

        $this->post(route('validation.execute', $batch))
            ->assertRedirect(route('validation.results', $batch));
        $this->assertSame(0, $batch->refresh()->summary['total_anomalies']);

        $results = $this->get(route('validation.results', $batch));
        $results->assertOk();
        $results->assertSee('Ringkasan Informasi Petugas Olah VPKRT');
        $results->assertSee('Distribusi Desa/Kelurahan');
        $results->assertSee('Baris Valid');
        $results->assertSee('Baris Anomali');
        $results->assertSee('Total Temuan Anomali');
        $results->assertSee('kategori lainnya');
        $results->assertViewHas('vpkrtInformationSummary', function (array $summary): bool {
            return $summary['total_rows'] === 30
                && $summary['gender']['male'] === 15
                && $summary['gender']['female'] === 15
                && $summary['gender']['recognized_count'] === 30
                && $summary['gender']['male_percentage'] === 50.0
                && $summary['age']['valid_count'] === 30
                && array_sum($summary['age']['groups']) === 30
                && count($summary['district']['categories']) === 6
                && $summary['district']['categories'][0]['count'] === 5
                && $summary['contacts']['telephone']['filled_count'] === 30
                && $summary['contacts']['email']['missing_count'] === 0
                && $summary['contacts']['bank_account']['filled_count'] === 30
                && $summary['contacts']['bank_name']['filled_count'] === 30;
        });

        $firstRow = $batch->rows()->firstOrFail();
        $correctedData = $firstRow->current_data;
        $correctedData[6] = 'Pr';
        $this->put(route('validation.update-row', [$batch, $firstRow]), ['data' => $correctedData])
            ->assertRedirect(route('validation.results', $batch));
        $this->post(route('validation.revalidate', $batch))
            ->assertRedirect(route('validation.results', $batch));
        $this->get(route('validation.results', $batch))
            ->assertViewHas('vpkrtInformationSummary', function (array $summary): bool {
                return $summary['gender']['male'] === 14
                    && $summary['gender']['female'] === 16
                    && $summary['gender']['male_percentage'] === 46.7
                    && $summary['gender']['female_percentage'] === 53.3;
            });

        $exportResponse = $this->get(route('validation.export.data', $batch));
        $exportResponse->assertStreamed();
        $spreadsheet = $this->spreadsheetFromDownload($exportResponse);
        $this->assertSame('000000910137', $spreadsheet->getActiveSheet()->getCell('N2')->getValue());
        $this->assertSame(DataType::TYPE_STRING, $spreadsheet->getActiveSheet()->getCell('N2')->getDataType());
        $this->assertSame('000000900001', $spreadsheet->getActiveSheet()->getCell('L2')->getValue());
        $this->assertSame(DataType::TYPE_STRING, $spreadsheet->getActiveSheet()->getCell('L2')->getDataType());
        $spreadsheet->disconnectWorksheets();
    }

    public function test_vpkrt_summary_separates_missing_and_unknown_categories(): void
    {
        Storage::fake('local');
        $this->seed(ValidationProfileSeeder::class);
        $user = $this->createUser('petugas', 'petugas-vpkrt-summary@example.test');
        $profile = ValidationProfile::query()->where('slug', 'petugas-olah-vpkrt')->firstOrFail();

        foreach ([
            'Status Kawin' => ['(1) Belum Kawin', '(2) Kawin'],
            'Pendidikan' => ['SMA/SMK', 'D3'],
        ] as $columnName => $options) {
            $profile->rules()
                ->where('column_name', $columnName)
                ->where('validation_type', 'in_list')
                ->firstOrFail()
                ->update([
                    'parameters' => ['options' => $options],
                    'needs_confirmation' => false,
                ]);
        }

        $rows = [
            $this->validVpkrtRow([
                'JK' => 'Lk',
                'Status Kawin' => '(2) Kawin',
                'Pendidikan' => 'SMA/SMK',
                'Pekerjaan' => 'Petani',
                'Alamat Kecamatan' => 'Kecamatan Uji A',
                'Alamat Desa/Kel' => 'Desa Uji A',
                'Umur' => 25,
                'No Telp' => '081234567890',
                'Email' => 'petugas1@example.com',
                'Nomor Rekening' => '000000000001',
                'Nama Bank' => 'Bank Mandiri',
            ]),
            $this->validVpkrtRow([
                'JK' => '',
                'Status Kawin' => 'Kategori Tidak Dikenal',
                'Pendidikan' => 'Lainnya',
                'Pekerjaan' => 'Guru',
                'Alamat Kecamatan' => 'Kecamatan Uji B',
                'Alamat Desa/Kel' => 'Desa Uji B',
                'Umur' => '',
                'No Telp' => '',
                'Email' => '',
                'Nomor Rekening' => '',
                'Nama Bank' => '',
            ]),
            $this->validVpkrtRow([
                'JK' => 'X',
                'Status Kawin' => '',
                'Pendidikan' => '',
                'Pekerjaan' => '',
                'Alamat Kecamatan' => '',
                'Alamat Desa/Kel' => '',
                'Umur' => 'umur tidak terbaca',
                'No Telp' => '12345',
                'Email' => 'bukan-email',
                'Nomor Rekening' => 'ABC',
                'Nama Bank' => 'Bank Sintetis',
            ]),
        ];
        $filePath = $this->createExcelFile(self::HEADERS, $rows);

        try {
            $uploadResponse = $this->actingAs($user)->post(route('batches.store'), [
                'validation_profile_id' => $profile->id,
                'file' => new UploadedFile($filePath, 'vpkrt_summary.xlsx', null, null, true),
            ]);
        } finally {
            if (file_exists($filePath)) {
                unlink($filePath);
            }
        }

        $uploadResponse->assertRedirect();
        $batch = ValidationBatch::query()->where('file_name', 'vpkrt_summary.xlsx')->firstOrFail();
        $this->post(route('validation.execute', $batch))
            ->assertRedirect(route('validation.results', $batch));

        $results = $this->get(route('validation.results', $batch));
        $results->assertOk();
        $results->assertSee('Kategori Tidak Dikenal');
        $results->assertSee('Umur kosong');
        $results->assertSee('Ringkasan Informasi Kontak');
        $results->assertViewHas('vpkrtInformationSummary', function (array $summary): bool {
            return $summary['total_rows'] === 3
                && $summary['gender']['male'] === 1
                && $summary['gender']['female'] === 0
                && $summary['gender']['recognized_count'] === 1
                && $summary['gender']['male_percentage'] === 100.0
                && $summary['gender']['missing_count'] === 1
                && $summary['gender']['unrecognized_categories'] === [['label' => 'X', 'count' => 1]]
                && $summary['marital_status']['categories'] === [
                    ['label' => '(2) Kawin', 'count' => 1, 'percentage' => 100.0],
                ]
                && $summary['marital_status']['missing_count'] === 1
                && $summary['marital_status']['unrecognized_count'] === 1
                && $summary['education']['unrecognized_count'] === 1
                && $summary['age']['valid_count'] === 1
                && $summary['age']['average'] === 25.0
                && $summary['age']['missing_count'] === 1
                && $summary['age']['unreadable_count'] === 1
                && $summary['occupation']['missing_count'] === 1
                && $summary['district']['missing_count'] === 1
                && $summary['village']['missing_count'] === 1
                && $summary['contacts']['telephone']['filled_count'] === 2
                && $summary['contacts']['telephone']['missing_count'] === 1
                && $summary['contacts']['email']['filled_count'] === 2
                && $summary['contacts']['email']['missing_count'] === 1
                && $summary['contacts']['bank_account']['filled_count'] === 2
                && $summary['contacts']['bank_name']['missing_count'] === 1;
        });
    }

    public function test_vpkrt_anomaly_template_download_uses_a_separate_filename(): void
    {
        $user = $this->createUser('petugas', 'petugas-vpkrt-anomaly-download@example.test');

        try {
            $response = $this->actingAs($user)->get(route('batches.dummy-template', [
                'profile' => 'petugas-olah-vpkrt',
                'dataset' => 'anomaly',
            ]));

            $response->assertOk();
            $response->assertHeader(
                'content-disposition',
                'attachment; filename=petugas_olah_vpkrt_uji_anomali.xlsx',
            );
        } finally {
            $filePath = storage_path('app/dummy_data_petugas_olah_vpkrt_uji_anomali.xlsx');
            if (file_exists($filePath)) {
                unlink($filePath);
            }
        }
    }

    private function createUser(string $role, string $email): User
    {
        return User::create([
            'name' => 'Pengguna Sintetis',
            'email' => $email,
            'role' => $role,
            'password' => Hash::make('password'),
            'is_active' => true,
        ]);
    }

    /**
     * @param  array<string, mixed>  $parameters
     */
    private function configureAndActivateRule(
        User $admin,
        ValidationProfile $profile,
        ValidationRule $rule,
        array $parameters,
    ): void {
        $this->actingAs($admin)
            ->put(route('profiles.rules.update', [$profile, $rule]), array_merge([
                'rule_name' => $rule->rule_name,
                'description' => $rule->description,
                'error_message' => $rule->error_message,
                'needs_confirmation' => false,
            ], $parameters))
            ->assertRedirect(route('profiles.show', $profile));

        $this->actingAs($admin)
            ->patch(route('profiles.rules.toggle-status', [$profile, $rule]))
            ->assertRedirect();
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<int, mixed>
     */
    private function validVpkrtRow(array $overrides = []): array
    {
        $values = [
            'Nama Lengkap' => 'Responden Dummy',
            'Alamat Detail' => 'Jalan Contoh Nomor 1',
            'Alamat Kecamatan' => 'Kecamatan Contoh',
            'Alamat Desa/Kel' => 'Desa Contoh',
            'Tempat, Tanggal Lahir' => 'Purwakarta, 2000-01-15',
            'Umur' => 26,
            'JK' => 'Kategori Uji',
            'Status Kawin' => 'Kategori Uji',
            'Pendidikan' => 'Kategori Uji',
            'Pekerjaan' => 'Pengolah Data',
            'No Telp' => '081200000001',
            'SOBAT ID' => '000000900001',
            'Email' => 'responden@example.test',
            'Nomor Rekening' => '000012345678901',
            'Nama Bank' => 'Bank Contoh',
        ];

        return array_values(array_replace($values, $overrides));
    }

    /**
     * @param  array<int, string>  $headers
     * @param  array<int, array<int, mixed>>  $rows
     */
    private function createExcelFile(array $headers, array $rows): string
    {
        $filePath = tempnam(sys_get_temp_dir(), 'vpkrt-workflow-');
        if ($filePath === false) {
            self::fail('File sementara untuk data VPKRT tidak dapat dibuat.');
        }

        $sheet = (new Spreadsheet)->getActiveSheet();
        foreach ($headers as $columnIndex => $header) {
            $column = Coordinate::stringFromColumnIndex($columnIndex + 1);
            $sheet->setCellValue("{$column}1", $header);
        }

        foreach ($rows as $rowIndex => $row) {
            foreach ($row as $columnIndex => $value) {
                $coordinate = Coordinate::stringFromColumnIndex($columnIndex + 1).($rowIndex + 2);

                if (in_array($columnIndex, [10, 11, 13], true)) {
                    $sheet->setCellValueExplicit($coordinate, (string) $value, DataType::TYPE_STRING);
                } else {
                    $sheet->setCellValue($coordinate, $value);
                }
            }
        }

        (new Xlsx($sheet->getParent()))->save($filePath);

        return $filePath;
    }

    private function spreadsheetFromDownload(TestResponse $response): Spreadsheet
    {
        $temporaryPath = tempnam(sys_get_temp_dir(), 'vpkrt-export-');
        $this->assertNotFalse($temporaryPath);
        file_put_contents($temporaryPath, $response->streamedContent());

        try {
            return IOFactory::load($temporaryPath);
        } finally {
            unlink($temporaryPath);
        }
    }
}
