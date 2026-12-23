<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The frozen chart data and CSV of one market review. See app/Services/Cms/AGENTS.md ("Market reviews"). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cms_review_bundles', function (Blueprint $table) {
            $table->string('id', 40)->primary();
            $table->char('month', 7)->index();
            $table->unsignedSmallInteger('version');
            // Hash of the month, the version and the four files: the same content gives the same bundle.
            $table->char('sha256', 64)->unique();
            // JSON object, file name => exact text. Not a json column: MySQL rewrites those.
            $table->longText('files');
            $table->json('actor');
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cms_review_bundles');
    }
};
