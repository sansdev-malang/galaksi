<?php

namespace App\Jobs;

use App\Services\Notification\WebPushNotificationService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SendWebPushJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $timeout = 15;

    /**
     * @return array<int, int>
     */
    public function backoff(): array
    {
        return [5, 15];
    }

    public function __construct(
        public readonly string $subscribableType,
        public readonly int|string $subscribableId,
        public readonly string $title,
        public readonly string $body,
        public readonly string $url,
        public readonly string $eventKey,
        public readonly array $extra = [],
    ) {}

    public function handle(WebPushNotificationService $webPushService): void
    {
        $webPushService->deliverNow(
            $this->subscribableType,
            $this->subscribableId,
            $this->title,
            $this->body,
            $this->url,
            $this->eventKey,
            $this->extra,
        );
    }
}
