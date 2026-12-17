<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Produk;
use App\Models\Transaksi;
use App\Services\MidtransService;
use App\Support\ApiMapper;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use RuntimeException;

class CashierController extends Controller
{
    public function orders(Request $request): JsonResponse
    {
        $query = Order::with(['items', 'payments', 'transaksi', 'cashier'])
            ->orderByDesc('created_at');

        if ($date = trim((string) $request->query('date', ''))) {
            $query->whereDate('created_at', $date);
        }

        if ($status = trim((string) $request->query('status', ''))) {
            $query->where('status', $status);
        }

        if ($source = trim((string) $request->query('source', ''))) {
            $query->where('source', $source);
        }

        if ($search = trim((string) $request->query('q', ''))) {
            $query->where(function ($q) use ($search) {
                $q->where('order_code', 'like', '%' . $search . '%')
                    ->orWhere('customer_name', 'like', '%' . $search . '%')
                    ->orWhere('payment_method', 'like', '%' . $search . '%');
            });
        }

        $orders = $query->limit(200)->get();

        return response()->json([
            'orders' => $orders->map(fn (Order $o) => ApiMapper::order($o))->values(),
        ]);
    }

    public function createPosOrder(Request $request, MidtransService $midtrans): JsonResponse
    {
        $validated = $request->validate([
            'customer_name' => ['nullable', 'string', 'max:120'],
            'payment_method' => ['required', Rule::in(['Tunai', 'QRIS', 'E-wallet'])],
            'cash_received' => ['nullable', 'integer', 'min:0'],
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*.produk_id' => ['required', 'integer', 'distinct'],
            'items.*.qty' => ['required', 'integer', 'min:1', 'max:100'],
        ]);

        $isDigital = in_array($validated['payment_method'], ['QRIS', 'E-wallet'], true);
        if ($isDigital && ! $midtrans->isConfigured()) {
            return response()->json([
                'message' => 'MIDTRANS_SERVER_KEY belum dikonfigurasi di backend (.env). Pembayaran digital POS membutuhkan Server Key Sandbox Midtrans.',
            ], 503);
        }

        $cashier = $request->user();

        try {
            $result = DB::transaction(function () use ($validated, $cashier, $isDigital, $midtrans) {
                $subtotal = 0;
                $lineItems = [];

                foreach ($validated['items'] as $reqItem) {
                    $product = Produk::lockForUpdate()->find($reqItem['produk_id']);
                    if (! $product) {
                        throw new RuntimeException('Produk tidak ditemukan.');
                    }

                    $qty = (int) $reqItem['qty'];
                    if ($product->stock_left < $qty) {
                        throw new RuntimeException("Stok {$product->name} hanya tersisa {$product->stock_left}.");
                    }

                    $product->stock_left -= $qty;
                    $product->save();

                    $lineSubtotal = $product->price * $qty;
                    $subtotal += $lineSubtotal;
                    $lineItems[] = [
                        'produk_id' => $product->id,
                        'product_name' => $product->name,
                        'qty' => $qty,
                        'unit_price' => $product->price,
                        'subtotal' => $lineSubtotal,
                    ];
                }

                $cashReceived = (int) ($validated['cash_received'] ?? 0);
                if (! $isDigital && $cashReceived < $subtotal) {
                    throw new RuntimeException('Uang tunai yang diterima kurang dari total belanja.');
                }

                $orderCode = 'POS-' . now()->format('Ymd') . '-' . Str::upper(Str::random(5));

                $order = Order::create([
                    'order_code' => $orderCode,
                    'cashier_id' => $cashier->id,
                    'customer_name' => trim((string) ($validated['customer_name'] ?? '')) ?: 'Pelanggan Toko',
                    'receive_method' => 'pickup',
                    'source' => 'store',
                    'status' => $isDigital ? 'preparing' : 'done',
                    'payment_status' => $isDigital ? 'pending' : 'paid',
                    'payment_method' => $validated['payment_method'],
                    'subtotal' => $subtotal,
                    'total' => $subtotal,
                ]);

                foreach ($lineItems as $item) {
                    OrderItem::create([
                        ...$item,
                        'order_id' => $order->id,
                    ]);
                }

                $changeAmount = $isDigital ? 0 : max(0, $cashReceived - $subtotal);

                $transaksi = Transaksi::create([
                    'order_id' => $order->id,
                    'cashier_id' => $cashier->id,
                    'transaction_code' => 'TRX-' . Str::upper(Str::random(8)),
                    'type' => 'pos',
                    'payment_method' => $validated['payment_method'],
                    'amount_due' => $subtotal,
                    'amount_paid' => $isDigital ? 0 : $cashReceived,
                    'change_amount' => $changeAmount,
                    'status' => $isDigital ? 'pending' : 'completed',
                    'paid_at' => $isDigital ? null : now(),
                ]);

                $payment = null;
                if (! $isDigital) {
                    $payment = Payment::create([
                        'order_id' => $order->id,
                        'transaksi_id' => $transaksi->id,
                        'gateway' => 'cash',
                        'channel' => 'tunai',
                        'transaction_status' => 'settlement',
                        'gross_amount' => $subtotal,
                        'paid_at' => now(),
                    ]);
                } else {
                    $channel = $validated['payment_method'] === 'QRIS' ? 'qris' : 'ewallet';
                    $payment = $midtrans->createPayment($order, $channel);
                    $payment->update(['transaksi_id' => $transaksi->id]);
                }

                return ['order' => $order, 'transaksi' => $transaksi, 'payment' => $payment];
            });
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'order' => ApiMapper::order($result['order']->fresh(['items', 'payments', 'transaksi', 'cashier'])),
        ], 201);
    }

    public function updateOrderStatus(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in(['received', 'preparing', 'ready', 'done', 'cancelled'])],
            'mark_paid' => ['nullable', 'boolean'],
            'cash_received' => ['nullable', 'integer', 'min:0'],
        ]);

        $cashier = $request->user();

        try {
            $order = DB::transaction(function () use ($id, $validated, $cashier) {
                $order = Order::with('items')->lockForUpdate()->findOrFail($id);
                $previousStatus = $order->status;
                $nextStatus = $validated['status'];

                if ($nextStatus === 'cancelled' && $previousStatus !== 'cancelled') {
                    foreach ($order->items as $item) {
                        $product = Produk::lockForUpdate()->find($item->produk_id);
                        if ($product) {
                            $product->stock_left += $item->qty;
                            $product->save();
                        }
                    }
                }

                $order->status = $nextStatus;
                if (! $order->cashier_id) {
                    $order->cashier_id = $cashier->id;
                }

                if ($requestBool = ($validated['mark_paid'] ?? false)) {
                    if ($order->payment_status !== 'paid') {
                        $paidAmount = (int) ($validated['cash_received'] ?? $order->total);
                        if ($paidAmount < $order->total) {
                            throw new RuntimeException('Nominal pembayaran tunai kurang dari total pesanan.');
                        }
                        $order->payment_status = 'paid';
                        $trx = Transaksi::updateOrCreate(
                            ['order_id' => $order->id],
                            [
                                'cashier_id' => $cashier->id,
                                'transaction_code' => 'TRX-' . Str::upper(Str::random(8)),
                                'type' => $order->source === 'store' ? 'pos' : 'online',
                                'payment_method' => $order->payment_method,
                                'amount_due' => $order->total,
                                'amount_paid' => $paidAmount,
                                'change_amount' => max(0, $paidAmount - $order->total),
                                'status' => 'completed',
                                'paid_at' => now(),
                            ]
                        );
                        Payment::create([
                            'order_id' => $order->id,
                            'transaksi_id' => $trx->id,
                            'gateway' => 'cash',
                            'channel' => 'tunai',
                            'transaction_status' => 'settlement',
                            'gross_amount' => $order->total,
                            'paid_at' => now(),
                        ]);
                    }
                }

                $order->save();
                return $order;
            });
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'order' => ApiMapper::order($order->fresh(['items', 'payments', 'transaksi', 'cashier'])),
        ]);
    }

    public function transactions(Request $request): JsonResponse
    {
        $query = Transaksi::with(['order.items', 'cashier', 'payments'])
            ->orderByDesc('created_at');

        if ($date = trim((string) $request->query('date', ''))) {
            $query->whereDate('created_at', $date);
        }

        if ($search = trim((string) $request->query('q', ''))) {
            $query->where(function ($q) use ($search) {
                $q->where('transaction_code', 'like', '%' . $search . '%')
                    ->orWhere('payment_method', 'like', '%' . $search . '%')
                    ->orWhereHas('order', function ($oq) use ($search) {
                        $oq->where('order_code', 'like', '%' . $search . '%')
                            ->orWhere('customer_name', 'like', '%' . $search . '%');
                    });
            });
        }

        $rows = $query->limit(200)->get();

        return response()->json([
            'transactions' => $rows->map(fn (Transaksi $t) => [
                'id' => (string) $t->id,
                'transaction_code' => $t->transaction_code,
                'type' => $t->type,
                'payment_method' => $t->payment_method,
                'amount_due' => (int) $t->amount_due,
                'amount_paid' => (int) $t->amount_paid,
                'change_amount' => (int) $t->change_amount,
                'status' => $t->status,
                'paid_at' => $t->paid_at?->toISOString(),
                'created_at' => $t->created_at?->toISOString(),
                'cashier_name' => $t->cashier?->name,
                'order' => $t->order ? ApiMapper::order($t->order) : null,
            ])->values(),
        ]);
    }
}
