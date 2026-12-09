<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Table campus_travel_times [L] — générée depuis le MPD du cahier des charges (§13.5).
 * Ne pas modifier à la main : éditer tools/schema/ puis relancer le générateur.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('campus_travel_times', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('institution_id');
            $table->unsignedBigInteger('from_campus_id');
            $table->unsignedBigInteger('to_campus_id');
            $table->unsignedInteger('minutes');
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['institution_id', 'id'], 'campus_travel_times_uq1');
            $table->unique(['institution_id', 'from_campus_id', 'to_campus_id'], 'campus_travel_times_uq2');
            $table->foreign(['institution_id', 'from_campus_id'], 'campus_travel_times_fk1')->references(['institution_id', 'id'])->on('campuses')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id', 'to_campus_id'], 'campus_travel_times_fk2')->references(['institution_id', 'id'])->on('campuses')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id'], 'campus_travel_times_fk3')->references(['id'])->on('institutions')->restrictOnDelete()->restrictOnUpdate();
        });
        DB::statement('ALTER TABLE campus_travel_times ADD CONSTRAINT campus_travel_times_chk1 CHECK (from_campus_id <> to_campus_id)');
    }

    public function down(): void
    {
        Schema::dropIfExists('campus_travel_times');
    }
};
