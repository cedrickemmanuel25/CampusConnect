<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Table attendance_records [L] — générée depuis le MPD du cahier des charges (§13.5).
 * Ne pas modifier à la main : éditer tools/schema/ puis relancer le générateur.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendance_records', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('institution_id');
            $table->unsignedBigInteger('sheet_id');
            $table->unsignedBigInteger('enrollment_id');
            $table->string('status', 24);
            $table->dateTime('arrived_at', 6)->nullable();
            $table->text('comment')->nullable();
            $table->unsignedInteger('revision');
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['institution_id', 'id'], 'attendance_records_uq1');
            $table->unique(['institution_id', 'sheet_id', 'enrollment_id'], 'attendance_records_uq2');
            $table->foreign(['institution_id', 'sheet_id'], 'attendance_records_fk1')->references(['institution_id', 'id'])->on('attendance_sheets')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id', 'enrollment_id'], 'attendance_records_fk2')->references(['institution_id', 'id'])->on('enrollments')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id'], 'attendance_records_fk3')->references(['id'])->on('institutions')->restrictOnDelete()->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_records');
    }
};
