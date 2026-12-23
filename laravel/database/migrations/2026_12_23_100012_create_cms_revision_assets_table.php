<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Which assets each revision refers to. Decides whether an asset file is public. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cms_revision_assets', function (Blueprint $table) {
            $table->foreignId('revision_id')->constrained('cms_revisions');
            // No foreign key: a bundled asset has no row in cms_assets.
            $table->string('asset_id', 40)->index();

            $table->primary(['revision_id', 'asset_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cms_revision_assets');
    }
};
