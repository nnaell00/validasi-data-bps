<?php

namespace App\Services;

class ProfileColumnMapper
{
    /**
     * @var array<string, array<string, array<int, string>>>
     */
    private const PROFILE_FIELDS = [
        'data-kepegawaian' => [
            'nomor' => ['No.', 'Nomor'],
            'nama' => ['Nama'],
            'nip' => ['NIP'],
            'nik' => ['NIK'],
            'jenis_kelamin' => ['Jenis Kelamin', 'Gender'],
            'golongan' => ['Golongan', 'Gol.Akhir', 'Golongan Terakhir'],
            'pangkat' => ['Pangkat'],
            'pendidikan' => ['Pendidikan', 'Pendidikan (SK)', 'Pendidikan Terakhir'],
            'tanggal_lahir' => ['Tanggal Lahir', 'Tgl.Lahir'],
            'tanggal_lulus' => ['Tanggal Lulus', 'Tgl.Lulus (SK)'],
            'tmt_golongan' => ['TMT Golongan', 'TMT Gol.'],
            'masa_kerja' => ['Masa Kerja', 'MK'],
            'pengingat_pensiun' => ['Pengingat Pensiun'],
            'pengingat_sks' => ['Pengingat SKS'],
            'pengingat_kgb' => ['Pengingat KGB'],
            'status_jabatan' => ['Status Jabatan', 'Stat.Jabatan'],
            'no_wa' => ['No. WA', 'No WA', 'Nomor WhatsApp'],
        ],
        'petugas-olah-vpkrt' => [
            'nama_lengkap' => ['Nama Lengkap'],
            'alamat_detail' => ['Alamat Detail'],
            'alamat_kecamatan' => ['Alamat Kecamatan'],
            'alamat_desa_kel' => ['Alamat Desa/Kel'],
            'tempat_tanggal_lahir' => ['Tempat, Tanggal Lahir'],
            'umur' => ['Umur'],
            'jk' => ['JK'],
            'status_kawin' => ['Status Kawin'],
            'pendidikan' => ['Pendidikan'],
            'pekerjaan' => ['Pekerjaan'],
            'no_telp' => ['No Telp'],
            'sobat_id' => ['SOBAT ID'],
            'email' => ['Email'],
            'nomor_rekening' => ['Nomor Rekening'],
            'nama_bank' => ['Nama Bank'],
        ],
    ];

    /**
     * @param  array<int, mixed>  $headers
     * @return array{
     *     columns: array<string, int|null>,
     *     ambiguous: array<string, array<int, int>>
     * }
     */
    public function resolve(string $profileSlug, array $headers): array
    {
        $fields = self::PROFILE_FIELDS[$profileSlug] ?? [];
        $columns = [];
        $ambiguous = [];

        foreach ($fields as $field => $aliases) {
            $matches = $this->matchingHeaderIndexes($headers, $aliases);
            $columns[$field] = count($matches) === 1 ? $matches[0] : null;

            if (count($matches) > 1) {
                $ambiguous[$field] = $matches;
            }
        }

        return [
            'columns' => $columns,
            'ambiguous' => $ambiguous,
        ];
    }

    /**
     * Resolve a validation rule's source column. Unknown profile fields only match
     * an exactly normalized rule name; no positional fallback is used.
     *
     * @param  array<int, mixed>  $headers
     */
    public function resolveRuleColumnIndex(string $profileSlug, string $ruleColumnName, array $headers): ?int
    {
        $fields = self::PROFILE_FIELDS[$profileSlug] ?? [];

        foreach ($fields as $aliases) {
            if (in_array($this->normalize($ruleColumnName), array_map($this->normalize(...), $aliases), true)) {
                $matches = $this->matchingHeaderIndexes($headers, $aliases);

                return count($matches) === 1 ? $matches[0] : null;
            }
        }

        $matches = $this->matchingHeaderIndexes($headers, [$ruleColumnName]);

        return count($matches) === 1 ? $matches[0] : null;
    }

    /**
     * Find the most likely header row among the first 25 worksheet rows.
     *
     * @param  array<int, array<int, mixed>>  $rows
     */
    public function detectHeaderRow(string $profileSlug, array $rows): ?int
    {
        $fields = self::PROFILE_FIELDS[$profileSlug] ?? [];
        if ($fields === []) {
            return $rows === [] ? null : 0;
        }

        $bestIndex = null;
        $bestScore = 0;
        $isVpkrt = $profileSlug === 'petugas-olah-vpkrt';

        foreach (array_slice($rows, 0, 25, true) as $rowIndex => $row) {
            $resolution = $this->resolve($profileSlug, $row);
            $score = 0;

            foreach ($resolution['columns'] as $columnIndex) {
                if ($columnIndex !== null) {
                    $score++;
                }
            }

            foreach ($resolution['ambiguous'] as $indexes) {
                if ($indexes !== []) {
                    $score++;
                }
            }

            $identifyingFieldFound = $isVpkrt
                ? ($resolution['columns']['nama_lengkap'] !== null || isset($resolution['ambiguous']['nama_lengkap']))
                : ($resolution['columns']['nama'] !== null
                    || $resolution['columns']['nip'] !== null
                    || isset($resolution['ambiguous']['nama'])
                    || isset($resolution['ambiguous']['nip']));

            if (
                ($isVpkrt && $score > $bestScore)
                || (! $isVpkrt && $score >= 2 && $identifyingFieldFound && $score > $bestScore)
            ) {
                $bestIndex = $rowIndex;
                $bestScore = $score;
            }
        }

        return $bestIndex ?? ($isVpkrt ? array_key_first($rows) : null);
    }

    /**
     * @return array<int, string>
     */
    public function expectedHeaders(string $profileSlug): array
    {
        return array_map(
            static fn (array $aliases): string => $aliases[0],
            array_values(self::PROFILE_FIELDS[$profileSlug] ?? []),
        );
    }

    /**
     * @param  array<int, mixed>  $headers
     * @return array{
     *     missing: array<int, string>,
     *     unknown: array<int, string>,
     *     duplicates: array<int, string>,
     *     misplaced: array<int, string>
     * }
     */
    public function headerIssues(string $profileSlug, array $headers): array
    {
        $expectedHeaders = $this->expectedHeaders($profileSlug);
        $normalizedExpected = $expectedHeaders;
        $normalizedActual = array_map(static fn (mixed $header): string => trim((string) $header), $headers);
        $counts = array_count_values($normalizedActual);

        $missing = [];
        $duplicates = [];
        $misplaced = [];

        foreach ($normalizedExpected as $index => $expected) {
            if (($counts[$expected] ?? 0) === 0) {
                $missing[] = $expectedHeaders[$index];
            } elseif (($counts[$expected] ?? 0) > 1) {
                $duplicates[] = $expectedHeaders[$index];
            } elseif (($normalizedActual[$index] ?? null) !== $expected) {
                $misplaced[] = $expectedHeaders[$index];
            }
        }

        $unknown = [];
        foreach ($headers as $index => $header) {
            if (! in_array($normalizedActual[$index], $normalizedExpected, true)) {
                $unknown[] = (string) $header;
            }
        }

        return [
            'missing' => $missing,
            'unknown' => $unknown,
            'duplicates' => array_values(array_unique($duplicates)),
            'misplaced' => $misplaced,
        ];
    }

    /**
     * @param  array<int, mixed>  $headers
     * @return array<int, int>
     */
    public function textIdentifierColumnIndexes(string $profileSlug, array $headers): array
    {
        $identifierFields = match ($profileSlug) {
            'petugas-olah-vpkrt' => ['no_telp', 'sobat_id', 'nomor_rekening'],
            default => [],
        };
        $mapping = $this->resolve($profileSlug, $headers);

        return array_values(array_filter(
            array_map(
                static fn (string $field): ?int => $mapping['columns'][$field] ?? null,
                $identifierFields,
            ),
            static fn (?int $columnIndex): bool => $columnIndex !== null,
        ));
    }

    /**
     * @param  array<int, mixed>  $headers
     * @param  array<int, string>  $aliases
     * @return array<int, int>
     */
    private function matchingHeaderIndexes(array $headers, array $aliases): array
    {
        $normalizedAliases = array_map($this->normalize(...), $aliases);
        $matches = [];

        foreach ($headers as $index => $header) {
            if (in_array($this->normalize((string) $header), $normalizedAliases, true)) {
                $matches[] = (int) $index;
            }
        }

        return $matches;
    }

    private function normalize(string $value): string
    {
        return mb_strtolower((string) preg_replace('/[^\p{L}\p{N}]+/u', '', trim($value)));
    }
}
