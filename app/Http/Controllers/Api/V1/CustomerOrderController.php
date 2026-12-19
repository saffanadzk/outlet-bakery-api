<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Produk;
use App\Services\MidtransService;
use App\Support\ApiMapper;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use RuntimeException;

class CustomerOrderController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $orders = Order::with(['items', 'payments', 'transaksi', 'cashier'])
            ->where('user_id', $user->id)
            ->orderByDesc('created_at')
            ->get();

        return response()->json([
            'orders' => $orders->map(fn (Order $o) => ApiMapper::order($o))->values(),
        ]);
    }

    public function track(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'order_codes' => ['required', 'array', 'min:1', 'max:20'],
            'order_codes.*' => ['required', 'string', 'max:40'],
        ]);

        $orders = Order::with(['items', 'payments', 'transaksi', 'cashier'])
            ->whereIn('order_code', $validated['order_codes'])
            ->where('source', 'online')
            ->orderByDesc('created_at')
            ->get();

        return response()->json([
            'orders' => $orders->map(fn (Order $o) => ApiMapper::order($o))->values(),
        ]);
    }

    public function store(Request $request, MidtransService $midtrans): JsonResponse
    {
        $validated = $request->validate([
            'customer_name' => ['required', 'string', 'min:2', 'max:120'],
            'whatsapp' => ['required', 'string', 'min:8', 'max:30', 'regex:/^[0-9+\-\s()]+$/'],
            'receive_method' => ['required', Rule::in(['pickup', 'delivery'])],
            'time_slot' => [
                'nullable',
                'string',
                Rule::in(['09.00-11.00', '11.00-13.00', '13.00-15.00', '15.00-16.00', '16.00-17.00', '17.00-18.00']),
            ],
            'address' => ['nullable', 'string', 'max:500'],
            'landmark' => ['nullable', 'string', 'max:255'],
            'payment_method' => ['required', Rule::in(['QRIS', 'E-wallet', 'Bayar di toko'])],
            'notes' => ['nullable', 'string', 'max:500'],
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*.produk_id' => ['required', 'integer', 'distinct'],
            'items.*.qty' => ['required', 'integer', 'min:1', 'max:100'],
        ]);

        if ($validated['receive_method'] === 'pickup' && empty($validated['time_slot'])) {
            return response()->json([
                'message' => 'Pilih jam ambil pesanan di toko.',
            ], 422);
        }

        if ($validated['receive_method'] === 'delivery' && trim((string) ($validated['address'] ?? '')) === '') {
            return response()->json([
                'message' => 'Alamat lengkap wajib diisi untuk pengantaran kurir.',
            ], 422);
        }

        if ($validated['receive_method'] === 'delivery' && $validated['payment_method'] === 'Bayar di toko') {
            return response()->json([
                'message' => 'Metode Bayar di toko hanya tersedia untuk pesanan ambil sendiri di outlet.',
            ], 422);
        }

        $isDigital = in_array($validated['payment_method'], ['QRIS', 'E-wallet'], true);
        if ($isDigital && ! $midtrans->isConfigured()) {
            return response()->json([
                'message' => 'Pembayaran digital Midtrans belum siap karena MIDTRANS_SERVER_KEY belum diisi di backend (.env). Silakan pilih Bayar di toko atau hubungi pemilik.',
            ], 503);
        }

        $user = auth('sanctum')->user();

        try {
            $order = DB::transaction(function () use ($validated, $user) {
                $subtotal = 0;
                $lineItems = [];

                foreach ($validated['items'] as $reqItem) {
                    $product = Produk::lockForUpdate()->find($reqItem['produk_id']);
                    if (! $product || ! $product->is_published) {
                        throw new RuntimeException('Salah satu produk tidak tersedia di katalog online.');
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

                $orderCode = 'OB-' . now()->format('Ymd') . '-' . Str::upper(Str::random(5));

                $order = Order::create([
                    'order_code' => $orderCode,
                    'user_id' => $user?->id,
                    'customer_name' => trim($validated['customer_name']),
                    'whatsapp' => trim($validated['whatsapp']),
                    'receive_method' => $validated['receive_method'],
                    'address' => $validated['receive_method'] === 'delivery' ? trim((string) $validated['address']) : null,
                    'landmark' => $validated['receive_method'] === 'delivery' ? trim((string) ($validated['landmark'] ?? '')) ?: null : null,
                    'time_slot' => $validated['time_slot'] ?? '16.00-17.00',
                    'source' => 'online',
                    'status' => 'received',
                    'payment_status' => 'unpaid',
                    'payment_method' => $validated['payment_method'],
                    'subtotal' => $subtotal,
                    'total' => $subtotal,
                    'notes' => trim((string) ($validated['notes'] ?? '')) ?: null,
                ]);

                foreach ($lineItems as $item) {
                    OrderItem::create([
                        ...$item,
                        'order_id' => $order->id,
                    ]);
                }

                return $order;
            });
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        $payment = null;
        if ($isDigital) {
            try {
                $channel = $validated['payment_method'] === 'QRIS' ? 'qris' : 'ewallet';
                $payment = $midtrans->createPayment($order, $channel);
            } catch (RuntimeException $e) {
                return response()->json([
                    'order' => ApiMapper::order($order->fresh(['items', 'payments', 'transaksi'])),
                    'midtrans_error' => $e->getMessage(),
                ], 201);
            }
        }

        return response()->json([
            'order' => ApiMapper::order($order->fresh(['items', 'payments', 'transaksi'])),
            'snap_token' => $payment?->snap_token,
            'redirect_url' => $payment?->redirect_url,
        ], 201);
    }
}
