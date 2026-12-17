<?php

namespace App\Services\Payment;

use App\Models\Payment;
use Illuminate\Http\Request;

class LocalSimulatorDriver implements PaymentGatewayInterface
{
    public function gatewayName(): string
    {
        return 'manual_sim';
    }

    public function createQrisCharge(Payment $payment, array $meta = []): array
    {
        $externalId = 'SIM-' . $payment->payment_code;
        $qrString = sprintf(
            '00020101021226580014ID.GALAKSI.SIM0118936000000000000000215%s520459995303360540%d5802ID5912EVENT GALAKSI6006MALANG6304ABCD',
            substr($payment->payment_code, 0, 15),
            $payment->amount
        );

        return [
            'external_id' => $externalId,
            'qr_string' => $qrString,
            'payment_url' => route('payments.show', $payment->payment_code),
            'raw_payload' => [
                'mode' => 'local_simulator',
                'meta' => $meta,
            ],
        ];
    }

    public function parseWebhook(Request $request): array
    {
        return [
            'valid' => app()->environment('local', 'testing'),
            'payment_code' => $request->input('payment_code'),
            'external_id' => $request->input('external_id'),
            'is_paid' => (bool) $request->boolean('paid', true),
            'raw_payload' => $request->all(),
        ];
    }
}
