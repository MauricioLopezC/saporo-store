<?php

use Illuminate\Database\Migrations\Migration;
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
        Schema::create('sale_sequences', function (Blueprint $table) {
            $table->string('prefix', 10)->primary();
            $table->unsignedBigInteger('last_number')->default(0);
            $table->timestamps();
        });

        $maxByPrefix = [];

        /** @var stdClass&object{sale_number: string} $row */
        foreach (DB::table('sales')->select('sale_number')->get() as $row) {
            if (preg_match('/^([A-Z0-9]+)-(\d+)$/', $row->sale_number, $matches) === 1) {
                $prefix = substr($matches[1], 0, 10);
                $number = (int) $matches[2];
                $maxByPrefix[$prefix] = max($maxByPrefix[$prefix] ?? 0, $number);
            }
        }

        if ($maxByPrefix !== []) {
            $now = now();
            $rows = [];

            foreach ($maxByPrefix as $prefix => $lastNumber) {
                $rows[] = [
                    'prefix' => $prefix,
                    'last_number' => $lastNumber,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            DB::table('sale_sequences')->insert($rows);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('sale_sequences');
    }
};
