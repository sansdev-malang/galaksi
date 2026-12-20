<?php

namespace App\Jobs;

use App\Models\NotificationLog;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Http;

class SendFonnteWhatsappJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 12;

    /**
     * @return array<int, int>
     */
    public function backoff(): array
    {
        return [5, 15];
    }

    public function __construct(
        public readonly int $logId,
        public readonly string $target,
        public readonly string $message,
    ) {}

    public function handle(): void
    {
        $log = NotificationLog::find($this->logId);
        if (! $log) {
            return;
        }

        $driver = config('services.fonnte.driver', 'log');
        $token = (string) config('services.fonnte.token');

        if ($driver !== 'fonnte' || $token === '' || $this->target === '') {
            $log->update([
                'status' => 'logged_only',
                'sent_at' => now(),
            ]);

            return;
        }

        try {
            $response = Http::withHeaders([
                'Authorization' => $token,
            ])->timeout(8)->post((string) config('services.fonnte.endpoint'), [
                'target' => $this->target,
                'message' => $this->message,
            ]);

            $log->update([
                'status' => $response->successful() ? 'sent' : 'failed',
                'error_message' => $response->successful() ? null : $response->body(),
                'sent_at' => now(),
            ]);
        } catch (\Throwable $e) {
            $log->update([
                'status' => 'failed',
                'error_message' => $e->getMessage(),
            ]);
        }
    }
}
