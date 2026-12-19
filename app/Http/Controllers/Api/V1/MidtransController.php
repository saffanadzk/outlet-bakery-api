<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Payment;
use App\Services\MidtransService;
use App\Support\ApiMapper;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use RuntimeException;

class MidtransController extends Controller
{
    public function create(Request $request, MidtransService $midtrans): JsonResponse
    {
        $validated = $request->validate([
            'order_id' => ['required', 'integer', 'exists:order,id'],
            'channel' => ['required', Rule::in(['qris', 'ewallet'])],
        ]);

        $order = Order::findOrFail($validated['order_id']);
        $user = auth('sanctum')->user();

        if ($order->source === 'store') {
            if (! $user || ! $user->hasRole('cashier', 'owner')) {
                return response()->json(['message' => 'Hanya kasir atau pemilik yang dapat membuat pembayaran POS.'], 403);
            }
        } elseif ($order->user_id !== null) {
            if (! $user || ($user->id !== $order->user_id && ! $user->hasRole('cashier', 'owner'))) {
                return response()->json(['message' => 'Anda tidak berhak mengakses pembayaran pesanan ini.'], 403);
            }
        }

        if ($order->payment_status === 'paid') {
            return response()->json(['message' => 'Pesanan ini sudah lunas.'], 409);
        }

        try {
            $payment = $midtrans->createPayment($order, $validated['channel']);
            return response()->json([
                'snap_token' => $payment->snap_token,
                'redirect_url' => $payment->redirect_url,
                'payment' => [
                    'id' => (string) $payment->id,
                    'midtrans_order_id' => $payment->midtrans_order_id,
                    'channel' => $payment->channel,
                    'transaction_status' => $payment->transaction_status,
                    'qr_url' => $payment->qr_url,
                    'qr_string' => $payment->qr_string,
                    'snap_token' => $payment->snap_token,
                    'redirect_url' => $payment->redirect_url,
                ],
                'order' => ApiMapper::order($order->fresh(['items', 'payments', 'transaksi'])),
            ]);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 503);
        }
    }

    public function verify(Request $request, MidtransService $midtrans): JsonResponse
    {
        $validated = $request->validate([
            'order_id' => ['nullable', 'integer', 'exists:order,id'],
            'midtrans_order_id' => ['nullable', 'string', 'max:80'],
        ]);

        if (empty($validated['order_id']) && empty($validated['midtrans_order_id'])) {
            return response()->json(['message' => 'order_id atau midtrans_order_id wajib diisi.'], 422);
        }

        $payment = null;
        if (! empty($validated['midtrans_order_id'])) {
            $payment = Payment::where('midtrans_order_id', $validated['midtrans_order_id'])->first();
        } elseif (! empty($validated['order_id'])) {
            $payment = Payment::where('order_id', $validated['order_id'])
                ->where('gateway', 'midtrans')
                ->latest('id')
                ->first();
        }

        if (! $payment) {
            return response()->json(['message' => 'Data pembayaran Midtrans tidak ditemukan.'], 404);
        }

        try {
            $updated = $midtrans->verifyPaymentStatus($payment);
            return response()->json([
                'order' => ApiMapper::order($updated->order->fresh(['items', 'payments', 'transaksi'])),
                'transaction_status' => $updated->transaction_status,
            ]);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 502);
        }
    }

    public function webhook(Request $request, MidtransService $midtrans): JsonResponse
    {
        $orderId = (string) $request->input('order_id', '');
        $statusCode = (string) $request->input('status_code', '');
        $grossAmount = (string) $request->input('gross_amount', '');
        $signatureKey = (string) $request->input('signature_key', '');

        if ($orderId === '' || $statusCode === '' || $grossAmount === '' || $signatureKey === '') {
            return response()->json(['message' => 'Payload notifikasi tidak lengkap.'], 400);
        }

        try {
            $valid = $midtrans->verifySignature($orderId, $statusCode, $grossAmount, $signatureKey);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 503);
        }

        if (! $valid) {
            return response()->json(['message' => 'Signature webhook tidak valid.'], 401);
        }

        if (str_starts_with($orderId, 'payment_notif_test_')) {
            return response()->json(['ok' => true, 'message' => 'Notifikasi uji coba terverifikasi.']);
        }

        $payment = Payment::where('midtrans_order_id', $orderId)->first();
        if (! $payment) {
            return response()->json(['message' => 'Transaksi pembayaran tidak ditemukan.'], 404);
        }

        if ((int) round((float) $grossAmount) !== (int) $payment->gross_amount) {
            return response()->json(['message' => 'Nominal tidak sesuai.'], 400);
        }

        $updated = $midtrans->applyStatusPayload($payment, $request->all());

        return response()->json([
            'ok' => true,
            'order_id' => (string) $updated->order_id,
            'transaction_status' => $updated->transaction_status,
        ]);
    }
}
