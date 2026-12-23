<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The re-encoded files of an asset. Immutable. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cms_asset_variants', function (Blueprint $table) {
            $table->id();
            $table->string('asset_id', 40);
            $table->string('name', 20);
            $table->unsignedInteger('width');
            $table->unsignedInteger('height');
            $table->unsignedInteger('bytes');
            $table->char('sha256', 64);
            // The file in base64: binary() is a BLOB of 64 KiB on MySQL, and the release check refuses raw columns.
            $table->mediumText('data');

            $table->unique(['asset_id', 'name']);
            $table->foreign('asset_id')->references('id')->on('cms_assets');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cms_asset_variants');
    }
};
