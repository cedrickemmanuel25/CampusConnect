<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Table classes [L] — générée depuis le MPD du cahier des charges (§13.5).
 * Ne pas modifier à la main : éditer tools/schema/ puis relancer le générateur.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('classes', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('institution_id');
            $table->unsignedBigInteger('year_id');
            $table->unsignedBigInteger('curriculum_id');
            $table->string('code', 32);
            $table->unsignedInteger('capacity')->nullable();
            $table->string('status', 24);
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['institution_id', 'id'], 'classes_uq1');
            $table->unique(['institution_id', 'year_id', 'code'], 'classes_uq2');
            $table->foreign(['institution_id', 'year_id'], 'classes_fk1')->references(['institution_id', 'id'])->on('academic_years')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id', 'curriculum_id'], 'classes_fk2')->references(['institution_id', 'id'])->on('curricula')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id'], 'classes_fk3')->references(['id'])->on('institutions')->restrictOnDelete()->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('classes');
    }
};
