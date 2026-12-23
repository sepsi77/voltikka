<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** One uploaded picture with its library metadata. See app/Services/Cms/AGENTS.md ("Media"). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cms_assets', function (Blueprint $table) {
            $table->string('id', 40)->primary();
            // Hash of the uploaded file, which is not stored: the same file gives the same asset.
            $table->char('sha256', 64)->unique();
            $table->unsignedInteger('width');
            $table->unsignedInteger('height');
            $table->string('title', 160);
            $table->string('alt', 300);
            $table->string('caption', 500)->nullable();
            $table->unsignedInteger('version');
            $table->json('created_by');
            $table->json('updated_by');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cms_assets');
    }
};
