<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Table curriculum_subjects [L] — générée depuis le MPD du cahier des charges (§13.5).
 * Ne pas modifier à la main : éditer tools/schema/ puis relancer le générateur.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('curriculum_subjects', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('institution_id');
            $table->unsignedBigInteger('unit_id');
            $table->unsignedBigInteger('subject_id');
            $table->decimal('credits', 9, 3);
            $table->decimal('coefficient', 9, 3);
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['institution_id', 'id'], 'curriculum_subjects_uq1');
            $table->unique(['institution_id', 'unit_id', 'subject_id'], 'curriculum_subjects_uq2');
            $table->foreign(['institution_id', 'unit_id'], 'curriculum_subjects_fk1')->references(['institution_id', 'id'])->on('teaching_units')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id', 'subject_id'], 'curriculum_subjects_fk2')->references(['institution_id', 'id'])->on('subjects')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id'], 'curriculum_subjects_fk3')->references(['id'])->on('institutions')->restrictOnDelete()->restrictOnUpdate();
        });
        DB::statement('ALTER TABLE curriculum_subjects ADD CONSTRAINT curriculum_subjects_chk1 CHECK (credits >= 0)');
        DB::statement('ALTER TABLE curriculum_subjects ADD CONSTRAINT curriculum_subjects_chk2 CHECK (coefficient > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('curriculum_subjects');
    }
};
