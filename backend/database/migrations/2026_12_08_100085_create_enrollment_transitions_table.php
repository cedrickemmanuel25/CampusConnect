<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Table enrollment_transitions [L] — générée depuis le MPD du cahier des charges (§13.5).
 * Ne pas modifier à la main : éditer tools/schema/ puis relancer le générateur.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('enrollment_transitions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('institution_id');
            $table->unsignedBigInteger('student_id');
            $table->unsignedBigInteger('source_enrollment_id')->nullable();
            $table->unsignedBigInteger('target_enrollment_id')->nullable();
            $table->string('kind', 24);
            $table->date('effective_date');
            $table->text('reason');
            $table->unsignedBigInteger('evidence_file_id')->nullable();
            $table->unsignedBigInteger('actor_id');
            $table->string('status', 24);
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['institution_id', 'id'], 'enrollment_transitions_uq1');
            $table->index(['institution_id', 'student_id', 'effective_date'], 'enrollment_transitions_idx1');
            $table->foreign(['institution_id', 'student_id'], 'enrollment_transitions_fk1')->references(['institution_id', 'id'])->on('students')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id', 'source_enrollment_id'], 'enrollment_transitions_fk2')->references(['institution_id', 'id'])->on('enrollments')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id', 'target_enrollment_id'], 'enrollment_transitions_fk3')->references(['institution_id', 'id'])->on('enrollments')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id', 'actor_id'], 'enrollment_transitions_fk4')->references(['institution_id', 'id'])->on('institution_users')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id'], 'enrollment_transitions_fk5')->references(['id'])->on('institutions')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['evidence_file_id'], 'enrollment_transitions_fk6')->references(['id'])->on('files')->restrictOnDelete()->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('enrollment_transitions');
    }
};
