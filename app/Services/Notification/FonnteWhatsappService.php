<?php

namespace App\Services\Notification;

use App\Jobs\SendFonnteWhatsappJob;
use App\Models\NotificationLog;
use Illuminate\Database\Eloquent\Model;

class FonnteWhatsappService
{
    public function send(string $phone, string $message, string $eventKey, ?Model $recipient = null, array $meta = [], bool $sync = false): void
    {
        $target = $this->formatWhatsappNumber($phone);
        $driver = config('services.fonnte.driver', 'log');
        $token = (string) config('services.fonnte.token');

        $log = NotificationLog::create([
            'recipient_type' => $recipient ? get_class($recipient) : null,
            'recipient_id' => $recipient?->getKey(),
            'channel' => 'fonnte',
            'event_key' => $eventKey,
            'target' => $target,
            'payload' => ['message' => $message, 'meta' => $meta],
            'status' => 'queued',
        ]);

        if ($driver !== 'fonnte' || $token === '' || $target === '') {
            $log->update([
                'status' => 'logged_only',
                'sent_at' => now(),
            ]);

            return;
        }

        if ($sync) {
            SendFonnteWhatsappJob::dispatchSync($log->id, $target, $message);

            return;
        }

        SendFonnteWhatsappJob::dispatch($log->id, $target, $message);
    }

    private function formatWhatsappNumber(string $raw): string
    {
        $digits = preg_replace('/\D+/', '', $raw) ?? '';
        if ($digits === '') {
            return '';
        }
        if (str_starts_with($digits, '0')) {
            return '62' . substr($digits, 1);
        }

        return $digits;
    }
}
