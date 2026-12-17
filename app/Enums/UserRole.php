<?php

namespace App\Enums;

enum UserRole: string
{
    case SUPER_ADMIN = 'super_admin';
    case ADMIN = 'admin';
    case TENANT = 'tenant';
    case RUNNER = 'runner';
    case GATE_OFFICER = 'gate_officer';
    case HUB_OFFICER = 'hub_officer';
    case BUYER = 'buyer';

    public function label(): string
    {
        return match ($this) {
            self::SUPER_ADMIN => 'Super Admin',
            self::ADMIN => 'Admin Panitia',
            self::TENANT => 'Tenant F&B',
            self::RUNNER => 'Runner / Kurir',
            self::GATE_OFFICER => 'Petugas Gate / Resepsionis',
            self::HUB_OFFICER => 'Petugas Hub',
            self::BUYER => 'Pembeli / Akun Umum',
        };
    }
}
