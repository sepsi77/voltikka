<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Immutable complete document snapshots. See app/Services/Cms/AGENTS.md. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cms_revisions', function (Blueprint $table) {
            $table->id();
            $table->string('content_id', 40);
            $table->unsignedInteger('number');
            // The content version that this save produced: the order of saves and events.
            $table->unsignedInteger('version');
            $table->string('kind', 20);
            // JSON text, not a JSON column: MySQL rewrites key order in a JSON column.
            $table->longText('document');
            $table->foreignId('restored_from_id')->nullable()->constrained('cms_revisions');
            $table->string('request_id', 64)->nullable()->unique();
            // The submitted type and document of that request, as a SHA-256: only the same request is a retry.
            $table->char('request_digest', 64)->nullable();
            $table->json('actor');
            $table->dateTime('created_at');

            $table->unique(['content_id', 'number']);
            $table->foreign('content_id')->references('id')->on('cms_contents');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cms_revisions');
    }
};
