<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Table grade_batches [L] — générée depuis le MPD du cahier des charges (§13.5).
 * Ne pas modifier à la main : éditer tools/schema/ puis relancer le générateur.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('grade_batches', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('institution_id');
            $table->unsignedBigInteger('assessment_id');
            $table->string('status', 24);
            $table->unsignedInteger('revision');
            $table->unsignedBigInteger('submitted_by')->nullable();
            $table->unsignedBigInteger('validated_by')->nullable();
            $table->dateTime('validated_at', 6)->nullable();
            $table->dateTime('published_at', 6)->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['institution_id', 'id'], 'grade_batches_uq1');
            $table->unique(['institution_id', 'assessment_id'], 'grade_batches_uq2');
            $table->foreign(['institution_id', 'assessment_id'], 'grade_batches_fk1')->references(['institution_id', 'id'])->on('assessments')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id', 'submitted_by'], 'grade_batches_fk2')->references(['institution_id', 'id'])->on('institution_users')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id', 'validated_by'], 'grade_batches_fk3')->references(['institution_id', 'id'])->on('institution_users')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id'], 'grade_batches_fk4')->references(['id'])->on('institutions')->restrictOnDelete()->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('grade_batches');
    }
};
