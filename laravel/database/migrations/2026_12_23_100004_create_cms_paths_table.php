<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Every public path that a content has or had, in one unique namespace. See app/Services/Cms/AGENTS.md. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cms_paths', function (Blueprint $table) {
            $table->id();
            $table->string('path', 500)->unique();
            $table->string('content_id', 40);
            $table->boolean('is_current');
            $table->timestamps();

            $table->foreign('content_id')->references('id')->on('cms_contents');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cms_paths');
    }
};
