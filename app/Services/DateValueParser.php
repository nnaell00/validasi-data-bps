<?php

namespace App\Services;

use DateTimeImmutable;
use DateTimeInterface;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

class DateValueParser
{
    /**
     * Parse a date using the same formats accepted by validation rules.
     */
    public function parse(
        mixed $value,
        mixed $configuredFormats = [],
        bool $allowIndonesianMonthNames = false,
    ): ?DateTimeImmutable {
        if ($value instanceof DateTimeInterface) {
            return DateTimeImmutable::createFromInterface($value);
        }

        if (! is_scalar($value)) {
            return null;
        }

        $dateValue = trim((string) $value);
        if ($dateValue === '') {
            return null;
        }

        if (is_numeric($dateValue)) {
            $serial = (float) $dateValue;

            if ($serial > 1000 && $serial <= 2958465) {
                try {
                    return DateTimeImmutable::createFromInterface(
                        ExcelDate::excelToDateTimeObject($serial)
                    );
                } catch (\Exception) {
                    return null;
                }
            }
        }

        $configuredFormats = is_string($configuredFormats)
            ? explode('|', $configuredFormats)
            : (is_array($configuredFormats) ? $configuredFormats : []);
        $formats = array_unique(array_merge($configuredFormats, [
            'Y-m-d',
            'd/m/Y',
            'd-m-Y',
            'Y/m/d',
            'Y-m-d H:i:s',
            'd/m/Y H:i:s',
            'm/d/Y',
            'm-d-Y',
            'm/d/y',
            'n/j/Y',
            'n/j/y',
        ]));

        $dateCandidates = [$dateValue];
        if (preg_match('/,\s*([^,]+)$/u', $dateValue, $matches) === 1) {
            $dateCandidates[] = trim($matches[1]);
        }

        if ($allowIndonesianMonthNames) {
            foreach ($dateCandidates as $dateCandidate) {
                $normalizedIndonesianDate = $this->normalizeIndonesianDate($dateCandidate);
                if ($normalizedIndonesianDate !== null) {
                    $dateCandidates[] = $normalizedIndonesianDate;
                }
            }
        }

        $dateCandidates = array_unique($dateCandidates);

        foreach ($dateCandidates as $dateCandidate) {
            foreach ($formats as $format) {
                if (! is_string($format) || $format === '') {
                    continue;
                }

                $parsed = DateTimeImmutable::createFromFormat('!'.$format, $dateCandidate);
                $errors = DateTimeImmutable::getLastErrors();

                if (
                    $parsed !== false
                    && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))
                    && $parsed->format($format) === $dateCandidate
                ) {
                    return $parsed;
                }
            }
        }

        return null;
    }

    private function normalizeIndonesianDate(string $value): ?string
    {
        if (preg_match('/^(?:(?:[^,]+),\s*)?(\d{1,2})\s+([\p{L}]+)\s+(\d{4})$/iu', $value, $matches) !== 1) {
            return null;
        }

        $month = match (mb_strtolower($matches[2])) {
            'januari' => 1,
            'februari' => 2,
            'maret' => 3,
            'april' => 4,
            'mei' => 5,
            'juni' => 6,
            'juli' => 7,
            'agustus' => 8,
            'september' => 9,
            'oktober' => 10,
            'november' => 11,
            'desember' => 12,
            default => null,
        };

        if ($month === null) {
            return null;
        }

        return sprintf('%04d-%02d-%02d', (int) $matches[3], $month, (int) $matches[1]);
    }
}
