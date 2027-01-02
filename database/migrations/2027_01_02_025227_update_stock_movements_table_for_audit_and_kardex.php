<?php

use App\Enums\StockMovementType;
use App\Models\Purchases\Purchase;
use App\Models\Sales\Sale;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE stock_movements DROP CONSTRAINT IF EXISTS stock_movements_type_check');
        }

        Schema::table('stock_movements', function (Blueprint $table) {
            $table->string('type', 32)->change();
            $table->decimal('delta', 12, 3)->default(0)->after('quantity');
            $table->string('reason_code', 40)->nullable()->after('reason');
            $table->string('reference_type', 100)->nullable()->after('reason_code');

            $table->index('type');
            $table->index(['reference_type', 'reference_id']);
            $table->index(['product_id', 'branch_id', 'created_at']);
        });

        DB::table('stock_movements')->update([
            'delta' => DB::raw('current_stock - previous_stock'),
        ]);

        DB::table('stock_movements')
            ->whereNotNull('reference_id')
            ->whereNull('reference_type')
            ->where(function (Builder $query): void {
                $query->where('reason', 'like', 'Venta %')
                    ->orWhere('reason', 'like', 'Reversión venta %');
            })
            ->update(['reference_type' => Sale::class]);

        DB::table('stock_movements')
            ->whereNotNull('reference_id')
            ->whereNull('reference_type')
            ->where('reason', 'like', 'Compra %')
            ->update(['reference_type' => Purchase::class]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('stock_movements', function (Blueprint $table) {
            $table->dropIndex(['type']);
            $table->dropIndex(['reference_type', 'reference_id']);
            $table->dropIndex(['product_id', 'branch_id', 'created_at']);

            $table->dropColumn(['delta', 'reason_code', 'reference_type']);
            $table->enum('type', [
                StockMovementType::In->value,
                StockMovementType::Out->value,
                StockMovementType::Adjustment->value,
            ])->change();
        });
    }
};
