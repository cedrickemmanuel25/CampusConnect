<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Table enrollments [L] — générée depuis le MPD du cahier des charges (§13.5).
 * Ne pas modifier à la main : éditer tools/schema/ puis relancer le générateur.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('enrollments', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('institution_id');
            $table->unsignedBigInteger('student_id');
            $table->unsignedBigInteger('class_id');
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->string('status', 24);
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['institution_id', 'id'], 'enrollments_uq1');
            $table->unique(['institution_id', 'student_id', 'class_id'], 'enrollments_uq2');
            $table->index(['institution_id', 'class_id', 'status'], 'enrollments_idx1');
            $table->foreign(['institution_id', 'student_id'], 'enrollments_fk1')->references(['institution_id', 'id'])->on('students')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id', 'class_id'], 'enrollments_fk2')->references(['institution_id', 'id'])->on('classes')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id'], 'enrollments_fk3')->references(['id'])->on('institutions')->restrictOnDelete()->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('enrollments');
    }
};
