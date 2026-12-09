<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Table library_items [L] — générée depuis le MPD du cahier des charges (§13.5).
 * Ne pas modifier à la main : éditer tools/schema/ puis relancer le générateur.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('library_items', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('institution_id');
            $table->string('title', 191);
            $table->string('author', 191);
            $table->string('domain', 100);
            $table->string('license', 191);
            $table->unsignedBigInteger('file_id')->nullable();
            $table->string('external_url', 500)->nullable();
            $table->json('access_rule');
            $table->string('status', 24);
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['institution_id', 'id'], 'library_items_uq1');
            $table->index(['institution_id', 'title'], 'library_items_idx1');
            $table->foreign(['institution_id'], 'library_items_fk1')->references(['id'])->on('institutions')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['file_id'], 'library_items_fk2')->references(['id'])->on('files')->restrictOnDelete()->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('library_items');
    }
};
