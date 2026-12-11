<?php

namespace App\Services;

use DateTimeImmutable;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class DummyDataGenerator
{
    private const VPKRT_REFERENCE_DATE = '2026-12-10';

    /**
     * @var array<int, string>
     */
    private const VPKRT_HEADERS = [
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

    /**
     * @var array<int, string>
     */
    private const INDONESIAN_MONTHS = [
        1 => 'Januari',
        2 => 'Februari',
        3 => 'Maret',
        4 => 'April',
        5 => 'Mei',
        6 => 'Juni',
        7 => 'Juli',
        8 => 'Agustus',
        9 => 'September',
        10 => 'Oktober',
        11 => 'November',
        12 => 'Desember',
    ];

    /**
     * Menghasilkan file Excel sintetis data kepegawaian BPS Purwakarta
     * berisi data valid dan data anomali untuk pengujian sistem.
     *
     * @return string Path file spreadsheet sementara
     */
    public function generate(): string
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Data Kepegawaian');

        // Header kolom sesuai rancangan struktur
        $headers = [
            'No.',
            'Nama',
            'NIP',
            'Stat.Jabatan',
            'Pangkat',
            'Gol.Akhir',
            'TMT Gol.',
            'Pendidikan (SK)',
            'Tgl.Lulus (SK)',
            'Jenis Kelamin',
            'Tgl.Lahir',
            'NIK',
            'Kolom_Raw_1', // Kolom belum diketahui 1 (dipertahankan)
            'Kolom_Raw_2', // Kolom belum diketahui 2 (dipertahankan)
            'Kolom_Raw_3', // Kolom belum diketahui 3 (dipertahankan)
            'MK',
            'Pengingat SKS',
            'Pengingat Pensiun',
            'Pengingat KGB',
            'No. WA',
        ];

        // Tulis header di baris ke-1
        foreach ($headers as $colIndex => $headerName) {
            $colLetter = Coordinate::stringFromColumnIndex($colIndex + 1);
            $sheet->setCellValue("{$colLetter}1", $headerName);
        }

        // Data dummy sintetis (20 baris: kombinasi data valid dan variasi anomali)
        $data = [
            // 1. Data Valid (No WA terisi)
            [1, 'Ahmad Fauzi, S.Stat.', '198801152011011002', 'Fungsional Statistisi Muda', 'Penata', 'III/c', '2021-04-01', 'S1 Statistika', '2010-09-15', 'L', '1988-01-15', '3214011501880001', 'RAW-X01', 'RAW-Y01', 'RAW-Z01', '10 Thn 3 Bln', '2025-09-01', '2048-02-01', '2025-04-01', '081234567891'],
            // 2. ANOMALI: No WA kosong
            [2, 'Siti Nurhaliza, S.Tr.Stat.', '199503202018022001', 'Statistisi Pertama', 'Penata Muda', 'III/a', '2022-10-01', 'D4 Statistika Polstat STIS', '2017-08-25', 'P', '1995-03-20', '3214026003950002', 'RAW-X02', 'RAW-Y02', 'RAW-Z02', '5 Thn 8 Bln', '2026-03-01', '2055-04-01', '2024-10-01', ''],
            // 3. Data Valid (Format NIP standar BKN dengan spasi)
            [3, 'Budi Santoso, M.Si.', '19820510 200604 1 003', 'Pranata Komputer Madya', 'Pembina', 'IV/a', '2020-04-01', 'S2 Ilmu Komputer', '2012-07-10', 'L', '1982-05-10', '3214031005820003', 'RAW-X03', 'RAW-Y03', 'RAW-Z03', '17 Thn 0 Bln', '2026-01-15', '2042-06-01', '2024-04-01', '085712345678'],
            // 4. ANOMALI: No WA kosong
            [4, 'Dewi Kartika, A.Md.', '199207042014032002', 'Pranata Komputer Mahir', 'Pengatur Tk. I', 'II/d', '2021-10-01', 'D3 Manajemen Informatika', '2013-09-01', 'P', '1992-07-04', '3214014407920004', 'RAW-X04', 'RAW-Y04', 'RAW-Z04', '9 Thn 5 Bln', '2025-11-20', '2052-08-01', '2025-10-01', null],
            // 5. Data Valid
            [5, 'Rendra Wijaya, S.E.', '199011122015031004', 'Analis Pengelolaan Keuangan APBN', 'Penata Muda Tk. I', 'III/b', '2021-04-01', 'S1 Ekonomi Pembangunan', '2013-11-20', 'L', '1990-11-12', '3214051211900005', 'RAW-X05', 'RAW-Y05', 'RAW-Z05', '8 Thn 2 Bln', '2026-06-01', '2050-12-01', '2025-04-01', '6281399887766'],
            // 6. Data Valid
            [6, 'Indah Permatasari, S.E.', '199308182019012003', 'Pengelola Pengadaan Barang/Jasa', 'Penata Muda', 'III/a', '2023-04-01', 'S1 Manajemen', '2016-02-14', 'Perempuan', '1993-08-18', '3214065808930006', 'RAW-X06', 'RAW-Y06', 'RAW-Z06', '4 Thn 9 Bln', '2025-08-10', '2053-09-01', '2025-04-01', '087811223344'],
            // 7. Data Valid
            [7, 'Agus Supriyatna, S.Si.', '198604252009121001', 'Kepala Subbagian Umum', 'Penata Tk. I', 'III/d', '2020-10-01', 'S1 Matematika', '2008-08-20', 'Laki-laki', '1986-04-25', '3214012504860007', 'RAW-X07', 'RAW-Y07', 'RAW-Z07', '14 Thn 1 Bln', '2026-04-01', '2046-05-01', '2024-10-01', '081322334455'],

            // 8. ANOMALI: NIP salah (hanya 10 digit angka)
            [8, 'Bambang Kusuma, S.Sos.', '1987010199', 'Fungsional Umum', 'Penata Muda', 'III/a', '2021-04-01', 'S1 Administrasi Publik', '2010-06-15', 'L', '1987-01-01', '3214020101870008', 'RAW-X08', 'RAW-Y08', 'RAW-Z08', '7 Thn', '2025-04-01', '2047-02-01', '2025-04-01', '081233445566'],
            // 9. ANOMALI GANDA: Golongan tidak valid dan No WA kosong
            [9, 'Citra Lestari, S.Tr.Stat.', '199602142019022002', 'Statistisi Pertama', 'Penata Muda', 'V/A', '2022-04-01', 'D4 Statistika Polstat STIS', '2018-09-01', 'P', '1996-02-14', '3214015402960009', 'RAW-X09', 'RAW-Y09', 'RAW-Z09', '4 Thn 2 Bln', '2025-07-01', '2056-03-01', '2024-04-01', ''],
            // 10. ANOMALI: Nama Kosong (Wajib terisi)
            [10, '', '199109092015021003', 'Statistisi Ahli Muda', 'Penata', 'III/c', '2022-10-01', 'S1 Sains Data', '2013-10-10', 'L', '1991-09-09', '3214010909910010', 'RAW-X10', 'RAW-Y10', 'RAW-Z10', '8 Thn', '2026-09-01', '2051-10-01', '2024-10-01', '089611223344'],
            // 11. ANOMALI: Jenis Kelamin tidak valid ('Waria' bukan enum L/P)
            [11, 'Eka Wahyuni, A.Md.', '199405052016022001', 'Pengadministrasi Umum', 'Pengatur', 'II/c', '2020-04-01', 'D3 Akuntansi', '2015-08-15', 'Bukan-L-P', '1994-05-05', '3214014505940011', 'RAW-X11', 'RAW-Y11', 'RAW-Z11', '6 Thn', '2025-02-01', '2054-06-01', '2024-04-01', '081255667788'],
            // 12. ANOMALI: NIK kurang digit (hanya 12 digit, seharusnya 16 digit)
            [12, 'Fajar Ramadhan, S.Kom.', '198912252014021002', 'Pranata Komputer Ahli Muda', 'Penata Tk. I', 'III/d', '2022-04-01', 'S1 Sistem Informasi', '2012-03-20', 'L', '1989-12-25', '321401251289', 'RAW-X12', 'RAW-Y12', 'RAW-Z12', '9 Thn', '2026-05-01', '2049-01-01', '2024-04-01', '081377889900'],
            // 13. ANOMALI GANDA: Tgl Lahir teks rusak dan No WA kosong
            [13, 'Gita Gutawa, S.Stat.', '199708172020012004', 'Statistisi Pertama', 'Penata Muda', 'III/a', '2023-10-01', 'S1 Statistika Terapan', '2019-09-01', 'P', 'FormatTglSalah', '3214015708970013', 'RAW-X13', 'RAW-Y13', 'RAW-Z13', '3 Thn', '2025-04-01', '2057-09-01', '2025-10-01', ''],
            // 14. ANOMALI: No WA tidak sesuai format Indonesia ('01234' bukan nomor seluler valid)
            [14, 'Hendra Gunawan, S.E.', '198506152010011005', 'Bendahara Pengeluaran', 'Penata Tk. I', 'III/d', '2020-04-01', 'S1 Keuangan', '2008-07-25', 'L', '1985-06-15', '3214011506850014', 'RAW-X14', 'RAW-Y14', 'RAW-Z14', '13 Thn', '2026-02-01', '2045-07-01', '2024-04-01', '01234567'],
            // 15. ANOMALI GANDA: NIP salah digit & NIK salah digit & Golongan salah
            [15, 'Irfan Hakim, S.Sos.', '99999', 'Staf Pengolah Data', 'Penata Muda', 'X/z', '2021-04-01', 'S1 Komunikasi', '2011-05-10', 'L', '1988-10-10', '123', 'RAW-X15', 'RAW-Y15', 'RAW-Z15', '5 Thn', '2025-12-01', '2048-11-01', '2025-04-01', '081988776655'],
        ];

        $rowNum = 2;
        foreach ($data as $row) {
            foreach ($row as $colIndex => $value) {
                $colLetter = Coordinate::stringFromColumnIndex($colIndex + 1);
                // Set explicit string type for NIP, NIK, No WA agar angka 0 di depan tidak hilang di Excel
                if (in_array($colIndex, [2, 10, 11, 19])) {
                    $sheet->setCellValueExplicit("{$colLetter}{$rowNum}", (string) $value, DataType::TYPE_STRING);
                } else {
                    $sheet->setCellValue("{$colLetter}{$rowNum}", $value);
                }
            }
            $rowNum++;
        }

        // Styling Header Excel
        $highestCol = Coordinate::stringFromColumnIndex(count($headers));
        $headerRange = "A1:{$highestCol}1";

        $sheet->getStyle($headerRange)->applyFromArray([
            'font' => [
                'bold' => true,
                'color' => ['rgb' => 'FFFFFF'],
            ],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => '004B87'], // Biru BPS
            ],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
            ],
        ]);

        // Auto-width kolom
        foreach (range(1, count($headers)) as $col) {
            $colLetter = Coordinate::stringFromColumnIndex($col);
            $sheet->getColumnDimension($colLetter)->setAutoSize(true);
        }

        $tempPath = storage_path('app/dummy_data_kepegawaian_bps_purwakarta.xlsx');
        if (! file_exists(dirname($tempPath))) {
            mkdir(dirname($tempPath), 0755, true);
        }

        $writer = new Xlsx($spreadsheet);
        $writer->save($tempPath);

        return $tempPath;
    }

    /**
     * Generate synthetic VPKRT rows for demonstrations and validation tests.
     */
    public function generateVpkrt(): string
    {
        $people = [
            ['name' => 'Aditya Pratama', 'birth_place' => 'PURWAKARTA', 'birth_date' => '1992-02-14', 'gender' => 'Lk', 'marital_status' => '(2) Kawin', 'education' => 'D4/S1', 'occupation' => 'Wiraswasta'],
            ['name' => 'Siti Rahmawati', 'birth_place' => 'SUBANG', 'birth_date' => '1996-04-15', 'gender' => 'Pr', 'marital_status' => '(1) Belum Kawin', 'education' => 'SMA/SMK', 'occupation' => 'Karyawan Swasta'],
            ['name' => 'Dedi Kurniawan', 'birth_place' => 'KARAWANG', 'birth_date' => '1988-09-03', 'gender' => 'Lk', 'marital_status' => '(2) Kawin', 'education' => 'D3', 'occupation' => 'Pedagang'],
            ['name' => 'Rina Marlina', 'birth_place' => 'BANDUNG', 'birth_date' => '1994-12-21', 'gender' => 'Pr', 'marital_status' => '(2) Kawin', 'education' => 'D4/S1', 'occupation' => 'Guru Honorer'],
            ['name' => 'Fajar Ramadhan', 'birth_place' => 'PURWAKARTA', 'birth_date' => '1990-06-08', 'gender' => 'Lk', 'marital_status' => '(1) Belum Kawin', 'education' => 'SMA/SMK', 'occupation' => 'Petani'],
            ['name' => 'Nur Aisyah', 'birth_place' => 'SUMEDANG', 'birth_date' => '1998-03-19', 'gender' => 'Pr', 'marital_status' => '(1) Belum Kawin', 'education' => 'D3', 'occupation' => 'Penjahit'],
            ['name' => 'Rizky Maulana', 'birth_place' => 'CIANJUR', 'birth_date' => '1985-11-27', 'gender' => 'Lk', 'marital_status' => '(2) Kawin', 'education' => 'D4/S1', 'occupation' => 'Karyawan Swasta'],
            ['name' => 'Dewi Anggraini', 'birth_place' => 'PURWAKARTA', 'birth_date' => '1993-07-12', 'gender' => 'Pr', 'marital_status' => '(2) Kawin', 'education' => 'D4/S1', 'occupation' => 'Pemilik Warung'],
            ['name' => 'Agus Setiawan', 'birth_place' => 'TASIKMALAYA', 'birth_date' => '1982-01-30', 'gender' => 'Lk', 'marital_status' => '(2) Kawin', 'education' => 'SMA/SMK', 'occupation' => 'Buruh Harian'],
            ['name' => 'Maya Puspitasari', 'birth_place' => 'CIREBON', 'birth_date' => '2000-10-05', 'gender' => 'Pr', 'marital_status' => '(1) Belum Kawin', 'education' => 'D4/S1', 'occupation' => 'Mahasiswa'],
            ['name' => 'Budi Hermawan', 'birth_place' => 'PURWAKARTA', 'birth_date' => '1987-05-16', 'gender' => 'Lk', 'marital_status' => '(2) Kawin', 'education' => 'D3', 'occupation' => 'Montir'],
            ['name' => 'Lina Apriliani', 'birth_place' => 'GARUT', 'birth_date' => '1995-08-24', 'gender' => 'Pr', 'marital_status' => '(2) Kawin', 'education' => 'SMA/SMK', 'occupation' => 'Pedagang'],
            ['name' => 'Rudi Hartono', 'birth_place' => 'SUBANG', 'birth_date' => '1979-04-02', 'gender' => 'Lk', 'marital_status' => '(2) Kawin', 'education' => 'SMA/SMK', 'occupation' => 'Peternak'],
            ['name' => 'Fitri Handayani', 'birth_place' => 'PURWAKARTA', 'birth_date' => '1999-02-11', 'gender' => 'Pr', 'marital_status' => '(1) Belum Kawin', 'education' => 'D4/S1', 'occupation' => 'Staf Administrasi'],
            ['name' => 'Ilham Fauzi', 'birth_place' => 'BEKASI', 'birth_date' => '1991-09-29', 'gender' => 'Lk', 'marital_status' => '(2) Kawin', 'education' => 'D3', 'occupation' => 'Pengemudi'],
            ['name' => 'Nia Kurniasih', 'birth_place' => 'PURWAKARTA', 'birth_date' => '1989-12-07', 'gender' => 'Pr', 'marital_status' => '(2) Kawin', 'education' => 'D4/S1', 'occupation' => 'Karyawan Swasta'],
            ['name' => 'Wahyu Saputra', 'birth_place' => 'BOGOR', 'birth_date' => '1997-06-18', 'gender' => 'Lk', 'marital_status' => '(1) Belum Kawin', 'education' => 'SMA/SMK', 'occupation' => 'Teknisi'],
            ['name' => 'Yuni Lestari', 'birth_place' => 'PURWAKARTA', 'birth_date' => '1986-03-25', 'gender' => 'Pr', 'marital_status' => '(2) Kawin', 'education' => 'D3', 'occupation' => 'Kader Posyandu'],
            ['name' => 'Taufik Hidayat', 'birth_place' => 'MAJALENGKA', 'birth_date' => '1994-01-09', 'gender' => 'Lk', 'marital_status' => '(1) Belum Kawin', 'education' => 'D4/S1', 'occupation' => 'Wiraswasta'],
            ['name' => 'Eka Novitasari', 'birth_place' => 'PURWAKARTA', 'birth_date' => '1992-11-13', 'gender' => 'Pr', 'marital_status' => '(2) Kawin', 'education' => 'D4/S1', 'occupation' => 'Guru'],
            ['name' => 'Hendra Gunawan', 'birth_place' => 'KUNINGAN', 'birth_date' => '1984-08-31', 'gender' => 'Lk', 'marital_status' => '(2) Kawin', 'education' => 'SMA/SMK', 'occupation' => 'Petani'],
            ['name' => 'Salsa Amelia', 'birth_place' => 'PURWAKARTA', 'birth_date' => '2001-05-22', 'gender' => 'Pr', 'marital_status' => '(1) Belum Kawin', 'education' => 'D4/S1', 'occupation' => 'Kasir'],
            ['name' => 'Andi Firmansyah', 'birth_place' => 'CIMAHI', 'birth_date' => '1990-10-17', 'gender' => 'Lk', 'marital_status' => '(2) Kawin', 'education' => 'D3', 'occupation' => 'Karyawan Swasta'],
            ['name' => 'Wulan Sari', 'birth_place' => 'PURWAKARTA', 'birth_date' => '1983-02-06', 'gender' => 'Pr', 'marital_status' => '(2) Kawin', 'education' => 'SMA/SMK', 'occupation' => 'Perajin Makanan'],
            ['name' => 'Doni Saputro', 'birth_place' => 'PURWAKARTA', 'birth_date' => '1996-07-04', 'gender' => 'Lk', 'marital_status' => '(1) Belum Kawin', 'education' => 'D4/S1', 'occupation' => 'Petugas Lapangan'],
            ['name' => 'Ratna Komalasari', 'birth_place' => 'SUKABUMI', 'birth_date' => '1981-12-19', 'gender' => 'Pr', 'marital_status' => '(2) Kawin', 'education' => 'D3', 'occupation' => 'Penjual Kue'],
            ['name' => 'Rangga Permana', 'birth_place' => 'PURWAKARTA', 'birth_date' => '1998-09-11', 'gender' => 'Lk', 'marital_status' => '(1) Belum Kawin', 'education' => 'SMA/SMK', 'occupation' => 'Wiraswasta'],
            ['name' => 'Nenden Nurhayati', 'birth_place' => 'CIAMIS', 'birth_date' => '1988-04-28', 'gender' => 'Pr', 'marital_status' => '(2) Kawin', 'education' => 'D4/S1', 'occupation' => 'Guru Honorer'],
            ['name' => 'Yusuf Maulana', 'birth_place' => 'PURWAKARTA', 'birth_date' => '1978-07-23', 'gender' => 'Lk', 'marital_status' => '(2) Kawin', 'education' => 'SMA/SMK', 'occupation' => 'Peternak'],
            ['name' => 'Dian Pertiwi', 'birth_place' => 'INDRAMAYU', 'birth_date' => '1993-05-02', 'gender' => 'Pr', 'marital_status' => '(2) Kawin', 'education' => 'D3', 'occupation' => 'Staf Administrasi'],
        ];

        $regions = [
            ['district' => '(SYN-K01) KECAMATAN SINTETIS 01', 'village' => '(SYN-D01) DESA SINTETIS 01', 'hamlet' => 'Kenanga Sintetis'],
            ['district' => '(SYN-K02) KECAMATAN SINTETIS 02', 'village' => '(SYN-D02) DESA SINTETIS 02', 'hamlet' => 'Melati Sintetis'],
            ['district' => '(SYN-K03) KECAMATAN SINTETIS 03', 'village' => '(SYN-D03) DESA SINTETIS 03', 'hamlet' => 'Cempaka Sintetis'],
            ['district' => '(SYN-K04) KECAMATAN SINTETIS 04', 'village' => '(SYN-D04) DESA SINTETIS 04', 'hamlet' => 'Mawar Sintetis'],
            ['district' => '(SYN-K05) KECAMATAN SINTETIS 05', 'village' => '(SYN-D05) DESA SINTETIS 05', 'hamlet' => 'Flamboyan Sintetis'],
            ['district' => '(SYN-K06) KECAMATAN SINTETIS 06', 'village' => '(SYN-D06) DESA SINTETIS 06', 'hamlet' => 'Anggrek Sintetis'],
        ];

        $rows = [];
        $accountLengths = [12, 14, 15, 16, 13];
        foreach ($people as $index => $person) {
            $sequence = $index + 1;
            $region = $regions[$index % count($regions)];
            $accountNumber = str_pad(
                (string) (910000 + ($sequence * 137)),
                $accountLengths[$index % count($accountLengths)],
                '0',
                STR_PAD_LEFT,
            );

            $rows[] = $this->buildVpkrtRow(array_merge($person, [
                'district' => $region['district'],
                'village' => $region['village'],
                'address' => sprintf(
                    'Kp. %s, Jl. Data Sintetis No. %d, RT %03d/RW %03d',
                    $region['hamlet'],
                    $sequence + 4,
                    ($sequence % 8) + 1,
                    ($sequence % 5) + 1,
                ),
                'phone' => sprintf('+62 812-0000-%04d', $sequence),
                'sobat_id' => sprintf('%012d', 900000 + $sequence),
                'email' => sprintf('responden%03d@example.com', $sequence),
                'account_number' => $accountNumber,
                'bank' => ['Bank Mandiri', 'BRI', 'BNI', 'BCA', 'BTN', 'BSI'][$index % 6],
            ]), $sequence);
        }

        return $this->writeVpkrtSpreadsheet(
            'Data Normal',
            'DATA NORMAL VPKRT — data, ID, telepon, dan rekening sepenuhnya sintetis; bukan data resmi atau nomor aktif.',
            'Tanggal acuan perhitungan umur: 10 Desember 2026. Kode wilayah SYN hanya penanda contoh, bukan kode wilayah resmi.',
            $rows,
            'dummy_data_petugas_olah_vpkrt.xlsx',
        );
    }

    /**
     * Generate a separate workbook containing deliberately invalid test cases.
     */
    public function generateVpkrtAnomalyCases(): string
    {
        $basePerson = [
            'name' => 'Uji Anomali',
            'birth_place' => 'PURWAKARTA',
            'birth_date' => '1996-04-15',
            'gender' => 'Pr',
            'marital_status' => '(1) Belum Kawin',
            'education' => 'D4/S1',
            'occupation' => 'Petugas Lapangan',
            'district' => '(SYN-K01) KECAMATAN SINTETIS 01',
            'village' => '(SYN-D01) DESA SINTETIS 01',
            'address' => 'Kp. Pengujian Sintetis, Jl. Data No. 1, RT 001/RW 001',
            'phone' => '+62 812-0000-0100',
            'email' => 'uji.anomali@example.com',
            'account_number' => '000000910100',
            'bank' => 'Bank Mandiri',
        ];
        $cases = [
            ['name' => 'Uji Anomali Email', 'email' => 'alamat-email-tidak-valid'],
            ['name' => 'Uji Anomali Umur Teks', 'age' => 'dua puluh'],
            ['name' => 'Uji Anomali Umur Nol', 'age' => 0],
            ['name' => 'Uji Anomali Umur Negatif', 'age' => -5],
            ['name' => 'Uji Anomali Telepon', 'phone' => '+62 812-ABCD-0105'],
            ['name' => 'Simulasi Rekening Kosong', 'account_number' => '', 'bank' => ''],
            ['name' => 'Simulasi Rekening Berkarakter', 'account_number' => 'ABC-910100'],
            ['name' => 'Simulasi Nama Bank Kosong', 'bank' => ''],
            ['name' => 'Uji Anomali Nama Angka', 'name' => '12345678'],
            ['name' => 'Simulasi SOBAT ID Duplikat', 'sobat_id' => '000000900101'],
            ['name' => 'Uji SOBAT ID Kurang dari 12 Digit', 'sobat_id' => '00000090010'],
            ['name' => 'Uji SOBAT ID Lebih dari 12 Digit', 'sobat_id' => '0000009001001'],
            ['name' => 'Uji SOBAT ID Mengandung Huruf', 'sobat_id' => '00000090A101'],
            ['name' => 'Uji SOBAT ID Mengandung Karakter Khusus', 'sobat_id' => '00000090-101'],
            ['name' => 'Simulasi Kategori JK', 'gender' => 'Kategori Belum Dikonfirmasi'],
            ['name' => 'Simulasi Status Kawin', 'marital_status' => 'Kategori Belum Dikonfirmasi'],
            ['name' => 'Simulasi Kategori Pendidikan', 'education' => 'Kategori Belum Dikonfirmasi'],
            ['name' => 'Simulasi Umur Tidak Sesuai Tanggal', 'age' => 29],
            [
                'name' => 'Simulasi Pasangan Wilayah',
                'district' => '(SYN-K01) KECAMATAN SINTETIS 01',
                'village' => '(SYN-D02) DESA SINTETIS 02',
            ],
        ];
        $rows = [];

        foreach ($cases as $index => $case) {
            $rows[] = $this->buildVpkrtRow(array_merge($basePerson, $case), $index + 101);
        }

        return $this->writeVpkrtSpreadsheet(
            'Data Uji Anomali',
            'DATA UJI ANOMALI VPKRT — berkas ini terpisah dari data normal dan berisi nilai yang sengaja dibuat untuk pengujian.',
            'Keunikan SOBAT ID, kewajiban pasangan rekening/bank, kategori, konsistensi umur, dan referensi wilayah masih nonaktif; format 12 digit diuji di berkas ini. Baris simulasi bukan anomali resmi.',
            $rows,
            'dummy_data_petugas_olah_vpkrt_uji_anomali.xlsx',
        );
    }

    /**
     * @param  array<string, mixed>  $person
     * @return array<int, mixed>
     */
    private function buildVpkrtRow(array $person, int $sequence): array
    {
        $birthDate = DateTimeImmutable::createFromFormat('!Y-m-d', $person['birth_date']);
        if ($birthDate === false) {
            throw new \LogicException('Tanggal lahir pada data sintetis VPKRT tidak valid.');
        }

        $referenceDate = new DateTimeImmutable(self::VPKRT_REFERENCE_DATE);
        $age = $person['age'] ?? $birthDate->diff($referenceDate)->y;
        $formattedBirthDate = sprintf(
            '%s, %d %s %s',
            $person['birth_place'],
            (int) $birthDate->format('j'),
            self::INDONESIAN_MONTHS[(int) $birthDate->format('n')],
            $birthDate->format('Y'),
        );

        return [
            $person['name'],
            $person['address'],
            $person['district'],
            $person['village'],
            $formattedBirthDate,
            $age,
            $person['gender'],
            $person['marital_status'],
            $person['education'],
            $person['occupation'],
            $person['phone'],
            $person['sobat_id'] ?? sprintf('%012d', 900000 + $sequence),
            $person['email'],
            $person['account_number'],
            $person['bank'],
        ];
    }

    /**
     * @param  array<int, array<int, mixed>>  $rows
     */
    private function writeVpkrtSpreadsheet(
        string $sheetTitle,
        string $notice,
        string $additionalNotice,
        array $rows,
        string $fileName,
    ): string {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle($sheetTitle);
        $sheet->setCellValueExplicit('A1', $notice, DataType::TYPE_STRING);
        $sheet->setCellValueExplicit('A2', $additionalNotice, DataType::TYPE_STRING);

        foreach (self::VPKRT_HEADERS as $columnIndex => $header) {
            $column = Coordinate::stringFromColumnIndex($columnIndex + 1);
            $sheet->setCellValue("{$column}3", $header);
        }

        foreach ($rows as $rowIndex => $row) {
            foreach ($row as $columnIndex => $value) {
                $column = Coordinate::stringFromColumnIndex($columnIndex + 1);
                $coordinate = $column.($rowIndex + 4);

                if (in_array($columnIndex, [10, 11, 13], true)) {
                    $sheet->setCellValueExplicit($coordinate, (string) $value, DataType::TYPE_STRING);
                } else {
                    $sheet->setCellValue($coordinate, $value);
                }
            }
        }

        $lastColumn = Coordinate::stringFromColumnIndex(count(self::VPKRT_HEADERS));
        $sheet->getStyle("A3:{$lastColumn}3")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '004B87']],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
            ],
        ]);

        foreach (range(1, count(self::VPKRT_HEADERS)) as $columnIndex) {
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($columnIndex))->setAutoSize(true);
        }

        $tempPath = storage_path('app/'.$fileName);
        if (! file_exists(dirname($tempPath))) {
            mkdir(dirname($tempPath), 0755, true);
        }

        (new Xlsx($spreadsheet))->save($tempPath);

        return $tempPath;
    }
}
