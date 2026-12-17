<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transaksi', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('order')->cascadeOnDelete();
            $table->foreignId('cashier_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('transaction_code', 50)->unique();
            $table->enum('type', ['pos', 'online'])->default('pos');
            $table->string('payment_method', 50);
            $table->unsignedInteger('amount_due');
            $table->unsignedInteger('amount_paid')->default(0);
            $table->unsignedInteger('change_amount')->default(0);
            $table->enum('status', ['pending', 'completed', 'cancelled'])->default('pending');
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
            $table->index('order_id');
        });

        Schema::create('payment', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('order')->cascadeOnDelete();
            $table->foreignId('transaksi_id')->nullable()->constrained('transaksi')->nullOnDelete();
            $table->enum('gateway', ['cash', 'midtrans'])->default('cash');
            $table->string('channel', 50);
            $table->string('midtrans_order_id', 80)->nullable()->unique();
            $table->string('midtrans_transaction_id', 100)->nullable();
            $table->string('transaction_status', 50)->default('pending');
            $table->unsignedInteger('gross_amount');
            $table->text('qr_url')->nullable();
            $table->text('qr_string')->nullable();
            $table->string('snap_token', 255)->nullable();
            $table->text('redirect_url')->nullable();
            $table->json('raw_payload')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();

            $table->index(['order_id', 'transaction_status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment');
        Schema::dropIfExists('transaksi');
    }
};
