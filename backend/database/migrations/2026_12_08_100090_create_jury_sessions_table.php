<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Table jury_sessions [L] — générée depuis le MPD du cahier des charges (§13.5).
 * Ne pas modifier à la main : éditer tools/schema/ puis relancer le générateur.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('jury_sessions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('institution_id');
            $table->unsignedBigInteger('class_id');
            $table->unsignedBigInteger('semester_id');
            $table->unsignedBigInteger('rule_id');
            $table->string('session_code', 32);
            $table->unsignedBigInteger('original_jury_id')->nullable();
            $table->string('status', 24);
            $table->string('source_hash', 64);
            $table->unsignedInteger('revision');
            $table->dateTime('published_at', 6)->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['institution_id', 'id'], 'jury_sessions_uq1');
            $table->unique(['institution_id', 'class_id', 'semester_id', 'session_code', 'revision'], 'jury_sessions_uq2');
            $table->foreign(['institution_id', 'class_id'], 'jury_sessions_fk1')->references(['institution_id', 'id'])->on('classes')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id', 'semester_id'], 'jury_sessions_fk2')->references(['institution_id', 'id'])->on('semesters')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id', 'rule_id'], 'jury_sessions_fk3')->references(['institution_id', 'id'])->on('grading_rules')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id', 'original_jury_id'], 'jury_sessions_fk4')->references(['institution_id', 'id'])->on('jury_sessions')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id'], 'jury_sessions_fk5')->references(['id'])->on('institutions')->restrictOnDelete()->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('jury_sessions');
    }
};
