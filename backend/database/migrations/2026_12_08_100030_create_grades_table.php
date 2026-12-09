<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Table grades [L] — générée depuis le MPD du cahier des charges (§13.5).
 * Ne pas modifier à la main : éditer tools/schema/ puis relancer le générateur.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('grades', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('institution_id');
            $table->unsignedBigInteger('batch_id');
            $table->unsignedBigInteger('enrollment_id');
            $table->decimal('score', 9, 3)->nullable();
            $table->string('absence_status', 24);
            $table->unsignedInteger('revision');
            $table->unsignedBigInteger('entered_by');
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['institution_id', 'id'], 'grades_uq1');
            $table->unique(['institution_id', 'batch_id', 'enrollment_id'], 'grades_uq2');
            $table->foreign(['institution_id', 'batch_id'], 'grades_fk1')->references(['institution_id', 'id'])->on('grade_batches')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id', 'enrollment_id'], 'grades_fk2')->references(['institution_id', 'id'])->on('enrollments')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id', 'entered_by'], 'grades_fk3')->references(['institution_id', 'id'])->on('institution_users')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id'], 'grades_fk4')->references(['id'])->on('institutions')->restrictOnDelete()->restrictOnUpdate();
        });
        DB::statement('ALTER TABLE grades ADD CONSTRAINT grades_chk1 CHECK (score IS NULL OR score >= 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('grades');
    }
};
