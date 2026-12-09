<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Table quiz_questions [L] — générée depuis le MPD du cahier des charges (§13.5).
 * Ne pas modifier à la main : éditer tools/schema/ puis relancer le générateur.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quiz_questions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('institution_id');
            $table->unsignedBigInteger('assessment_id');
            $table->unsignedInteger('position');
            $table->string('kind', 24);
            $table->text('prompt');
            $table->json('options')->nullable();
            $table->json('answer_key')->nullable();
            $table->decimal('points', 9, 3);
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['institution_id', 'id'], 'quiz_questions_uq1');
            $table->unique(['institution_id', 'assessment_id', 'position'], 'quiz_questions_uq2');
            $table->foreign(['institution_id', 'assessment_id'], 'quiz_questions_fk1')->references(['institution_id', 'id'])->on('assessments')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id'], 'quiz_questions_fk2')->references(['id'])->on('institutions')->restrictOnDelete()->restrictOnUpdate();
        });
        DB::statement('ALTER TABLE quiz_questions ADD CONSTRAINT quiz_questions_chk1 CHECK (points >= 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('quiz_questions');
    }
};
