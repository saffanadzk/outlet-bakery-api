<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Inventori;
use App\Models\InventoriMovement;
use App\Models\Kategori;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Produk;
use App\Models\Role;
use App\Models\User;
use App\Services\ReportExportService;
use App\Support\ApiMapper;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OwnerController extends Controller
{
    private function resolveDateWindow(Request $request): array
    {
        $period = (string) $request->query('period', 'today');
        $now = now()->timezone('Asia/Jakarta');

        if ($period === 'custom' && $request->filled('start_date') && $request->filled('end_date')) {
            $start = Carbon::parse((string) $request->query('start_date'), 'Asia/Jakarta')->startOfDay();
            $end = Carbon::parse((string) $request->query('end_date'), 'Asia/Jakarta')->endOfDay();
            if ($end->lt($start)) {
                [$start, $end] = [$end->copy()->startOfDay(), $start->copy()->endOfDay()];
            }
            $label = $start->format('d M Y') . ' - ' . $end->format('d M Y');
            return [$start, $end, $label, 'custom'];
        }

        if ($period === 'week') {
            $start = $now->copy()->subDays(6)->startOfDay();
            $end = $now->copy()->endOfDay();
            return [$start, $end, '7 Hari Terakhir', 'week'];
        }

        if ($period === 'month') {
            $start = $now->copy()->startOfMonth()->startOfDay();
            $end = $now->copy()->endOfDay();
            return [$start, $end, 'Bulan Ini (' . $now->translatedFormat('F Y') . ')', 'month'];
        }

        $start = $now->copy()->startOfDay();
        $end = $now->copy()->endOfDay();
        return [$start, $end, 'Hari Ini (' . $now->format('d M Y') . ')', 'today'];
    }

    private function buildReportPayload(Request $request): array
    {
        [$start, $end, $periodLabel, $period] = $this->resolveDateWindow($request);
        $now = now()->timezone('Asia/Jakarta');

        $baseValid = fn () => Order::where('status', '!=', 'cancelled')
            ->where(function ($q) {
                $q->where('payment_status', 'paid')->orWhere('source', 'online');
            });

        $dailyRevenue = (int) $baseValid()
            ->whereBetween('created_at', [$now->copy()->startOfDay(), $now->copy()->endOfDay()])
            ->sum('total');

        $weeklyRevenue = (int) $baseValid()
            ->whereBetween('created_at', [$now->copy()->subDays(6)->startOfDay(), $now->copy()->endOfDay()])
            ->sum('total');

        $monthlyRevenue = (int) $baseValid()
            ->whereBetween('created_at', [$now->copy()->startOfMonth()->startOfDay(), $now->copy()->endOfDay()])
            ->sum('total');

        $periodOrders = Order::with(['items', 'payments', 'transaksi', 'cashier'])
            ->where('status', '!=', 'cancelled')
            ->where(function ($q) {
                $q->where('payment_status', 'paid')->orWhere('source', 'online');
            })
            ->whereBetween('created_at', [$start, $end])
            ->orderByDesc('created_at')
            ->get();

        $periodRevenue = (int) $periodOrders->sum('total');
        $totalTransactions = $periodOrders->count();
        $itemsSold = (int) $periodOrders->sum(fn (Order $o) => $o->items->sum('qty'));
        $averagePerTransaction = $totalTransactions > 0 ? (int) round($periodRevenue / $totalTransactions) : 0;

        // Top products in period
        $orderIds = $periodOrders->pluck('id');
        $topProducts = [];
        if ($orderIds->isNotEmpty()) {
            $topRows = OrderItem::select(
                'produk_id',
                DB::raw('MAX(product_name) as product_name'),
                DB::raw('SUM(qty) as sold_qty'),
                DB::raw('SUM(subtotal) as revenue')
            )
                ->whereIn('order_id', $orderIds)
                ->groupBy('produk_id')
                ->orderByDesc('sold_qty')
                ->limit(10)
                ->get();

            $productCategories = Produk::with('kategori')->whereIn('id', $topRows->pluck('produk_id'))->get()->keyBy('id');
            foreach ($topRows as $row) {
                $prod = $productCategories->get($row->produk_id);
                $topProducts[] = [
                    'product_id' => (string) $row->produk_id,
                    'name' => $prod?->name ?? $row->product_name,
                    'category' => $prod?->kategori?->name ?? 'Roti',
                    'sold_qty' => (int) $row->sold_qty,
                    'revenue' => (int) $row->revenue,
                ];
            }
        }

        // Daily chart series across selected range
        $chartStart = $period === 'today' ? $now->copy()->subDays(6)->startOfDay() : $start->copy()->startOfDay();
        $chartEnd = $end->copy()->endOfDay();
        if ($chartStart->diffInDays($chartEnd) > 31) {
            $chartStart = $chartEnd->copy()->subDays(30)->startOfDay();
        }

        $chartOrders = Order::with('items')
            ->where('status', '!=', 'cancelled')
            ->where(function ($q) {
                $q->where('payment_status', 'paid')->orWhere('source', 'online');
            })
            ->whereBetween('created_at', [$chartStart, $chartEnd])
            ->get();

        $dailySeries = [];
        foreach (CarbonPeriod::create($chartStart, $chartEnd) as $date) {
            $dateKey = $date->format('Y-m-d');
            $dayOrders = $chartOrders->filter(
                fn (Order $o) => $o->created_at?->timezone('Asia/Jakarta')->format('Y-m-d') === $dateKey
            );
            $dailySeries[] = [
                'date_key' => $dateKey,
                'label' => $date->format('d/m'),
                'revenue' => (int) $dayOrders->sum('total'),
                'transactions' => $dayOrders->count(),
                'items' => (int) $dayOrders->sum(fn (Order $o) => $o->items->sum('qty')),
            ];
        }

        // Hourly breakdown for selected end date / today
        $hourlyBuckets = [];
        for ($h = 7; $h <= 20; $h++) {
            $hourlyBuckets[$h] = ['hour' => str_pad((string) $h, 2, '0', STR_PAD_LEFT), 'items' => 0, 'revenue' => 0];
        }
        foreach ($periodOrders as $o) {
            $hour = (int) $o->created_at?->timezone('Asia/Jakarta')->format('H');
            if (isset($hourlyBuckets[$hour])) {
                $hourlyBuckets[$hour]['items'] += (int) $o->items->sum('qty');
                $hourlyBuckets[$hour]['revenue'] += (int) $o->total;
            }
        }

        $storeOrders = $periodOrders->where('source', 'store');
        $onlineOrders = $periodOrders->where('source', 'online');
        $pickupOrders = $onlineOrders->where('receive_method', 'pickup');
        $deliveryOrders = $onlineOrders->where('receive_method', 'delivery');

        $paymentBreakdown = $periodOrders
            ->groupBy('payment_method')
            ->map(fn ($group, $method) => [
                'method' => $method,
                'count' => $group->count(),
                'total' => (int) $group->sum('total'),
            ])
            ->values()
            ->all();

        $inventori = Inventori::all()
            ->sortBy(fn (Inventori $i) => $i->stock / max(1, (float) $i->capacity))
            ->values()
            ->map(fn (Inventori $i) => [
            'id' => (string) $i->id,
            'name' => $i->name,
            'category' => $i->category,
            'stock' => (float) $i->stock,
            'capacity' => (float) $i->capacity,
            'min_stock' => (float) $i->min_stock,
            'unit' => $i->unit,
            'cost_per_unit' => (int) $i->cost_per_unit,
        ])->all();

        return [
            'period' => $period,
            'period_label' => $periodLabel,
            'start_date' => $start->toDateString(),
            'end_date' => $end->toDateString(),
            'summary' => [
                'daily_revenue' => $dailyRevenue,
                'weekly_revenue' => $weeklyRevenue,
                'monthly_revenue' => $monthlyRevenue,
                'period_revenue' => $periodRevenue,
                'total_transactions' => $totalTransactions,
                'items_sold' => $itemsSold,
                'average_per_transaction' => $averagePerTransaction,
            ],
            'channels' => [
                'store_count' => $storeOrders->count(),
                'store_revenue' => (int) $storeOrders->sum('total'),
                'online_count' => $onlineOrders->count(),
                'online_revenue' => (int) $onlineOrders->sum('total'),
                'pickup_count' => $pickupOrders->count(),
                'delivery_count' => $deliveryOrders->count(),
            ],
            'payment_breakdown' => $paymentBreakdown,
            'top_products' => $topProducts,
            'daily_series' => $dailySeries,
            'hourly_series' => array_values($hourlyBuckets),
            'inventori' => $inventori,
            'orders' => $periodOrders->map(fn (Order $o) => ApiMapper::order($o))->values()->all(),
        ];
    }

    public function summary(Request $request): JsonResponse
    {
        return response()->json($this->buildReportPayload($request));
    }

    public function exportReport(Request $request, ReportExportService $exporter): StreamedResponse
    {
        $validated = $request->validate([
            'format' => ['nullable', Rule::in(['csv', 'xlsx'])],
        ]);
        $format = $validated['format'] ?? 'csv';
        $payload = $this->buildReportPayload($request);
        return $exporter->streamReport($payload, $format);
    }

    public function transactions(Request $request): JsonResponse
    {
        $query = Order::with(['items', 'payments', 'transaksi', 'cashier'])
            ->orderByDesc('created_at');

        if ($request->filled('start_date')) {
            $query->whereDate('created_at', '>=', (string) $request->query('start_date'));
        }
        if ($request->filled('end_date')) {
            $query->whereDate('created_at', '<=', (string) $request->query('end_date'));
        }
        if ($status = trim((string) $request->query('status', ''))) {
            $query->where('status', $status);
        }
        if ($payStatus = trim((string) $request->query('payment_status', ''))) {
            $query->where('payment_status', $payStatus);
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

        $orders = $query->limit(300)->get();

        return response()->json([
            'orders' => $orders->map(fn (Order $o) => ApiMapper::order($o))->values(),
        ]);
    }

    // --- Produk & Kategori CRUD ---

    public function products(): JsonResponse
    {
        $products = Produk::with('kategori')->orderBy('name')->get();
        $categories = Kategori::orderBy('sort_order')->orderBy('name')->get();

        return response()->json([
            'products' => $products->map(fn (Produk $p) => ApiMapper::product($p))->values(),
            'categories' => $categories->map(fn (Kategori $c) => [
                'id' => (string) $c->id,
                'name' => $c->name,
                'slug' => $c->slug,
                'description' => $c->description,
                'sort_order' => (int) $c->sort_order,
            ])->values(),
        ]);
    }

    public function storeProduct(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'kategori_id' => ['required', 'integer', 'exists:kategori,id'],
            'name' => ['required', 'string', 'min:2', 'max:150'],
            'description' => ['nullable', 'string', 'max:1000'],
            'price' => ['required', 'integer', 'min:500', 'max:10000000'],
            'image_url' => ['nullable', 'string', 'max:255'],
            'stock_left' => ['required', 'integer', 'min:0', 'max:100000'],
            'is_published' => ['boolean'],
        ]);

        $baseSlug = Str::slug($validated['name']);
        $slug = $baseSlug;
        $counter = 1;
        while (Produk::where('slug', $slug)->exists()) {
            $slug = $baseSlug . '-' . $counter++;
        }

        $product = Produk::create([
            'kategori_id' => $validated['kategori_id'],
            'name' => trim($validated['name']),
            'slug' => $slug,
            'description' => trim((string) ($validated['description'] ?? '')) ?: null,
            'price' => $validated['price'],
            'image_url' => trim((string) ($validated['image_url'] ?? '')) ?: null,
            'stock_left' => $validated['stock_left'],
            'is_published' => $validated['is_published'] ?? true,
        ]);

        return response()->json([
            'product' => ApiMapper::product($product->fresh('kategori')),
        ], 201);
    }

    public function updateProduct(Request $request, int $id): JsonResponse
    {
        $product = Produk::findOrFail($id);

        $validated = $request->validate([
            'kategori_id' => ['sometimes', 'integer', 'exists:kategori,id'],
            'name' => ['sometimes', 'string', 'min:2', 'max:150'],
            'description' => ['nullable', 'string', 'max:1000'],
            'price' => ['sometimes', 'integer', 'min:500', 'max:10000000'],
            'image_url' => ['nullable', 'string', 'max:255'],
            'stock_left' => ['sometimes', 'integer', 'min:0', 'max:100000'],
            'is_published' => ['sometimes', 'boolean'],
        ]);

        $product->fill($validated);
        $product->save();

        return response()->json([
            'product' => ApiMapper::product($product->fresh('kategori')),
        ]);
    }

    public function destroyProduct(int $id): JsonResponse
    {
        $product = Produk::findOrFail($id);
        if ($product->orderItems()->exists()) {
            return response()->json([
                'message' => 'Produk sudah memiliki riwayat transaksi sehingga tidak dapat dihapus. Nonaktifkan tampilan katalog saja.',
            ], 409);
        }

        $product->delete();
        return response()->json(['message' => 'Produk berhasil dihapus.']);
    }

    // --- Inventori & Inventori Movement ---

    public function inventory(): JsonResponse
    {
        $items = Inventori::all()
            ->sortBy(fn (Inventori $i) => $i->stock / max(1, (float) $i->capacity))
            ->values();
        $movements = InventoriMovement::with(['inventori', 'user'])
            ->orderByDesc('created_at')
            ->limit(50)
            ->get();

        return response()->json([
            'ingredients' => $items->map(fn (Inventori $i) => [
                'id' => (string) $i->id,
                'name' => $i->name,
                'category' => $i->category,
                'stock' => (float) $i->stock,
                'capacity' => (float) $i->capacity,
                'min_stock' => (float) $i->min_stock,
                'unit' => $i->unit,
                'cost_per_unit' => (int) $i->cost_per_unit,
            ])->values(),
            'movements' => $movements->map(fn (InventoriMovement $m) => [
                'id' => (string) $m->id,
                'inventori_id' => (string) $m->inventori_id,
                'inventori_name' => $m->inventori?->name,
                'unit' => $m->inventori?->unit,
                'user_name' => $m->user?->name ?? 'Sistem',
                'type' => $m->type,
                'qty' => (float) $m->qty,
                'stock_before' => (float) $m->stock_before,
                'stock_after' => (float) $m->stock_after,
                'notes' => $m->notes,
                'created_at' => $m->created_at?->toISOString(),
            ])->values(),
        ]);
    }

    public function storeInventory(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:150', Rule::unique('inventori', 'name')],
            'category' => ['required', Rule::in(['bahan_baku', 'kemasan', 'lainnya'])],
            'stock' => ['required', 'numeric', 'min:0'],
            'capacity' => ['required', 'numeric', 'min:1'],
            'min_stock' => ['required', 'numeric', 'min:0'],
            'unit' => ['required', 'string', 'max:30'],
            'cost_per_unit' => ['nullable', 'integer', 'min:0'],
        ]);

        $owner = $request->user();

        $item = DB::transaction(function () use ($validated, $owner) {
            $inv = Inventori::create([
                'name' => trim($validated['name']),
                'category' => $validated['category'],
                'stock' => $validated['stock'],
                'capacity' => $validated['capacity'],
                'min_stock' => $validated['min_stock'],
                'unit' => trim($validated['unit']),
                'cost_per_unit' => (int) ($validated['cost_per_unit'] ?? 0),
            ]);

            if ($inv->stock > 0) {
                InventoriMovement::create([
                    'inventori_id' => $inv->id,
                    'user_id' => $owner->id,
                    'type' => 'in',
                    'qty' => $inv->stock,
                    'stock_before' => 0,
                    'stock_after' => $inv->stock,
                    'notes' => 'Penambahan bahan baku baru',
                ]);
            }

            return $inv;
        });

        return response()->json([
            'ingredient' => [
                'id' => (string) $item->id,
                'name' => $item->name,
                'category' => $item->category,
                'stock' => (float) $item->stock,
                'capacity' => (float) $item->capacity,
                'min_stock' => (float) $item->min_stock,
                'unit' => $item->unit,
                'cost_per_unit' => (int) $item->cost_per_unit,
            ],
        ], 201);
    }

    public function recordInventoryMovement(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'type' => ['required', Rule::in(['in', 'out', 'adjustment'])],
            'qty' => ['required', 'numeric', 'min:0.01'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $owner = $request->user();

        try {
            $item = DB::transaction(function () use ($id, $validated, $owner) {
                $inv = Inventori::lockForUpdate()->findOrFail($id);
                $before = (float) $inv->stock;
                $qty = (float) $validated['qty'];

                if ($validated['type'] === 'in') {
                    $after = $before + $qty;
                } elseif ($validated['type'] === 'out') {
                    if ($before < $qty) {
                        throw new RuntimeException("Stok {$inv->name} hanya tersisa {$before} {$inv->unit}.");
                    }
                    $after = $before - $qty;
                } else {
                    $after = $qty;
                }

                $inv->stock = $after;
                $inv->save();

                InventoriMovement::create([
                    'inventori_id' => $inv->id,
                    'user_id' => $owner->id,
                    'type' => $validated['type'],
                    'qty' => $qty,
                    'stock_before' => $before,
                    'stock_after' => $after,
                    'notes' => trim((string) ($validated['notes'] ?? '')) ?: null,
                ]);

                return $inv;
            });
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'ingredient' => [
                'id' => (string) $item->id,
                'name' => $item->name,
                'category' => $item->category,
                'stock' => (float) $item->stock,
                'capacity' => (float) $item->capacity,
                'min_stock' => (float) $item->min_stock,
                'unit' => $item->unit,
                'cost_per_unit' => (int) $item->cost_per_unit,
            ],
        ]);
    }

    // --- Employee Management (Akun Kasir) ---

    public function employees(): JsonResponse
    {
        $cashierRole = Role::where('name', 'cashier')->firstOrFail();
        $employees = User::with('role')
            ->where('role_id', $cashierRole->id)
            ->orderByDesc('created_at')
            ->get();

        return response()->json([
            'employees' => $employees->map(fn (User $u) => ApiMapper::user($u))->values(),
        ]);
    }

    public function storeEmployee(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['required', 'string', 'email', 'max:150', Rule::unique('users', 'email')],
            'phone' => ['nullable', 'string', 'max:30'],
            'password' => ['required', 'string', 'min:6'],
        ]);

        $cashierRole = Role::where('name', 'cashier')->firstOrFail();

        $user = User::create([
            'role_id' => $cashierRole->id,
            'name' => trim($validated['name']),
            'email' => strtolower(trim($validated['email'])),
            'phone' => trim((string) ($validated['phone'] ?? '')) ?: null,
            'password' => $validated['password'],
            'is_active' => true,
        ]);

        return response()->json([
            'employee' => ApiMapper::user($user->fresh('role')),
        ], 201);
    }

    public function updateEmployee(Request $request, int $id): JsonResponse
    {
        $cashierRole = Role::where('name', 'cashier')->firstOrFail();
        $employee = User::where('role_id', $cashierRole->id)->findOrFail($id);

        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'min:2', 'max:120'],
            'email' => ['sometimes', 'string', 'email', 'max:150', Rule::unique('users', 'email')->ignore($employee->id)],
            'phone' => ['nullable', 'string', 'max:30'],
            'password' => ['nullable', 'string', 'min:6'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        if (isset($validated['name'])) {
            $employee->name = trim($validated['name']);
        }
        if (isset($validated['email'])) {
            $employee->email = strtolower(trim($validated['email']));
        }
        if (array_key_exists('phone', $validated)) {
            $employee->phone = trim((string) ($validated['phone'] ?? '')) ?: null;
        }
        if (! empty($validated['password'])) {
            $employee->password = $validated['password'];
        }
        if (isset($validated['is_active'])) {
            $employee->is_active = (bool) $validated['is_active'];
            if (! $employee->is_active) {
                $employee->tokens()->delete();
            }
        }

        $employee->save();

        return response()->json([
            'employee' => ApiMapper::user($employee->fresh('role')),
        ]);
    }

    public function destroyEmployee(int $id): JsonResponse
    {
        $cashierRole = Role::where('name', 'cashier')->firstOrFail();
        $employee = User::where('role_id', $cashierRole->id)->findOrFail($id);

        if (Order::where('cashier_id', $employee->id)->exists()) {
            return response()->json([
                'message' => 'Akun kasir memiliki riwayat transaksi. Nonaktifkan akun saja.',
            ], 409);
        }

        $employee->tokens()->delete();
        $employee->delete();

        return response()->json(['message' => 'Akun kasir dihapus.']);
    }
}
