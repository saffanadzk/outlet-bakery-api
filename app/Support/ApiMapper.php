<?php

namespace App\Support;

use App\Models\Order;
use App\Models\Produk;
use App\Models\User;

class ApiMapper
{
    public static function user(User $user): array
    {
        $user->loadMissing('role');

        return [
            'id' => (string) $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'role' => $user->role?->name ?? 'customer',
            'role_label' => $user->role?->label ?? 'Pelanggan',
            'is_active' => (bool) $user->is_active,
            'created_at' => $user->created_at?->toISOString(),
        ];
    }

    public static function product(Produk $product): array
    {
        $product->loadMissing('kategori');

        return [
            'id' => (string) $product->id,
            'kategori_id' => (string) $product->kategori_id,
            'category' => $product->kategori?->name ?? 'Roti',
            'name' => $product->name,
            'slug' => $product->slug,
            'description' => $product->description,
            'price' => (int) $product->price,
            'image_url' => $product->image_url,
            'stock_left' => (int) $product->stock_left,
            'is_published' => (bool) $product->is_published,
            'updated_at' => $product->updated_at?->toISOString(),
        ];
    }

    public static function order(Order $order): array
    {
        $order->loadMissing(['items', 'payments', 'transaksi', 'cashier']);

        $latestPayment = $order->payments->sortByDesc('id')->first();

        return [
            'id' => (string) $order->id,
            'order_code' => $order->order_code,
            'user_id' => $order->user_id ? (string) $order->user_id : null,
            'cashier_id' => $order->cashier_id ? (string) $order->cashier_id : null,
            'cashier_name' => $order->cashier?->name,
            'customer_name' => $order->customer_name,
            'whatsapp' => $order->whatsapp,
            'receive_method' => $order->receive_method,
            'address' => $order->address,
            'landmark' => $order->landmark,
            'time_slot' => $order->time_slot,
            'source' => $order->source,
            'status' => $order->status,
            'payment_status' => $order->payment_status,
            'payment_method' => $order->payment_method,
            'subtotal' => (int) $order->subtotal,
            'total' => (int) $order->total,
            'notes' => $order->notes,
            'created_at' => $order->created_at?->toISOString(),
            'items_summary' => $order->items
                ->map(fn ($item) => "{$item->qty} x {$item->product_name}")
                ->implode(', '),
            'order_items' => $order->items->map(fn ($item) => [
                'id' => (string) $item->id,
                'order_id' => (string) $item->order_id,
                'product_id' => (string) $item->produk_id,
                'qty' => (int) $item->qty,
                'price' => (int) $item->unit_price,
                'subtotal' => (int) $item->subtotal,
                'products' => [
                    'name' => $item->product_name,
                ],
            ])->values()->all(),
            'transaksi' => $order->transaksi ? [
                'id' => (string) $order->transaksi->id,
                'transaction_code' => $order->transaksi->transaction_code,
                'type' => $order->transaksi->type,
                'payment_method' => $order->transaksi->payment_method,
                'amount_due' => (int) $order->transaksi->amount_due,
                'amount_paid' => (int) $order->transaksi->amount_paid,
                'change_amount' => (int) $order->transaksi->change_amount,
                'status' => $order->transaksi->status,
                'paid_at' => $order->transaksi->paid_at?->toISOString(),
            ] : null,
            'latest_payment' => $latestPayment ? [
                'id' => (string) $latestPayment->id,
                'gateway' => $latestPayment->gateway,
                'channel' => $latestPayment->channel,
                'midtrans_order_id' => $latestPayment->midtrans_order_id,
                'transaction_status' => $latestPayment->transaction_status,
                'gross_amount' => (int) $latestPayment->gross_amount,
                'qr_url' => $latestPayment->qr_url,
                'qr_string' => $latestPayment->qr_string,
                'snap_token' => $latestPayment->snap_token,
                'redirect_url' => $latestPayment->redirect_url,
                'paid_at' => $latestPayment->paid_at?->toISOString(),
            ] : null,
        ];
    }
}
