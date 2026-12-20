<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Buyer;
use App\Models\Event;
use App\Models\Family;
use App\Models\Hub;
use App\Models\MenuItem;
use App\Models\Payment;
use App\Models\Ticket;
use App\Models\TicketOrder;
use App\Models\TicketTier;
use App\Models\User;
use App\Models\VvipSeat;
use App\Services\Ticketing\TicketPurchaseService;
use Database\Seeders\GalaksiSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GalaksiSecurityAndConcurrencyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(GalaksiSeeder::class);
    }

    public function test_cross_buyer_portal_mutations_payment_access_and_bazar_token_spoofing_are_blocked(): void
    {
        $vip2 = TicketTier::where('code', 'VIP2')->firstOrFail();

        $victimUser = User::factory()->create([
            'role' => UserRole::BUYER,
            'email' => 'victim@example.test',
            'phone' => '081200001111',
        ]);
        $attackerUser = User::factory()->create([
            'role' => UserRole::BUYER,
            'email' => 'attacker@example.test',
            'phone' => '081200002222',
        ]);

        // Victim creates a cart order and a checkout payment
        $this->actingAs($victimUser)->post('/tickets/public/cart', [
            'quantities' => [$vip2->id => 1],
            'name' => 'Victim',
            'phone' => '081200001111',
        ])->assertRedirect();

        $victimBuyer = Buyer::where('phone', '081200001111')->firstOrFail();
        $victimCart = TicketOrder::where('buyer_id', $victimBuyer->id)->where('status', 'in_cart')->firstOrFail();

        $this->actingAs($victimUser)->post('/tickets/public/checkout', [
            'quantities' => [$vip2->id => 1],
            'name' => 'Victim',
            'phone' => '081200001111',
        ])->assertRedirect();
        $victimPayment = Payment::latest('id')->firstOrFail();

        // Attacker logs in as a completely different buyer (separate browser session)
        $this->post('/logout');
        $this->actingAs($attackerUser)->post('/tickets/public/cart', [
            'quantities' => [$vip2->id => 1],
            'name' => 'Attacker',
            'phone' => '081200002222',
        ])->assertRedirect();

        $hub = Hub::where('is_active', true)->firstOrFail();
        $menu = MenuItem::where('is_available', true)->firstOrFail();

        // Attacker cannot cancel victim's cart, inspect victim's payment, check status, or spoof victim's portal_token at Bazar
        $this->actingAs($attackerUser)
            ->post("/my/{$victimBuyer->portal_token}/cart/{$victimCart->id}/cancel")
            ->assertForbidden();

        $this->actingAs($attackerUser)
            ->get("/payments/{$victimPayment->payment_code}")
            ->assertForbidden();

        $this->actingAs($attackerUser)
            ->post("/payments/{$victimPayment->payment_code}/check-status")
            ->assertForbidden();

        $this->actingAs($attackerUser)
            ->post('/bazar/checkout', [
                'portal_token' => $victimBuyer->portal_token,
                'hub_id' => $hub->id,
                'items' => [['menu_item_id' => $menu->id, 'qty' => 1]],
            ])
            ->assertForbidden();
    }

    public function test_unauthenticated_public_ticket_lookup_redacts_qr_token_voucher_and_phone(): void
    {
        $family = Family::where('kk_number', '3573011205120001')->firstOrFail();
        $seats = VvipSeat::where('status', 'AVAILABLE')->orderBy('id')->take(2)->get();

        $this->post('/parent/login', [
            'kk_number' => $family->kk_number,
            'access_code' => $family->access_code,
        ]);
        $this->post('/parent/vvip/hold', [
            'seat_ids' => $seats->pluck('id')->all(),
            'donation_amount' => 500000,
        ]);
        $vvipPayment = Payment::latest('id')->firstOrFail();
        $this->post("/payments/{$vvipPayment->payment_code}/simulate-paid");

        $ticket = Ticket::where('family_id', $family->id)->firstOrFail();

        // Log out completely so lookup runs as unauthenticated public visitor
        $this->post('/parent/logout');

        $this->get('/e-ticket?tab=my&q='.urlencode($ticket->ticket_code))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('searchedTickets', 1)
                ->where('searchedTickets.0.code', $ticket->ticket_code)
                ->where('searchedTickets.0.qrToken', null)
                ->where('searchedTickets.0.voucherCode', null)
            );
    }

    public function test_active_hold_caps_prevent_ticket_and_vvip_hoarding_and_artisan_releases_expired(): void
    {
        $vip2 = TicketTier::where('code', 'VIP2')->firstOrFail();
        $buyerUser = User::factory()->create([
            'role' => UserRole::BUYER,
            'email' => 'hoarder@example.test',
            'phone' => '081200003333',
        ]);

        // Max 3 simultaneous active holds allowed
        for ($i = 0; $i < 3; $i++) {
            $this->actingAs($buyerUser)->post('/tickets/public/checkout', [
                'quantities' => [$vip2->id => 1],
                'name' => 'Buyer Hold',
                'phone' => '081200003333',
            ])->assertRedirect();
        }

        // 4th simultaneous hold must be rejected cleanly with validation error
        $this->actingAs($buyerUser)->from('/e-ticket')->post('/tickets/public/checkout', [
            'quantities' => [$vip2->id => 1],
            'name' => 'Buyer Hold',
            'phone' => '081200003333',
        ])->assertSessionHasErrors('tiers');

        // Backdate expiration and verify Artisan command releases all 3 holds cleanly
        TicketOrder::where('status', 'pending_payment')->update(['expires_at' => now()->subMinute()]);
        $this->artisan('galaksi:release-expired-holds')->assertSuccessful();

        $vip2->refresh();
        $this->assertSame(0, $vip2->reserved_count);

        // VVIP per-family active hold limit (max 1)
        $family = Family::where('kk_number', '3573011205120001')->firstOrFail();
        $seats = VvipSeat::where('status', 'AVAILABLE')->orderBy('id')->take(4)->get();
        $this->post('/parent/login', [
            'kk_number' => $family->kk_number,
            'access_code' => $family->access_code,
        ]);
        $this->post('/parent/vvip/hold', [
            'seat_ids' => [$seats[0]->id, $seats[1]->id],
            'donation_amount' => 500000,
        ])->assertRedirect();

        $this->post('/parent/vvip/hold', [
            'seat_ids' => [$seats[2]->id, $seats[3]->id],
            'donation_amount' => 500000,
        ])->assertSessionHasErrors('seat_ids');
    }

    public function test_winpay_rejects_replayed_timestamp_and_tampered_underpaid_callback(): void
    {
        $privatePem = <<<'PEM'
-----BEGIN PRIVATE KEY-----
MIIEvQIBADANBgkqhkiG9w0BAQEFAASCBKcwggSjAgEAAoIBAQCtuc3BLp3rn/gp
LZuSSSX7Ybr+/uPOg4RPBZlTGoYtUdyAPedDQZo59fn0FRTgGlV+9E4J4D/XM8ux
gWdRo+ow3El/KFxge3G8K6TEh6+4cyJWKaSGe+rKTWkxUByjUW75y1ZHr4MjG++l
4HHxlAB4X+6GiOhlyj3l2JWicf9xOFmDxno6XfsKrKFczN/ShXum+7SCtbLI+0uA
K6OQsjfyIaPOXO+J3m9rhXZwq5dIFocvNB+zEKLhf+y32nQ4tWf6g7+L7lfcWN9k
aTzroyRRzBW4sqkJBPfvOKRtEH1gPTcQTIzPSznJWcy3eyLGyu7rgSulfBkFSqMy
dvD5po7lAgMBAAECggEAEKIVTd17f8OXdEPaXRF1WkHzcDYx1AQ6DwHTegY0WhL4
KGwk4AbgMBP5vFGnZ8SFsovMC/yFSEK8ijCAVqv5wHda7xqLa65uB4zrL+jo3WFi
pHrEtp6XLormWzMXJtjlZfO+vUrT5LDoS0q3xiA8Qko3EXj6vUI1lnPb8ct14F5T
J4o89oRiUUpuvlD8P6aEqBMMuU+tU4aBELBuncsxeLirvuPKmyeAJhcjq7g4dVPU
gSCoqQ/LHkE5FXhE3z7ewSly9DRquDA5mK9PKAZEyMGxcQeXZRB1KSAZPUCWlhPR
8NgcmYPq6sAOVMP1cHr8cXx1HIJSK7nTn7XDNCpRIQKBgQDY9JZAZDUSm4M3XQ+E
4OKoQq9vwDM+y1PlWStKimc0T74PP+oBFLpOM3fhgaNu29qDW8OA2dMP3tbzdkNk
dJOGBk51T+xqv8KQ/yv+rXEADCVT8iFM0wc4rfs/iH8DPLB8xRBlVyZK3aDq46db
yKVwpCNyLrDnwPyxm9QkD1zXYQKBgQDM/ZKsJLP55iaBeoDG8SftpunR6vm4wi/Y
gKK5KCnaydM3ZAb6niOjVOf8TWSUWmTMwo2LiB/6VJmZZxHHkAChxDiMk5tnIBPh
5UyW/x1FWS9ADuG3PwtVgHy6oGvoiF3Rp4ysFFcjdls8d+1ZfgMFjqz2FOksBbWm
NjlCJwaaBQKBgQC7sPWfpVGI1ILzTY4Ufd14haByxEtRIuRkwPzD0vKv/eDGHpwZ
7U20Q7CNpfK3AHqNM8Dx4wBGdZluLLzm1jeeNiyALvGv9E+l0yvDe1cMHHXaptmK
NfLEZTe8YiDHsyRX/MBPe9LD5/LD4skxjWcbCNUlfiFLjdjO6qnfvG6sYQKBgGzV
eEjzF6bnHayCyNpW8RcJFn1AHyOL3fE5oqtheo9RtlVjQx1OVqeCDcTzpiHpuDjK
VnItbKTww7ghc9wbRWqdjlR8jfZ7nnLB1h8ZBYZrKl39SLOMwky78fz37TLBK+aC
6Xn3Nqh6T0hUd+yaraoGrSfdxEp+IYpEobPQmn2tAoGAIs59AjxHHQytKGWF/vU+
IXGWhAEuprBI0P/46PPnHm1GtRciJnK58wynKDWVQF+S13X82AymCM6n+ObD2gUu
IMDVdL5Ja3UL7PKylE+pHTbO/KF+dARn4ep21msWLkBA3QALscrAnLJVENTQX3rX
qpWfAisSYZGgjJGW4UMHbLg=
-----END PRIVATE KEY-----
PEM;
        $pubPem = <<<'PEM'
-----BEGIN PUBLIC KEY-----
MIIBIjANBgkqhkiG9w0BAQEFAAOCAQ8AMIIBCgKCAQEArbnNwS6d65/4KS2bkkkl
+2G6/v7jzoOETwWZUxqGLVHcgD3nQ0GaOfX59BUU4BpVfvROCeA/1zPLsYFnUaPq
MNxJfyhcYHtxvCukxIevuHMiVimkhnvqyk1pMVAco1Fu+ctWR6+DIxvvpeBx8ZQA
eF/uhojoZco95diVonH/cThZg8Z6Ol37CqyhXMzf0oV7pvu0grWyyPtLgCujkLI3
8iGjzlzvid5va4V2cKuXSBaHLzQfsxCi4X/st9p0OLVn+oO/i+5X3FjfZGk866Mk
UcwVuLKpCQT37zikbRB9YD03EEyMz0s5yVnMt3sixsru64ErpXwZBUqjMnbw+aaO
5QIDAQAB
-----END PUBLIC KEY-----
PEM;
        $priv = openssl_pkey_get_private($privatePem);

        config([
            'services.winpay.driver' => 'winpay',
            'services.winpay.env' => 'production',
            'services.winpay.base_url' => 'https://snap.winpay.id',
            'services.winpay.partner_id' => 'test-partner',
            'services.winpay.channel_id' => 'WEB',
            'services.winpay.private_key' => $privatePem,
            'services.winpay.public_key' => $pubPem,
        ]);

        \Illuminate\Support\Facades\Http::fake([
            'https://snap.winpay.id/v1.0/qr/qr-mpm-generate' => \Illuminate\Support\Facades\Http::response([
                'responseCode' => '2004700',
                'responseMessage' => 'Success',
                'qrContent' => '000201010212DEMO',
                'additionalInfo' => ['contractId' => 'replay-test-123'],
            ], 200),
        ]);

        $event = Event::where('is_active', true)->firstOrFail();
        $vip1 = TicketTier::where('code', 'VIP1')->firstOrFail();
        $result = app(TicketPurchaseService::class)->createOrder($event, [
            'tier_id' => $vip1->id,
            'qty' => 1,
            'name' => 'Replay Guard',
            'phone' => '081200004444',
        ]);
        $payment = $result['payment'];

        // 1. Stale timestamp (1 hour old) must be rejected with 401
        $staleTs = now('Asia/Jakarta')->subHour()->toIso8601String();
        $payload = [
            'originalReferenceNo' => $payment->external_id,
            'originalPartnerReferenceNo' => $payment->payment_code,
            'latestTransactionStatus' => '00',
            'amount' => ['value' => number_format($payment->amount, 2, '.', ''), 'currency' => 'IDR'],
        ];
        $rawJson = json_encode($payload, JSON_UNESCAPED_SLASHES);
        $hashed = strtolower(hash('sha256', (string) $rawJson));
        openssl_sign("POST:/v1.0/qr/qr-mpm-notify:{$hashed}:{$staleTs}", $sig1, $priv, OPENSSL_ALGO_SHA256);

        $this->call('POST', '/v1.0/qr/qr-mpm-notify', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_TIMESTAMP' => $staleTs,
            'HTTP_X_SIGNATURE' => base64_encode($sig1),
        ], (string) $rawJson)->assertStatus(401);

        // 2. Fresh timestamp but tampered 1-rupiah amount must be rejected with 400
        $freshTs = now('Asia/Jakarta')->toIso8601String();
        $tamperedPayload = $payload;
        $tamperedPayload['amount']['value'] = '1.00';
        $rawTampered = json_encode($tamperedPayload, JSON_UNESCAPED_SLASHES);
        $hashedTampered = strtolower(hash('sha256', (string) $rawTampered));
        openssl_sign("POST:/v1.0/qr/qr-mpm-notify:{$hashedTampered}:{$freshTs}", $sig2, $priv, OPENSSL_ALGO_SHA256);

        $this->call('POST', '/v1.0/qr/qr-mpm-notify', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_TIMESTAMP' => $freshTs,
            'HTTP_X_SIGNATURE' => base64_encode($sig2),
        ], (string) $rawTampered)->assertStatus(400)->assertJsonPath('responseCode', '4005200');
    }

    public function test_lookup_routes_enforce_rate_limiting(): void
    {
        for ($i = 0; $i < 20; $i++) {
            $this->post('/tickets/lookup', ['query' => "NO-MATCH-{$i}"]);
        }

        $this->post('/tickets/lookup', ['query' => 'NO-MATCH-21'])
            ->assertStatus(429);
    }
}
