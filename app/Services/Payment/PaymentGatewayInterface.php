<?php

namespace App\Services\Payment;

use App\Models\Payment;
use Illuminate\Http\Request;

interface PaymentGatewayInterface
{
    public function gatewayName(): string;

    /**
     * Initialize QRIS payment and return gateway fields to store on Payment.
     *
     * @return array{external_id: ?string, qr_string: ?string, payment_url: ?string, raw_payload: array}
     */
    public function createQrisCharge(Payment $payment, array $meta = []): array;

    /**
     * Initialize payment according to $payment->method (`qris` or `va_*`).
     *
     * @return array{external_id: ?string, qr_string: ?string, payment_url: ?string, raw_payload: array}
     */
    public function createCharge(Payment $payment, array $meta = []): array;

    /**
     * Verify incoming webhook request and extract payment identifiers.
     *
     * @return array{valid: bool, payment_code: ?string, external_id: ?string, is_paid: bool, raw_payload: array}
     */
    public function parseWebhook(Request $request): array;
}
