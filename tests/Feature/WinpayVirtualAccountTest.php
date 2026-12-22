<?php

namespace Tests\Feature;

use App\Enums\PaymentStatus;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Models\Buyer;
use App\Models\Event;
use App\Models\Family;
use App\Models\FoodOrder;
use App\Models\Hub;
use App\Models\MenuItem;
use App\Models\Payment;
use App\Models\PaymentTest;
use App\Models\Ticket;
use App\Models\TicketTier;
use App\Models\User;
use App\Services\Payment\WinpayDriver;
use App\Services\Payment\WinpayVaChannels;
use Database\Seeders\GalaksiSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WinpayVirtualAccountTest extends TestCase
{
    use RefreshDatabase;

    private const TEST_PUBLIC_KEY = <<<'PEM'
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

    private const TEST_PRIVATE_KEY = <<<'PEM'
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

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(GalaksiSeeder::class);
    }

    public function test_registry_contains_all_16_official_winpay_snap_va_channels(): void
    {
        $expectedCodes = [
            'BRI', 'BNI', 'MANDIRI', 'BCA', 'BSI', 'PERMATA',
            'CIMB', 'MUAMALAT', 'DANAMON', 'MAYBANK', 'BTN',
            'JATIM', 'BJB', 'SINARMAS', 'BNC', 'MANDIRIPC',
        ];

        $this->assertCount(16, WinpayVaChannels::all());
        $this->assertSame($expectedCodes, WinpayVaChannels::codes());
        $this->assertSame('va_bri', WinpayVaChannels::methodStringForChannel('bri'));
        $this->assertSame('MANDIRIPC', WinpayVaChannels::extractChannelFromMethod('va_mandiripc'));
        $this->assertSame('Virtual Account BSI', WinpayVaChannels::formatMethodLabel('va_bsi'));
        $this->assertTrue(WinpayVaChannels::isVaMethod('va_bca'));
        $this->assertFalse(WinpayVaChannels::isVaMethod('qris'));
        $this->assertSame(4500, WinpayVaChannels::DEFAULT_FEE_AMOUNT);
    }

    public function test_only_super_admin_can_configure_payment_modes_and_va_channels(): void
    {
        $superAdmin = User::where('role', UserRole::SUPER_ADMIN)->firstOrFail();
        $committeeAdmin = User::where('role', UserRole::ADMIN)->firstOrFail();

        $payload = [
            'ticketing_mode' => 'va_only',
            'vvip_ticketing_mode' => 'both',
            'bazar_mode' => 'both',
            'enabled_va_channels' => ['BRI', 'BSI', 'DANAMON', 'MANDIRIPC'],
            'va_fee_amount' => 4500,
            'va_fee_charged_to_buyer' => true,
        ];

        $this->actingAs($committeeAdmin)
            ->post('/admin/env-settings/payment-channels', $payload)
            ->assertForbidden();

        $this->actingAs($superAdmin)
            ->post('/admin/env-settings/payment-channels', $payload)
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->actingAs($superAdmin)
            ->get('/admin?tab=integrations')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('paymentChannelSettings.ticketing_mode', 'va_only')
                ->where('paymentChannelSettings.vvip_ticketing_mode', 'both')
                ->where('paymentChannelSettings.bazar_mode', 'both')
                ->where('paymentChannelSettings.enabled_va_channels', ['BRI', 'BSI', 'DANAMON', 'MANDIRIPC'])
                ->where('paymentChannelSettings.va_fee_amount', 4500)
                ->where('paymentChannelSettings.va_fee_charged_to_buyer', true));
    }

    public function test_ticketing_and_bazar_enforce_independent_qris_va_policies_and_fee_rules(): void
    {
        $superAdmin = User::where('role', UserRole::SUPER_ADMIN)->firstOrFail();
        $buyerUser = User::factory()->create(['role' => UserRole::BUYER]);
        $vip2 = TicketTier::where('code', 'VIP2')->firstOrFail();
        $hub = Hub::where('is_active', true)->firstOrFail();
        $menuItem = MenuItem::where('is_available', true)->firstOrFail();

        // Configure Ticketing = va_only (BRI & BSI enabled, buyer pays Rp 4.000 VA fee), Bazar = qris_only
        $this->actingAs($superAdmin)
            ->post('/admin/env-settings/payment-channels', [
                'ticketing_mode' => 'va_only',
                'bazar_mode' => 'qris_only',
                'enabled_va_channels' => ['BRI', 'BSI'],
                'va_fee_amount' => 4000,
                'va_fee_charged_to_buyer' => true,
            ])->assertRedirect();

        // Ticketing must reject QRIS when ticketing_mode is va_only
        $this->actingAs($buyerUser)->post('/tickets/public/checkout', [
            'quantities' => [$vip2->id => 1],
            'name' => 'Pembeli Uji',
            'phone' => '081234560001',
            'payment_method' => 'qris',
        ])->assertSessionHasErrors('payment_method');

        // Ticketing must reject disabled VA channel (e.g. BCA not enabled)
        $this->actingAs($buyerUser)->post('/tickets/public/checkout', [
            'quantities' => [$vip2->id => 1],
            'name' => 'Pembeli Uji',
            'phone' => '081234560001',
            'payment_method' => 'va',
            'payment_channel' => 'BCA',
        ])->assertSessionHasErrors('payment_channel');

        // Ticketing succeeds with enabled VA channel BSI
        $ticketResp = $this->actingAs($buyerUser)->post('/tickets/public/checkout', [
            'quantities' => [$vip2->id => 1],
            'name' => 'Pembeli VA BSI',
            'phone' => '081234560002',
            'email' => 'bsi@example.test',
            'payment_method' => 'va',
            'payment_channel' => 'BSI',
        ]);

        $ticketPayment = Payment::latest('id')->firstOrFail();
        $ticketResp->assertRedirect(route('payments.show', $ticketPayment->payment_code));
        $this->assertSame('va_bsi', $ticketPayment->method);
        $this->assertSame(4000, (int) $ticketPayment->qris_fee_amount);
        $this->assertSame($vip2->public_price + 4000, (int) $ticketPayment->amount);
        $this->assertNotEmpty($ticketPayment->raw_payload['va_number'] ?? '');

        $this->actingAs($buyerUser)
            ->get(route('payments.show', $ticketPayment->payment_code))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('payment.is_va', true)
                ->where('payment.va_channel', 'BSI')
                ->where('payment.va_number', $ticketPayment->raw_payload['va_number']));

        $this->actingAs($buyerUser)
            ->post("/payments/{$ticketPayment->payment_code}/simulate-paid")
            ->assertRedirect();

        $this->assertSame(PaymentStatus::PAID, $ticketPayment->fresh()->status);
        $this->assertSame(1, Ticket::where('status', TicketStatus::ACTIVE)->count());

        // Gate officer checks in the visitor ticket so Bazar ordering is unlocked
        Ticket::where('status', TicketStatus::ACTIVE)->update([
            'status' => TicketStatus::CHECKED_IN,
            'checked_in_at' => now(),
        ]);

        // Meanwhile Bazar F&B is qris_only -> rejects VA and succeeds on QRIS
        $this->actingAs($buyerUser)->post('/bazar/checkout', [
            'hub_id' => $hub->id,
            'name' => 'Pembeli Bazar',
            'phone' => '081234560003',
            'items' => [['menu_item_id' => $menuItem->id, 'qty' => 1]],
            'payment_method' => 'va',
            'payment_channel' => 'BRI',
        ])->assertSessionHasErrors('payment_method');

        // Now flip Bazar to va_only with DANAMON & committee absorbs VA fee
        $this->actingAs($superAdmin)
            ->post('/admin/env-settings/payment-channels', [
                'ticketing_mode' => 'both',
                'bazar_mode' => 'va_only',
                'enabled_va_channels' => ['BRI', 'BSI', 'DANAMON'],
                'va_fee_amount' => 4000,
                'va_fee_charged_to_buyer' => false,
            ])->assertRedirect();

        $bazarResp = $this->actingAs($buyerUser)->post('/bazar/checkout', [
            'hub_id' => $hub->id,
            'name' => 'Pembeli Bazar VA',
            'phone' => '081234560004',
            'items' => [['menu_item_id' => $menuItem->id, 'qty' => 2]],
            'payment_method' => 'va',
            'payment_channel' => 'DANAMON',
        ]);

        $bazarPayment = Payment::latest('id')->firstOrFail();
        $bazarResp->assertRedirect(route('payments.show', $bazarPayment->payment_code));
        $this->assertSame('va_danamon', $bazarPayment->method);
        $this->assertSame(0, (int) $bazarPayment->qris_fee_amount);
        $runnerFee = max(0, (int) Event::where('is_active', true)->value('fb_runner_fee'));
        $this->assertSame((2 * $menuItem->price) + $runnerFee, (int) $bazarPayment->amount);

        $this->actingAs($buyerUser)
            ->post("/payments/{$bazarPayment->payment_code}/simulate-paid")
            ->assertRedirect();
        $this->assertSame(PaymentStatus::PAID, $bazarPayment->fresh()->status);
        $this->assertGreaterThan(0, FoodOrder::where('buyer_id', Buyer::where('phone', '081234560004')->value('id'))->count());
    }

    public function test_winpay_snap_va_create_webhook_query_and_delete(): void
    {
        $superAdmin = User::where('role', UserRole::SUPER_ADMIN)->firstOrFail();
        $buyerUser = User::factory()->create(['role' => UserRole::BUYER]);
        $vip2 = TicketTier::where('code', 'VIP2')->firstOrFail();

        $this->actingAs($superAdmin)
            ->post('/admin/env-settings/payment-channels', [
                'ticketing_mode' => 'both',
                'bazar_mode' => 'both',
                'enabled_va_channels' => ['BCA', 'MANDIRI'],
                'va_fee_amount' => 4000,
                'va_fee_charged_to_buyer' => true,
            ])->assertRedirect();

        config([
            'services.payment.driver' => 'winpay',
            'services.winpay.driver' => 'winpay',
            'services.winpay.env' => 'production',
            'services.winpay.base_url' => 'https://snap.winpay.id',
            'services.winpay.production_base_url' => 'https://snap.winpay.id',
            'services.winpay.partner_id' => 'partner-va-01',
            'services.winpay.production_partner_id' => 'partner-va-01',
            'services.winpay.channel_id' => 'WEB',
            'services.winpay.private_key' => self::TEST_PRIVATE_KEY,
            'services.winpay.production_private_key' => self::TEST_PRIVATE_KEY,
            'services.winpay.public_key' => self::TEST_PUBLIC_KEY,
            'services.winpay.production_public_key' => self::TEST_PUBLIC_KEY,
        ]);

        Http::fake([
            'https://snap.winpay.id/v1.0/transfer-va/create-va' => Http::response([
                'responseCode' => '2002700',
                'responseMessage' => 'Successful',
                'virtualAccountData' => [
                    'partnerServiceId' => '   99988',
                    'customerNo' => '00001234',
                    'virtualAccountNo' => '9998800001234',
                    'virtualAccountName' => 'GALAKSI VA BCA',
                    'trxId' => 'WINPAY-VA-TRX-01',
                    'totalAmount' => [
                        'value' => number_format($vip2->public_price + 4000, 2, '.', ''),
                        'currency' => 'IDR',
                    ],
                    'additionalInfo' => [
                        'contractId' => 'va-contract-001',
                        'channel' => 'BCA',
                    ],
                ],
            ], 200),
            'https://snap.winpay.id/v1.0/transfer-va/status' => Http::response([
                'responseCode' => '2002600',
                'responseMessage' => 'Success',
                'virtualAccountData' => [
                    'paymentFlagStatus' => '00',
                    'virtualAccountNo' => '9998800001234',
                ],
            ], 200),
            'https://snap.winpay.id/v1.0/transfer-va/delete-va' => Http::response([
                'responseCode' => '2003100',
                'responseMessage' => 'Successful',
            ], 200),
        ]);

        $this->actingAs($buyerUser)->post('/tickets/public/checkout', [
            'quantities' => [$vip2->id => 1],
            'name' => 'Pembeli Winpay VA',
            'phone' => '081234560009',
            'payment_method' => 'va',
            'payment_channel' => 'BCA',
        ])->assertRedirect();

        $payment = Payment::latest('id')->firstOrFail();
        $this->assertSame('winpay', $payment->gateway);
        $this->assertSame('va_bca', $payment->method);
        $this->assertSame('va-contract-001', $payment->external_id);
        $this->assertSame('9998800001234', $payment->raw_payload['va_number'] ?? null);

        Http::assertSent(fn ($request) => $request->url() === 'https://snap.winpay.id/v1.0/transfer-va/create-va'
            && $request['trxId'] === $payment->payment_code
            && ($request['additionalInfo']['channel'] ?? null) === 'BCA'
            && ($request['virtualAccountTrxType'] ?? null) === 'c');

        // Test SNAP VA Status Query & Delete VA
        $driver = app(WinpayDriver::class);
        $statusResult = $driver->queryVaStatus($payment);
        $this->assertTrue($statusResult['is_paid']);
        $this->assertSame('00', $statusResult['latest_status']);

        $cancelResult = $driver->cancelVa($payment);
        $this->assertTrue($cancelResult['success']);

        Http::assertSent(fn ($request) => $request->url() === 'https://snap.winpay.id/v1.0/transfer-va/status');
        Http::assertSent(fn ($request) => $request->url() === 'https://snap.winpay.id/v1.0/transfer-va/delete-va'
            && $request->method() === 'DELETE');

        // Test SNAP VA Payment Callback (/v1.0/transfer-va/payment) with valid RSA signature settles ticket
        $timestamp = now('Asia/Jakarta')->format('Y-m-d\TH:i:sP');
        $callbackPayload = [
            'trxId' => $payment->payment_code,
            'virtualAccountNo' => '9998800001234',
            'virtualAccountName' => 'GALAKSI VA BCA',
            'paidAmount' => [
                'value' => number_format($payment->amount, 2, '.', ''),
                'currency' => 'IDR',
            ],
            'paymentRequestId' => 'PAYREQ-001',
            'additionalInfo' => [
                'contractId' => 'va-contract-001',
                'channel' => 'BCA',
            ],
        ];
        $bodyJson = json_encode($callbackPayload, JSON_UNESCAPED_SLASHES);
        $hashedBody = strtolower(hash('sha256', (string) $bodyJson));
        $stringToSign = "POST:/v1.0/transfer-va/payment:{$hashedBody}:{$timestamp}";
        openssl_sign($stringToSign, $rawSig, openssl_pkey_get_private(self::TEST_PRIVATE_KEY), OPENSSL_ALGO_SHA256);

        $callbackResp = $this->withHeaders([
            'X-TIMESTAMP' => $timestamp,
            'X-SIGNATURE' => base64_encode($rawSig),
        ])->postJson('/v1.0/transfer-va/payment', $callbackPayload);

        $callbackResp->assertOk()->assertJsonPath('responseCode', '2002500');
        $this->assertSame(PaymentStatus::PAID, $payment->fresh()->status);
        $this->assertSame(1, Ticket::where('status', TicketStatus::ACTIVE)->count());
    }

    public function test_admin_payment_test_supports_virtual_account_creation(): void
    {
        $superAdmin = User::where('role', UserRole::SUPER_ADMIN)->firstOrFail();

        $this->actingAs($superAdmin)->post('/admin/payment-tests', [
            'amount' => 15000,
            'tester_name' => 'Super Admin VA',
            'notes' => 'Uji VA Mandiri',
            'expiry_minutes' => 15,
            'payment_method' => 'va',
            'payment_channel' => 'MANDIRI',
        ])->assertRedirect()->assertSessionHas('success');

        $test = PaymentTest::with('payment')->latest('id')->firstOrFail();
        $this->assertSame('va_mandiri', $test->payment?->method);
        $this->assertNotEmpty($test->raw_payload['va_number'] ?? '');

        $this->actingAs($superAdmin)
            ->get('/admin?tab=payment-tests')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('paymentTests.0.is_va', true)
                ->where('paymentTests.0.va_channel', 'MANDIRI')
                ->where('paymentTests.0.va_number', $test->raw_payload['va_number']));
    }

    public function test_vvip_ticketing_mode_is_independent_from_regular_ticketing_mode(): void
    {
        $superAdmin = User::where('role', UserRole::SUPER_ADMIN)->firstOrFail();
        $family = Family::where('kk_number', '3573011205120001')->firstOrFail();
        $vip1 = TicketTier::where('code', 'VIP1')->firstOrFail();

        // 1. Regular tickets (Festival/VIP1/VIP2) = va_only, while VVIP = qris_only
        $this->actingAs($superAdmin)
            ->post('/admin/env-settings/payment-channels', [
                'ticketing_mode' => 'va_only',
                'vvip_ticketing_mode' => 'qris_only',
                'bazar_mode' => 'qris_only',
                'enabled_va_channels' => ['BRI', 'BSI'],
                'va_fee_amount' => 4500,
                'va_fee_charged_to_buyer' => true,
            ])->assertRedirect();

        $this->post('/parent/login', [
            'kk_number' => $family->kk_number,
            'access_code' => $family->access_code,
        ])->assertRedirect();

        // VVIP rejects VA when vvip_ticketing_mode = qris_only
        $this->post('/parent/vvip/hold', [
            'donation_amount' => 1100000,
            'payment_method' => 'va',
            'payment_channel' => 'BRI',
        ])->assertSessionHasErrors('payment_method');

        // VVIP succeeds with QRIS
        $this->post('/parent/vvip/hold', [
            'donation_amount' => 1100000,
            'payment_method' => 'qris',
        ])->assertRedirect();

        $vvipQrisPayment = Payment::latest('id')->firstOrFail();
        $this->assertSame('qris', $vvipQrisPayment->method);
        $this->post("/payments/{$vvipQrisPayment->payment_code}/simulate-paid")->assertRedirect();

        // 2. Flip: Regular tickets = qris_only, VVIP = va_only with default Rp 4.500 VA fee
        $this->actingAs($superAdmin)
            ->post('/admin/env-settings/payment-channels', [
                'ticketing_mode' => 'qris_only',
                'vvip_ticketing_mode' => 'va_only',
                'bazar_mode' => 'qris_only',
                'enabled_va_channels' => ['BRI', 'BSI'],
                'va_fee_amount' => 4500,
                'va_fee_charged_to_buyer' => true,
            ])->assertRedirect();

        $buyerUser = User::factory()->create(['role' => UserRole::BUYER]);
        $this->actingAs($buyerUser)->post('/tickets/public/checkout', [
            'quantities' => [$vip1->id => 1],
            'name' => 'Pembeli VIP1 Reguler',
            'phone' => '081234560077',
            'payment_method' => 'va',
            'payment_channel' => 'BRI',
        ])->assertSessionHasErrors('payment_method');

        $this->post('/parent/vvip/hold', [
            'donation_amount' => 1200000,
            'payment_method' => 'qris',
        ])->assertSessionHasErrors('payment_method');

        $this->post('/parent/vvip/hold', [
            'donation_amount' => 1200000,
            'payment_method' => 'va',
            'payment_channel' => 'BRI',
        ])->assertRedirect();

        $vvipVaPayment = Payment::latest('id')->firstOrFail();
        $this->assertSame('va_bri', $vvipVaPayment->method);
        $this->assertSame(4500, (int) $vvipVaPayment->qris_fee_amount);
        $this->assertSame(1204500, (int) $vvipVaPayment->amount);
    }
}
