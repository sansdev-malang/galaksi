<?php

namespace App\Services\Notification;

use App\Jobs\SendWebPushJob;
use App\Models\NotificationLog;
use App\Models\PushSubscription;
use App\Services\Settings\SiteSettingService;
use Illuminate\Database\Eloquent\Model;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;

class WebPushNotificationService
{
    public function sendToSubscribable(
        Model $subscribable,
        string $title,
        string $body,
        string $url,
        string $eventKey,
        array $extra = []
    ): int {
        $hasSubs = PushSubscription::where('subscribable_type', get_class($subscribable))
            ->where('subscribable_id', $subscribable->getKey())
            ->exists();

        if (! $hasSubs) {
            return 0;
        }

        SendWebPushJob::dispatch(
            get_class($subscribable),
            $subscribable->getKey(),
            $title,
            $body,
            $url,
            $eventKey,
            $extra,
        );

        return 1;
    }

    public function deliverNow(
        string $subscribableType,
        int|string $subscribableId,
        string $title,
        string $body,
        string $url,
        string $eventKey,
        array $extra = []
    ): int {
        $subscriptions = PushSubscription::where('subscribable_type', $subscribableType)
            ->where('subscribable_id', $subscribableId)
            ->get();

        if ($subscriptions->isEmpty()) {
            return 0;
        }

        $publicKey = (string) config('services.webpush.public_key');
        $privateKey = (string) config('services.webpush.private_key');
        $subject = (string) config('services.webpush.subject', 'mailto:panitia@galaksi.saans.sch.id');

        $vibrateMode = (string) data_get(
            app(SiteSettingService::class)->getCmsContent(),
            'notification_sounds.vibrate_pattern',
            'standard'
        );
        $vibrateSequence = match ($vibrateMode) {
            'double' => [180, 70, 180, 70, 220],
            'gentle' => [100],
            'off' => [],
            default => [140, 70, 140],
        };

        $payload = json_encode([
            'title' => $title,
            'body' => $body,
            'url' => $url,
            'tag' => $eventKey,
            'vibrate' => $vibrateSequence,
            'meta' => $extra,
        ], JSON_UNESCAPED_UNICODE);

        if ($publicKey === '' || $privateKey === '' || app()->environment('testing')) {
            foreach ($subscriptions as $sub) {
                NotificationLog::create([
                    'recipient_type' => $subscribableType,
                    'recipient_id' => $subscribableId,
                    'channel' => 'webpush',
                    'event_key' => $eventKey,
                    'target' => substr($sub->endpoint, 0, 120),
                    'payload' => ['title' => $title, 'body' => $body, 'url' => $url],
                    'status' => 'logged_only',
                    'sent_at' => now(),
                ]);
            }

            return $subscriptions->count();
        }

        $sentCount = 0;

        try {
            $webPush = new WebPush([
                'VAPID' => [
                    'subject' => $subject,
                    'publicKey' => $publicKey,
                    'privateKey' => $privateKey,
                ],
            ]);

            foreach ($subscriptions as $sub) {
                if (! $sub->public_key || ! $sub->auth_token) {
                    NotificationLog::create([
                        'recipient_type' => $subscribableType,
                        'recipient_id' => $subscribableId,
                        'channel' => 'webpush',
                        'event_key' => $eventKey,
                        'target' => substr($sub->endpoint, 0, 120),
                        'payload' => ['title' => $title, 'body' => $body, 'url' => $url],
                        'status' => 'logged_only',
                        'sent_at' => now(),
                    ]);

                    continue;
                }

                $webPush->queueNotification(
                    Subscription::create([
                        'endpoint' => $sub->endpoint,
                        'publicKey' => $sub->public_key,
                        'authToken' => $sub->auth_token,
                        'contentEncoding' => $sub->content_encoding ?: 'aesgcm',
                    ]),
                    $payload
                );
            }

            foreach ($webPush->flush() as $report) {
                $endpoint = $report->getEndpoint();
                $ok = $report->isSuccess();
                if ($ok) {
                    $sentCount++;
                } elseif ($report->isSubscriptionExpired()) {
                    PushSubscription::where('endpoint', $endpoint)->delete();
                }

                NotificationLog::create([
                    'recipient_type' => $subscribableType,
                    'recipient_id' => $subscribableId,
                    'channel' => 'webpush',
                    'event_key' => $eventKey,
                    'target' => substr($endpoint, 0, 120),
                    'payload' => ['title' => $title, 'body' => $body, 'url' => $url],
                    'status' => $ok ? 'sent' : 'failed',
                    'error_message' => $ok ? null : $report->getReason(),
                    'sent_at' => now(),
                ]);
            }
        } catch (\Throwable $e) {
            NotificationLog::create([
                'recipient_type' => $subscribableType,
                'recipient_id' => $subscribableId,
                'channel' => 'webpush',
                'event_key' => $eventKey,
                'target' => 'webpush_batch',
                'payload' => ['title' => $title, 'body' => $body, 'url' => $url],
                'status' => 'failed',
                'error_message' => $e->getMessage(),
            ]);
        }

        return $sentCount;
    }

    public function sendToMany(iterable $subscribables, string $title, string $body, string $url, string $eventKey, array $extra = []): int
    {
        $total = 0;
        foreach ($subscribables as $subscribable) {
            if ($subscribable instanceof Model) {
                $total += $this->sendToSubscribable($subscribable, $title, $body, $url, $eventKey, $extra);
            }
        }

        return $total;
    }
}
