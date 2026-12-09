<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Table public_institution_profiles [G] — générée depuis le MPD du cahier des charges (§13.5).
 * Ne pas modifier à la main : éditer tools/schema/ puis relancer le générateur.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('public_institution_profiles', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('institution_id');
            $table->string('slug', 150);
            $table->text('description');
            $table->string('public_asset_key', 255)->nullable();
            $table->string('status', 24);
            $table->unsignedInteger('revision');
            $table->unsignedBigInteger('published_by')->nullable();
            $table->dateTime('published_at', 6)->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['institution_id'], 'public_institution_profiles_uq1');
            $table->unique(['slug'], 'public_institution_profiles_uq2');
            $table->index(['status', 'published_at'], 'public_institution_profiles_idx1');
            $table->foreign(['institution_id'], 'public_institution_profiles_fk1')->references(['id'])->on('institutions')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['published_by'], 'public_institution_profiles_fk2')->references(['id'])->on('users')->restrictOnDelete()->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('public_institution_profiles');
    }
};
