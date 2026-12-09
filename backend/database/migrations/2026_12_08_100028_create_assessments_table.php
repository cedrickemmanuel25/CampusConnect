<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Table assessments [L] — générée depuis le MPD du cahier des charges (§13.5).
 * Ne pas modifier à la main : éditer tools/schema/ puis relancer le générateur.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assessments', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('institution_id');
            $table->unsignedBigInteger('assignment_id');
            $table->unsignedBigInteger('schedule_id')->nullable();
            $table->string('title', 191);
            $table->decimal('max_score', 9, 3);
            $table->decimal('weight', 9, 3);
            $table->string('session', 32);
            $table->string('mode', 24);
            $table->string('status', 24);
            $table->dateTime('opens_at', 6)->nullable();
            $table->dateTime('closes_at', 6)->nullable();
            $table->unsignedInteger('duration_minutes')->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['institution_id', 'id'], 'assessments_uq1');
            $table->index(['institution_id', 'assignment_id', 'status'], 'assessments_idx1');
            $table->foreign(['institution_id', 'assignment_id'], 'assessments_fk1')->references(['institution_id', 'id'])->on('course_assignments')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id', 'schedule_id'], 'assessments_fk2')->references(['institution_id', 'id'])->on('schedules')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id'], 'assessments_fk3')->references(['id'])->on('institutions')->restrictOnDelete()->restrictOnUpdate();
        });
        DB::statement('ALTER TABLE assessments ADD CONSTRAINT assessments_chk1 CHECK (max_score > 0)');
        DB::statement('ALTER TABLE assessments ADD CONSTRAINT assessments_chk2 CHECK (weight > 0)');
        DB::statement('ALTER TABLE assessments ADD CONSTRAINT assessments_chk3 CHECK (opens_at IS NULL OR closes_at IS NULL OR opens_at < closes_at)');
    }

    public function down(): void
    {
        Schema::dropIfExists('assessments');
    }
};
