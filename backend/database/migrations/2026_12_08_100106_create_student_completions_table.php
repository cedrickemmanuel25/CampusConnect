<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Table student_completions [L] — générée depuis le MPD du cahier des charges (§13.5).
 * Ne pas modifier à la main : éditer tools/schema/ puis relancer le générateur.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('student_completions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('institution_id');
            $table->unsignedBigInteger('student_id');
            $table->unsignedBigInteger('decision_id');
            $table->date('completion_date');
            $table->string('outcome', 24);
            $table->boolean('alumni_access');
            $table->unsignedBigInteger('actor_id');
            $table->text('reason');
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['institution_id', 'id'], 'student_completions_uq1');
            $table->unique(['institution_id', 'decision_id'], 'student_completions_uq2');
            $table->foreign(['institution_id', 'student_id'], 'student_completions_fk1')->references(['institution_id', 'id'])->on('students')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id', 'decision_id'], 'student_completions_fk2')->references(['institution_id', 'id'])->on('jury_decisions')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id', 'actor_id'], 'student_completions_fk3')->references(['institution_id', 'id'])->on('institution_users')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id'], 'student_completions_fk4')->references(['id'])->on('institutions')->restrictOnDelete()->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_completions');
    }
};
