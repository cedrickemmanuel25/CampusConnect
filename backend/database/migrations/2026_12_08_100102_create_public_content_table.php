<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Table public_content [G] — générée depuis le MPD du cahier des charges (§13.5).
 * Ne pas modifier à la main : éditer tools/schema/ puis relancer le générateur.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('public_content', function (Blueprint $table): void {
            $table->id();
            $table->string('content_key', 64);
            $table->string('locale', 16);
            $table->json('body');
            $table->string('audience', 32);
            $table->dateTime('starts_at', 6)->nullable();
            $table->dateTime('ends_at', 6)->nullable();
            $table->string('status', 24);
            $table->unsignedInteger('revision');
            $table->unsignedBigInteger('author_id');
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['content_key', 'locale', 'revision'], 'public_content_uq1');
            $table->foreign(['author_id'], 'public_content_fk1')->references(['id'])->on('users')->restrictOnDelete()->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('public_content');
    }
};
