<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Seller links come verbatim from the Azure API and have no length limit. On 2026-11-19 Helen
     * sent three 455-character product links; MySQL strict mode rejected the varchar(255) row and
     * the whole contract import transaction rolled back. Both seller URL columns become text.
     */
    public function up(): void
    {
        Schema::table('electricity_contracts', function (Blueprint $table) {
            $table->text('order_link')->nullable()->change();
            $table->text('product_link')->nullable()->change();
        });
        $this->restoreSqliteConsumptionRangeTriggers();
    }

    /**
     * SQLite has no ALTER COLUMN: Laravel rebuilds the table for change(), and the rebuilt table has
     * none of the old triggers. The consumption range triggers of migration 2026_07_31_000001 must
     * come back, or local and test databases accept invalid ranges (ConsumptionRangeConstraintTest
     * failed from this migration on). MySQL keeps its CHECK constraint through MODIFY, so this is
     * SQLite only; production (MySQL) ran this migration on 2026-11-19 with the constraint intact.
     */
    private function restoreSqliteConsumptionRangeTriggers(): void
    {
        if (DB::connection()->getDriverName() !== 'sqlite') {
            return;
        }
        $invalid = 'NEW.consumption_limitation_min_x_kwh_per_y < 0 OR NEW.consumption_limitation_max_x_kwh_per_y < 0'
            .' OR NEW.consumption_limitation_min_x_kwh_per_y > NEW.consumption_limitation_max_x_kwh_per_y';
        foreach (['insert' => 'INSERT', 'update' => 'UPDATE'] as $suffix => $event) {
            DB::statement("DROP TRIGGER IF EXISTS electricity_contracts_consumption_range_{$suffix}");
            DB::statement("CREATE TRIGGER electricity_contracts_consumption_range_{$suffix} BEFORE {$event} ON electricity_contracts"
                ." WHEN {$invalid} BEGIN SELECT RAISE(ABORT, 'Electricity contract consumption range is invalid.'); END");
        }
    }

    public function down(): void
    {
        Schema::table('electricity_contracts', function (Blueprint $table) {
            $table->string('order_link')->nullable()->change();
            $table->string('product_link')->nullable()->change();
        });
        $this->restoreSqliteConsumptionRangeTriggers();
    }
};
