<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_stock', function (Blueprint $table) {
            $table->string('location', 100)->nullable()->after('min_stock');
        });
    }

    public function down(): void
    {
        Schema::table('product_stock', function (Blueprint $table) {
            $table->dropColumn('location');
        });
    }
};
