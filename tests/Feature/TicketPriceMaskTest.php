<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Buyer;
use App\Models\Event;
use App\Models\Hub;
use App\Models\Payment;
use App\Models\TicketOrder;
use App\Models\TicketTier;
use App\Models\User;
use App\Services\Settings\SiteSettingService;
use Database\Seeders\GalaksiSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TicketPriceMaskTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(GalaksiSeeder::class);
    }

    public function test_ticket_price_mask_follows_simulation_mode_and_admin_setting(): void
    {
        config(['services.winpay.driver' => 'manual_sim']);

        $this->get('/')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('publicShell.visibility.ticket_price_mask', 'auto')
                ->where('publicShell.mask_ticket_prices', true)
            );

        config([
            'services.winpay.driver' => 'winpay',
            'services.winpay.env' => 'sandbox',
        ]);

        $this->get('/')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('publicShell.mask_ticket_prices', false)
            );

        $admin = User::where('role', UserRole::ADMIN->value)->firstOrFail();
        $defaults = SiteSettingService::defaultPublicVisibility();

        $this->actingAs($admin)
            ->post('/admin/visibility', [
                'disabled_behavior' => 'redirect_home',
                'ticket_price_mask' => 'always',
                'pages' => $defaults['pages'],
                'home_sections' => $defaults['home_sections'],
            ])
            ->assertRedirect();

        $this->get('/')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('publicShell.visibility.ticket_price_mask', 'always')
                ->where('publicShell.mask_ticket_prices', true)
            );

        config(['services.winpay.driver' => 'manual_sim']);
        $this->actingAs($admin)
            ->post('/admin/visibility', [
                'disabled_behavior' => 'redirect_home',
                'ticket_price_mask' => 'off',
                'pages' => $defaults['pages'],
                'home_sections' => $defaults['home_sections'],
            ])
            ->assertRedirect();

        $this->get('/')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('publicShell.visibility.ticket_price_mask', 'off')
                ->where('publicShell.mask_ticket_prices', false)
            );

        // Quick 1-click endpoint works for admin & blocks non-admin
        $gate = User::where('role', UserRole::GATE_OFFICER->value)->firstOrFail();
        $this->actingAs($gate)
            ->post('/admin/ticket-price-mask', ['mode' => 'always'])
            ->assertStatus(403);

        $this->actingAs($admin)
            ->post('/admin/ticket-price-mask', ['mode' => 'always'])
            ->assertRedirect();

        $this->get('/')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('publicShell.visibility.ticket_price_mask', 'always')
                ->where('publicShell.mask_ticket_prices', true)
            );
    }

    public function test_ticket_payment_page_marks_ticket_payment_and_masks_summary_in_simulation_mode(): void
    {
        config(['services.winpay.driver' => 'manual_sim']);

        $event = Event::where('is_active', true)->firstOrFail();
        $hub = Hub::where('event_id', $event->id)->firstOrFail();
        $tier = TicketTier::where('event_id', $event->id)->where('code', 'VIP2')->firstOrFail();

        $buyer = Buyer::create([
            'name' => 'Pembeli Simulasi',
            'phone' => '081234560111',
            'email' => 'sim@example.test',
            'portal_token' => 'BYR-MASK-TEST',
            'default_hub_id' => $hub->id,
        ]);

        $order = TicketOrder::create([
            'event_id' => $event->id,
            'buyer_id' => $buyer->id,
            'order_number' => 'TKT-MASK-001',
            'channel' => 'public',
            'status' => 'pending_payment',
            'total_amount' => (int) $tier->public_price,
            'qris_fee_amount' => 700,
        ]);

        $payment = Payment::create([
            'payment_code' => 'PAY-MASK-001',
            'payable_type' => TicketOrder::class,
            'payable_id' => $order->id,
            'gateway' => 'manual_sim',
            'method' => 'qris',
            'amount' => (int) $tier->public_price + 700,
            'qris_fee_amount' => 700,
            'status' => 'pending',
            'expires_at' => now()->addMinutes(10),
        ]);

        $this->withSession(['buyer_portal_id' => $buyer->id])
            ->get('/payments/'.$payment->payment_code)
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('publicShell.mask_ticket_prices', true)
                ->where('payment.is_ticket_payment', true)
                ->where('summary.lines.Harga Tiket', 'Rp ?K')
                ->where('summary.lines.Biaya Transaksi', 'Rp ?K')
            );
    }
}
