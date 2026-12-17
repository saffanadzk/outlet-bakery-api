<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventori', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150)->unique();
            $table->enum('category', ['bahan_baku', 'kemasan', 'lainnya'])->default('bahan_baku');
            $table->decimal('stock', 10, 2)->default(0);
            $table->decimal('capacity', 10, 2)->default(100);
            $table->decimal('min_stock', 10, 2)->default(5);
            $table->string('unit', 30)->default('kg');
            $table->unsignedInteger('cost_per_unit')->default(0);
            $table->timestamps();
        });

        Schema::create('inventori_movement', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inventori_id')->constrained('inventori')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->enum('type', ['in', 'out', 'adjustment']);
            $table->decimal('qty', 10, 2);
            $table->decimal('stock_before', 10, 2);
            $table->decimal('stock_after', 10, 2);
            $table->string('notes', 255)->nullable();
            $table->timestamps();

            $table->index(['inventori_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventori_movement');
        Schema::dropIfExists('inventori');
    }
};
