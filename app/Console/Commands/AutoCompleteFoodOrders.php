<?php

namespace App\Console\Commands;

use App\Services\Fnb\FoodOrderWorkflowService;
use Illuminate\Console\Command;

class AutoCompleteFoodOrders extends Command
{
    protected $signature = 'galaksi:auto-complete-orders';

    protected $description = 'Selesaikan otomatis order F&B yang sudah berada di Hub melewati batas waktu konfirmasi';

    public function handle(FoodOrderWorkflowService $workflow): int
    {
        $completed = $workflow->autoCompleteExpired();
        $this->info("Completed {$completed} expired hub orders.");

        return self::SUCCESS;
    }
}
