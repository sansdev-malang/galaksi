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

    public function createCharge(Payment $payment, array $meta = []): array
    {
        $vaChannel = WinpayVaChannels::extractChannelFromMethod($payment->method);
        if ($vaChannel !== null) {
            return $this->createVaCharge($payment, $vaChannel, $meta);
        }

        return $this->createQrisCharge($payment, $meta);
    }

    public function createVaCharge(Payment $payment, string $channel, array $meta = []): array
    {
        $normalizedChannel = WinpayVaChannels::normalizeCode($channel) ?? 'BRI';
        $externalId = 'SIMVA-'.$normalizedChannel.'-'.$payment->payment_code;
        $digits = preg_replace('/\D+/', '', (string) abs(crc32($payment->payment_code.$normalizedChannel)));
        $vaPrefix = match ($normalizedChannel) {
            'BRI' => '88810',
            'BNI' => '88820',
            'MANDIRI', 'MANDIRIPC' => '88830',
            'BCA' => '88840',
            'BSI' => '88850',
            'PERMATA' => '88860',
            default => '88890',
        };
        $vaNumber = $vaPrefix.str_pad(substr($digits, 0, 10), 10, '0');
        $vaName = trim((string) ($meta['customer_name'] ?? 'Pengunjung GALAKSI')) ?: 'Pengunjung GALAKSI';

        return [
            'external_id' => $externalId,
            'qr_string' => null,
            'payment_url' => route('payments.show', $payment->payment_code),
            'raw_payload' => [
                'mode' => 'local_simulator',
                'va_channel' => $normalizedChannel,
                'va_number' => $vaNumber,
                'raw_va_number' => $vaNumber,
                'va_name' => substr($vaName, 0, 24),
                'contract_id' => $externalId,
                'meta' => $meta,
            ],
        ];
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
