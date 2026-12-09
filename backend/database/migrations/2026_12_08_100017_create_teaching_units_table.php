<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Table teaching_units [L] — générée depuis le MPD du cahier des charges (§13.5).
 * Ne pas modifier à la main : éditer tools/schema/ puis relancer le générateur.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('teaching_units', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('institution_id');
            $table->unsignedBigInteger('curriculum_id');
            $table->string('code', 32);
            $table->string('name', 191);
            $table->unsignedInteger('semester_number');
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['institution_id', 'id'], 'teaching_units_uq1');
            $table->unique(['institution_id', 'curriculum_id', 'code'], 'teaching_units_uq2');
            $table->foreign(['institution_id', 'curriculum_id'], 'teaching_units_fk1')->references(['institution_id', 'id'])->on('curricula')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id'], 'teaching_units_fk2')->references(['id'])->on('institutions')->restrictOnDelete()->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('teaching_units');
    }
};
