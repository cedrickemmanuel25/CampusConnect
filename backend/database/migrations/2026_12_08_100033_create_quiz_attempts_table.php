<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Table quiz_attempts [L] — générée depuis le MPD du cahier des charges (§13.5).
 * Ne pas modifier à la main : éditer tools/schema/ puis relancer le générateur.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quiz_attempts', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('institution_id');
            $table->unsignedBigInteger('assessment_id');
            $table->unsignedBigInteger('enrollment_id');
            $table->dateTime('started_at', 6);
            $table->dateTime('deadline_at', 6);
            $table->dateTime('submitted_at', 6)->nullable();
            $table->string('status', 24);
            $table->decimal('score', 9, 3)->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['institution_id', 'id'], 'quiz_attempts_uq1');
            $table->unique(['institution_id', 'assessment_id', 'enrollment_id'], 'quiz_attempts_uq2');
            $table->foreign(['institution_id', 'assessment_id'], 'quiz_attempts_fk1')->references(['institution_id', 'id'])->on('assessments')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id', 'enrollment_id'], 'quiz_attempts_fk2')->references(['institution_id', 'id'])->on('enrollments')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id'], 'quiz_attempts_fk3')->references(['id'])->on('institutions')->restrictOnDelete()->restrictOnUpdate();
        });
        DB::statement('ALTER TABLE quiz_attempts ADD CONSTRAINT quiz_attempts_chk1 CHECK (score IS NULL OR score >= 0)');
        DB::statement('ALTER TABLE quiz_attempts ADD CONSTRAINT quiz_attempts_chk2 CHECK (started_at < deadline_at)');
    }

    public function down(): void
    {
        Schema::dropIfExists('quiz_attempts');
    }
};
