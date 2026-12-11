<?php

namespace App\Services;

use App\Models\ValidationProfile;
use App\Models\ValidationRule;

class ValidationEngine
{
    public function __construct(
        private DateValueParser $dateParser = new DateValueParser,
        private ProfileColumnMapper $columnMapper = new ProfileColumnMapper,
    ) {}

    /**
     * Memvalidasi kumpulan baris data berdasarkan aturan dari ValidationProfile.
     *
     * @param  ValidationProfile  $profile  Profil validasi aktif
     * @param  array  $rows  Kumpulan baris data mentah dari Excel
     * @return array Hasil analisis validasi dan daftar anomali
     */
    public function validate(ValidationProfile $profile, array $rows, array $headers = []): array
    {
        $activeRules = $profile->activeRules;
        $usesProfileMapping = $headers !== [] && in_array(
            $profile->slug,
            ['data-kepegawaian', 'petugas-olah-vpkrt'],
            true,
        );
        $statusJabatanRule = $profile->slug === 'data-kepegawaian'
            ? $activeRules->first(fn (ValidationRule $rule): bool => in_array(
                $this->normalizeColumnName($rule->column_name),
                ['statjabatan', 'statusjabatan'],
                true
            ))
            : null;
        $statusJabatanColumnIndex = $usesProfileMapping
            ? $this->columnMapper->resolveRuleColumnIndex($profile->slug, 'Stat.Jabatan', $headers)
            : $statusJabatanRule?->column_index;
        $anomalies = [];
        $anomaliesByRow = [];
        $rowsWithAnomalies = [];
        $normalizedNips = [];

        foreach ($rows as $rowIndex => $row) {
            $rowNumber = $rowIndex + 1; // Baris data manusiawi (1-based)
            $statusJabatan = $statusJabatanColumnIndex === null
                ? null
                : ($statusJabatanRule === null
                    ? ($row[$statusJabatanColumnIndex] ?? null)
                    : $this->extractCellValue($row, $statusJabatanRule, $statusJabatanColumnIndex));
            $isOperatorLayananOperasional = $profile->slug === 'data-kepegawaian'
                && $this->isOperatorLayananOperasional($statusJabatan);

            foreach ($activeRules as $rule) {
                if ($this->isCrossFieldRule($rule)) {
                    continue;
                }

                $sourceColumnIndex = $usesProfileMapping
                    ? $this->columnMapper->resolveRuleColumnIndex($profile->slug, $rule->column_name, $headers)
                    : $rule->column_index;
                $cellValue = $sourceColumnIndex === null
                    ? null
                    : $this->extractCellValue($row, $rule, $sourceColumnIndex);
                $anomalyColumnIndex = $sourceColumnIndex ?? ($usesProfileMapping ? -1 : $rule->column_index);
                $trimmedValue = is_string($cellValue) ? trim($cellValue) : $cellValue;
                $isEmpty = ($trimmedValue === null || $trimmedValue === '');

                // 1. Cek Kolom Wajib (is_required)
                if ($isEmpty) {
                    $isEmptyRankOrGradeForOperator = $isOperatorLayananOperasional
                        && in_array($this->normalizeColumnName($rule->column_name), ['pangkat', 'golakhir'], true);
                    $isRequiredWhatsapp = $profile->slug === 'data-kepegawaian'
                        && $this->normalizeColumnName($rule->column_name) === 'nowa';

                    if (($rule->is_required || $isRequiredWhatsapp) && ! $isEmptyRankOrGradeForOperator) {
                        $this->recordAnomaly(
                            $anomalies,
                            $anomaliesByRow,
                            $rowsWithAnomalies,
                            $rowIndex,
                            $rowNumber,
                            $rule,
                            $anomalyColumnIndex,
                            $cellValue,
                            $rule->error_message ?: "Kolom '{$rule->column_name}' wajib diisi (tidak boleh kosong).",
                            'required',
                        );
                    }

                    // Nilai kosong yang tidak diwajibkan dilewati.
                    continue;
                }

                $valueToValidate = $trimmedValue;
                $isNipColumn = strtoupper(trim($rule->column_name)) === 'NIP';

                if ($isNipColumn) {
                    $normalizedNip = $this->normalizeNipValue($cellValue);

                    if ($normalizedNip !== null) {
                        $valueToValidate = $normalizedNip;
                        $rowKey = $sourceColumnIndex !== null && array_key_exists($sourceColumnIndex, $row)
                            ? $sourceColumnIndex
                            : $rule->column_name;
                        $normalizedNips[$rowIndex][$rowKey] = $normalizedNip;
                    }
                }

                // 2. Cek Format & Validasi Berdasarkan validation_type
                $isValid = $this->evaluateRule($rule, $valueToValidate, $profile->slug);

                if (! $isValid) {
                    $errorMessage = $isNipColumn
                        ? $this->nipErrorMessage($cellValue)
                        : ($rule->error_message ?: "Nilai pada kolom '{$rule->column_name}' tidak valid.");

                    $this->recordAnomaly(
                        $anomalies,
                        $anomaliesByRow,
                        $rowsWithAnomalies,
                        $rowIndex,
                        $rowNumber,
                        $rule,
                        $anomalyColumnIndex,
                        $cellValue,
                        $errorMessage
                    );
                }
            }
        }

        if ($profile->slug === 'petugas-olah-vpkrt') {
            $this->validateCrossFieldRules(
                $activeRules->filter(fn (ValidationRule $rule): bool => $this->isCrossFieldRule($rule)),
                $rows,
                $headers,
                $usesProfileMapping,
                $anomalies,
                $anomaliesByRow,
                $rowsWithAnomalies,
            );
        }

        $totalRows = count($rows);
        $totalAnomalousRows = count($rowsWithAnomalies);
        $validRowsCount = max(0, $totalRows - $totalAnomalousRows);

        return [
            'total_rows' => $totalRows,
            'valid_rows_count' => $validRowsCount,
            'anomalies_count' => count($anomalies),
            'anomalous_rows_count' => $totalAnomalousRows,
            'anomalies' => $anomalies,
            'anomalies_by_row' => $anomaliesByRow,
            'normalized_nips' => $normalizedNips,
        ];
    }

    private function isOperatorLayananOperasional(mixed $value): bool
    {
        if (! is_string($value)) {
            return false;
        }

        $normalizedValue = preg_replace('/\s+/u', ' ', trim($value)) ?? trim($value);

        return mb_strtoupper($normalizedValue) === 'OPERATOR LAYANAN OPERASIONAL';
    }

    private function normalizeColumnName(string $columnName): string
    {
        $normalizedName = preg_replace('/[^\p{L}\p{N}]+/u', '', trim($columnName));

        return mb_strtolower($normalizedName ?? trim($columnName));
    }

    /**
     * Mengambil nilai sel dari baris data.
     */
    private function extractCellValue(array $row, ValidationRule $rule, int $columnIndex): mixed
    {
        if (array_key_exists($columnIndex, $row)) {
            return $row[$columnIndex];
        }

        if (array_key_exists($rule->column_name, $row)) {
            return $row[$rule->column_name];
        }

        return null;
    }

    /**
     * Mengevaluasi keabsahan nilai sel terhadap aturan.
     */
    private function evaluateRule(ValidationRule $rule, mixed $value, string $profileSlug): bool
    {
        $strValue = (string) $value;

        switch ($rule->validation_type) {
            case 'regex':
                $pattern = $rule->parameters['pattern'] ?? null;
                if (! $pattern) {
                    return true;
                }

                if (strtoupper(trim($rule->column_name)) === 'NIP') {
                    $strValue = preg_replace('/\s+/', '', $strValue) ?? $strValue;
                }

                return (bool) preg_match($pattern, $strValue);

            case 'in_list':
                $options = $rule->parameters['options'] ?? [];
                if (empty($options)) {
                    return true;
                }
                // Case-insensitive comparison
                foreach ($options as $opt) {
                    if (strcasecmp(trim($opt), trim($strValue)) === 0) {
                        return true;
                    }
                }

                return false;

            case 'date_format':
                return $this->isValidDate($value, $rule, $profileSlug);

            case 'phone':
                // Bersihkan spasi, tanda hubung, atau tanda kurung
                $cleaned = preg_replace('/[\s\-\(\)]+/', '', $strValue);
                $pattern = $rule->parameters['pattern'] ?? '/^(\+?62|08)\d{8,13}$/';

                return (bool) preg_match($pattern, $cleaned);

            case 'numeric':
                if (! is_numeric($strValue)) {
                    return false;
                }
                $num = (float) $strValue;
                if (isset($rule->parameters['min']) && $num < $rule->parameters['min']) {
                    return false;
                }
                if (isset($rule->parameters['max']) && $num > $rule->parameters['max']) {
                    return false;
                }

                return true;

            case 'integer':
                if (! preg_match('/^-?\d+$/D', $strValue)) {
                    return false;
                }
                if (isset($rule->parameters['min']) && (int) $strValue < $rule->parameters['min']) {
                    return false;
                }
                if (isset($rule->parameters['max']) && (int) $strValue > $rule->parameters['max']) {
                    return false;
                }

                return true;

            case 'email':
                return is_string($value) && filter_var($strValue, FILTER_VALIDATE_EMAIL) !== false;

            case 'text':
                if (! is_string($value)) {
                    return false;
                }
                if (isset($rule->parameters['min_length']) && mb_strlen(trim($strValue)) < $rule->parameters['min_length']) {
                    return false;
                }

                return ! ($rule->parameters['not_numeric_only'] ?? false) || ! is_numeric(trim($strValue));

            case 'none':
            default:
                if (isset($rule->parameters['min_length']) && mb_strlen($strValue) < $rule->parameters['min_length']) {
                    return false;
                }

                return true;
        }
    }

    private function normalizeNipValue(mixed $value): ?string
    {
        if (! is_string($value) && ! is_int($value)) {
            return null;
        }

        $digits = preg_replace('/\s+/', '', (string) $value);
        if ($digits === null || ! preg_match('/^[0-9]+$/D', $digits)) {
            return null;
        }

        if (preg_match('/^[0-9]{18}$/D', $digits)) {
            return $digits;
        }

        if (preg_match('/^[0-9]{9}[0-9]{18}$/D', $digits)) {
            return substr($digits, 9);
        }

        return null;
    }

    private function nipErrorMessage(mixed $value): string
    {
        if (! is_string($value) && ! is_int($value)) {
            return 'Format NIP tidak valid. Pastikan NIP disimpan sebagai teks agar digit tidak berubah.';
        }

        $digits = preg_replace('/\s+/', '', (string) $value);

        if ($digits === null || ! preg_match('/^[0-9]+$/D', $digits)) {
            return 'Format NIP tidak valid: nilai hanya boleh berisi digit angka dan spasi.';
        }

        return 'Jumlah digit NIP tidak valid ('.strlen($digits)
            .'). Gunakan 18 digit NIP baru atau gabungan tepat 27 digit (9 digit NIP lama + 18 digit NIP baru).';
    }

    /**
     * Memeriksa apakah nilai merupakan tanggal yang valid (termasuk serial date Excel).
     */
    private function isValidDate(mixed $value, ValidationRule $rule, string $profileSlug): bool
    {
        return $this->dateParser->parse(
            $value,
            $rule->parameters['format'] ?? [],
            $profileSlug === 'petugas-olah-vpkrt',
        ) !== null;
    }

    /**
     * Mencatat anomali yang ditemukan.
     */
    private function recordAnomaly(
        array &$anomalies,
        array &$anomaliesByRow,
        array &$rowsWithAnomalies,
        int $rowIndex,
        int $rowNumber,
        ValidationRule $rule,
        ?int $sourceColumnIndex,
        mixed $value,
        string $message,
        ?string $anomalyType = null,
        ?string $columnName = null,
    ): void {
        $resolvedAnomalyType = $anomalyType ?? $rule->validation_type;
        $anomaly = [
            'row_index' => $rowIndex,
            'row_number' => $rowNumber,
            'column_name' => $columnName ?? $rule->column_name,
            'column_index' => $sourceColumnIndex ?? $rule->column_index,
            'original_value' => $value,
            'error_message' => $message,
            'anomaly_type' => $resolvedAnomalyType,
            'suggestion' => $rule->parameters['suggestion'] ?? $this->suggestionFor($resolvedAnomalyType),
            'needs_confirmation' => $rule->needs_confirmation,
            'confirmation_note' => $rule->confirmation_note,
        ];

        $anomalies[] = $anomaly;
        $anomaliesByRow[$rowIndex][] = $anomaly;
        $rowsWithAnomalies[$rowIndex] = true;
    }

    private function isCrossFieldRule(ValidationRule $rule): bool
    {
        return in_array($rule->validation_type, [
            'unique',
            'age_matches_date',
            'paired_required',
            'wilayah_match',
        ], true);
    }

    /**
     * @param  iterable<ValidationRule>  $rules
     * @param  array<int, array<int, mixed>>  $rows
     * @param  array<int, mixed>  $headers
     * @param  array<int, array<string, mixed>>  $anomalies
     * @param  array<int, array<int, array<string, mixed>>>  $anomaliesByRow
     * @param  array<int, bool>  $rowsWithAnomalies
     */
    private function validateCrossFieldRules(
        iterable $rules,
        array $rows,
        array $headers,
        bool $usesProfileMapping,
        array &$anomalies,
        array &$anomaliesByRow,
        array &$rowsWithAnomalies,
    ): void {
        foreach ($rules as $rule) {
            if ($rule->validation_type === 'unique') {
                $this->validateUniqueRule($rule, $rows, $headers, $usesProfileMapping, $anomalies, $anomaliesByRow, $rowsWithAnomalies);
            } elseif ($rule->validation_type === 'age_matches_date') {
                $this->validateAgeRule($rule, $rows, $headers, $usesProfileMapping, $anomalies, $anomaliesByRow, $rowsWithAnomalies);
            } elseif ($rule->validation_type === 'paired_required') {
                $this->validatePairedFieldsRule($rule, $rows, $headers, $usesProfileMapping, $anomalies, $anomaliesByRow, $rowsWithAnomalies);
            } elseif ($rule->validation_type === 'wilayah_match') {
                $this->validateWilayahRule($rule, $rows, $headers, $usesProfileMapping, $anomalies, $anomaliesByRow, $rowsWithAnomalies);
            }
        }
    }

    /**
     * @param  array<int, array<int, mixed>>  $rows
     * @param  array<int, mixed>  $headers
     * @param  array<int, array<string, mixed>>  $anomalies
     * @param  array<int, array<int, array<string, mixed>>>  $anomaliesByRow
     * @param  array<int, bool>  $rowsWithAnomalies
     */
    private function validateUniqueRule(
        ValidationRule $rule,
        array $rows,
        array $headers,
        bool $usesProfileMapping,
        array &$anomalies,
        array &$anomaliesByRow,
        array &$rowsWithAnomalies,
    ): void {
        $columnName = $rule->parameters['target_column'] ?? $rule->column_name;
        $columnIndex = $usesProfileMapping
            ? $this->columnMapper->resolveRuleColumnIndex($rule->profile->slug, $columnName, $headers)
            : $rule->column_index;
        if ($columnIndex === null) {
            return;
        }

        $seenValues = [];
        foreach ($rows as $rowIndex => $row) {
            $value = $row[$columnIndex] ?? null;
            $normalizedValue = trim((string) $value);
            if ($normalizedValue === '') {
                continue;
            }

            if (isset($seenValues[$normalizedValue])) {
                $this->recordAnomaly(
                    $anomalies,
                    $anomaliesByRow,
                    $rowsWithAnomalies,
                    $rowIndex,
                    $rowIndex + 1,
                    $rule,
                    $columnIndex,
                    $value,
                    $rule->error_message ?: "Nilai pada kolom '{$columnName}' terduplikasi.",
                    'unique',
                    $columnName,
                );

                continue;
            }

            $seenValues[$normalizedValue] = true;
        }
    }

    /**
     * @param  array<int, array<int, mixed>>  $rows
     * @param  array<int, mixed>  $headers
     * @param  array<int, array<string, mixed>>  $anomalies
     * @param  array<int, array<int, array<string, mixed>>>  $anomaliesByRow
     * @param  array<int, bool>  $rowsWithAnomalies
     */
    private function validateAgeRule(
        ValidationRule $rule,
        array $rows,
        array $headers,
        bool $usesProfileMapping,
        array &$anomalies,
        array &$anomaliesByRow,
        array &$rowsWithAnomalies,
    ): void {
        $referenceDate = $this->dateParser->parse($rule->parameters['reference_date'] ?? null, ['Y-m-d']);
        if ($referenceDate === null) {
            return;
        }

        $ageColumn = $rule->parameters['age_column'] ?? 'Umur';
        $birthDateColumn = $rule->parameters['birth_date_column'] ?? 'Tempat, Tanggal Lahir';
        $ageColumnIndex = $this->resolveRuleColumnIndex($ageColumn, $headers, $usesProfileMapping);
        $birthDateColumnIndex = $this->resolveRuleColumnIndex($birthDateColumn, $headers, $usesProfileMapping);
        if ($ageColumnIndex === null || $birthDateColumnIndex === null) {
            return;
        }

        foreach ($rows as $rowIndex => $row) {
            $ageValue = $row[$ageColumnIndex] ?? null;
            $birthValue = $row[$birthDateColumnIndex] ?? null;
            if (! preg_match('/^\d+$/D', trim((string) $ageValue))) {
                continue;
            }

            $birthDate = $this->dateParser->parse($birthValue, $rule->parameters['date_formats'] ?? [], true);
            if ($birthDate === null) {
                continue;
            }

            if ((int) trim((string) $ageValue) !== $referenceDate->diff($birthDate)->y) {
                $this->recordAnomaly(
                    $anomalies,
                    $anomaliesByRow,
                    $rowsWithAnomalies,
                    $rowIndex,
                    $rowIndex + 1,
                    $rule,
                    $ageColumnIndex,
                    $ageValue,
                    $rule->error_message ?: 'Umur tidak sesuai dengan tanggal lahir pada tanggal acuan.',
                    'age_matches_date',
                    $ageColumn,
                );
            }
        }
    }

    /**
     * @param  array<int, array<int, mixed>>  $rows
     * @param  array<int, mixed>  $headers
     * @param  array<int, array<string, mixed>>  $anomalies
     * @param  array<int, array<int, array<string, mixed>>>  $anomaliesByRow
     * @param  array<int, bool>  $rowsWithAnomalies
     */
    private function validatePairedFieldsRule(
        ValidationRule $rule,
        array $rows,
        array $headers,
        bool $usesProfileMapping,
        array &$anomalies,
        array &$anomaliesByRow,
        array &$rowsWithAnomalies,
    ): void {
        $columns = $rule->parameters['columns'] ?? [];
        if (count($columns) !== 2 || ! is_string($columns[0]) || ! is_string($columns[1])) {
            return;
        }

        $columnIndexes = [
            $this->resolveRuleColumnIndex($columns[0], $headers, $usesProfileMapping),
            $this->resolveRuleColumnIndex($columns[1], $headers, $usesProfileMapping),
        ];
        if (in_array(null, $columnIndexes, true)) {
            return;
        }

        foreach ($rows as $rowIndex => $row) {
            $values = [
                $row[$columnIndexes[0]] ?? null,
                $row[$columnIndexes[1]] ?? null,
            ];
            $isEmpty = array_map(
                static fn (mixed $value): bool => $value === null || trim((string) $value) === '',
                $values,
            );

            if ($isEmpty[0] === $isEmpty[1]) {
                continue;
            }

            $missingIndex = $isEmpty[0] ? 0 : 1;
            $missingColumn = $columns[$missingIndex];
            $this->recordAnomaly(
                $anomalies,
                $anomaliesByRow,
                $rowsWithAnomalies,
                $rowIndex,
                $rowIndex + 1,
                $rule,
                $columnIndexes[$missingIndex],
                $values[$missingIndex],
                $rule->error_message ?: "Kolom '{$columns[0]}' dan '{$columns[1]}' harus diisi berpasangan.",
                'paired_required',
                $missingColumn,
            );
        }
    }

    /**
     * @param  array<int, array<int, mixed>>  $rows
     * @param  array<int, mixed>  $headers
     * @param  array<int, array<string, mixed>>  $anomalies
     * @param  array<int, array<int, array<string, mixed>>>  $anomaliesByRow
     * @param  array<int, bool>  $rowsWithAnomalies
     */
    private function validateWilayahRule(
        ValidationRule $rule,
        array $rows,
        array $headers,
        bool $usesProfileMapping,
        array &$anomalies,
        array &$anomaliesByRow,
        array &$rowsWithAnomalies,
    ): void {
        $mapping = $rule->parameters['mapping'] ?? [];
        if (! is_array($mapping) || $mapping === []) {
            return;
        }

        $villageColumn = $rule->parameters['village_column'] ?? 'Alamat Desa/Kel';
        $districtColumn = $rule->parameters['district_column'] ?? 'Alamat Kecamatan';
        $villageColumnIndex = $this->resolveRuleColumnIndex($villageColumn, $headers, $usesProfileMapping);
        $districtColumnIndex = $this->resolveRuleColumnIndex($districtColumn, $headers, $usesProfileMapping);
        if ($villageColumnIndex === null || $districtColumnIndex === null) {
            return;
        }

        $normalizedMapping = [];
        foreach ($mapping as $village => $district) {
            if (is_string($village) && is_string($district)) {
                $normalizedMapping[$this->normalizeColumnName($village)] = $this->normalizeColumnName($district);
            }
        }

        foreach ($rows as $rowIndex => $row) {
            $village = trim((string) ($row[$villageColumnIndex] ?? ''));
            $district = trim((string) ($row[$districtColumnIndex] ?? ''));
            $expectedDistrict = $normalizedMapping[$this->normalizeColumnName($village)] ?? null;
            if ($village === '' || $district === '' || $expectedDistrict === null) {
                continue;
            }

            if ($this->normalizeColumnName($district) !== $expectedDistrict) {
                $this->recordAnomaly(
                    $anomalies,
                    $anomaliesByRow,
                    $rowsWithAnomalies,
                    $rowIndex,
                    $rowIndex + 1,
                    $rule,
                    $villageColumnIndex,
                    $village,
                    $rule->error_message ?: 'Alamat Kecamatan dan Alamat Desa/Kel tidak sesuai referensi wilayah.',
                    'wilayah_match',
                    $villageColumn,
                );
            }
        }
    }

    private function resolveRuleColumnIndex(
        string $columnName,
        array $headers,
        bool $usesProfileMapping,
    ): ?int {
        if (! $usesProfileMapping) {
            return null;
        }

        return $this->columnMapper->resolveRuleColumnIndex('petugas-olah-vpkrt', $columnName, $headers);
    }

    private function suggestionFor(string $anomalyType): ?string
    {
        return match ($anomalyType) {
            'required' => 'Isi kolom sesuai data sumber yang telah diverifikasi.',
            'text' => 'Periksa agar nilai menggunakan teks yang sesuai.',
            'integer' => 'Masukkan bilangan bulat positif tanpa desimal.',
            'date_format' => 'Gunakan format YYYY-MM-DD atau DD/MM/YYYY.',
            'email' => 'Periksa kembali penulisan alamat email.',
            'phone' => 'Gunakan nomor telepon yang valid dengan awalan 08 atau +62.',
            default => null,
        };
    }
}
