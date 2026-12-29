<?php

namespace App\Services\Payment;

use App\Models\Payment;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class WinpayDriver implements PaymentGatewayInterface
{
    public const SANDBOX_BASE_URL = 'https://sandbox-snap.winpay.id';

    public const PRODUCTION_BASE_URL = 'https://snap.winpay.id';

    public const SANDBOX_PUBLIC_KEY = 'MIGeMA0GCSqGSIb3DQEBAQUAA4GMADCBiAKBgHGK10J1oBbCD75Wy8P5rL8zzCz9lpHZ7OIHVaO4vlX0tjpKD887ldaTLl4Vdhc6I88OHscV/ijQ7OQ07IpWLAoSm7VKpuiUDt9xUx9dCHAIrH6DDNOI95z2b6jxwh81ZTC+LCDsEb5b797dmxa7Kv8kABjoNt8JR33E9p3d7uzrAgMBAAE=';

    public function gatewayName(): string
    {
        return 'winpay';
    }

    public function isProduction(): bool
    {
        return strtolower((string) config('services.winpay.env', 'sandbox')) === 'production';
    }

    public function resolveBaseUrl(): string
    {
        $mode = $this->isProduction() ? 'production' : 'sandbox';
        $modeUrl = rtrim((string) config("services.winpay.{$mode}_base_url"), '/');
        if ($modeUrl !== '') {
            return $modeUrl;
        }

        $configured = rtrim((string) config('services.winpay.base_url'), '/');
        if ($configured !== '') {
            return $configured;
        }

        return $this->isProduction()
            ? self::PRODUCTION_BASE_URL
            : self::SANDBOX_BASE_URL;
    }

    public function resolvePartnerId(): string
    {
        $mode = $this->isProduction() ? 'production' : 'sandbox';
        $modeVal = trim((string) config("services.winpay.{$mode}_partner_id"));
        if ($modeVal !== '') {
            return $modeVal;
        }

        return trim((string) config('services.winpay.partner_id'));
    }

    public function resolveMerchantId(): string
    {
        $mode = $this->isProduction() ? 'production' : 'sandbox';
        $modeVal = trim((string) config("services.winpay.{$mode}_merchant_id"));
        if ($modeVal !== '') {
            return $modeVal;
        }

        return trim((string) config('services.winpay.merchant_id'));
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
        $baseUrl = $this->resolveBaseUrl();
        $partnerId = $this->resolvePartnerId();
        $channelId = trim((string) config('services.winpay.channel_id', 'WEB')) ?: 'WEB';
        $normalizedChannel = WinpayVaChannels::normalizeCode($channel);

        if (! $normalizedChannel) {
            throw new RuntimeException("Channel Virtual Account '{$channel}' tidak dikenali.");
        }

        if ($partnerId === '') {
            throw new RuntimeException('WINPAY Partner ID (X-PARTNER-ID / Client Key) belum dikonfigurasi di Panel Admin / .env.');
        }

        $rawName = preg_replace('/[^a-zA-Z0-9_\-\s]/', ' ', trim((string) ($meta['customer_name'] ?? 'Pengunjung GALAKSI')));
        $cleanName = trim((string) preg_replace('/\s+/', ' ', (string) $rawName));
        if (strlen($cleanName) < 5) {
            $cleanName = trim($cleanName.' GALAKSI');
        }
        $vaName = substr($cleanName, 0, 24);

        $timestamp = now('Asia/Jakarta')->format('Y-m-d\TH:i:sP');
        $endpointPath = '/v1.0/transfer-va/create-va';
        $externalId = $this->generateExternalId('VA-'.$payment->payment_code);

        $payload = [
            'virtualAccountName' => $vaName,
            'trxId' => $payment->payment_code,
            'totalAmount' => [
                'value' => number_format($payment->amount, 2, '.', ''),
                'currency' => 'IDR',
            ],
            'virtualAccountTrxType' => 'c',
            'expiredDate' => ($payment->expires_at ?? now()->addMinutes(15))->timezone('Asia/Jakarta')->format('Y-m-d\TH:i:sP'),
            'additionalInfo' => [
                'channel' => $normalizedChannel,
            ],
        ];

        $bodyJson = json_encode($payload, JSON_UNESCAPED_SLASHES);
        $hashedBody = strtolower(hash('sha256', (string) $bodyJson));
        $stringToSign = "POST:{$endpointPath}:{$hashedBody}:{$timestamp}";
        $signature = $this->signAsymmetric($stringToSign);

        $response = Http::withHeaders([
            'Content-Type' => 'application/json',
            'X-TIMESTAMP' => $timestamp,
            'X-PARTNER-ID' => $partnerId,
            'X-EXTERNAL-ID' => $externalId,
            'X-SIGNATURE' => $signature,
            'CHANNEL-ID' => $channelId,
        ])->withBody((string) $bodyJson, 'application/json')
            ->timeout(30)
            ->post($baseUrl.$endpointPath);

        $data = $response->json() ?? [];
        $responseCode = (string) ($data['responseCode'] ?? '');

        if (! $response->successful() || ($responseCode !== '' && ! str_starts_with($responseCode, '200'))) {
            $msg = $data['responseMessage'] ?? $response->body();
            throw new RuntimeException("Gagal membuat Virtual Account {$normalizedChannel} WINPAY ({$responseCode}): {$msg}");
        }

        $vaData = is_array($data['virtualAccountData'] ?? null) ? $data['virtualAccountData'] : [];
        $rawVaNumber = (string) ($vaData['virtualAccountNo'] ?? '');
        $vaNumber = trim($rawVaNumber);
        $contractId = (string) ($vaData['additionalInfo']['contractId']
            ?? ($data['additionalInfo']['contractId'] ?? ($data['referenceNo'] ?? $payment->payment_code)));

        if ($vaNumber === '') {
            throw new RuntimeException("WINPAY tidak mengembalikan nomor Virtual Account untuk channel {$normalizedChannel}.");
        }

        return [
            'external_id' => $contractId,
            'qr_string' => null,
            'payment_url' => null,
            'raw_payload' => array_merge($data, [
                'va_channel' => (string) ($vaData['additionalInfo']['channel'] ?? $normalizedChannel),
                'va_number' => $vaNumber,
                'raw_va_number' => $rawVaNumber,
                'va_name' => (string) ($vaData['virtualAccountName'] ?? $vaName),
                'contract_id' => $contractId,
            ]),
        ];
    }

    public function createQrisCharge(Payment $payment, array $meta = []): array
    {
        $baseUrl = $this->resolveBaseUrl();
        $partnerId = $this->resolvePartnerId();
        $channelId = trim((string) config('services.winpay.channel_id', 'WEB')) ?: 'WEB';
        $terminalId = trim((string) config('services.winpay.terminal_id'));
        $subMerchantId = trim((string) config('services.winpay.sub_merchant_id'));

        if ($partnerId === '') {
            throw new RuntimeException('WINPAY Partner ID (X-PARTNER-ID / Client Key) belum dikonfigurasi di Panel Admin / .env.');
        }

        $timestamp = now('Asia/Jakarta')->format('Y-m-d\TH:i:sP');
        $endpointPath = '/v1.0/qr/qr-mpm-generate';
        $externalId = $this->generateExternalId($payment->payment_code);

        $payload = [
            'partnerReferenceNo' => $payment->payment_code,
            'amount' => [
                'value' => number_format($payment->amount, 2, '.', ''),
                'currency' => 'IDR',
            ],
            'validityPeriod' => ($payment->expires_at ?? now()->addMinutes(15))->timezone('Asia/Jakarta')->format('Y-m-d\TH:i:sP'),
            'additionalInfo' => [
                'isStatic' => false,
            ],
        ];

        if ($terminalId !== '') {
            $payload['terminalId'] = $terminalId;
        }
        if ($subMerchantId !== '') {
            $payload['subMerchantId'] = $subMerchantId;
        }

        $bodyJson = json_encode($payload, JSON_UNESCAPED_SLASHES);
        $hashedBody = strtolower(hash('sha256', (string) $bodyJson));
        $stringToSign = "POST:{$endpointPath}:{$hashedBody}:{$timestamp}";
        $signature = $this->signAsymmetric($stringToSign);

        $response = Http::withHeaders([
            'Content-Type' => 'application/json',
            'X-TIMESTAMP' => $timestamp,
            'X-PARTNER-ID' => $partnerId,
            'X-EXTERNAL-ID' => $externalId,
            'X-SIGNATURE' => $signature,
            'CHANNEL-ID' => $channelId,
        ])->withBody((string) $bodyJson, 'application/json')
            ->timeout(30)
            ->post($baseUrl.$endpointPath);

        $data = $response->json() ?? [];
        $responseCode = (string) ($data['responseCode'] ?? '');

        if (! $response->successful() || ($responseCode !== '' && ! str_starts_with($responseCode, '200'))) {
            $msg = $data['responseMessage'] ?? $response->body();
            throw new RuntimeException("Gagal membuat QRIS WINPAY ({$responseCode}): {$msg}");
        }

        $contractId = $data['additionalInfo']['contractId'] ?? ($data['referenceNo'] ?? $payment->payment_code);
        $rawQrContent = $data['qrContent']
            ?? $data['additionalInfo']['qrContent']
            ?? $data['additionalInfo']['qrString']
            ?? $data['qrString']
            ?? $data['qrCode']
            ?? (is_array($data['qrData'] ?? null) ? ($data['qrData']['qrContent'] ?? $data['qrData']['qrString'] ?? null) : null);
        $qrContent = is_string($rawQrContent) && trim($rawQrContent) !== ''
            ? trim($rawQrContent)
            : null;
        $rawQrUrl = $data['qrUrl']
            ?? $data['qrImage']
            ?? (is_string($data['qrData'] ?? null) ? $data['qrData'] : null)
            ?? $data['additionalInfo']['qrUrl']
            ?? $data['additionalInfo']['qrImage']
            ?? null;
        $qrUrl = is_string($rawQrUrl) && trim($rawQrUrl) !== ''
            ? trim($rawQrUrl)
            : null;

        return [
            'external_id' => $contractId,
            'qr_string' => $qrContent,
            'payment_url' => $qrUrl,
            'raw_payload' => $data,
        ];
    }

    public function queryPaymentStatus(Payment $payment): ?array
    {
        if (WinpayVaChannels::isVaMethod($payment->method)) {
            return $this->queryVaStatus($payment);
        }

        return $this->queryQrisStatus($payment);
    }

    public function queryVaStatus(Payment $payment): ?array
    {
        $baseUrl = $this->resolveBaseUrl();
        $partnerId = $this->resolvePartnerId();
        $channelId = trim((string) config('services.winpay.channel_id', 'WEB')) ?: 'WEB';
        $rawPayload = is_array($payment->raw_payload) ? $payment->raw_payload : [];
        $rawVaNo = (string) ($rawPayload['raw_va_number']
            ?? $rawPayload['virtualAccountData']['virtualAccountNo']
            ?? $rawPayload['va_number']
            ?? '');
        $contractId = (string) ($rawPayload['contract_id']
            ?? $rawPayload['virtualAccountData']['additionalInfo']['contractId']
            ?? $rawPayload['additionalInfo']['contractId']
            ?? $payment->external_id
            ?? '');
        $vaChannel = (string) ($rawPayload['va_channel']
            ?? WinpayVaChannels::extractChannelFromMethod($payment->method)
            ?? '');

        if ($partnerId === '' || $rawVaNo === '' || $contractId === '') {
            return null;
        }

        $timestamp = now('Asia/Jakarta')->format('Y-m-d\TH:i:sP');
        $endpointPath = '/v1.0/transfer-va/status';
        $externalId = $this->generateExternalId('VAS-'.$payment->payment_code);

        $payload = [
            'virtualAccountNo' => $rawVaNo,
            'additionalInfo' => array_filter([
                'contractId' => $contractId,
                'channel' => $vaChannel ?: null,
                'trxId' => $payment->payment_code,
            ]),
        ];

        $bodyJson = json_encode($payload, JSON_UNESCAPED_SLASHES);
        $hashedBody = strtolower(hash('sha256', (string) $bodyJson));
        $stringToSign = "POST:{$endpointPath}:{$hashedBody}:{$timestamp}";
        $signature = $this->signAsymmetric($stringToSign);

        $response = Http::withHeaders([
            'Content-Type' => 'application/json',
            'X-TIMESTAMP' => $timestamp,
            'X-PARTNER-ID' => $partnerId,
            'X-EXTERNAL-ID' => $externalId,
            'X-SIGNATURE' => $signature,
            'CHANNEL-ID' => $channelId,
        ])->withBody((string) $bodyJson, 'application/json')
            ->timeout(20)
            ->post($baseUrl.$endpointPath);

        if (! $response->successful()) {
            $errData = $response->json();

            return [
                'is_paid' => false,
                'latest_status' => (string) ($errData['responseCode'] ?? $response->status()),
                'status_label' => 'Gagal Cek Status VA ('.($errData['responseMessage'] ?? ('HTTP '.$response->status())).')',
                'status_desc' => (string) ($errData['responseMessage'] ?? ''),
                'raw_payload' => is_array($errData) ? $errData : ['http_status' => $response->status(), 'body' => $response->body()],
            ];
        }

        $data = $response->json() ?? [];
        $vaData = is_array($data['virtualAccountData'] ?? null) ? $data['virtualAccountData'] : [];
        $flagStatus = strtoupper((string) ($vaData['paymentFlagStatus'] ?? $data['paymentFlagStatus'] ?? ''));
        $isPaid = $flagStatus === '00';
        $mappedCode = match ($flagStatus) {
            '00' => '00',
            '01' => '03', // Unpaid -> maps cleanly to pending ('03')
            '02' => '07', // Check / undetermined
            default => $flagStatus !== '' ? $flagStatus : '03',
        };
        if (! $isPaid && $payment->expires_at && $payment->expires_at->isPast()) {
            $mappedCode = '02';
        }

        return [
            'is_paid' => $isPaid,
            'latest_status' => $mappedCode,
            'status_label' => self::describeSnapStatus($mappedCode, $data['responseMessage'] ?? null),
            'status_desc' => trim((string) ($data['responseMessage'] ?? '')),
            'raw_payload' => $data,
        ];
    }

    public function queryQrisStatus(Payment $payment): ?array
    {
        $baseUrl = $this->resolveBaseUrl();
        $partnerId = $this->resolvePartnerId();
        $channelId = trim((string) config('services.winpay.channel_id', 'WEB')) ?: 'WEB';
        $contractId = (string) ($payment->raw_payload['additionalInfo']['contractId'] ?? $payment->external_id ?? '');

        if ($partnerId === '' || $contractId === '') {
            return null;
        }

        $timestamp = now('Asia/Jakarta')->format('Y-m-d\TH:i:sP');
        $endpointPath = '/v1.0/qr/qr-mpm-query';
        $externalId = $this->generateExternalId('INQ-'.$payment->payment_code);

        $payload = [
            'originalPartnerReferenceNo' => $payment->payment_code,
            'serviceCode' => '47',
            'additionalInfo' => [
                'contractId' => $contractId,
            ],
        ];

        $bodyJson = json_encode($payload, JSON_UNESCAPED_SLASHES);
        $hashedBody = strtolower(hash('sha256', (string) $bodyJson));
        $stringToSign = "POST:{$endpointPath}:{$hashedBody}:{$timestamp}";
        $signature = $this->signAsymmetric($stringToSign);

        $response = Http::withHeaders([
            'Content-Type' => 'application/json',
            'X-TIMESTAMP' => $timestamp,
            'X-PARTNER-ID' => $partnerId,
            'X-EXTERNAL-ID' => $externalId,
            'X-SIGNATURE' => $signature,
            'CHANNEL-ID' => $channelId,
        ])->withBody((string) $bodyJson, 'application/json')
            ->timeout(20)
            ->post($baseUrl.$endpointPath);

        if (! $response->successful()) {
            $errData = $response->json();

            return [
                'is_paid' => false,
                'latest_status' => (string) ($errData['latestTransactionStatus'] ?? $response->status()),
                'status_label' => 'Gagal Cek Status ('.($errData['responseMessage'] ?? ('HTTP '.$response->status())).')',
                'status_desc' => (string) ($errData['responseMessage'] ?? ''),
                'raw_payload' => is_array($errData) ? $errData : ['http_status' => $response->status(), 'body' => $response->body()],
            ];
        }

        $data = $response->json() ?? [];
        $statusCode = strtoupper((string) ($data['latestTransactionStatus'] ?? $data['transactionStatus'] ?? ''));
        $statusDesc = trim((string) ($data['transactionStatusDesc'] ?? $data['responseMessage'] ?? ''));

        return [
            'is_paid' => in_array($statusCode, ['00', '0000', 'SUCCESS', 'SUCCESSFUL', 'PAID', 'SETTLED'], true),
            'latest_status' => $statusCode !== '' ? $statusCode : 'UNKNOWN',
            'status_label' => self::describeSnapStatus($statusCode, $statusDesc),
            'status_desc' => $statusDesc,
            'raw_payload' => $data,
        ];
    }

    public static function describeSnapStatus(string $code, ?string $desc = null): string
    {
        $normalized = strtoupper(trim($code));
        $label = match ($normalized) {
            '00', '0000', 'SUCCESS', 'SUCCESSFUL', 'PAID', 'SETTLED' => '00 — Lunas (Pembayaran Berhasil)',
            '01' => '01 — Baru Dibuat (Initiated)',
            '02' => '02 — Kedaluwarsa / Ditutup (Expired)',
            '03', 'PENDING' => '03 — Menunggu Pembayaran (Pending)',
            '04', 'REFUNDED' => '04 — Dana Dikembalikan (Refunded)',
            '05', 'CANCELLED', 'CANCELED' => '05 — Dibatalkan (Cancelled)',
            '06', 'FAILED' => '06 — Pembayaran Gagal (Failed)',
            '07' => '07 — Belum Dibayar / Tidak Ditemukan atau Kedaluwarsa',
            default => $normalized !== '' ? $normalized : 'Status Tidak Diketahui',
        };

        $cleanDesc = trim((string) $desc);
        if ($cleanDesc !== '' && ! str_contains(strtolower($label), strtolower($cleanDesc))) {
            return "{$label} ({$cleanDesc})";
        }

        return $label;
    }

    public function cancelPayment(Payment $payment, string $reason = 'Cancelled by merchant'): array
    {
        if (WinpayVaChannels::isVaMethod($payment->method)) {
            return $this->cancelVa($payment);
        }

        return $this->cancelQris($payment, $reason);
    }

    public function cancelVa(Payment $payment): array
    {
        $baseUrl = $this->resolveBaseUrl();
        $partnerId = $this->resolvePartnerId();
        $channelId = trim((string) config('services.winpay.channel_id', 'WEB')) ?: 'WEB';
        $rawPayload = is_array($payment->raw_payload) ? $payment->raw_payload : [];
        $rawVaNo = (string) ($rawPayload['raw_va_number']
            ?? $rawPayload['virtualAccountData']['virtualAccountNo']
            ?? $rawPayload['va_number']
            ?? '');
        $contractId = trim((string) ($rawPayload['contract_id']
            ?? $rawPayload['virtualAccountData']['additionalInfo']['contractId']
            ?? $rawPayload['additionalInfo']['contractId']
            ?? $payment->external_id
            ?? ''));
        $vaChannel = (string) ($rawPayload['va_channel']
            ?? WinpayVaChannels::extractChannelFromMethod($payment->method)
            ?? '');

        if ($partnerId === '' || $rawVaNo === '' || $contractId === '') {
            return [
                'success' => false,
                'response_code' => '',
                'message' => $partnerId === ''
                    ? 'Partner ID WINPAY belum dikonfigurasi.'
                    : 'Data nomor VA / contractId WINPAY tidak ditemukan.',
                'raw_payload' => [],
            ];
        }

        $timestamp = now('Asia/Jakarta')->format('Y-m-d\TH:i:sP');
        $endpointPath = '/v1.0/transfer-va/delete-va';
        $externalId = $this->generateExternalId('DELVA-'.$payment->payment_code);

        $payload = [
            'virtualAccountNo' => $rawVaNo,
            'trxId' => $payment->payment_code,
            'additionalInfo' => array_filter([
                'contractId' => $contractId,
                'channel' => $vaChannel ?: null,
            ]),
        ];

        $bodyJson = json_encode($payload, JSON_UNESCAPED_SLASHES);
        $hashedBody = strtolower(hash('sha256', (string) $bodyJson));
        $stringToSign = "DELETE:{$endpointPath}:{$hashedBody}:{$timestamp}";
        $signature = $this->signAsymmetric($stringToSign);

        try {
            $response = Http::withHeaders([
                'Content-Type' => 'application/json',
                'X-TIMESTAMP' => $timestamp,
                'X-PARTNER-ID' => $partnerId,
                'X-EXTERNAL-ID' => $externalId,
                'X-SIGNATURE' => $signature,
                'CHANNEL-ID' => $channelId,
            ])->withBody((string) $bodyJson, 'application/json')
                ->timeout(20)
                ->delete($baseUrl.$endpointPath);

            $data = $response->json();
            if (! is_array($data)) {
                $data = [
                    'http_status' => $response->status(),
                    'body' => $response->body(),
                ];
            }

            $responseCode = (string) ($data['responseCode'] ?? '');
            $isSuccess = $response->successful() && ($responseCode === '' || str_starts_with($responseCode, '200'));
            $message = trim((string) ($data['responseMessage'] ?? ($isSuccess ? 'Virtual Account dibatalkan di WINPAY.' : "HTTP {$response->status()}")));

            return [
                'success' => $isSuccess,
                'response_code' => $responseCode,
                'message' => $message,
                'raw_payload' => $data,
            ];
        } catch (\Throwable $e) {
            Log::warning('WINPAY cancelVa exception', [
                'payment_code' => $payment->payment_code,
                'error' => $e->getMessage(),
            ]);

            return [
                'success' => false,
                'response_code' => '',
                'message' => $e->getMessage(),
                'raw_payload' => ['exception' => $e->getMessage()],
            ];
        }
    }

    public function cancelQris(Payment $payment, string $reason = 'Cancelled by merchant'): array
    {
        $baseUrl = $this->resolveBaseUrl();
        $partnerId = $this->resolvePartnerId();
        $channelId = trim((string) config('services.winpay.channel_id', 'WEB')) ?: 'WEB';
        $contractId = trim((string) ($payment->raw_payload['additionalInfo']['contractId'] ?? $payment->external_id ?? ''));

        if ($partnerId === '' || $contractId === '') {
            return [
                'success' => false,
                'response_code' => '',
                'message' => $partnerId === ''
                    ? 'Partner ID WINPAY belum dikonfigurasi.'
                    : 'contractId transaksi WINPAY tidak ditemukan.',
                'raw_payload' => [],
            ];
        }

        $timestamp = now('Asia/Jakarta')->format('Y-m-d\TH:i:sP');
        $endpointPath = '/v1.0/qr/qr-mpm-cancel';
        $externalId = $this->generateExternalId('CXL-'.$payment->payment_code);

        $payload = [
            'originalPartnerReferenceNo' => $payment->payment_code,
            'reason' => $reason,
            'additionalInfo' => [
                'contractId' => $contractId,
            ],
        ];

        $bodyJson = json_encode($payload, JSON_UNESCAPED_SLASHES);
        $hashedBody = strtolower(hash('sha256', (string) $bodyJson));
        $stringToSign = "POST:{$endpointPath}:{$hashedBody}:{$timestamp}";
        $signature = $this->signAsymmetric($stringToSign);

        try {
            $response = Http::withHeaders([
                'Content-Type' => 'application/json',
                'X-TIMESTAMP' => $timestamp,
                'X-PARTNER-ID' => $partnerId,
                'X-EXTERNAL-ID' => $externalId,
                'X-SIGNATURE' => $signature,
                'CHANNEL-ID' => $channelId,
            ])->withBody((string) $bodyJson, 'application/json')
                ->timeout(20)
                ->post($baseUrl.$endpointPath);

            $data = $response->json();
            if (! is_array($data)) {
                $data = [
                    'http_status' => $response->status(),
                    'body' => $response->body(),
                ];
            }

            $responseCode = (string) ($data['responseCode'] ?? '');
            $isSuccess = $response->successful() && ($responseCode === '' || str_starts_with($responseCode, '200'));
            $message = trim((string) ($data['responseMessage'] ?? ($isSuccess ? 'QRIS dibatalkan di WINPAY.' : "HTTP {$response->status()}")));

            return [
                'success' => $isSuccess,
                'response_code' => $responseCode,
                'message' => $message,
                'raw_payload' => $data,
            ];
        } catch (\Throwable $e) {
            Log::warning('WINPAY cancelQris exception', [
                'payment_code' => $payment->payment_code,
                'error' => $e->getMessage(),
            ]);

            return [
                'success' => false,
                'response_code' => '',
                'message' => $e->getMessage(),
                'raw_payload' => ['exception' => $e->getMessage()],
            ];
        }
    }

    /**
     * Self-test local RSA key parsing and SNAP asymmetric signature generation without creating a live charge.
     */
    public function selfTestSignature(): array
    {
        $mode = $this->isProduction() ? 'production' : 'sandbox';
        $partnerId = $this->resolvePartnerId();
        $baseUrl = $this->resolveBaseUrl();
        $privateKey = $this->resolvePrivateKeyResource();
        $publicKey = $this->resolvePublicKeyResource();

        $sampleBody = json_encode([
            'partnerReferenceNo' => 'GLK-TEST-'.date('His'),
            'amount' => ['value' => '10000.00', 'currency' => 'IDR'],
            'additionalInfo' => ['isStatic' => false],
        ], JSON_UNESCAPED_SLASHES);
        $timestamp = now('Asia/Jakarta')->format('Y-m-d\TH:i:sP');
        $hashedBody = strtolower(hash('sha256', (string) $sampleBody));
        $stringToSign = "POST:/v1.0/qr/qr-mpm-generate:{$hashedBody}:{$timestamp}";

        if ($privateKey === false) {
            throw new RuntimeException('RSA Private Key Merchant belum diisi atau format PEM tidak valid.');
        }

        if (! openssl_sign($stringToSign, $sig, $privateKey, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Gagal menandatangani sample request SNAP dengan RSA-SHA256.');
        }

        return [
            'mode' => $mode,
            'base_url' => $baseUrl,
            'partner_id_present' => $partnerId !== '',
            'merchant_id_present' => $this->resolveMerchantId() !== '',
            'private_key_valid' => true,
            'public_key_valid' => $publicKey !== false,
            'sample_signature_prefix' => substr(base64_encode($sig), 0, 24).'...',
        ];
    }

    public function parseWebhook(Request $request): array
    {
        $signature = (string) $request->header('X-SIGNATURE', '');
        $timestamp = (string) $request->header('X-TIMESTAMP', '');
        $rawBody = (string) $request->getContent();

        $valid = $this->verifyCallbackSignature($request, $rawBody, $timestamp, $signature);

        $isVaCallback = $request->filled('virtualAccountNo')
            || $request->filled('paidAmount')
            || str_contains(strtolower($request->path()), 'transfer-va');

        $rawStatus = $request->input('latestTransactionStatus')
            ?? $request->input('paymentFlagStatus')
            ?? $request->input('additionalInfo.latestTransactionStatus')
            ?? $request->input('paymentStatus')
            ?? $request->input('latestStatus')
            ?? $request->input('status')
            ?? $request->input('transactionStatusDesc')
            ?? '';
        $statusCode = strtoupper((string) $rawStatus);

        $paymentCode = $request->input('originalPartnerReferenceNo')
            ?? $request->input('partnerReferenceNo')
            ?? $request->input('trxId');
        $externalId = $request->input('originalReferenceNo')
            ?? $request->input('additionalInfo.contractId')
            ?? $request->input('referenceNo');

        Log::info('WINPAY webhook received', [
            'path' => '/'.ltrim($request->path(), '/'),
            'is_va' => $isVaCallback,
            'signature_valid' => $valid,
            'payment_code' => $paymentCode,
            'external_id' => $externalId,
            'latest_status' => $statusCode,
            'payload' => $request->all(),
        ]);

        $rawCallbackAmount = data_get($request->all(), 'paidAmount.value')
            ?? data_get($request->all(), 'amount.value');
        $callbackAmount = is_numeric($rawCallbackAmount) ? (float) $rawCallbackAmount : null;

        // WINPAY SNAP VA payment callback (Service Code 25: /v1.0/transfer-va/payment)
        // is itself a settlement notification and often omits a separate status field.
        $isPaid = in_array($statusCode, ['00', '0000', 'SUCCESS', 'SUCCESSFUL', 'PAID', 'SETTLED', 'COMPLETED'], true)
            || ($isVaCallback && $callbackAmount !== null && $callbackAmount > 0 && ($statusCode === '' || ! in_array($statusCode, ['01', '02', '05', '06', 'FAILED', 'CANCELLED', 'UNPAID'], true)));

        return [
            'valid' => $valid,
            'is_va' => $isVaCallback,
            'payment_code' => $paymentCode,
            'external_id' => $externalId,
            'callback_amount' => $callbackAmount,
            'is_paid' => $isPaid,
            'raw_payload' => $request->all(),
        ];
    }

    private function verifyCallbackSignature(Request $request, string $rawBody, string $timestamp, string $signature): bool
    {
        if ($signature === '' || $timestamp === '') {
            return false;
        }

        try {
            $parsedTs = Carbon::parse($timestamp);
            if (abs(now()->diffInSeconds($parsedTs, false)) > 900) {
                return false;
            }
        } catch (\Throwable) {
            return false;
        }

        $decodedSig = base64_decode($signature, true);
        if ($decodedSig === false) {
            return false;
        }

        $publicKey = $this->resolvePublicKeyResource();
        if ($publicKey === false) {
            return false;
        }

        // Exact raw body FIRST (critical for SNAP signature parity), then normalized JSON variants
        $bodyCandidates = [$rawBody];
        $decodedJson = json_decode($rawBody, true);
        if (is_array($decodedJson)) {
            $bodyCandidates[] = (string) json_encode($decodedJson, JSON_UNESCAPED_SLASHES);
            $bodyCandidates[] = (string) json_encode($decodedJson, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            $bodyCandidates[] = (string) json_encode($decodedJson);
        }

        $rawPath = '/'.ltrim($request->path(), '/');
        $uriPath = strtok($request->getRequestUri(), '?') ?: $rawPath;
        $snapSubPath = null;
        if (preg_match('#(/v1\.0/.*)#', $rawPath, $matches)) {
            $snapSubPath = $matches[1];
        }

        $pathCandidates = array_values(array_unique(array_filter([
            $rawPath,
            ltrim($rawPath, '/'),
            $uriPath,
            ltrim($uriPath, '/'),
            $snapSubPath,
            $snapSubPath ? ltrim($snapSubPath, '/') : null,
            '/v1.0/qr/qr-mpm-notify',
            'v1.0/qr/qr-mpm-notify',
            '/v1.0/transfer-va/payment',
            'v1.0/transfer-va/payment',
            '/webhooks/winpay',
            'webhooks/winpay',
            '/webhooks/winpay/v1.0/qr/qr-mpm-notify',
            'webhooks/winpay/v1.0/qr/qr-mpm-notify',
            '/webhooks/winpay/v1.0/transfer-va/payment',
            'webhooks/winpay/v1.0/transfer-va/payment',
        ])));

        foreach (array_unique($bodyCandidates) as $bodyCandidate) {
            $hashedBody = strtolower(hash('sha256', (string) $bodyCandidate));
            foreach ($pathCandidates as $path) {
                $stringToSign = "POST:{$path}:{$hashedBody}:{$timestamp}";
                if (openssl_verify($stringToSign, $decodedSig, $publicKey, OPENSSL_ALGO_SHA256) === 1) {
                    return true;
                }
            }
        }

        return false;
    }

    private function signAsymmetric(string $stringToSign): string
    {
        $privateKey = $this->resolvePrivateKeyResource();
        if ($privateKey === false) {
            throw new RuntimeException('RSA Private Key Merchant WINPAY belum dikonfigurasi atau format tidak valid. Cek Panel Admin -> Integrasi & .env.');
        }

        if (! openssl_sign($stringToSign, $binarySig, $privateKey, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Gagal menandatangani request WINPAY menggunakan RSA-SHA256.');
        }

        return base64_encode($binarySig);
    }

    private function resolvePrivateKeyRaw(): ?string
    {
        $mode = $this->isProduction() ? 'production' : 'sandbox';
        $modeKey = trim((string) config("services.winpay.{$mode}_private_key"));
        if ($modeKey !== '') {
            return $modeKey;
        }

        $inline = trim((string) config('services.winpay.private_key'));
        if ($inline !== '') {
            return $inline;
        }

        $path = trim((string) config('services.winpay.private_key_path'));
        if ($path !== '') {
            $resolvedPath = is_file($path) ? $path : base_path($path);
            if (is_file($resolvedPath)) {
                $content = trim((string) file_get_contents($resolvedPath));
                if ($content !== '') {
                    return $content;
                }
            }
        }

        return null;
    }

    private function resolvePrivateKeyResource(): \OpenSSLAsymmetricKey|false
    {
        $raw = $this->resolvePrivateKeyRaw();
        if (! $raw) {
            return false;
        }

        $clean = str_replace(['\r\n', '\n', '\r'], "\n", trim($raw));
        if (str_contains($clean, '-----BEGIN')) {
            return @openssl_pkey_get_private($clean);
        }

        // Try PKCS#1 (-----BEGIN RSA PRIVATE KEY-----) then PKCS#8 (-----BEGIN PRIVATE KEY-----)
        $stripped = preg_replace('/\s+/', '', $clean) ?? $clean;
        $pkcs1 = "-----BEGIN RSA PRIVATE KEY-----\n".chunk_split($stripped, 64, "\n").'-----END RSA PRIVATE KEY-----';
        $res = @openssl_pkey_get_private($pkcs1);
        if ($res !== false) {
            return $res;
        }

        $pkcs8 = "-----BEGIN PRIVATE KEY-----\n".chunk_split($stripped, 64, "\n").'-----END PRIVATE KEY-----';

        return @openssl_pkey_get_private($pkcs8);
    }

    private function resolvePublicKeyRaw(): ?string
    {
        $mode = $this->isProduction() ? 'production' : 'sandbox';
        $modeKey = trim((string) config("services.winpay.{$mode}_public_key"));
        if ($modeKey !== '') {
            return $modeKey;
        }

        $configured = trim((string) config('services.winpay.public_key'));
        if ($configured !== '') {
            return $configured;
        }

        if (! $this->isProduction()) {
            return self::SANDBOX_PUBLIC_KEY;
        }

        return null;
    }

    private function resolvePublicKeyResource(): \OpenSSLAsymmetricKey|false
    {
        $raw = $this->resolvePublicKeyRaw();
        if (! $raw) {
            return false;
        }

        $resolvedPath = is_file($raw) ? $raw : base_path($raw);
        if (! str_contains($raw, "\n") && ! str_contains($raw, '-----BEGIN') && strlen($raw) < 255 && is_file($resolvedPath)) {
            $raw = trim((string) file_get_contents($resolvedPath));
        }

        $clean = str_replace(['\r\n', '\n', '\r'], "\n", trim($raw));
        if (str_contains($clean, '-----BEGIN')) {
            return @openssl_pkey_get_public($clean);
        }

        $stripped = preg_replace('/\s+/', '', $clean) ?? $clean;
        $spki = "-----BEGIN PUBLIC KEY-----\n".chunk_split($stripped, 64, "\n").'-----END PUBLIC KEY-----';
        $res = @openssl_pkey_get_public($spki);
        if ($res !== false) {
            return $res;
        }

        $rsaPub = "-----BEGIN RSA PUBLIC KEY-----\n".chunk_split($stripped, 64, "\n").'-----END RSA PUBLIC KEY-----';

        return @openssl_pkey_get_public($rsaPub);
    }

    private function generateExternalId(string $prefix): string
    {
        $safePrefix = preg_replace('/[^A-Za-z0-9\-_]/', '', $prefix) ?: 'GLK';

        return substr($safePrefix.'-'.date('His').random_int(10, 99), 0, 36);
    }

    /**
     * Fetch a WINPAY-hosted QR image safely for same-origin display or PNG download.
     * Restricts hostnames to *.winpay.id over HTTPS to prevent SSRF.
     *
     * @return array{body: string, mime: string, ext: string}|null
     */
    public function fetchQrImageBinary(?string $url): ?array
    {
        $trimmed = trim((string) $url);
        if ($trimmed === '') {
            return null;
        }

        if (preg_match('/^data:(image\/(?:png|jpeg|jpg|webp));base64,([A-Za-z0-9+\/=\s]+)$/i', $trimmed, $m)) {
            $decoded = base64_decode(preg_replace('/\s+/', '', $m[2]) ?? '', true);
            if ($decoded === false || $decoded === '') {
                return null;
            }
            $mime = strtolower($m[1]) === 'image/jpg' ? 'image/jpeg' : strtolower($m[1]);
            $ext = match ($mime) {
                'image/jpeg' => 'jpg',
                'image/webp' => 'webp',
                default => 'png',
            };

            return ['body' => $decoded, 'mime' => $mime, 'ext' => $ext];
        }

        $parsed = parse_url($trimmed);
        $scheme = strtolower((string) ($parsed['scheme'] ?? ''));
        $host = strtolower((string) ($parsed['host'] ?? ''));

        if ($scheme !== 'https' || $host === '' || ($host !== 'winpay.id' && ! str_ends_with($host, '.winpay.id'))) {
            return null;
        }

        try {
            $response = Http::withHeaders([
                'Accept' => 'image/png,image/jpeg,image/webp,image/*,*/*;q=0.8',
            ])->timeout(15)->get($trimmed);
        } catch (\Throwable) {
            return null;
        }

        if (! $response->successful()) {
            return null;
        }

        $contentType = strtolower(trim(explode(';', (string) $response->header('Content-Type'))[0]));
        $body = $response->body();
        if ($body === '') {
            return null;
        }

        if (! str_starts_with($contentType, 'image/') || $contentType === 'image/svg+xml') {
            $finfoMime = strtolower((string) ((new \finfo(FILEINFO_MIME_TYPE))->buffer($body) ?: ''));
            if (! str_starts_with($finfoMime, 'image/') || $finfoMime === 'image/svg+xml') {
                return null;
            }
            $contentType = $finfoMime;
        }

        $ext = match ($contentType) {
            'image/jpeg', 'image/jpg' => 'jpg',
            'image/webp' => 'webp',
            default => 'png',
        };

        return [
            'body' => $body,
            'mime' => $contentType === 'image/jpg' ? 'image/jpeg' : $contentType,
            'ext' => $ext,
        ];
    }
}
