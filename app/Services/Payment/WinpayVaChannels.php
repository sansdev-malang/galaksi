<?php

namespace App\Services\Payment;

class WinpayVaChannels
{
    public const DEFAULT_FEE_AMOUNT = 4000;

    /**
     * All Virtual Account channels officially documented under WINPAY SNAP BI
     * (https://docs.winpay.id/payments/snap-api/virtual-account & /api/snap/create-va).
     *
     * @return array<int, array{code: string, name: string, short: string, tier: string, supports_open_recurring: bool, group: string, accent: string, guide: string}>
     */
    public static function all(): array
    {
        return [
            [
                'code' => 'BRI',
                'name' => 'Bank BRI (BRIVA)',
                'short' => 'BRI',
                'tier' => 'Utama',
                'supports_open_recurring' => true,
                'group' => 'utama',
                'accent' => '#00529C',
                'guide' => 'Buka BRImo → BRIVA → Masukkan Nomor VA → Konfirmasi nominal & PIN.',
            ],
            [
                'code' => 'BNI',
                'name' => 'Bank BNI',
                'short' => 'BNI',
                'tier' => 'Utama',
                'supports_open_recurring' => false,
                'group' => 'utama',
                'accent' => '#F15A22',
                'guide' => 'Buka BNI Mobile / wondr → Transfer → Virtual Account Billing → Masukkan Nomor VA.',
            ],
            [
                'code' => 'MANDIRI',
                'name' => 'Bank Mandiri',
                'short' => 'Mandiri',
                'tier' => 'Utama',
                'supports_open_recurring' => false,
                'group' => 'utama',
                'accent' => '#003D79',
                'guide' => 'Buka Livin\' by Mandiri → Bayar / VA → Masukkan Nomor VA → Konfirmasi nominal.',
            ],
            [
                'code' => 'BCA',
                'name' => 'Bank BCA',
                'short' => 'BCA',
                'tier' => 'Utama',
                'supports_open_recurring' => true,
                'group' => 'utama',
                'accent' => '#0060AF',
                'guide' => 'Buka myBCA / BCA Mobile → Transfer → BCA Virtual Account → Masukkan Nomor VA.',
            ],
            [
                'code' => 'BSI',
                'name' => 'Bank Syariah Indonesia (BSI)',
                'short' => 'BSI',
                'tier' => 'Utama',
                'supports_open_recurring' => true,
                'group' => 'utama',
                'accent' => '#00A39D',
                'guide' => 'Buka BYOND / BSI Mobile → Bayar → Virtual Account / Institusi → Masukkan Nomor VA.',
            ],
            [
                'code' => 'PERMATA',
                'name' => 'Bank Permata',
                'short' => 'Permata',
                'tier' => 'Utama',
                'supports_open_recurring' => true,
                'group' => 'utama',
                'accent' => '#007B3E',
                'guide' => 'Buka PermataMobile X → Bayar Tagihan → Virtual Account → Masukkan Nomor VA.',
            ],
            [
                'code' => 'CIMB',
                'name' => 'Bank CIMB Niaga',
                'short' => 'CIMB',
                'tier' => 'Lainnya',
                'supports_open_recurring' => true,
                'group' => 'lainnya',
                'accent' => '#790008',
                'guide' => 'Buka OCTO Mobile → Tagihan / Virtual Account → Masukkan Nomor VA.',
            ],
            [
                'code' => 'MUAMALAT',
                'name' => 'Bank Muamalat',
                'short' => 'Muamalat',
                'tier' => 'Lainnya',
                'supports_open_recurring' => true,
                'group' => 'lainnya',
                'accent' => '#4E2A84',
                'guide' => 'Buka Muamalat DIN → Bayar / Virtual Account → Masukkan Nomor VA.',
            ],
            [
                'code' => 'DANAMON',
                'name' => 'Bank Danamon',
                'short' => 'Danamon',
                'tier' => 'Lainnya',
                'supports_open_recurring' => true,
                'group' => 'lainnya',
                'accent' => '#E55B13',
                'guide' => 'Buka D-Bank PRO → Pembayaran → Virtual Account → Masukkan Nomor VA.',
            ],
            [
                'code' => 'MAYBANK',
                'name' => 'Maybank Indonesia',
                'short' => 'Maybank',
                'tier' => 'Lainnya',
                'supports_open_recurring' => true,
                'group' => 'lainnya',
                'accent' => '#D49A00',
                'guide' => 'Buka M2U ID → Transfer → Virtual Account → Masukkan Nomor VA.',
            ],
            [
                'code' => 'BTN',
                'name' => 'Bank BTN',
                'short' => 'BTN',
                'tier' => 'Lainnya',
                'supports_open_recurring' => false,
                'group' => 'lainnya',
                'accent' => '#0056A3',
                'guide' => 'Buka BTN Mobile → Pembayaran → Virtual Account → Masukkan Nomor VA.',
            ],
            [
                'code' => 'JATIM',
                'name' => 'Bank Jatim',
                'short' => 'Bank Jatim',
                'tier' => 'Lainnya',
                'supports_open_recurring' => false,
                'group' => 'lainnya',
                'accent' => '#B91C1C',
                'guide' => 'Buka JConnect Mobile → Pembayaran → Virtual Account → Masukkan Nomor VA.',
            ],
            [
                'code' => 'BJB',
                'name' => 'Bank BJB',
                'short' => 'BJB',
                'tier' => 'Lainnya',
                'supports_open_recurring' => true,
                'group' => 'lainnya',
                'accent' => '#0073B2',
                'guide' => 'Buka DIGI by bank bjb → Pembayaran → Virtual Account → Masukkan Nomor VA.',
            ],
            [
                'code' => 'SINARMAS',
                'name' => 'Bank Sinarmas',
                'short' => 'Sinarmas',
                'tier' => 'Lainnya',
                'supports_open_recurring' => true,
                'group' => 'lainnya',
                'accent' => '#B91C1C',
                'guide' => 'Buka SimobiPlus → Bayar Tagihan → Virtual Account → Masukkan Nomor VA.',
            ],
            [
                'code' => 'BNC',
                'name' => 'Bank Neo Commerce (BNC)',
                'short' => 'BNC',
                'tier' => 'Lainnya',
                'supports_open_recurring' => true,
                'group' => 'lainnya',
                'accent' => '#D97706',
                'guide' => 'Buka neobank → Pembayaran VA → Pilih Bank / BNC → Masukkan Nomor VA.',
            ],
            [
                'code' => 'MANDIRIPC',
                'name' => 'Bank Mandiri (Payment Code)',
                'short' => 'Mandiri PC',
                'tier' => 'Lainnya',
                'supports_open_recurring' => false,
                'group' => 'lainnya',
                'accent' => '#003D79',
                'guide' => 'Buka Livin\' by Mandiri → Bayar → Masukkan Kode Pembayaran / Perusahaan.',
            ],
        ];
    }

    /**
     * @return array<int, string>
     */
    public static function codes(): array
    {
        return array_column(self::all(), 'code');
    }

    /**
     * @return array<int, string>
     */
    public static function defaultEnabledCodes(): array
    {
        return ['BRI', 'BNI', 'MANDIRI', 'BCA', 'BSI', 'PERMATA'];
    }

    public static function isValid(?string $code): bool
    {
        if (! $code) {
            return false;
        }

        return in_array(strtoupper(trim($code)), self::codes(), true);
    }

    public static function normalizeCode(?string $code): ?string
    {
        if (! $code) {
            return null;
        }

        $upper = strtoupper(trim($code));

        return in_array($upper, self::codes(), true) ? $upper : null;
    }

    /**
     * @return array{code: string, name: string, short: string, tier: string, supports_open_recurring: bool, group: string, accent: string, guide: string}|null
     */
    public static function find(?string $code): ?array
    {
        $normalized = self::normalizeCode($code);
        if (! $normalized) {
            return null;
        }

        foreach (self::all() as $channel) {
            if ($channel['code'] === $normalized) {
                return $channel;
            }
        }

        return null;
    }

    public static function methodStringForChannel(string $channel): string
    {
        $normalized = self::normalizeCode($channel) ?? 'BRI';

        return 'va_'.strtolower($normalized);
    }

    public static function extractChannelFromMethod(?string $method): ?string
    {
        $clean = strtolower(trim((string) $method));
        if (! str_starts_with($clean, 'va_')) {
            return null;
        }

        return self::normalizeCode(substr($clean, 3));
    }

    public static function isVaMethod(?string $method): bool
    {
        return self::extractChannelFromMethod($method) !== null;
    }

    public static function formatMethodLabel(?string $method): string
    {
        $clean = strtolower(trim((string) $method));
        if ($clean === 'voucher') {
            return 'Voucher Bazar VVIP';
        }
        if ($clean === '' || $clean === 'qris') {
            return 'QRIS';
        }

        $channel = self::find(self::extractChannelFromMethod($clean));
        if ($channel) {
            return "Virtual Account {$channel['short']}";
        }

        return strtoupper($clean);
    }
}
