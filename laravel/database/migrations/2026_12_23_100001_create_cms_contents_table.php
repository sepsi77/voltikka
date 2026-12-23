<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Identity and lock counter of one CMS article, category or review. See app/Services/Cms/AGENTS.md. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cms_contents', function (Blueprint $table) {
            $table->string('id', 40)->primary();
            $table->string('type', 20)->index();
            $table->unsignedInteger('version');
            $table->string('fixed_path')->nullable();
            // No foreign keys: cms_revisions already points here, and the pair would be circular.
            $table->unsignedBigInteger('working_revision_id')->nullable();
            $table->unsignedBigInteger('published_revision_id')->nullable();
            $table->dateTime('first_published_at')->nullable();
            $table->dateTime('published_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cms_contents');
    }
};
