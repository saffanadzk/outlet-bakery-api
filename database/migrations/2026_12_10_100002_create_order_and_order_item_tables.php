<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order', function (Blueprint $table) {
            $table->id();
            $table->string('order_code', 40)->unique();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('cashier_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('customer_name', 120);
            $table->string('whatsapp', 30)->nullable();
            $table->enum('receive_method', ['pickup', 'delivery'])->default('pickup');
            $table->string('address', 500)->nullable();
            $table->string('landmark', 255)->nullable();
            $table->string('time_slot', 40)->nullable(); // jam ambil / jam antar
            $table->enum('source', ['online', 'store'])->default('online');
            $table->enum('status', ['received', 'preparing', 'ready', 'done', 'cancelled'])->default('received');
            $table->enum('payment_status', ['unpaid', 'pending', 'paid', 'failed', 'expired'])->default('unpaid');
            $table->string('payment_method', 50)->default('QRIS');
            $table->unsignedInteger('subtotal')->default(0);
            $table->unsignedInteger('total')->default(0);
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['source', 'status', 'created_at']);
            $table->index(['user_id', 'created_at']);
        });

        Schema::create('order_item', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('order')->cascadeOnDelete();
            $table->foreignId('produk_id')->constrained('produk')->restrictOnDelete();
            $table->string('product_name', 150);
            $table->unsignedInteger('qty');
            $table->unsignedInteger('unit_price');
            $table->unsignedInteger('subtotal');
            $table->timestamps();

            $table->index('order_id');
            $table->index('produk_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_item');
        Schema::dropIfExists('order');
    }
};
