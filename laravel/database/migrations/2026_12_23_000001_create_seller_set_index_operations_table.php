<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Undo record of one reversible seller-set index date replacement. See
 * app/Services/ContractStatistics/AGENTS.md ("Reversible apply of one date").
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seller_set_index_operations', function (Blueprint $table) {
            $table->id();
            $table->uuid('operation_id')->unique();
            $table->string('state', 20);
            $table->date('stat_date');
            $table->string('metric_key', 80);
            $table->string('annual_method_version', 80);
            $table->char('preview_digest', 64);
            // JSON text, not a JSON column: undo compares and restores the exact stored bytes,
            // and MySQL rewrites key order and number format in a JSON column.
            $table->longText('before_rows');
            $table->longText('inserted_ids');
            $table->longText('result_rows');
            $table->dateTime('applied_at');
            $table->dateTime('undone_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seller_set_index_operations');
    }
};
