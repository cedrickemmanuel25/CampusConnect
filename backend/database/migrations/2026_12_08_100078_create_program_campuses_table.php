<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Table program_campuses [L] — générée depuis le MPD du cahier des charges (§13.5).
 * Ne pas modifier à la main : éditer tools/schema/ puis relancer le générateur.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('program_campuses', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('institution_id');
            $table->unsignedBigInteger('program_id');
            $table->unsignedBigInteger('campus_id');
            $table->string('status', 24);
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['institution_id', 'id'], 'program_campuses_uq1');
            $table->unique(['institution_id', 'program_id', 'campus_id'], 'program_campuses_uq2');
            $table->foreign(['institution_id', 'program_id'], 'program_campuses_fk1')->references(['institution_id', 'id'])->on('programs')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id', 'campus_id'], 'program_campuses_fk2')->references(['institution_id', 'id'])->on('campuses')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id'], 'program_campuses_fk3')->references(['id'])->on('institutions')->restrictOnDelete()->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('program_campuses');
    }
};
