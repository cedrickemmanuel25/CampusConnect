<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Table result_publications [L] — générée depuis le MPD du cahier des charges (§13.5).
 * Ne pas modifier à la main : éditer tools/schema/ puis relancer le générateur.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('result_publications', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('institution_id');
            $table->unsignedBigInteger('enrollment_id');
            $table->unsignedBigInteger('semester_id');
            $table->unsignedBigInteger('rule_id');
            $table->unsignedInteger('revision');
            $table->json('result_data');
            $table->dateTime('published_at', 6);
            $table->unsignedBigInteger('published_by');
            $table->unsignedBigInteger('file_id')->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['institution_id', 'id'], 'result_publications_uq1');
            $table->unique(['institution_id', 'enrollment_id', 'semester_id', 'revision'], 'result_publications_uq2');
            $table->foreign(['institution_id', 'enrollment_id'], 'result_publications_fk1')->references(['institution_id', 'id'])->on('enrollments')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id', 'semester_id'], 'result_publications_fk2')->references(['institution_id', 'id'])->on('semesters')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id', 'rule_id'], 'result_publications_fk3')->references(['institution_id', 'id'])->on('grading_rules')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id', 'published_by'], 'result_publications_fk4')->references(['institution_id', 'id'])->on('institution_users')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id'], 'result_publications_fk5')->references(['id'])->on('institutions')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['file_id'], 'result_publications_fk6')->references(['id'])->on('files')->restrictOnDelete()->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('result_publications');
    }
};
