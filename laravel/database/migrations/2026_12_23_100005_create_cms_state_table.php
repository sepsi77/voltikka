<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** One row: the lock of every CMS mutation and the tree version. See app/Services/Cms/AGENTS.md. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cms_state', function (Blueprint $table) {
            $table->unsignedTinyInteger('id')->primary();
            $table->unsignedInteger('tree_version')->default(0);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cms_state');
    }
};
