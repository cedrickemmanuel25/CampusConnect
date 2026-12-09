<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Table curricula [L] — générée depuis le MPD du cahier des charges (§13.5).
 * Ne pas modifier à la main : éditer tools/schema/ puis relancer le générateur.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('curricula', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('institution_id');
            $table->unsignedBigInteger('program_id');
            $table->unsignedBigInteger('level_id');
            $table->unsignedInteger('revision');
            $table->string('status', 24);
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['institution_id', 'id'], 'curricula_uq1');
            $table->unique(['institution_id', 'program_id', 'level_id', 'revision'], 'curricula_uq2');
            $table->foreign(['institution_id', 'program_id'], 'curricula_fk1')->references(['institution_id', 'id'])->on('programs')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id', 'level_id'], 'curricula_fk2')->references(['institution_id', 'id'])->on('academic_levels')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id'], 'curricula_fk3')->references(['id'])->on('institutions')->restrictOnDelete()->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('curricula');
    }
};
