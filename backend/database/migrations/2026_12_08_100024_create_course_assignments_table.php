<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Table course_assignments [L] — générée depuis le MPD du cahier des charges (§13.5).
 * Ne pas modifier à la main : éditer tools/schema/ puis relancer le générateur.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('course_assignments', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('institution_id');
            $table->unsignedBigInteger('class_id');
            $table->unsignedBigInteger('curriculum_subject_id');
            $table->unsignedBigInteger('teacher_id');
            $table->unsignedBigInteger('semester_id');
            $table->decimal('hours', 9, 3);
            $table->string('status', 24);
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['institution_id', 'id'], 'course_assignments_uq1');
            $table->index(['institution_id', 'class_id', 'semester_id'], 'course_assignments_idx1');
            $table->index(['institution_id', 'teacher_id', 'semester_id'], 'course_assignments_idx2');
            $table->foreign(['institution_id', 'class_id'], 'course_assignments_fk1')->references(['institution_id', 'id'])->on('classes')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id', 'curriculum_subject_id'], 'course_assignments_fk2')->references(['institution_id', 'id'])->on('curriculum_subjects')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id', 'teacher_id'], 'course_assignments_fk3')->references(['institution_id', 'id'])->on('teachers')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id', 'semester_id'], 'course_assignments_fk4')->references(['institution_id', 'id'])->on('semesters')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id'], 'course_assignments_fk5')->references(['id'])->on('institutions')->restrictOnDelete()->restrictOnUpdate();
        });
        DB::statement('ALTER TABLE course_assignments ADD CONSTRAINT course_assignments_chk1 CHECK (hours >= 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('course_assignments');
    }
};
