<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Table attendance_sheets [L] — générée depuis le MPD du cahier des charges (§13.5).
 * Ne pas modifier à la main : éditer tools/schema/ puis relancer le générateur.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendance_sheets', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('institution_id');
            $table->unsignedBigInteger('schedule_id');
            $table->unsignedBigInteger('recorded_by');
            $table->string('status', 24);
            $table->unsignedInteger('revision');
            $table->dateTime('submitted_at', 6)->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['institution_id', 'id'], 'attendance_sheets_uq1');
            $table->unique(['institution_id', 'schedule_id'], 'attendance_sheets_uq2');
            $table->foreign(['institution_id', 'schedule_id'], 'attendance_sheets_fk1')->references(['institution_id', 'id'])->on('schedules')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id', 'recorded_by'], 'attendance_sheets_fk2')->references(['institution_id', 'id'])->on('institution_users')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id'], 'attendance_sheets_fk3')->references(['id'])->on('institutions')->restrictOnDelete()->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_sheets');
    }
};
