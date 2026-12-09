<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Table attendance_corrections [L] — générée depuis le MPD du cahier des charges (§13.5).
 * Ne pas modifier à la main : éditer tools/schema/ puis relancer le générateur.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendance_corrections', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('institution_id');
            $table->unsignedBigInteger('record_id');
            $table->unsignedBigInteger('requested_by');
            $table->unsignedBigInteger('decided_by')->nullable();
            $table->string('old_status', 24);
            $table->string('new_status', 24);
            $table->text('reason');
            $table->unsignedBigInteger('evidence_file_id')->nullable();
            $table->string('status', 24);
            $table->unsignedInteger('revision');
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['institution_id', 'id'], 'attendance_corrections_uq1');
            $table->index(['institution_id', 'record_id', 'created_at'], 'attendance_corrections_idx1');
            $table->foreign(['institution_id', 'record_id'], 'attendance_corrections_fk1')->references(['institution_id', 'id'])->on('attendance_records')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id', 'requested_by'], 'attendance_corrections_fk2')->references(['institution_id', 'id'])->on('institution_users')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id', 'decided_by'], 'attendance_corrections_fk3')->references(['institution_id', 'id'])->on('institution_users')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id'], 'attendance_corrections_fk4')->references(['id'])->on('institutions')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['evidence_file_id'], 'attendance_corrections_fk5')->references(['id'])->on('files')->restrictOnDelete()->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_corrections');
    }
};
