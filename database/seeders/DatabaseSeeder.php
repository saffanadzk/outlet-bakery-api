<?php

namespace Database\Seeders;

use App\Models\Inventori;
use App\Models\InventoriMovement;
use App\Models\Kategori;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Produk;
use App\Models\Role;
use App\Models\Transaksi;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $roleCustomer = Role::firstOrCreate(['name' => 'customer'], ['label' => 'Pelanggan']);
        $roleCashier = Role::firstOrCreate(['name' => 'cashier'], ['label' => 'Kasir']);
        $roleOwner = Role::firstOrCreate(['name' => 'owner'], ['label' => 'Pemilik Outlet']);

        $customer = User::updateOrCreate(
            ['email' => 'pelanggan@outletbakery.id'],
            [
                'role_id' => $roleCustomer->id,
                'name' => 'Siti Rahma',
                'phone' => '081234567890',
                'password' => Hash::make('pelanggan123'),
                'is_active' => true,
            ]
        );

        $cashier = User::updateOrCreate(
            ['email' => 'kasir@outletbakery.id'],
            [
                'role_id' => $roleCashier->id,
                'name' => 'Kasir Outlet',
                'phone' => '081200000001',
                'password' => Hash::make('kasir123'),
                'is_active' => true,
            ]
        );

        $owner = User::updateOrCreate(
            ['email' => 'pemilik@outletbakery.id'],
            [
                'role_id' => $roleOwner->id,
                'name' => 'Pemilik Outlet',
                'phone' => '081200000002',
                'password' => Hash::make('pemilik123'),
                'is_active' => true,
            ]
        );

        $catRotiManis = Kategori::updateOrCreate(
            ['slug' => 'roti-manis'],
            ['name' => 'Roti manis', 'description' => 'Roti manis empuk dengan isian dan taburan favorit.', 'sort_order' => 1]
        );
        $catRotiGurih = Kategori::updateOrCreate(
            ['slug' => 'roti-gurih'],
            ['name' => 'Roti gurih', 'description' => 'Roti gurih hangat dan sourdough fermentasi 24 jam.', 'sort_order' => 2]
        );
        $catPastryKue = Kategori::updateOrCreate(
            ['slug' => 'pastry-kue'],
            ['name' => 'Pastry & kue', 'description' => 'Pastry berlapis mentega, cheesecake, dan brownies fudgy.', 'sort_order' => 3]
        );
        $catMinuman = Kategori::updateOrCreate(
            ['slug' => 'minuman'],
            ['name' => 'Minuman', 'description' => 'Kopi, teh tarik, cokelat hangat, dan minuman segar.', 'sort_order' => 4]
        );

        $productsData = [
            // Roti manis
            [
                'kategori_id' => $catRotiManis->id,
                'name' => 'Choco Pull-Apart',
                'slug' => 'choco-pull-apart',
                'description' => 'Sobek, celup, ulangi',
                'price' => 32000,
                'image_url' => '/images/roti-cokelat.jpg',
                'stock_left' => 14,
                'is_published' => true,
            ],
            [
                'kategori_id' => $catRotiManis->id,
                'name' => 'Cheesy Cloud',
                'slug' => 'cheesy-cloud',
                'description' => 'Keju parut di atas awan susu',
                'price' => 28000,
                'image_url' => '/images/roti-keju.jpg',
                'stock_left' => 16,
                'is_published' => true,
            ],
            [
                'kategori_id' => $catRotiManis->id,
                'name' => 'Cinnamon Hug',
                'slug' => 'cinnamon-hug',
                'description' => 'Dipanggang jam 6, habis sebelum siang',
                'price' => 38000,
                'image_url' => '/images/croissant.jpg',
                'stock_left' => 10,
                'is_published' => true,
            ],
            [
                'kategori_id' => $catRotiManis->id,
                'name' => 'Spud Puff Donut',
                'slug' => 'spud-puff-donut',
                'description' => 'Donat kentang, empuknya bikin lupa diet',
                'price' => 22000,
                'image_url' => '/images/donut-chocoberry.jpg',
                'stock_left' => 18,
                'is_published' => true,
            ],

            // Roti gurih
            [
                'kategori_id' => $catRotiGurih->id,
                'name' => 'Abon Rendezvous',
                'slug' => 'abon-rendezvous',
                'description' => 'Abon sapi, mayones tipis, pertemuan manis',
                'price' => 30000,
                'image_url' => '/images/smoked-beef.jpg',
                'stock_left' => 12,
                'is_published' => true,
            ],
            [
                'kategori_id' => $catRotiGurih->id,
                'name' => 'Sausage Rollercoaster',
                'slug' => 'sausage-rollercoaster',
                'description' => 'Sosis, saus tomat, keju, seru dari gigitan pertama',
                'price' => 32000,
                'image_url' => '/images/smoked-beef.jpg',
                'stock_left' => 15,
                'is_published' => true,
            ],
            [
                'kategori_id' => $catRotiGurih->id,
                'name' => 'Tuna Tango',
                'slug' => 'tuna-tango',
                'description' => 'Tuna mayo, daun bawang, bikin goyang lidah',
                'price' => 34000,
                'image_url' => '/images/baguette.jpg',
                'stock_left' => 9,
                'is_published' => true,
            ],
            [
                'kategori_id' => $catRotiGurih->id,
                'name' => 'Sourdough Sensei',
                'slug' => 'sourdough-sensei',
                'description' => 'Fermentasi 24 jam, kerak renyah, sabar itu enak (utuh)',
                'price' => 75000,
                'image_url' => '/images/baguette.jpg',
                'stock_left' => 6,
                'is_published' => true,
            ],

            // Pastry & kue
            [
                'kategori_id' => $catPastryKue->id,
                'name' => 'Butter Be Mine',
                'slug' => 'butter-be-mine',
                'description' => 'Croissant berlapis, wangi mentega',
                'price' => 38000,
                'image_url' => '/images/croissant.jpg',
                'stock_left' => 14,
                'is_published' => true,
            ],
            [
                'kategori_id' => $catPastryKue->id,
                'name' => 'Choco Twins',
                'slug' => 'choco-twins',
                'description' => 'Pain au chocolat, dua batang cokelat, nol penyesalan',
                'price' => 42000,
                'image_url' => '/images/roti-cokelat.jpg',
                'stock_left' => 11,
                'is_published' => true,
            ],
            [
                'kategori_id' => $catPastryKue->id,
                'name' => 'Cheesecake Cloud Nine',
                'slug' => 'cheesecake-cloud-nine',
                'description' => 'Lembut, base biskuit, bukan mimpi',
                'price' => 48000,
                'image_url' => '/images/roti-keju.jpg',
                'stock_left' => 8,
                'is_published' => true,
            ],
            [
                'kategori_id' => $catPastryKue->id,
                'name' => 'Brownie Bestie',
                'slug' => 'brownie-bestie',
                'description' => 'Fudgy, topping kacang, teman curhat',
                'price' => 35000,
                'image_url' => '/images/donut-chocoberry.jpg',
                'stock_left' => 12,
                'is_published' => true,
            ],

            // Minuman
            [
                'kategori_id' => $catMinuman->id,
                'name' => 'Aren Awakening',
                'slug' => 'aren-awakening',
                'description' => 'Kopi susu gula aren, bangunin semangat',
                'price' => 32000,
                'image_url' => '/images/hero.jpg',
                'stock_left' => 25,
                'is_published' => true,
            ],
            [
                'kategori_id' => $catMinuman->id,
                'name' => 'Tarik Me Closer',
                'slug' => 'tarik-me-closer',
                'description' => 'Teh tarik hangat, manis pas',
                'price' => 28000,
                'image_url' => '/images/hero.jpg',
                'stock_left' => 20,
                'is_published' => true,
            ],
            [
                'kategori_id' => $catMinuman->id,
                'name' => 'Cocoa Cuddle',
                'slug' => 'cocoa-cuddle',
                'description' => 'Cokelat panas, pasangan croissant',
                'price' => 35000,
                'image_url' => '/images/hero.jpg',
                'stock_left' => 20,
                'is_published' => true,
            ],
            [
                'kategori_id' => $catMinuman->id,
                'name' => 'Citrus Splash',
                'slug' => 'citrus-splash',
                'description' => 'Es jeruk peras, segar tanpa drama',
                'price' => 25000,
                'image_url' => '/images/hero.jpg',
                'stock_left' => 22,
                'is_published' => true,
            ],
            [
                'kategori_id' => $catMinuman->id,
                'name' => 'Rona Merah',
                'slug' => 'rona-merah',
                'description' => 'Stroberi, soda, es batu. Pipi merah, hati senang',
                'price' => 32000,
                'image_url' => '/images/hero.jpg',
                'stock_left' => 18,
                'is_published' => true,
            ],
            [
                'kategori_id' => $catMinuman->id,
                'name' => 'Jahe No Cap',
                'slug' => 'jahe-no-cap',
                'description' => 'Jahe merah, madu, lemon. Hangat beneran, bukan hype',
                'price' => 28000,
                'image_url' => '/images/hero.jpg',
                'stock_left' => 20,
                'is_published' => true,
            ],
        ];

        $products = [];
        foreach ($productsData as $item) {
            $products[$item['slug']] = Produk::updateOrCreate(['slug' => $item['slug']], $item);
        }

        if (Inventori::count() === 0) {
            $materials = [
                ['name' => 'Tepung terigu protein tinggi', 'category' => 'bahan_baku', 'stock' => 24, 'capacity' => 50, 'min_stock' => 10, 'unit' => 'kg', 'cost_per_unit' => 14500],
                ['name' => 'Gula pasir', 'category' => 'bahan_baku', 'stock' => 14, 'capacity' => 25, 'min_stock' => 5, 'unit' => 'kg', 'cost_per_unit' => 16000],
                ['name' => 'Mentega unsalted', 'category' => 'bahan_baku', 'stock' => 8, 'capacity' => 20, 'min_stock' => 5, 'unit' => 'kg', 'cost_per_unit' => 95000],
                ['name' => 'Cokelat batang', 'category' => 'bahan_baku', 'stock' => 3.5, 'capacity' => 15, 'min_stock' => 4, 'unit' => 'kg', 'cost_per_unit' => 75000],
                ['name' => 'Keju cheddar blok', 'category' => 'bahan_baku', 'stock' => 6, 'capacity' => 12, 'min_stock' => 3, 'unit' => 'kg', 'cost_per_unit' => 82000],
                ['name' => 'Kotak kemasan bakery', 'category' => 'kemasan', 'stock' => 120, 'capacity' => 300, 'min_stock' => 50, 'unit' => 'pcs', 'cost_per_unit' => 1500],
            ];

            foreach ($materials as $mat) {
                $inv = Inventori::create($mat);
                InventoriMovement::create([
                    'inventori_id' => $inv->id,
                    'user_id' => $owner->id,
                    'type' => 'in',
                    'qty' => $inv->stock,
                    'stock_before' => 0,
                    'stock_after' => $inv->stock,
                    'notes' => 'Stok awal outlet',
                ]);
            }
        }

        if (Order::count() === 0) {
            $seedOrders = [
                [
                    'order_code' => 'OB-' . now()->format('Ymd') . '-001',
                    'user_id' => $customer->id,
                    'cashier_id' => null,
                    'customer_name' => $customer->name,
                    'whatsapp' => $customer->phone,
                    'receive_method' => 'pickup',
                    'time_slot' => '16.00-17.00',
                    'source' => 'online',
                    'status' => 'received',
                    'payment_status' => 'unpaid',
                    'payment_method' => 'Bayar di toko',
                    'created_at' => now()->subHours(2),
                    'items' => [
                        ['slug' => 'choco-pull-apart', 'qty' => 2],
                        ['slug' => 'butter-be-mine', 'qty' => 1],
                    ],
                ],
                [
                    'order_code' => 'OB-' . now()->format('Ymd') . '-002',
                    'user_id' => null,
                    'cashier_id' => $cashier->id,
                    'customer_name' => 'Pelanggan Toko',
                    'whatsapp' => null,
                    'receive_method' => 'pickup',
                    'time_slot' => null,
                    'source' => 'store',
                    'status' => 'done',
                    'payment_status' => 'paid',
                    'payment_method' => 'Tunai',
                    'created_at' => now()->subHours(3),
                    'items' => [
                        ['slug' => 'cheesy-cloud', 'qty' => 3],
                        ['slug' => 'abon-rendezvous', 'qty' => 2],
                    ],
                ],
                [
                    'order_code' => 'OB-' . now()->subDay()->format('Ymd') . '-003',
                    'user_id' => $customer->id,
                    'cashier_id' => $cashier->id,
                    'customer_name' => $customer->name,
                    'whatsapp' => $customer->phone,
                    'receive_method' => 'delivery',
                    'address' => 'Jl. Melati No. 12',
                    'landmark' => 'Depan taman komplek',
                    'time_slot' => '17.00-18.00',
                    'source' => 'online',
                    'status' => 'done',
                    'payment_status' => 'paid',
                    'payment_method' => 'QRIS',
                    'created_at' => now()->subDay()->setHour(15),
                    'items' => [
                        ['slug' => 'spud-puff-donut', 'qty' => 2],
                        ['slug' => 'sourdough-sensei', 'qty' => 1],
                    ],
                ],
                [
                    'order_code' => 'OB-' . now()->subDays(3)->format('Ymd') . '-004',
                    'user_id' => null,
                    'cashier_id' => $cashier->id,
                    'customer_name' => 'Pelanggan Toko',
                    'whatsapp' => null,
                    'receive_method' => 'pickup',
                    'time_slot' => null,
                    'source' => 'store',
                    'status' => 'done',
                    'payment_status' => 'paid',
                    'payment_method' => 'Tunai',
                    'created_at' => now()->subDays(3)->setHour(11),
                    'items' => [
                        ['slug' => 'choco-twins', 'qty' => 2],
                        ['slug' => 'aren-awakening', 'qty' => 2],
                    ],
                ],
            ];

            foreach ($seedOrders as $seed) {
                $total = 0;
                $itemsToInsert = [];
                foreach ($seed['items'] as $entry) {
                    $prod = $products[$entry['slug']];
                    $sub = $prod->price * $entry['qty'];
                    $total += $sub;
                    $itemsToInsert[] = [
                        'produk_id' => $prod->id,
                        'product_name' => $prod->name,
                        'qty' => $entry['qty'],
                        'unit_price' => $prod->price,
                        'subtotal' => $sub,
                    ];
                }

                $order = Order::create([
                    'order_code' => $seed['order_code'],
                    'user_id' => $seed['user_id'],
                    'cashier_id' => $seed['cashier_id'],
                    'customer_name' => $seed['customer_name'],
                    'whatsapp' => $seed['whatsapp'],
                    'receive_method' => $seed['receive_method'],
                    'address' => $seed['address'] ?? null,
                    'landmark' => $seed['landmark'] ?? null,
                    'time_slot' => $seed['time_slot'],
                    'source' => $seed['source'],
                    'status' => $seed['status'],
                    'payment_status' => $seed['payment_status'],
                    'payment_method' => $seed['payment_method'],
                    'subtotal' => $total,
                    'total' => $total,
                    'created_at' => $seed['created_at'],
                    'updated_at' => $seed['created_at'],
                ]);

                foreach ($itemsToInsert as $itemRow) {
                    OrderItem::create([
                        ...$itemRow,
                        'order_id' => $order->id,
                        'created_at' => $seed['created_at'],
                        'updated_at' => $seed['created_at'],
                    ]);
                }

                if ($seed['payment_status'] === 'paid') {
                    $trx = Transaksi::create([
                        'order_id' => $order->id,
                        'cashier_id' => $seed['cashier_id'],
                        'transaction_code' => 'TRX-' . Str::upper(Str::random(8)),
                        'type' => $seed['source'] === 'store' ? 'pos' : 'online',
                        'payment_method' => $seed['payment_method'],
                        'amount_due' => $total,
                        'amount_paid' => $total,
                        'change_amount' => 0,
                        'status' => 'completed',
                        'paid_at' => $seed['created_at'],
                        'created_at' => $seed['created_at'],
                        'updated_at' => $seed['created_at'],
                    ]);

                    Payment::create([
                        'order_id' => $order->id,
                        'transaksi_id' => $trx->id,
                        'gateway' => $seed['payment_method'] === 'Tunai' ? 'cash' : 'midtrans',
                        'channel' => strtolower($seed['payment_method']),
                        'transaction_status' => 'settlement',
                        'gross_amount' => $total,
                        'paid_at' => $seed['created_at'],
                        'created_at' => $seed['created_at'],
                        'updated_at' => $seed['created_at'],
                    ]);
                }
            }
        }
    }
}
