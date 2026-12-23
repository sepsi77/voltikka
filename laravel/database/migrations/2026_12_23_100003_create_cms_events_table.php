<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Append-only publication events. See app/Services/Cms/AGENTS.md. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cms_events', function (Blueprint $table) {
            $table->id();
            $table->string('content_id', 40);
            $table->foreignId('revision_id')->constrained('cms_revisions');
            // The content version at the event: the order of saves and events.
            $table->unsignedInteger('version');
            $table->string('event', 20);
            $table->json('actor');
            $table->json('details');
            $table->dateTime('created_at');

            $table->foreign('content_id')->references('id')->on('cms_contents');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cms_events');
    }
};
