<?php

namespace App\Support;

class PhoneNumber
{
    /**
     * Normalize Indonesian WhatsApp/phone input (+628..., 628..., 00628..., 8..., or 08...)
     * into canonical local format starting with 0 when applicable.
     */
    public static function normalize(?string $raw): string
    {
        $digits = preg_replace('/\D+/', '', ltrim(trim((string) $raw), "'")) ?? '';
        if ($digits === '') {
            return '';
        }

        if (str_starts_with($digits, '0062')) {
            $digits = '0'.substr($digits, 4);
        } elseif (str_starts_with($digits, '62')) {
            $digits = '0'.substr($digits, 2);
        } elseif (str_starts_with($digits, '8')) {
            $digits = '0'.$digits;
        }

        return $digits;
    }

    /**
     * Build lookup candidates covering 08..., 628..., +628..., and bare 8... stored formats.
     *
     * @return array<int, string>
     */
    public static function candidates(?string $raw, int $minDigits = 6): array
    {
        $rawDigits = preg_replace('/\D+/', '', ltrim(trim((string) $raw), "'")) ?? '';
        $normalized = self::normalize($raw);
        if ($normalized === '' || strlen($normalized) < $minDigits) {
            return [];
        }

        $withoutZero = ltrim($normalized, '0');
        $candidates = [$normalized];

        if ($withoutZero !== '') {
            $candidates[] = '62'.$withoutZero;
            $candidates[] = '+62'.$withoutZero;
            $candidates[] = $withoutZero;
        }

        if ($rawDigits !== '') {
            $candidates[] = $rawDigits;
        }

        return array_values(array_unique(array_filter($candidates)));
    }

    /**
     * Convert phone input into international 628... digits expected by Fonnte WhatsApp API.
     */
    public static function toInternational(?string $raw): string
    {
        $normalized = self::normalize($raw);
        if ($normalized === '') {
            return '';
        }

        if (str_starts_with($normalized, '0')) {
            return '62'.substr($normalized, 1);
        }

        return $normalized;
    }

    public static function matches(?string $a, ?string $b): bool
    {
        $na = self::normalize($a);
        $nb = self::normalize($b);

        return $na !== '' && $na === $nb;
    }
}
