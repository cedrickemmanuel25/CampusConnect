<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Table institution_entitlements [L] — générée depuis le MPD du cahier des charges (§13.5).
 * Ne pas modifier à la main : éditer tools/schema/ puis relancer le générateur.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('institution_entitlements', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('institution_id');
            $table->string('module_code', 32);
            $table->boolean('enabled');
            $table->unsignedBigInteger('storage_limit_bytes')->nullable();
            $table->unsignedInteger('seat_limit')->nullable();
            $table->dateTime('effective_at', 6);
            $table->unsignedInteger('revision');
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['institution_id', 'id'], 'institution_entitlements_uq1');
            $table->unique(['institution_id', 'module_code', 'revision'], 'institution_entitlements_uq2');
            $table->foreign(['institution_id'], 'institution_entitlements_fk1')->references(['id'])->on('institutions')->restrictOnDelete()->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('institution_entitlements');
    }
};
