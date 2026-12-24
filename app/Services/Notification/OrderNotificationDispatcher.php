<?php

namespace App\Services\Notification;

use App\Events\FoodOrderUpdated;
use App\Models\Buyer;
use App\Models\FoodOrder;
use App\Models\Payment;
use App\Models\Runner;
use App\Models\TicketOrder;
use App\Models\TicketUpgrade;

class OrderNotificationDispatcher
{
    public function __construct(
        private readonly FonnteWhatsappService $fonnte,
        private readonly WebPushNotificationService $webPush,
    ) {}

    public function broadcastOrder(FoodOrder $order): void
    {
        try {
            broadcast(new FoodOrderUpdated($order));
        } catch (\Throwable) {
            // Keep HTTP state transition safe even if Reverb socket server is stopped locally.
        }
    }

    public function notifyTenantNewOrder(FoodOrder $order): void
    {
        $this->broadcastOrder($order);

        $order->load(['tenant.user', 'hub']);
        $tenantUser = $order->tenant?->user;

        if ($tenantUser) {
            $this->webPush->sendToSubscribable(
                $tenantUser,
                "Pesanan Baru {$order->order_number}",
                "Dari {$order->tenant?->name} ke {$order->hub?->name}. Segera konfirmasi.",
                '/tenant',
                'food_order.waiting_tenant',
                ['order_id' => $order->id]
            );

            if ($tenantUser->phone) {
                $msg = "Halo {$order->tenant?->name}! Pesanan baru *{$order->order_number}* masuk (PIN *{$order->pickup_pin}*).\n"
                    ."Tujuan: *{$order->hub?->name}*.\nSilakan konfirmasi di Portal Tenant: ".route('tenant.index');

                $this->fonnte->send(
                    $tenantUser->phone,
                    $msg,
                    'food_order.waiting_tenant',
                    $tenantUser,
                    ['order_id' => $order->id]
                );
            }
        }
    }

    public function notifyRunnersReady(FoodOrder $order): void
    {
        $this->broadcastOrder($order);

        $order->load(['tenant', 'hub', 'batch']);
        $runners = Runner::where('event_id', $order->event_id)
            ->where('availability_status', 'online')
            ->with('user')
            ->get();

        $batchLabel = $order->batch?->batch_number ? " · {$order->batch->batch_number}" : '';

        $runnerUsers = $runners->pluck('user')->filter();
        if ($runnerUsers->isNotEmpty()) {
            $this->webPush->sendToMany(
                $runnerUsers,
                "Siap Ambil: {$order->order_number}",
                "{$order->tenant?->name} ({$order->tenant?->booth_number}) → {$order->hub?->name}{$batchLabel}",
                '/runner',
                'food_order.ready_for_pickup',
                ['order_id' => $order->id, 'batch_id' => $order->batch_id]
            );
        }

        foreach ($runners as $runner) {
            $phone = $runner->phone ?: $runner->user?->phone;
            if (! $phone) {
                continue;
            }
            $msg = "Order siap ambil *{$order->order_number}* (PIN *{$order->pickup_pin}*)\n"
                .($order->batch?->batch_number ? "Transaksi: *{$order->batch->batch_number}*\n" : '')
                ."Booth: *{$order->tenant?->name}* ({$order->tenant?->booth_number})\n"
                ."Antar ke: *{$order->hub?->name}*\nBuka Portal Runner: ".route('runner.index');

            $this->fonnte->send(
                $phone,
                $msg,
                'food_order.ready_for_pickup',
                $runner->user ?? $runner,
                ['order_id' => $order->id, 'batch_id' => $order->batch_id]
            );
        }
    }

    public function notifyAssignedRunnerReady(FoodOrder $order, Runner $runner): void
    {
        $this->broadcastOrder($order);

        $order->load(['tenant', 'hub', 'batch']);
        $runner->loadMissing('user');
        $batchNumber = $order->batch?->batch_number ?: $order->order_number;

        if ($runner->user) {
            $this->webPush->sendToSubscribable(
                $runner->user,
                "Booth Siap Diambil ({$batchNumber})",
                "{$order->tenant?->name} ({$order->tenant?->booth_number}) sudah siap untuk Anda ambil → {$order->hub?->name}",
                '/runner',
                'food_order.assigned_booth_ready',
                ['order_id' => $order->id, 'batch_id' => $order->batch_id]
            );
        }

        $phone = $runner->phone ?: $runner->user?->phone;
        if ($phone) {
            $msg = "Booth tambahan di transaksi Anda sudah siap ambil!\n"
                ."Transaksi: *{$batchNumber}* · Order: *{$order->order_number}* (PIN *{$order->pickup_pin}*)\n"
                ."Ambil di Booth: *{$order->tenant?->name}* ({$order->tenant?->booth_number})\n"
                ."Antar ke: *{$order->hub?->name}*\nBuka Portal Runner: ".route('runner.index');

            $this->fonnte->send(
                $phone,
                $msg,
                'food_order.assigned_booth_ready',
                $runner->user ?? $runner,
                ['order_id' => $order->id, 'batch_id' => $order->batch_id]
            );
        }
    }

    public function notifyBuyerArrivedAtHub(FoodOrder $order): void
    {
        $this->broadcastOrder($order);

        $order->load(['buyer', 'tenant', 'hub']);
        if (! $order->buyer) {
            return;
        }

        $portalUrl = route('buyer.portal', ['token' => $order->buyer->portal_token, 'tab' => 'orders']);

        $this->webPush->sendToSubscribable(
            $order->buyer,
            "Pesanan {$order->order_number} Tiba di {$order->hub?->name}",
            "PIN Ambil: {$order->pickup_pin}. Silakan ambil & konfirmasi selesai di portal.",
            $portalUrl,
            'food_order.arrived_at_hub',
            ['order_id' => $order->id]
        );

        if ($order->buyer->phone) {
            $msg = "Halo {$order->buyer->name}! Pesanan *{$order->order_number}* dari *{$order->tenant?->name}* sudah tiba di *{$order->hub?->name}*.\n\n"
                ."PIN Ambil: *{$order->pickup_pin}*\n"
                ."Silakan ambil pesanan & klik *Konfirmasi Pesanan Diterima* di:\n{$portalUrl}";

            $this->fonnte->send(
                $order->buyer->phone,
                $msg,
                'food_order.arrived_at_hub',
                $order->buyer,
                ['order_id' => $order->id]
            );
        }
    }

    public function notifyBuyerRejected(FoodOrder $order): void
    {
        $this->broadcastOrder($order);

        $order->load(['buyer', 'tenant']);
        if (! $order->buyer) {
            return;
        }

        $portalUrl = route('buyer.portal', ['token' => $order->buyer->portal_token, 'tab' => 'orders']);

        $this->webPush->sendToSubscribable(
            $order->buyer,
            "Pesanan {$order->order_number} Ditolak Tenant",
            "{$order->tenant?->name}: {$order->rejection_reason}",
            $portalUrl,
            'food_order.rejected',
            ['order_id' => $order->id]
        );

        if ($order->buyer->phone) {
            $msg = "Mohon maaf {$order->buyer->name}, pesanan *{$order->order_number}* di *{$order->tenant?->name}* dibatalkan oleh tenant.\nAlasan: {$order->rejection_reason}";
            $this->fonnte->send(
                $order->buyer->phone,
                $msg,
                'food_order.rejected',
                $order->buyer,
                ['order_id' => $order->id]
            );
        }
    }

    public function notifyBuyerTicketPaid(Payment $payment): void
    {
        $payable = $payment->payable;
        $buyer = match (true) {
            $payable instanceof TicketOrder => $payable->buyer,
            $payable instanceof TicketUpgrade => $payable->ticket?->buyer,
            default => null,
        };

        if (! $buyer instanceof Buyer) {
            return;
        }

        $portalUrl = route('buyer.portal', $buyer->portal_token);

        if ($payable instanceof TicketOrder) {
            $title = "e-Ticket {$payable->order_number} Aktif!";
            $body = 'Pembayaran lunas. Buka portal untuk melihat QR Check-in Anda.';
            $eventKey = 'ticket_order.paid';
            $waMessage = "Terima kasih {$buyer->name}! Pembayaran *{$payment->payment_code}* untuk order tiket *{$payable->order_number}* telah lunas.\n\n"
                ."Buka e-Ticket & QR Check-in Anda di:\n{$portalUrl}";
        } elseif ($payable instanceof TicketUpgrade) {
            $payable->loadMissing(['ticket', 'toTier']);
            $title = "Upgrade {$payable->ticket?->ticket_code} Berhasil";
            $body = "Tiket Anda kini aktif di kelas {$payable->toTier?->name}.";
            $eventKey = 'ticket.upgraded';
            $waMessage = "Selamat {$buyer->name}! Upgrade tiket *{$payable->ticket?->ticket_code}* ke kelas *{$payable->toTier?->name}* berhasil.\n\n"
                ."Cek gelang & QR terbaru di:\n{$portalUrl}";
        } else {
            return;
        }

        $this->webPush->sendToSubscribable(
            $buyer,
            $title,
            $body,
            $portalUrl,
            $eventKey,
            ['payment_code' => $payment->payment_code]
        );

        $targetPhone = $payable instanceof TicketOrder
            ? ($payable->tickets()->value('holder_phone') ?: $buyer->phone)
            : $buyer->phone;

        if ($targetPhone) {
            $this->fonnte->send(
                $targetPhone,
                $waMessage,
                $eventKey,
                $buyer,
                ['payment_code' => $payment->payment_code]
            );
        }
    }

    public function notifyManualTicketIssued(TicketOrder $order, ?array $accountCredentials = null): void
    {
        $order->loadMissing(['buyer', 'tickets.currentTier']);
        $buyer = $order->buyer;
        if (! $buyer) {
            return;
        }

        $portalUrl = route('buyer.portal', $buyer->portal_token);
        $ticketSummary = $order->tickets
            ->map(fn ($t) => $t->ticket_code.' ('.($t->currentTier?->name ?? 'Tiket').($t->seat_code ? " · Kursi {$t->seat_code}" : '').')')
            ->implode(', ');

        $this->webPush->sendToSubscribable(
            $buyer,
            "e-Ticket {$order->order_number} Aktif!",
            'Tiket Anda telah diterbitkan oleh panitia. Buka portal untuk melihat QR Check-in.',
            $portalUrl,
            'ticket_order.manual_issued',
            ['order_number' => $order->order_number]
        );

        $targetPhone = $order->tickets->pluck('holder_phone')->filter()->first() ?: $buyer->phone;
        if ($targetPhone) {
            $loginLine = '';
            if (! empty($accountCredentials['created']) && ! empty($accountCredentials['password'])) {
                $loginUrl = route('login.roles');
                $loginId = $accountCredentials['identifier'] ?? $targetPhone;
                $loginLine = "\n\n*Akun Portal Pengunjung Anda:*\n"
                    ."Login di: {$loginUrl}\n"
                    ."Email/No. WA: *{$loginId}*\n"
                    ."Kata Sandi: *{$accountCredentials['password']}*";
            }

            $waMessage = "Halo {$buyer->name}! e-Ticket *{$order->order_number}* untuk acara *GALAKSI 2027* sudah aktif.\n"
                ."Detail Tiket: {$ticketSummary}\n\n"
                ."Buka e-Ticket & QR Check-in Anda di:\n{$portalUrl}"
                .$loginLine;

            $this->fonnte->send(
                $targetPhone,
                $waMessage,
                'ticket_order.manual_issued',
                $buyer,
                ['order_number' => $order->order_number]
            );
        }
    }
}
