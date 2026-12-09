<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Table quiz_answers [L] — générée depuis le MPD du cahier des charges (§13.5).
 * Ne pas modifier à la main : éditer tools/schema/ puis relancer le générateur.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quiz_answers', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('institution_id');
            $table->unsignedBigInteger('attempt_id');
            $table->unsignedBigInteger('question_id');
            $table->json('answer_data');
            $table->decimal('score', 9, 3)->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['institution_id', 'id'], 'quiz_answers_uq1');
            $table->unique(['institution_id', 'attempt_id', 'question_id'], 'quiz_answers_uq2');
            $table->foreign(['institution_id', 'attempt_id'], 'quiz_answers_fk1')->references(['institution_id', 'id'])->on('quiz_attempts')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id', 'question_id'], 'quiz_answers_fk2')->references(['institution_id', 'id'])->on('quiz_questions')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id'], 'quiz_answers_fk3')->references(['id'])->on('institutions')->restrictOnDelete()->restrictOnUpdate();
        });
        DB::statement('ALTER TABLE quiz_answers ADD CONSTRAINT quiz_answers_chk1 CHECK (score IS NULL OR score >= 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('quiz_answers');
    }
};
