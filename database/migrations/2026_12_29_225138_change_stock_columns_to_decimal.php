<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Products sold by weight, length or volume have fractional stock.
     */
    public function up(): void
    {
        Schema::table('product_stock', function (Blueprint $table) {
            $table->decimal('stock', 12, 3)->default(0)->change();
            $table->decimal('min_stock', 12, 3)->default(0)->change();
        });

        Schema::table('stock_movements', function (Blueprint $table) {
            $table->decimal('previous_stock', 12, 3)->change();
            $table->decimal('current_stock', 12, 3)->change();
        });
    }

    /**
     * Rounds any fractional stock.
     */
    public function down(): void
    {
        Schema::table('product_stock', function (Blueprint $table) {
            $table->integer('stock')->default(0)->change();
            $table->integer('min_stock')->default(0)->change();
        });

        Schema::table('stock_movements', function (Blueprint $table) {
            $table->integer('previous_stock')->change();
            $table->integer('current_stock')->change();
        });
    }
};
