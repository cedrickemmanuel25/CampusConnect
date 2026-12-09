<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Table schedules [L] — générée depuis le MPD du cahier des charges (§13.5).
 * Ne pas modifier à la main : éditer tools/schema/ puis relancer le générateur.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('schedules', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('institution_id');
            $table->unsignedBigInteger('assignment_id');
            $table->unsignedBigInteger('classroom_id')->nullable();
            $table->dateTime('starts_at', 6);
            $table->dateTime('ends_at', 6);
            $table->string('type', 24);
            $table->string('remote_url', 500)->nullable();
            $table->string('status', 24);
            $table->unsignedInteger('revision');
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['institution_id', 'id'], 'schedules_uq1');
            $table->index(['institution_id', 'classroom_id', 'starts_at'], 'schedules_idx1');
            $table->index(['institution_id', 'assignment_id', 'starts_at'], 'schedules_idx2');
            $table->foreign(['institution_id', 'assignment_id'], 'schedules_fk1')->references(['institution_id', 'id'])->on('course_assignments')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id', 'classroom_id'], 'schedules_fk2')->references(['institution_id', 'id'])->on('classrooms')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id'], 'schedules_fk3')->references(['id'])->on('institutions')->restrictOnDelete()->restrictOnUpdate();
        });
        DB::statement('ALTER TABLE schedules ADD CONSTRAINT schedules_chk1 CHECK (starts_at < ends_at)');
    }

    public function down(): void
    {
        Schema::dropIfExists('schedules');
    }
};
