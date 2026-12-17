<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kategori', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->string('slug', 120)->unique();
            $table->string('description', 255)->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('produk', function (Blueprint $table) {
            $table->id();
            $table->foreignId('kategori_id')->constrained('kategori')->restrictOnDelete();
            $table->string('name', 150);
            $table->string('slug', 180)->unique();
            $table->text('description')->nullable();
            $table->unsignedInteger('price');
            $table->string('image_url', 255)->nullable();
            $table->integer('stock_left')->default(0);
            $table->boolean('is_published')->default(true);
            $table->timestamps();

            $table->index(['kategori_id', 'is_published']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('produk');
        Schema::dropIfExists('kategori');
    }
};
