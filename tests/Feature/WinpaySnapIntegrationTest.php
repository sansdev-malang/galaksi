<?php

namespace Tests\Feature;

use App\Enums\PaymentStatus;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Models\Payment;
use App\Models\PaymentTest;
use App\Models\Ticket;
use App\Models\TicketOrder;
use App\Models\TicketTier;
use App\Models\User;
use App\Services\Payment\WinpayDriver;
use Database\Seeders\GalaksiSeeder;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WinpaySnapIntegrationTest extends TestCase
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

    public function test_winpay_snap_qr_generate_query_and_callback_validation(): void
    {
        $admin = User::where('role', UserRole::SUPER_ADMIN)->firstOrFail();

        $this->actingAs($admin)
            ->post('/admin/env-settings', [
                'app_name' => 'GALAKSI 2027',
                'app_url' => 'https://galaksi.saans.sch.id',
                'app_locale' => 'id',
                'app_debug' => false,
                'payment_driver' => 'winpay',
                'winpay_env' => 'sandbox',
                'winpay_base_url' => 'https://sandbox-snap.winpay.id',
                'winpay_partner_id' => 'partner-client-001',
                'winpay_channel_id' => 'WEB',
                'winpay_terminal_id' => 'TERM01',
                'winpay_private_key' => self::TEST_PRIVATE_KEY,
                'winpay_public_key' => self::TEST_PUBLIC_KEY,
                'whatsapp_driver' => 'log',
                'broadcast_connection' => 'log',
                'sync_env_file' => false,
            ])
            ->assertRedirect();

        Http::fake([
            'https://sandbox-snap.winpay.id/v1.0/qr/qr-mpm-generate' => Http::response([
                'responseCode' => '2004700',
                'responseMessage' => 'Success',
                'partnerReferenceNo' => 'PAY-TEST',
                'qrContent' => null,
                'qrUrl' => 'https://sandbox-payment.winpay.id/scqr/get_image_qr?payid=demo123',
                'terminalId' => 'TERM01',
                'additionalInfo' => [
                    'contractId' => 'qr-contract-abc123',
                    'expiredAt' => now('Asia/Jakarta')->addMinutes(15)->toIso8601String(),
                    'isStatic' => false,
                ],
            ], 200),
        ]);

        $vip2 = TicketTier::where('code', 'VIP2')->firstOrFail();

        $this->post('/tickets/public/checkout', [
            'quantities' => [$vip2->id => 1],
            'name' => 'Tester Winpay',
            'phone' => '081233334444',
        ])->assertRedirect();

        $payment = Payment::latest('id')->firstOrFail();
        $this->assertSame('winpay', $payment->gateway);
        $this->assertSame('qr-contract-abc123', $payment->external_id);
        $this->assertNull($payment->qr_string);
        $this->assertSame('https://sandbox-payment.winpay.id/scqr/get_image_qr?payid=demo123', $payment->payment_url);

        Http::assertSent(function ($request) {
            $body = $request->body();
            $ts = $request->header('X-TIMESTAMP')[0] ?? '';
            $sig = $request->header('X-SIGNATURE')[0] ?? '';
            $hashed = strtolower(hash('sha256', $body));
            $stringToSign = "POST:/v1.0/qr/qr-mpm-generate:{$hashed}:{$ts}";
            $verified = openssl_verify($stringToSign, base64_decode($sig), self::TEST_PUBLIC_KEY, OPENSSL_ALGO_SHA256);

            return $request->url() === 'https://sandbox-snap.winpay.id/v1.0/qr/qr-mpm-generate'
                && ($request->header('X-PARTNER-ID')[0] ?? null) === 'partner-client-001'
                && ($request->header('CHANNEL-ID')[0] ?? null) === 'WEB'
                && ! empty($request->header('X-EXTERNAL-ID')[0] ?? null)
                && $verified === 1;
        });

        // Tampered callback signature must return HTTP 401 with 4015200
        $callbackPayload = [
            'originalReferenceNo' => 'qr-contract-abc123',
            'originalPartnerReferenceNo' => $payment->payment_code,
            'latestTransactionStatus' => '00',
            'amount' => ['value' => '100000.00', 'currency' => 'IDR'],
            'additionalInfo' => ['channel' => 'QRIS', 'contractId' => 'qr-contract-abc123'],
        ];
        $ts = now('Asia/Jakarta')->toIso8601String();

        $this->postJson('/webhooks/winpay', $callbackPayload, [
            'X-TIMESTAMP' => $ts,
            'X-SIGNATURE' => base64_encode('invalid-sig'),
        ])->assertStatus(401)->assertJsonPath('responseCode', '4015200');

        // Valid RSA-SHA256 WINPAY callback to /v1.0/qr/qr-mpm-notify marks payment paid and returns 2005200
        $rawJson = json_encode($callbackPayload, JSON_UNESCAPED_SLASHES);
        $hashed = strtolower(hash('sha256', (string) $rawJson));
        $stringToSign = "POST:/v1.0/qr/qr-mpm-notify:{$hashed}:{$ts}";
        openssl_sign($stringToSign, $binarySig, self::TEST_PRIVATE_KEY, OPENSSL_ALGO_SHA256);

        $this->call(
            'POST',
            '/v1.0/qr/qr-mpm-notify',
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_TIMESTAMP' => $ts,
                'HTTP_X_SIGNATURE' => base64_encode($binarySig),
            ],
            (string) $rawJson
        )->assertOk()->assertJson([
            'responseCode' => '2005200',
            'responseMessage' => 'success',
        ]);

        $payment->refresh();
        $this->assertSame(PaymentStatus::PAID, $payment->status);
        $this->assertSame(1, Ticket::where('status', TicketStatus::ACTIVE)->count());
    }

    public function test_winpay_status_query_endpoint_verifies_and_marks_paid(): void
    {
        config([
            'services.winpay.driver' => 'winpay',
            'services.winpay.env' => 'production',
            'services.winpay.base_url' => 'https://snap.winpay.id',
            'services.winpay.partner_id' => 'prod-partner',
            'services.winpay.channel_id' => 'WEB',
            'services.winpay.private_key' => self::TEST_PRIVATE_KEY,
        ]);

        Http::fake([
            'https://snap.winpay.id/v1.0/qr/qr-mpm-generate' => Http::response([
                'responseCode' => '2004700',
                'responseMessage' => 'Success',
                'qrContent' => '00020101021226580014ID.WINPAY.DEMO',
                'qrUrl' => null,
                'additionalInfo' => ['contractId' => 'prod-contract-999', 'isStatic' => false],
            ], 200),
            'https://snap.winpay.id/v1.0/qr/qr-mpm-query' => Http::response([
                'responseCode' => '2005100',
                'responseMessage' => 'Success',
                'latestTransactionStatus' => '00',
                'transactionStatusDesc' => 'Success',
            ], 200),
        ]);

        $buyerUser = User::where('email', 'pengunjung@galaksi.test')->firstOrFail();
        $vip2 = TicketTier::where('code', 'VIP2')->firstOrFail();
        $this->actingAs($buyerUser)->post('/tickets/public/checkout', [
            'quantities' => [$vip2->id => 1],
            'name' => 'Tester Prod Query',
            'phone' => '081266667777',
        ])->assertRedirect();

        $payment = Payment::latest('id')->firstOrFail();
        $this->assertSame('00020101021226580014ID.WINPAY.DEMO', $payment->qr_string);

        $this->post("/payments/{$payment->payment_code}/check-status")->assertRedirect();

        $this->assertSame(PaymentStatus::PAID, $payment->fresh()->status);
    }

    public function test_winpay_isolated_sandbox_production_profiles_self_test_and_subpath_notify(): void
    {
        $admin = User::where('role', UserRole::SUPER_ADMIN)->firstOrFail();

        // Save isolated Sandbox + Production credentials in a single partial payment save (no app/wa fields)
        $rawPrivateBase64 = preg_replace('/-----.*?-----|\s+/', '', self::TEST_PRIVATE_KEY);

        $this->actingAs($admin)
            ->post('/admin/env-settings', [
                'payment_driver' => 'winpay',
                'winpay_env' => 'production',
                'winpay_channel_id' => 'WEB',
                'winpay_sandbox_base_url' => 'https://sandbox-snap.winpay.id',
                'winpay_sandbox_merchant_id' => 'M-SBX-01',
                'winpay_sandbox_partner_id' => 'partner-sbx-01',
                'winpay_production_base_url' => 'https://snap.winpay.id',
                'winpay_production_merchant_id' => 'M-PROD-99',
                'winpay_production_partner_id' => 'partner-prod-99',
                'winpay_production_private_key' => $rawPrivateBase64,
                'winpay_production_public_key' => self::TEST_PUBLIC_KEY,
                'qris_fee_percent' => 0.7,
                'sync_env_file' => false,
            ])
            ->assertRedirect();

        // Self-test RSA signature endpoint succeeds cleanly
        $this->actingAs($admin)
            ->post('/admin/env-settings/test-winpay')
            ->assertRedirect()
            ->assertSessionHas('success');

        Http::fake([
            'https://snap.winpay.id/v1.0/qr/qr-mpm-generate' => Http::response([
                'responseCode' => '2004700',
                'responseMessage' => 'Success',
                'qrContent' => '00020101021226580014ID.WINPAY.PROD',
                'additionalInfo' => ['contractId' => 'prod-isolated-01', 'isStatic' => false],
            ], 200),
        ]);

        $buyerUser = User::where('email', 'pengunjung@galaksi.test')->firstOrFail();
        $vip2 = TicketTier::where('code', 'VIP2')->firstOrFail();
        $this->actingAs($buyerUser)->post('/tickets/public/checkout', [
            'quantities' => [$vip2->id => 1],
            'name' => 'Pembeli Production Mode',
            'phone' => '081277778888',
        ])->assertRedirect();

        Http::assertSent(fn ($req) => $req->url() === 'https://snap.winpay.id/v1.0/qr/qr-mpm-generate'
            && ($req->header('X-PARTNER-ID')[0] ?? null) === 'partner-prod-99');

        $payment = Payment::latest('id')->firstOrFail();
        $payload = [
            'originalReferenceNo' => 'prod-isolated-01',
            'originalPartnerReferenceNo' => $payment->payment_code,
            'latestTransactionStatus' => '00',
        ];
        $rawJson = (string) json_encode($payload, JSON_UNESCAPED_SLASHES);
        $ts = now('Asia/Jakarta')->format('Y-m-d\TH:i:sP');
        $hashed = strtolower(hash('sha256', $rawJson));
        // Sign against /v1.0/qr/qr-mpm-notify while hitting /webhooks/winpay/v1.0/qr/qr-mpm-notify
        openssl_sign("POST:/v1.0/qr/qr-mpm-notify:{$hashed}:{$ts}", $binarySig, self::TEST_PRIVATE_KEY, OPENSSL_ALGO_SHA256);

        $this->call(
            'POST',
            '/webhooks/winpay/v1.0/qr/qr-mpm-notify',
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_TIMESTAMP' => $ts,
                'HTTP_X_SIGNATURE' => base64_encode($binarySig),
            ],
            $rawJson
        )->assertOk()->assertJsonPath('responseCode', '2005200');

        $this->assertSame(PaymentStatus::PAID, $payment->fresh()->status);
    }

    public function test_admin_payment_mode_switch_guards_credentials_and_switches_modes_cleanly(): void
    {
        $admin = User::where('role', UserRole::SUPER_ADMIN)->firstOrFail();

        config([
            'services.winpay.driver' => 'manual_sim',
            'services.winpay.env' => 'sandbox',
            'services.winpay.partner_id' => '',
            'services.winpay.private_key' => '',
            'services.winpay.private_key_path' => '',
            'services.winpay.public_key' => '',
            'services.winpay.sandbox_partner_id' => '',
            'services.winpay.sandbox_private_key' => '',
            'services.winpay.production_partner_id' => '',
            'services.winpay.production_private_key' => '',
            'services.winpay.production_public_key' => '',
        ]);

        // Guard: switching to Sandbox or Production without credentials fails clearly
        $this->actingAs($admin)
            ->post('/admin/env-settings/payment-mode', ['mode' => 'winpay_sandbox', 'sync_env_file' => false])
            ->assertSessionHasErrors('payment_mode');

        $this->actingAs($admin)
            ->post('/admin/env-settings/payment-mode', ['mode' => 'winpay_production', 'sync_env_file' => false])
            ->assertSessionHasErrors('payment_mode');

        // Save isolated Sandbox + Production credentials while keeping manual_sim initially
        $this->actingAs($admin)
            ->post('/admin/env-settings', [
                'payment_driver' => 'manual_sim',
                'winpay_sandbox_base_url' => 'https://sandbox-snap.winpay.id',
                'winpay_sandbox_merchant_id' => 'M-SBX-SW',
                'winpay_sandbox_partner_id' => 'partner-sbx-sw',
                'winpay_sandbox_private_key' => self::TEST_PRIVATE_KEY,
                'winpay_production_base_url' => 'https://snap.winpay.id',
                'winpay_production_merchant_id' => 'M-PRD-SW',
                'winpay_production_partner_id' => 'partner-prd-sw',
                'winpay_production_private_key' => self::TEST_PRIVATE_KEY,
                'winpay_production_public_key' => self::TEST_PUBLIC_KEY,
                'sync_env_file' => false,
            ])
            ->assertRedirect();

        $this->actingAs($admin)
            ->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('integrations.active_mode', 'manual_sim')
                ->where('integrations.sandbox_ready', true)
                ->where('integrations.production_ready', true)
            );

        // 1-click switch to WINPAY Sandbox
        $this->actingAs($admin)
            ->post('/admin/env-settings/payment-mode', ['mode' => 'winpay_sandbox', 'sync_env_file' => false])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame('winpay', config('services.winpay.driver'));
        $this->assertFalse(app(WinpayDriver::class)->isProduction());
        $this->assertSame('partner-sbx-sw', app(WinpayDriver::class)->resolvePartnerId());

        // 1-click switch to WINPAY Production
        $this->actingAs($admin)
            ->post('/admin/env-settings/payment-mode', ['mode' => 'winpay_production', 'sync_env_file' => false])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame('winpay', config('services.winpay.driver'));
        $this->assertTrue(app(WinpayDriver::class)->isProduction());
        $this->assertSame('partner-prd-sw', app(WinpayDriver::class)->resolvePartnerId());

        // 1-click switch back to Simulasi Lokal preserves Sandbox & Production keys
        $this->actingAs($admin)
            ->post('/admin/env-settings/payment-mode', ['mode' => 'manual_sim', 'sync_env_file' => false])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame('manual_sim', config('services.winpay.driver'));
        $this->actingAs($admin)
            ->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('integrations.active_mode', 'manual_sim')
                ->where('integrations.sandbox_ready', true)
                ->where('integrations.production_ready', true)
            );
    }

    public function test_isolated_payment_test_lab_reimburse_and_reset_simulation_transactions(): void
    {
        $admin = User::where('role', UserRole::SUPER_ADMIN)->firstOrFail();

        config([
            'services.winpay.driver' => 'winpay',
            'services.winpay.env' => 'production',
            'services.winpay.production_base_url' => 'https://snap.winpay.id',
            'services.winpay.production_partner_id' => 'partner-prod-test',
            'services.winpay.production_private_key' => self::TEST_PRIVATE_KEY,
            'services.winpay.production_public_key' => self::TEST_PUBLIC_KEY,
        ]);

        Http::fake([
            'https://snap.winpay.id/v1.0/qr/qr-mpm-generate' => Http::response([
                'responseCode' => '2004700',
                'responseMessage' => 'Successful',
                'referenceNo' => 'WP-TST-001',
                'qrContent' => '00020101021226680016ID.CO.WINPAY.TEST520454995802ID5910GALAKSI6304ABCD',
                'qrUrl' => 'https://snap.winpay.id/qr/wp-tst-001',
                'additionalInfo' => ['contractId' => 'contract-tst-001'],
            ], 200),
            'https://snap.winpay.id/v1.0/qr/qr-mpm-query' => Http::response([
                'responseCode' => '2005100',
                'responseMessage' => 'Successful',
                'latestTransactionStatus' => '00',
            ], 200),
        ]);

        // 1. Create an isolated Rp 1.000 test charge in Production mode
        $this->actingAs($admin)
            ->post('/admin/payment-tests', [
                'amount' => 1000,
                'tester_name' => 'Ustadz Ihwan',
                'notes' => 'Uji Production Rp 1.000',
            ])
            ->assertRedirect('/admin?tab=payment-tests');

        $test = PaymentTest::latest('id')->firstOrFail();
        $this->assertSame(1000, $test->amount);
        $this->assertSame('pending', $test->status);
        $this->assertSame('contract-tst-001', $test->external_id);

        // Real ticket orders & tickets stay untouched (0 created)
        $this->assertSame(0, TicketOrder::count());
        $this->assertSame(0, Ticket::count());

        // 2. Verify status via WINPAY query endpoint marks PaymentTest paid without touching tickets or revenue
        $this->actingAs($admin)
            ->post("/admin/payment-tests/{$test->id}/check-status")
            ->assertRedirect();

        $test->refresh();
        $this->assertSame('paid', $test->status);
        $this->assertNotNull($test->paid_at);
        $this->assertNull($test->reimbursed_at);

        // Admin summary shows unreimbursed_total = 1000 while real stats remain 0
        $this->actingAs($admin)
            ->get('/admin?tab=payment-tests')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('paymentTestSummary.paid_total', 1000)
                ->where('paymentTestSummary.unreimbursed_total', 1000)
                ->where('paymentTestSummary.reimbursed_total', 0)
                ->where('stats.ticket_revenue', 0)
                ->where('stats.tickets_sold', 0)
            );

        // 3. Toggle Reimburse -> moves Rp 1.000 into reimbursed_total
        $this->actingAs($admin)
            ->post("/admin/payment-tests/{$test->id}/reimburse", [
                'reimbursed_note' => 'Transfer BCA Bendahara',
            ])
            ->assertRedirect();

        $this->assertNotNull($test->fresh()->reimbursed_at);
        $this->actingAs($admin)
            ->get('/admin?tab=payment-tests')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('paymentTestSummary.unreimbursed_total', 0)
                ->where('paymentTestSummary.reimbursed_total', 1000)
            );

        // 4. Create a real simulation ticket order then reset simulation transactions -> real order wiped, PaymentTest preserved!
        config(['services.winpay.driver' => 'manual_sim']);
        $festival = TicketTier::where('code', 'FESTIVAL')->firstOrFail();
        $buyerUser = User::factory()->create(['role' => UserRole::BUYER]);
        $this->actingAs($buyerUser)->post('/tickets/public/checkout', [
            'quantities' => [$festival->id => 1],
            'name' => 'Simulasi User',
            'phone' => '081234567890',
        ])->assertRedirect();

        $this->assertSame(1, TicketOrder::count());

        $this->actingAs($admin)
            ->post('/admin/reset-simulation-transactions', ['confirm_text' => 'RESET'])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame(0, TicketOrder::count());
        $this->assertSame(0, Ticket::count());
        $this->assertSame(0, (int) $festival->fresh()->sold_count);
        // PaymentTest & its Payment record remain intact for reimburse audit
        $this->assertDatabaseHas('payment_tests', ['id' => $test->id, 'test_code' => $test->test_code]);
    }

    public function test_winpay_query_07_returns_descriptive_status_and_saves_last_query(): void
    {
        $admin = User::where('role', UserRole::SUPER_ADMIN)->firstOrFail();

        config([
            'services.winpay.driver' => 'winpay',
            'services.winpay.env' => 'production',
            'services.winpay.production_base_url' => 'https://snap.winpay.id',
            'services.winpay.production_partner_id' => 'partner-prod-test',
            'services.winpay.production_private_key' => self::TEST_PRIVATE_KEY,
            'services.winpay.production_public_key' => self::TEST_PUBLIC_KEY,
        ]);

        Http::fake([
            'https://snap.winpay.id/v1.0/qr/qr-mpm-generate' => Http::response([
                'responseCode' => '2004700',
                'responseMessage' => 'Successful',
                'qrUrl' => 'https://snap.winpay.id/qr/wp-tst-002',
                'additionalInfo' => ['contractId' => 'contract-tst-002'],
            ], 200),
            'https://snap.winpay.id/v1.0/qr/qr-mpm-query' => Http::response([
                'responseCode' => '2005100',
                'responseMessage' => 'Successful',
                'latestTransactionStatus' => '07',
                'transactionStatusDesc' => 'Not found',
            ], 200),
        ]);

        $this->actingAs($admin)
            ->post('/admin/payment-tests', [
                'amount' => 1000,
                'tester_name' => 'Tester 07',
            ])
            ->assertRedirect('/admin?tab=payment-tests');

        $test07 = PaymentTest::latest('id')->firstOrFail();
        $this->actingAs($admin)
            ->post("/admin/payment-tests/{$test07->id}/check-status")
            ->assertRedirect()
            ->assertSessionHas('success', fn ($msg) => str_contains($msg, '07 — Belum Dibayar / Tidak Ditemukan atau Kedaluwarsa'));

        $this->assertSame('pending', $test07->fresh()->status);
        $this->assertSame('07', data_get($test07->fresh()->raw_payload, 'last_query.latestTransactionStatus'));
    }

    public function test_winpay_cancel_and_delete_pending_sends_qr_mpm_cancel_and_query_02_marks_expired(): void
    {
        $admin = User::where('role', UserRole::SUPER_ADMIN)->firstOrFail();

        config([
            'services.winpay.driver' => 'winpay',
            'services.winpay.env' => 'production',
            'services.winpay.production_base_url' => 'https://snap.winpay.id',
            'services.winpay.production_partner_id' => 'partner-prod-test',
            'services.winpay.production_private_key' => self::TEST_PRIVATE_KEY,
            'services.winpay.production_public_key' => self::TEST_PUBLIC_KEY,
        ]);

        Http::fake([
            'https://snap.winpay.id/v1.0/qr/qr-mpm-generate' => Http::sequence()
                ->push([
                    'responseCode' => '2004700',
                    'responseMessage' => 'Successful',
                    'qrContent' => '00020101021226620014ID.CO.WINPAY.WWW01189360099999999999990209GALAKSI01',
                    'qrUrl' => 'https://snap.winpay.id/qr/wp-tst-cancel-1',
                    'additionalInfo' => ['contractId' => 'contract-tst-cancel-1'],
                ], 200)
                ->push([
                    'responseCode' => '2004700',
                    'responseMessage' => 'Successful',
                    'qrContent' => '00020101021226620014ID.CO.WINPAY.WWW01189360099999999999990209GALAKSI02',
                    'qrUrl' => 'https://snap.winpay.id/qr/wp-tst-cancel-2',
                    'additionalInfo' => ['contractId' => 'contract-tst-cancel-2'],
                ], 200)
                ->push([
                    'responseCode' => '2004700',
                    'responseMessage' => 'Successful',
                    'qrContent' => '00020101021226620014ID.CO.WINPAY.WWW01189360099999999999990209GALAKSI03',
                    'qrUrl' => 'https://snap.winpay.id/qr/wp-tst-cancel-3',
                    'additionalInfo' => ['contractId' => 'contract-tst-cancel-3'],
                ], 200),
            'https://snap.winpay.id/v1.0/qr/qr-mpm-cancel' => Http::response([
                'responseCode' => '2007700',
                'responseMessage' => 'Successful',
                'additionalInfo' => ['contractId' => 'contract-tst-cancel'],
            ], 200),
            'https://snap.winpay.id/v1.0/qr/qr-mpm-query' => Http::response([
                'responseCode' => '2005100',
                'responseMessage' => 'Successful',
                'latestTransactionStatus' => '02',
                'transactionStatusDesc' => 'Expired',
            ], 200),
        ]);

        // 1. Cancel action hits qr-mpm-cancel and sets status=cancelled
        $this->actingAs($admin)
            ->post('/admin/payment-tests', [
                'amount' => 1000,
                'tester_name' => 'Cancel Tester',
                'expiry_minutes' => 5,
            ])
            ->assertRedirect('/admin?tab=payment-tests');

        $testCancel = PaymentTest::latest('id')->firstOrFail();
        $this->actingAs($admin)
            ->post("/admin/payment-tests/{$testCancel->id}/cancel")
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame('cancelled', $testCancel->fresh()->status);
        $this->assertSame(PaymentStatus::CANCELLED, $testCancel->fresh()->payment->status);
        $this->assertSame('2007700', data_get($testCancel->fresh()->raw_payload, 'cancel.responseCode'));

        // 2. Delete pending WINPAY test sends qr-mpm-cancel before deleting local records
        $this->actingAs($admin)
            ->post('/admin/payment-tests', [
                'amount' => 1500,
                'tester_name' => 'Delete Pending Tester',
            ])
            ->assertRedirect('/admin?tab=payment-tests');

        $testDelete = PaymentTest::latest('id')->firstOrFail();
        $deleteCode = $testDelete->test_code;

        $this->actingAs($admin)
            ->post("/admin/payment-tests/{$testDelete->id}/delete")
            ->assertRedirect()
            ->assertSessionHas('success', fn ($msg) => str_contains($msg, 'request pembatalan QRIS terkirim ke WINPAY'));

        $this->assertDatabaseMissing('payment_tests', ['id' => $testDelete->id]);
        $this->assertDatabaseMissing('payments', ['payment_code' => $deleteCode]);

        Http::assertSent(fn ($request) => $request->url() === 'https://snap.winpay.id/v1.0/qr/qr-mpm-cancel'
            && $request['originalPartnerReferenceNo'] === $deleteCode
            && ! empty($request->header('X-SIGNATURE')[0] ?? ''));

        // 3. Query status 02 marks test & payment as expired
        $this->actingAs($admin)
            ->post('/admin/payment-tests', [
                'amount' => 2000,
                'tester_name' => 'Expired Tester',
            ])
            ->assertRedirect('/admin?tab=payment-tests');

        $testExpired = PaymentTest::latest('id')->firstOrFail();
        $this->actingAs($admin)
            ->post("/admin/payment-tests/{$testExpired->id}/check-status")
            ->assertRedirect()
            ->assertSessionHas('success', fn ($msg) => str_contains($msg, '02 — Kedaluwarsa / Ditutup (Expired)'));

        $this->assertSame('expired', $testExpired->fresh()->status);
        $this->assertSame(PaymentStatus::EXPIRED, $testExpired->fresh()->payment->status);
    }

    public function test_manual_sim_button_is_enabled_in_production_env_when_driver_is_manual_sim(): void
    {
        $this->seed(GalaksiSeeder::class);

        $buyerUser = User::where('email', 'pengunjung@galaksi.test')->firstOrFail();
        $festival = TicketTier::where('code', 'FESTIVAL')->firstOrFail();

        $originalEnv = app()->environment();
        $this->withoutMiddleware(ValidateCsrfToken::class);
        app()->detectEnvironment(fn () => 'production');

        try {
            config(['services.winpay.driver' => 'manual_sim']);

            $this->actingAs($buyerUser)
                ->post('/tickets/public/checkout', [
                    'quantities' => [$festival->id => 1],
                    'name' => 'Demo Production Simulasi',
                    'phone' => '081234567890',
                ])
                ->assertRedirect();

            $payment = Payment::latest('id')->firstOrFail();
            $this->assertSame('manual_sim', $payment->gateway);

            // Even in APP_ENV=production as non-admin buyer, canSimulate MUST be true because active driver is manual_sim
            $this->actingAs($buyerUser)
                ->get("/payments/{$payment->payment_code}")
                ->assertOk()
                ->assertInertia(fn ($page) => $page
                    ->where('canSimulate', true)
                );

            // Switching driver back to real winpay immediately hides & blocks buyer simulation even for legacy manual_sim rows
            config(['services.winpay.driver' => 'winpay']);

            $this->actingAs($buyerUser)
                ->get("/payments/{$payment->payment_code}")
                ->assertOk()
                ->assertInertia(fn ($page) => $page
                    ->where('canSimulate', false)
                );

            $this->actingAs($buyerUser)
                ->post("/payments/{$payment->payment_code}/simulate-paid")
                ->assertForbidden();

            // Switching back to manual_sim lets buyer finish demo simulation cleanly
            config(['services.winpay.driver' => 'manual_sim']);

            $this->actingAs($buyerUser)
                ->post("/payments/{$payment->payment_code}/simulate-paid")
                ->assertRedirect();

            $this->assertSame(PaymentStatus::PAID, $payment->fresh()->status);
        } finally {
            app()->detectEnvironment(fn () => $originalEnv);
        }
    }

    public function test_winpay_qr_url_image_can_be_downloaded_via_same_origin_proxy_and_blocks_non_winpay_hosts(): void
    {
        $admin = User::where('role', UserRole::SUPER_ADMIN->value)->firstOrFail();

        $this->actingAs($admin)
            ->post('/admin/env-settings', [
                'payment_driver' => 'winpay',
                'winpay_env' => 'production',
                'winpay_base_url' => 'https://snap.winpay.id',
                'winpay_partner_id' => 'partner-prod-001',
                'winpay_channel_id' => 'WEB',
                'winpay_private_key' => self::TEST_PRIVATE_KEY,
                'winpay_public_key' => self::TEST_PUBLIC_KEY,
            ])
            ->assertRedirect();

        $fakePng = "\x89PNG\r\n\x1a\nfake-png-bytes";

        Http::fake([
            'https://snap.winpay.id/v1.0/qr/qr-mpm-generate' => Http::response([
                'responseCode' => '2004700',
                'responseMessage' => 'Success',
                'qrContent' => null,
                'qrUrl' => 'https://payment.winpay.id/scqr/get_image_qr?payid=prod999',
                'additionalInfo' => ['contractId' => 'qr-prod-999'],
            ], 200),
            'https://payment.winpay.id/scqr/get_image_qr*' => Http::response($fakePng, 200, [
                'Content-Type' => 'image/png',
            ]),
        ]);

        $vip2 = TicketTier::where('code', 'VIP2')->firstOrFail();
        $this->post('/tickets/public/checkout', [
            'quantities' => [$vip2->id => 1],
            'name' => 'Pembeli Prod',
            'phone' => '081233339999',
        ])->assertRedirect();

        $payment = Payment::latest('id')->firstOrFail();
        $this->assertNull($payment->qr_string);
        $this->assertSame('https://payment.winpay.id/scqr/get_image_qr?payid=prod999', $payment->payment_url);

        $res = $this->get("/payments/{$payment->payment_code}/qr-image?download=1");
        $res->assertOk();
        $res->assertHeader('Content-Type', 'image/png');
        $this->assertStringContainsString("attachment; filename=\"qris-{$payment->payment_code}.png\"", (string) $res->headers->get('Content-Disposition'));
        $this->assertSame($fakePng, $res->getContent());

        // Non-winpay hosts must be rejected to prevent SSRF
        $payment->update(['payment_url' => 'https://evil.example.test/qr.png']);
        $this->get("/payments/{$payment->payment_code}/qr-image?download=1")->assertNotFound();
    }
}
