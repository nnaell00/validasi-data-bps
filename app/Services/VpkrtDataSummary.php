<?php

namespace App\Services;

class VpkrtDataSummary
{
    private const AGE_GROUPS = [
        '< 20' => [1, 19],
        '20–29' => [20, 29],
        '30–39' => [30, 39],
        '40–49' => [40, 49],
        '50–59' => [50, 59],
        '60+' => [60, null],
    ];

    public function __construct(private ProfileColumnMapper $columnMapper = new ProfileColumnMapper) {}

    /**
     * Summarize the latest stored VPKRT rows without assigning unconfirmed categories.
     *
     * @param  array<int, string>  $headers
     * @param  iterable<array<int|string, mixed>>  $rows
     * @param  array<string, array<int, string>>  $confirmedCategoryOptions
     * @return array<string, mixed>
     */
    public function summarize(
        array $headers,
        iterable $rows,
        array $confirmedCategoryOptions = [],
    ): array {
        $mapping = $this->columnMapper->resolve('petugas-olah-vpkrt', $headers);
        $columns = $mapping['columns'];
        $summary = [
            'total_rows' => 0,
            'gender' => [
                'available' => $columns['jk'] !== null,
                'ambiguous' => isset($mapping['ambiguous']['jk']),
                'male' => 0,
                'female' => 0,
                'recognized_count' => 0,
                'male_percentage' => null,
                'female_percentage' => null,
                'unrecognized_categories' => [],
                'missing_count' => 0,
            ],
            'marital_status' => $this->emptyDistribution(
                $columns['status_kawin'] !== null,
                isset($mapping['ambiguous']['status_kawin']),
                $confirmedCategoryOptions['Status Kawin'] ?? [],
                true,
            ),
            'education' => $this->emptyDistribution(
                $columns['pendidikan'] !== null,
                isset($mapping['ambiguous']['pendidikan']),
                $confirmedCategoryOptions['Pendidikan'] ?? [],
                true,
            ),
            'occupation' => $this->emptyDistribution(
                $columns['pekerjaan'] !== null,
                isset($mapping['ambiguous']['pekerjaan']),
            ),
            'district' => $this->emptyDistribution(
                $columns['alamat_kecamatan'] !== null,
                isset($mapping['ambiguous']['alamat_kecamatan']),
            ),
            'village' => $this->emptyDistribution(
                $columns['alamat_desa_kel'] !== null,
                isset($mapping['ambiguous']['alamat_desa_kel']),
            ),
            'age' => [
                'available' => $columns['umur'] !== null,
                'ambiguous' => isset($mapping['ambiguous']['umur']),
                'valid_count' => 0,
                'average' => null,
                'groups' => array_fill_keys(array_keys(self::AGE_GROUPS), 0),
                'missing_count' => 0,
                'unreadable_count' => 0,
            ],
            'contacts' => [
                'telephone' => $this->emptyContact($columns['no_telp'] !== null),
                'email' => $this->emptyContact($columns['email'] !== null),
                'bank_account' => $this->emptyContact($columns['nomor_rekening'] !== null),
                'bank_name' => $this->emptyContact($columns['nama_bank'] !== null),
            ],
        ];
        $categoryCounts = [
            'marital_status' => [],
            'education' => [],
            'occupation' => [],
            'district' => [],
            'village' => [],
        ];
        $ageTotal = 0;

        foreach ($rows as $row) {
            $summary['total_rows']++;

            if ($columns['jk'] !== null) {
                $genderValue = $this->displayValue($this->cellValue($row, $columns['jk'], $headers));
                if ($genderValue === null) {
                    $summary['gender']['missing_count']++;
                } else {
                    $gender = $this->genderCategory($genderValue);
                    if ($gender === 'male') {
                        $summary['gender']['male']++;
                    } elseif ($gender === 'female') {
                        $summary['gender']['female']++;
                    } else {
                        $this->countCategory($summary['gender']['unrecognized_categories'], $genderValue);
                    }
                }
            }

            foreach (array_keys($categoryCounts) as $field) {
                $columnIndex = match ($field) {
                    'marital_status' => $columns['status_kawin'],
                    'education' => $columns['pendidikan'],
                    'occupation' => $columns['pekerjaan'],
                    'district' => $columns['alamat_kecamatan'],
                    'village' => $columns['alamat_desa_kel'],
                };

                if ($columnIndex !== null) {
                    $this->countDistributionValue(
                        $summary[$field],
                        $categoryCounts[$field],
                        $this->cellValue($row, $columnIndex, $headers),
                    );
                }
            }

            if ($columns['umur'] !== null) {
                $ageValue = $this->displayValue($this->cellValue($row, $columns['umur'], $headers));
                if ($ageValue === null) {
                    $summary['age']['missing_count']++;
                } elseif (preg_match('/^[1-9]\d*$/D', $ageValue) === 1) {
                    $age = (int) $ageValue;
                    $summary['age']['valid_count']++;
                    $ageTotal += $age;

                    foreach (self::AGE_GROUPS as $label => [$minimum, $maximum]) {
                        if ($age >= $minimum && ($maximum === null || $age <= $maximum)) {
                            $summary['age']['groups'][$label]++;

                            break;
                        }
                    }
                } else {
                    $summary['age']['unreadable_count']++;
                }
            }

            foreach ([
                'telephone' => $columns['no_telp'],
                'email' => $columns['email'],
                'bank_account' => $columns['nomor_rekening'],
                'bank_name' => $columns['nama_bank'],
            ] as $contact => $columnIndex) {
                if ($columnIndex !== null) {
                    $this->countContactValue(
                        $summary['contacts'][$contact],
                        $this->cellValue($row, $columnIndex, $headers),
                    );
                }
            }
        }

        $summary['gender']['recognized_count'] = $summary['gender']['male'] + $summary['gender']['female'];
        if ($summary['gender']['recognized_count'] > 0) {
            $summary['gender']['male_percentage'] = round(
                $summary['gender']['male'] / $summary['gender']['recognized_count'] * 100,
                1,
            );
            $summary['gender']['female_percentage'] = round(
                $summary['gender']['female'] / $summary['gender']['recognized_count'] * 100,
                1,
            );
        }
        $summary['gender']['unrecognized_categories'] = $this->sortedCategories(
            $summary['gender']['unrecognized_categories'],
        );

        foreach ($categoryCounts as $field => $categories) {
            $options = match ($field) {
                'marital_status' => $confirmedCategoryOptions['Status Kawin'] ?? [],
                'education' => $confirmedCategoryOptions['Pendidikan'] ?? [],
                default => [],
            };
            $summary[$field] = $this->finalizeDistribution($summary[$field], $categories, $options);
        }

        if ($summary['age']['valid_count'] > 0) {
            $summary['age']['average'] = round($ageTotal / $summary['age']['valid_count'], 1);
        }

        return $summary;
    }

    /**
     * @param  array<int, string>  $confirmedOptions
     * @return array<string, mixed>
     */
    private function emptyDistribution(
        bool $available,
        bool $ambiguous,
        array $confirmedOptions = [],
        bool $requiresConfirmedList = false,
    ): array {
        $hasConfirmedOptions = $this->normalizedOptions($confirmedOptions) !== [];

        return [
            'available' => $available,
            'ambiguous' => $ambiguous,
            'categories' => [],
            'recognized_count' => 0,
            'unrecognized_categories' => [],
            'unrecognized_count' => 0,
            'missing_count' => 0,
            'reference_configured' => $hasConfirmedOptions,
            'classification_note' => $hasConfirmedOptions
                ? 'Persentase menggunakan nilai yang cocok dengan daftar kategori yang telah dikonfigurasi.'
                : ($requiresConfirmedList
                    ? 'Daftar kategori resmi belum dikonfirmasi; nilai ditampilkan sesuai data yang tercatat.'
                    : null),
        ];
    }

    /**
     * @param  array<int, array{label: string, count: int}>  $categories
     * @param  array<int, string>  $confirmedOptions
     * @return array<string, mixed>
     */
    private function finalizeDistribution(array $distribution, array $categories, array $confirmedOptions): array
    {
        $allowedValues = $this->normalizedOptions($confirmedOptions);
        $recognized = [];
        $unrecognized = [];
        foreach ($categories as $key => $category) {
            if ($allowedValues === [] || isset($allowedValues[$key])) {
                $recognized[$key] = $category;
            } else {
                $unrecognized[$key] = $category;
            }
        }

        $recognizedCount = array_sum(array_column($recognized, 'count'));
        $distribution['recognized_count'] = $recognizedCount;
        $distribution['categories'] = $this->categoriesWithPercentages($recognized, $recognizedCount);
        $distribution['unrecognized_categories'] = $this->sortedCategories($unrecognized);
        $distribution['unrecognized_count'] = array_sum(array_column($unrecognized, 'count'));
        $distribution['reference_configured'] = $allowedValues !== [];

        return $distribution;
    }

    /**
     * @param  array<int, string>  $options
     * @return array<string, true>
     */
    private function normalizedOptions(array $options): array
    {
        $normalized = [];
        foreach ($options as $option) {
            if (is_scalar($option)) {
                $value = $this->displayValue($option);
                if ($value !== null) {
                    $normalized[$this->normalizeValue($value)] = true;
                }
            }
        }

        return $normalized;
    }

    /**
     * @param  array<int|string, mixed>  $row
     * @param  array<int, string>  $headers
     */
    private function cellValue(array $row, int $columnIndex, array $headers): mixed
    {
        if (array_key_exists($columnIndex, $row)) {
            return $row[$columnIndex];
        }

        $header = $headers[$columnIndex] ?? null;

        return $header !== null && array_key_exists($header, $row) ? $row[$header] : null;
    }

    /**
     * @param  array<string, array{label: string, count: int}>  $categories
     */
    private function countDistributionValue(array &$distribution, array &$categories, mixed $value): void
    {
        $label = $this->displayValue($value);
        if ($label === null) {
            $distribution['missing_count']++;

            return;
        }

        $this->countCategory($categories, $label);
    }

    /**
     * @param  array<string, array{label: string, count: int}>  $categories
     */
    private function countCategory(array &$categories, string $value): void
    {
        $key = $this->normalizeValue($value);
        if (! isset($categories[$key])) {
            $categories[$key] = ['label' => $value, 'count' => 0];
        }

        $categories[$key]['count']++;
    }

    /**
     * @param  array<string, array{label: string, count: int}>  $categories
     * @return array<int, array{label: string, count: int, percentage?: float|null}>
     */
    private function categoriesWithPercentages(array $categories, int $recognizedCount): array
    {
        $categories = $this->sortedCategories($categories);

        foreach ($categories as &$category) {
            $category['percentage'] = $recognizedCount > 0
                ? round($category['count'] / $recognizedCount * 100, 1)
                : null;
        }
        unset($category);

        return $categories;
    }

    /**
     * @param  array<string, array{label: string, count: int}>  $categories
     * @return array<int, array{label: string, count: int}>
     */
    private function sortedCategories(array $categories): array
    {
        uasort($categories, static fn (array $first, array $second): int => ($second['count'] <=> $first['count']) ?: strnatcasecmp($first['label'], $second['label'])
        );

        return array_values($categories);
    }

    /**
     * @param  array{available: bool, filled_count: int, missing_count: int}  $contact
     */
    private function countContactValue(array &$contact, mixed $value): void
    {
        if ($this->displayValue($value) === null) {
            $contact['missing_count']++;

            return;
        }

        $contact['filled_count']++;
    }

    /**
     * @return array{available: bool, filled_count: int, missing_count: int}
     */
    private function emptyContact(bool $available): array
    {
        return [
            'available' => $available,
            'filled_count' => 0,
            'missing_count' => 0,
        ];
    }

    private function genderCategory(string $value): ?string
    {
        return match ($this->normalizeValue($value)) {
            'l', 'lk', 'lakilaki', 'pria', 'male', 'm' => 'male',
            'p', 'pr', 'perempuan', 'wanita', 'female', 'f' => 'female',
            default => null,
        };
    }

    private function displayValue(mixed $value): ?string
    {
        if (! is_scalar($value)) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    private function normalizeValue(string $value): string
    {
        return mb_strtolower((string) preg_replace('/[^\p{L}\p{N}]+/u', '', trim($value)));
    }
}
