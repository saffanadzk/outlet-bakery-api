<?php

namespace Tests\Feature;

use App\Models\Inventori;
use App\Models\Produk;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class BakeryApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_customer_can_register_and_login_and_role_guards_enforce_permissions(): void
    {
        $reg = $this->postJson('/api/v1/auth/register', [
            'name' => 'Budi Santoso',
            'email' => 'budi@example.com',
            'phone' => '081299998888',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
        ]);

        $reg->assertStatus(201)
            ->assertJsonPath('user.role', 'customer');

        $customerToken = $reg->json('token');

        // Customer must be blocked from cashier and owner endpoints
        $this->withToken($customerToken)->getJson('/api/v1/cashier/orders')->assertStatus(403);
        $this->withToken($customerToken)->getJson('/api/v1/owner/summary')->assertStatus(403);

        $this->app['auth']->forgetGuards();

        // Cashier login works and cannot access owner routes
        $cashierLogin = $this->postJson('/api/v1/auth/login', [
            'email' => 'kasir@outletbakery.id',
            'password' => 'kasir123',
            'expected_role' => 'cashier',
        ]);
        $cashierLogin->assertStatus(200)->assertJsonPath('user.role', 'cashier');
        $cashierToken = $cashierLogin->json('token');

        $this->app['auth']->forgetGuards();
        $this->withToken($cashierToken)->getJson('/api/v1/cashier/orders')->assertStatus(200);
        $this->withToken($cashierToken)->getJson('/api/v1/owner/summary')->assertStatus(403);

        $this->app['auth']->forgetGuards();

        // Owner login works and accesses owner routes
        $ownerLogin = $this->postJson('/api/v1/auth/login', [
            'email' => 'pemilik@outletbakery.id',
            'password' => 'pemilik123',
            'expected_role' => 'owner',
        ]);
        $ownerLogin->assertStatus(200)->assertJsonPath('user.role', 'owner');
    }

    public function test_customer_can_place_pickup_order_and_stock_decrements(): void
    {
        $login = $this->postJson('/api/v1/auth/login', [
            'email' => 'pelanggan@outletbakery.id',
            'password' => 'pelanggan123',
        ]);
        $token = $login->json('token');

        $product = Produk::where('slug', 'choco-pull-apart')->firstOrFail();
        $initialStock = $product->stock_left;

        // Pickup without time_slot must fail validation
        $this->withToken($token)->postJson('/api/v1/orders', [
            'customer_name' => 'Siti Rahma',
            'whatsapp' => '081234567890',
            'receive_method' => 'pickup',
            'payment_method' => 'Bayar di toko',
            'items' => [['produk_id' => $product->id, 'qty' => 2]],
        ])->assertStatus(422);

        $orderRes = $this->withToken($token)->postJson('/api/v1/orders', [
            'customer_name' => 'Siti Rahma',
            'whatsapp' => '081234567890',
            'receive_method' => 'pickup',
            'time_slot' => '16.00-17.00',
            'payment_method' => 'Bayar di toko',
            'items' => [['produk_id' => $product->id, 'qty' => 2]],
        ]);

        $orderRes->assertStatus(201)
            ->assertJsonPath('order.receive_method', 'pickup')
            ->assertJsonPath('order.time_slot', '16.00-17.00')
            ->assertJsonPath('order.total', $product->price * 2);

        $this->assertEquals($initialStock - 2, $product->fresh()->stock_left);

        // Customer order history shows the order
        $this->withToken($token)
            ->getJson('/api/v1/customer/orders')
            ->assertStatus(200)
            ->assertJsonFragment(['order_code' => $orderRes->json('order.order_code')]);
    }

    public function test_cashier_pos_cash_order_and_status_update(): void
    {
        $token = $this->postJson('/api/v1/auth/login', [
            'email' => 'kasir@outletbakery.id',
            'password' => 'kasir123',
        ])->json('token');

        $product = Produk::where('slug', 'butter-be-mine')->firstOrFail();
        $initialStock = $product->stock_left;

        $posRes = $this->withToken($token)->postJson('/api/v1/cashier/pos-orders', [
            'payment_method' => 'Tunai',
            'cash_received' => 150000,
            'items' => [['produk_id' => $product->id, 'qty' => 3]],
        ]);

        $posRes->assertStatus(201)
            ->assertJsonPath('order.payment_status', 'paid')
            ->assertJsonPath('order.status', 'done')
            ->assertJsonPath('order.transaksi.change_amount', 150000 - ($product->price * 3));

        $this->assertEquals($initialStock - 3, $product->fresh()->stock_left);

        $this->withToken($token)
            ->getJson('/api/v1/cashier/transactions')
            ->assertStatus(200)
            ->assertJsonFragment(['transaction_code' => $posRes->json('order.transaksi.transaction_code')]);
    }

    public function test_owner_can_manage_products_inventory_employees_and_export_reports(): void
    {
        $token = $this->postJson('/api/v1/auth/login', [
            'email' => 'pemilik@outletbakery.id',
            'password' => 'pemilik123',
        ])->json('token');

        $this->withToken($token)
            ->getJson('/api/v1/owner/summary?period=week')
            ->assertStatus(200)
            ->assertJsonStructure([
                'summary' => ['daily_revenue', 'weekly_revenue', 'monthly_revenue', 'period_revenue', 'total_transactions'],
                'top_products',
                'daily_series',
            ]);

        // Export CSV & XLSX
        $csvRes = $this->withToken($token)->get('/api/v1/owner/reports/export?format=csv&period=week');
        $csvRes->assertStatus(200);
        $this->assertStringContainsString('text/csv', (string) $csvRes->headers->get('Content-Type'));

        $xlsxRes = $this->withToken($token)->get('/api/v1/owner/reports/export?format=xlsx&period=week');
        $xlsxRes->assertStatus(200);
        $this->assertStringContainsString('spreadsheetml', (string) $xlsxRes->headers->get('Content-Type'));

        // Inventory movement
        $inv = Inventori::firstOrFail();
        $before = $inv->stock;
        $this->withToken($token)->postJson("/api/v1/owner/inventory/{$inv->id}/movement", [
            'type' => 'in',
            'qty' => 5,
            'notes' => 'Restok mingguan',
        ])->assertStatus(200);
        $this->assertEquals($before + 5, $inv->fresh()->stock);

        // Cashier employee CRUD + disabled account cannot login
        $empRes = $this->withToken($token)->postJson('/api/v1/owner/employees', [
            'name' => 'Kasir Sore',
            'email' => 'kasir.sore@outletbakery.id',
            'phone' => '081355556666',
            'password' => 'kasir456',
        ]);
        $empRes->assertStatus(201);
        $empId = $empRes->json('employee.id');

        $this->withToken($token)->patchJson("/api/v1/owner/employees/{$empId}", [
            'is_active' => false,
        ])->assertStatus(200);

        $this->postJson('/api/v1/auth/login', [
            'email' => 'kasir.sore@outletbakery.id',
            'password' => 'kasir456',
        ])->assertStatus(403);
    }

    public function test_midtrans_snap_allows_all_payment_methods_and_returns_snap_token(): void
    {
        config()->set('services.midtrans.server_key', 'SB-Mid-server-test-key');
        config()->set('services.midtrans.is_production', false);

        Http::fake([
            'https://app.sandbox.midtrans.com/snap/v1/transactions' => Http::response([
                'token' => 'snap-token-123',
                'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v2/vtweb/snap-token-123',
            ], 201),
        ]);

        $login = $this->postJson('/api/v1/auth/login', [
            'email' => 'pelanggan@outletbakery.id',
            'password' => 'pelanggan123',
        ]);
        $token = $login->json('token');
        $product = Produk::where('slug', 'choco-pull-apart')->firstOrFail();

        $orderRes = $this->withToken($token)->postJson('/api/v1/orders', [
            'customer_name' => 'Siti Rahma',
            'whatsapp' => '081234567890',
            'receive_method' => 'pickup',
            'time_slot' => '16.00-17.00',
            'payment_method' => 'E-wallet',
            'items' => [['produk_id' => $product->id, 'qty' => 1]],
        ]);

        $orderRes->assertStatus(201)
            ->assertJsonPath('snap_token', 'snap-token-123')
            ->assertJsonPath('redirect_url', 'https://app.sandbox.midtrans.com/snap/v2/vtweb/snap-token-123')
            ->assertJsonPath('order.latest_payment.snap_token', 'snap-token-123');

        Http::assertSent(function ($request) {
            return $request->url() === 'https://app.sandbox.midtrans.com/snap/v1/transactions'
                && ! array_key_exists('enabled_payments', $request->data());
        });

        $orderId = (int) $orderRes->json('order.id');
        $createRes = $this->withToken($token)->postJson('/api/v1/payments/midtrans/create', [
            'order_id' => $orderId,
            'channel' => 'ewallet',
        ]);

        $createRes->assertStatus(200)
            ->assertJsonPath('snap_token', 'snap-token-123')
            ->assertJsonPath('payment.snap_token', 'snap-token-123')
            ->assertJsonPath('order.latest_payment.snap_token', 'snap-token-123');
    }
}
