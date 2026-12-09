<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Table event_registrations [L] — générée depuis le MPD du cahier des charges (§13.5).
 * Ne pas modifier à la main : éditer tools/schema/ puis relancer le générateur.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('event_registrations', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('institution_id');
            $table->unsignedBigInteger('event_id');
            $table->unsignedBigInteger('membership_id');
            $table->string('status', 24);
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['institution_id', 'id'], 'event_registrations_uq1');
            $table->unique(['institution_id', 'event_id', 'membership_id'], 'event_registrations_uq2');
            $table->foreign(['institution_id', 'event_id'], 'event_registrations_fk1')->references(['institution_id', 'id'])->on('events')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id', 'membership_id'], 'event_registrations_fk2')->references(['institution_id', 'id'])->on('institution_users')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id'], 'event_registrations_fk3')->references(['id'])->on('institutions')->restrictOnDelete()->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('event_registrations');
    }
};
