<?php

namespace App\Enums;

enum FoodOrderStatus: string
{
    case PENDING_PAYMENT = 'pending_payment';
    case WAITING_TENANT = 'waiting_tenant';
    case PREPARING = 'preparing';
    case READY_FOR_PICKUP = 'ready_for_pickup';
    case CLAIMED_BY_RUNNER = 'claimed_by_runner';
    case ON_DELIVERY = 'on_delivery';
    case ARRIVED_AT_HUB = 'arrived_at_hub';
    case COMPLETED = 'completed';
    case REJECTED_BY_TENANT = 'rejected_by_tenant';
    case CANCELLED = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::PENDING_PAYMENT => 'Menunggu Pembayaran',
            self::WAITING_TENANT => 'Menunggu Konfirmasi Tenant',
            self::PREPARING => 'Sedang Disiapkan Tenant',
            self::READY_FOR_PICKUP => 'Siap Dikirim (Menunggu Runner)',
            self::CLAIMED_BY_RUNNER => 'Diambil Runner',
            self::ON_DELIVERY => 'Dalam Pengantaran ke Hub',
            self::ARRIVED_AT_HUB => 'Tiba di Hub (Siap Diambil)',
            self::COMPLETED => 'Selesai Diterima',
            self::REJECTED_BY_TENANT => 'Ditolak Tenant',
            self::CANCELLED => 'Dibatalkan',
        };
    }
}
