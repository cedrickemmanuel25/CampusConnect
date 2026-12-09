<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Table attendance_justifications [L] — générée depuis le MPD du cahier des charges (§13.5).
 * Ne pas modifier à la main : éditer tools/schema/ puis relancer le générateur.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendance_justifications', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('institution_id');
            $table->unsignedBigInteger('record_id');
            $table->unsignedBigInteger('requester_id');
            $table->string('reason_category', 32);
            $table->unsignedBigInteger('file_id')->nullable();
            $table->text('note')->nullable();
            $table->string('status', 24);
            $table->unsignedBigInteger('decided_by')->nullable();
            $table->text('decision_reason')->nullable();
            $table->unsignedInteger('revision');
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['institution_id', 'id'], 'attendance_justifications_uq1');
            $table->index(['institution_id', 'record_id', 'status'], 'attendance_justifications_idx1');
            $table->foreign(['institution_id', 'record_id'], 'attendance_justifications_fk1')->references(['institution_id', 'id'])->on('attendance_records')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id', 'requester_id'], 'attendance_justifications_fk2')->references(['institution_id', 'id'])->on('institution_users')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id', 'decided_by'], 'attendance_justifications_fk3')->references(['institution_id', 'id'])->on('institution_users')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id'], 'attendance_justifications_fk4')->references(['id'])->on('institutions')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['file_id'], 'attendance_justifications_fk5')->references(['id'])->on('files')->restrictOnDelete()->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_justifications');
    }
};
