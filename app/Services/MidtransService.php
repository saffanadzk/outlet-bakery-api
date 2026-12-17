<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Payment;
use App\Models\Transaksi;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

class MidtransService
{
    public function getServerKey(): string
    {
        $serverKey = trim((string) config('services.midtrans.server_key', ''));

        if ($serverKey === '' || str_contains($serverKey, 'kunci-sandbox-anda')) {
            throw new RuntimeException(
                'MIDTRANS_SERVER_KEY belum dikonfigurasi di backend (.env). Silakan isi Server Key Sandbox Midtrans terlebih dahulu.'
            );
        }

        return $serverKey;
    }

    public function isConfigured(): bool
    {
        $serverKey = trim((string) config('services.midtrans.server_key', ''));
        return $serverKey !== '' && ! str_contains($serverKey, 'kunci-sandbox-anda');
    }

    private function coreApiBaseUrl(): string
    {
        return config('services.midtrans.is_production')
            ? 'https://api.midtrans.com/v2'
            : 'https://api.sandbox.midtrans.com/v2';
    }

    private function snapBaseUrl(): string
    {
        return config('services.midtrans.is_production')
            ? 'https://app.midtrans.com/snap/v1/transactions'
            : 'https://app.sandbox.midtrans.com/snap/v1/transactions';
    }

    public function createPayment(Order $order, string $channel): Payment
    {
        $serverKey = $this->getServerKey();
        $midtransOrderId = $order->order_code . '-' . time();

        if ($channel === 'qris') {
            $chargeResponse = Http::withBasicAuth($serverKey, '')
                ->acceptJson()
                ->post($this->coreApiBaseUrl() . '/charge', [
                    'payment_type' => 'qris',
                    'transaction_details' => [
                        'order_id' => $midtransOrderId,
                        'gross_amount' => (int) $order->total,
                    ],
                    'customer_details' => [
                        'first_name' => $order->customer_name ?: 'Pelanggan Outlet Bakery',
                        'phone' => $order->whatsapp ?: null,
                    ],
                ]);

            $chargeData = $chargeResponse->json() ?? [];
            $actions = collect($chargeData['actions'] ?? []);
            $qrAction = $actions->firstWhere('name', 'generate-qr-code-v2')
                ?? $actions->firstWhere('name', 'generate-qr-code');

            if ($chargeResponse->successful() && ! empty($qrAction['url'])) {
                $payment = Payment::create([
                    'order_id' => $order->id,
                    'gateway' => 'midtrans',
                    'channel' => 'qris',
                    'midtrans_order_id' => $midtransOrderId,
                    'midtrans_transaction_id' => $chargeData['transaction_id'] ?? null,
                    'transaction_status' => $chargeData['transaction_status'] ?? 'pending',
                    'gross_amount' => (int) $order->total,
                    'qr_url' => $qrAction['url'],
                    'qr_string' => $chargeData['qr_string'] ?? null,
                    'raw_payload' => $chargeData,
                ]);

                $order->update(['payment_status' => 'pending']);
                return $payment;
            }
        }

        // Fallback ke Snap untuk e-wallet atau apabila QRIS Core API belum aktif di merchant
        $snapResponse = Http::withBasicAuth($serverKey, '')
            ->acceptJson()
            ->post($this->snapBaseUrl(), [
                'transaction_details' => [
                    'order_id' => $midtransOrderId,
                    'gross_amount' => (int) $order->total,
                ],
                'enabled_payments' => ['gopay', 'shopeepay', 'other_qris', 'dana', 'ovo'],
                'customer_details' => [
                    'first_name' => $order->customer_name ?: 'Pelanggan Outlet Bakery',
                    'phone' => $order->whatsapp ?: null,
                ],
            ]);

        $snapData = $snapResponse->json() ?? [];
        if (! $snapResponse->successful() || empty($snapData['redirect_url'])) {
            $errMsg = is_array($snapData['error_messages'] ?? null)
                ? implode(', ', $snapData['error_messages'])
                : ($snapData['status_message'] ?? 'Gagal membuat transaksi pembayaran Midtrans.');
            throw new RuntimeException($errMsg);
        }

        $payment = Payment::create([
            'order_id' => $order->id,
            'gateway' => 'midtrans',
            'channel' => $channel,
            'midtrans_order_id' => $midtransOrderId,
            'transaction_status' => 'pending',
            'gross_amount' => (int) $order->total,
            'snap_token' => $snapData['token'] ?? null,
            'redirect_url' => $snapData['redirect_url'],
            'raw_payload' => $snapData,
        ]);

        $order->update(['payment_status' => 'pending']);
        return $payment;
    }

    public function verifyPaymentStatus(Payment $payment): Payment
    {
        if ($payment->gateway !== 'midtrans' || ! $payment->midtrans_order_id) {
            throw new RuntimeException('Pembayaran ini tidak menggunakan Midtrans.');
        }

        $serverKey = $this->getServerKey();
        $response = Http::withBasicAuth($serverKey, '')
            ->acceptJson()
            ->get($this->coreApiBaseUrl() . '/' . urlencode($payment->midtrans_order_id) . '/status');

        $data = $response->json() ?? [];
        if (! $response->successful()) {
            throw new RuntimeException(
                $data['status_message'] ?? 'Gagal memverifikasi status pembayaran ke server Midtrans.'
            );
        }

        if (isset($data['gross_amount']) && (int) round((float) $data['gross_amount']) !== (int) $payment->gross_amount) {
            throw new RuntimeException('Nominal pembayaran Midtrans tidak sesuai tagihan.');
        }

        return $this->applyStatusPayload($payment, $data);
    }

    public function verifySignature(string $orderId, string $statusCode, string $grossAmount, string $signatureKey): bool
    {
        $serverKey = $this->getServerKey();
        $expected = hash('sha512', $orderId . $statusCode . $grossAmount . $serverKey);
        return hash_equals($expected, $signatureKey);
    }

    public function applyStatusPayload(Payment $payment, array $payload): Payment
    {
        return DB::transaction(function () use ($payment, $payload) {
            $payment = Payment::lockForUpdate()->findOrFail($payment->id);
            $order = Order::lockForUpdate()->findOrFail($payment->order_id);

            $txStatus = (string) ($payload['transaction_status'] ?? 'pending');
            $fraudStatus = $payload['fraud_status'] ?? null;
            $isPaid = $txStatus === 'settlement'
                || ($txStatus === 'capture' && ($fraudStatus === null || $fraudStatus === 'accept'));

            $payment->midtrans_transaction_id = $payload['transaction_id'] ?? $payment->midtrans_transaction_id;
            $payment->transaction_status = $txStatus;
            $payment->raw_payload = $payload;

            if ($isPaid) {
                $paidAt = $payment->paid_at ?? now();
                $payment->paid_at = $paidAt;

                $transaksi = Transaksi::where('order_id', $order->id)->first();
                if (! $transaksi) {
                    $transaksi = Transaksi::create([
                        'order_id' => $order->id,
                        'cashier_id' => $order->cashier_id,
                        'transaction_code' => 'TRX-' . Str::upper(Str::random(8)),
                        'type' => $order->source === 'store' ? 'pos' : 'online',
                        'payment_method' => $order->payment_method,
                        'amount_due' => $order->total,
                        'amount_paid' => $order->total,
                        'change_amount' => 0,
                        'status' => 'completed',
                        'paid_at' => $paidAt,
                    ]);
                } elseif ($transaksi->status !== 'completed') {
                    $transaksi->update([
                        'amount_paid' => $order->total,
                        'status' => 'completed',
                        'paid_at' => $paidAt,
                    ]);
                }

                $payment->transaksi_id = $transaksi->id;
                $order->payment_status = 'paid';
                if ($order->source === 'store' && $order->status !== 'done') {
                    $order->status = 'done';
                }
                $order->save();
            } elseif (in_array($txStatus, ['expire', 'cancel', 'deny'], true)) {
                $order->payment_status = $txStatus === 'expire' ? 'expired' : 'failed';
                $order->save();
            }

            $payment->save();
            return $payment->fresh(['order', 'transaksi']);
        });
    }
}
