<?php

namespace App\Console\Commands;

use Database\Seeders\DatabaseSeeder;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

#[Signature('demo:reset {--force : Skip confirmation prompt}')]
#[Description('Truncates all tables and re-runs the demo seeder')]
class ResetDemoData extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        if (! $this->option('force') && ! $this->confirm('This will delete ALL data and re-seed the demo database. Continue?')) {
            return self::FAILURE;
        }

        $this->info('Truncating tables...');

        $connection = DB::connection();
        $driver = $connection->getDriverName();

        $tables = collect($connection->getSchemaBuilder()->getTableListing())
            ->map(fn (string $table): string => str_contains($table, '.') ? substr($table, (int) strrpos($table, '.') + 1) : $table)
            ->reject(fn (string $table): bool => $table === 'migrations')
            ->values();

        if ($tables->isEmpty()) {
            $this->info('No tables to truncate.');
        } elseif ($driver === 'pgsql') {
            // Neon's managed role is not a superuser, so foreign keys cannot be
            // toggled via session_replication_role. TRUNCATE ... CASCADE clears
            // every table in one statement without elevated privileges.
            $identifiers = $tables->map(fn (string $table): string => '"'.str_replace('"', '""', $table).'"')->implode(', ');

            $connection->statement("TRUNCATE TABLE {$identifiers} RESTART IDENTITY CASCADE");
        } else {
            if ($driver === 'sqlite') {
                // defer_foreign_keys survives inside a transaction (e.g. RefreshDatabase),
                // where PRAGMA foreign_keys is silently ignored.
                $connection->statement('PRAGMA defer_foreign_keys = ON');
                $connection->statement('PRAGMA foreign_keys = OFF');
            } elseif ($driver === 'mysql') {
                $connection->statement('SET FOREIGN_KEY_CHECKS=0');
            }

            $tables->each(fn (string $table) => $connection->table($table)->truncate());

            if ($driver === 'sqlite') {
                $connection->statement('PRAGMA foreign_keys = ON');
            } elseif ($driver === 'mysql') {
                $connection->statement('SET FOREIGN_KEY_CHECKS=1');
            }
        }

        $this->info('Seeding demo data...');
        $this->call(DatabaseSeeder::class);

        $this->info('Done.');

        return self::SUCCESS;
    }
}
