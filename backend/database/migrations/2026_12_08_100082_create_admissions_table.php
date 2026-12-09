<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Table admissions [L] — générée depuis le MPD du cahier des charges (§13.5).
 * Ne pas modifier à la main : éditer tools/schema/ puis relancer le générateur.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admissions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('institution_id');
            $table->unsignedBigInteger('student_id');
            $table->unsignedBigInteger('program_id');
            $table->unsignedBigInteger('year_id');
            $table->string('source_ref', 100);
            $table->date('decision_date');
            $table->unsignedBigInteger('evidence_file_id')->nullable();
            $table->string('status', 24);
            $table->unsignedInteger('revision');
            $table->unsignedBigInteger('decided_by')->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['institution_id', 'id'], 'admissions_uq1');
            $table->unique(['institution_id', 'source_ref'], 'admissions_uq2');
            $table->foreign(['institution_id', 'student_id'], 'admissions_fk1')->references(['institution_id', 'id'])->on('students')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id', 'program_id'], 'admissions_fk2')->references(['institution_id', 'id'])->on('programs')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id', 'year_id'], 'admissions_fk3')->references(['institution_id', 'id'])->on('academic_years')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id', 'decided_by'], 'admissions_fk4')->references(['institution_id', 'id'])->on('institution_users')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id'], 'admissions_fk5')->references(['id'])->on('institutions')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['evidence_file_id'], 'admissions_fk6')->references(['id'])->on('files')->restrictOnDelete()->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admissions');
    }
};
