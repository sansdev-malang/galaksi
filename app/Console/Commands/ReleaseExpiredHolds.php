<?php

namespace App\Console\Commands;

use App\Models\Event;
use App\Services\Fnb\FoodCheckoutService;
use App\Services\Ticketing\TicketPurchaseService;
use Illuminate\Console\Command;

class ReleaseExpiredHolds extends Command
{
    protected $signature = 'galaksi:release-expired-holds';

    protected $description = 'Lepaskan otomatis hold keranjang, checkout tiket, kursi VVIP, dan pesanan F&B yang melewati batas waktu';

    public function handle(TicketPurchaseService $ticketing, FoodCheckoutService $food): int
    {
        $ticketReleased = 0;
        $foodReleased = 0;

        foreach (Event::pluck('id') as $eventId) {
            $ticketReleased += $ticketing->releaseExpiredTicketHolds((int) $eventId);
            $foodReleased += $food->releaseExpiredFoodHolds((int) $eventId);
        }

        $this->info("Released {$ticketReleased} ticket/VVIP holds and {$foodReleased} F&B holds.");

        return self::SUCCESS;
    }
}
