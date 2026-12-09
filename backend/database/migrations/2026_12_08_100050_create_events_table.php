<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Table events [L] — générée depuis le MPD du cahier des charges (§13.5).
 * Ne pas modifier à la main : éditer tools/schema/ puis relancer le générateur.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('events', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('institution_id');
            $table->unsignedBigInteger('class_id')->nullable();
            $table->unsignedBigInteger('organizer_id');
            $table->string('title', 191);
            $table->text('description');
            $table->string('venue', 255);
            $table->dateTime('starts_at', 6);
            $table->dateTime('ends_at', 6);
            $table->unsignedInteger('capacity')->nullable();
            $table->dateTime('registration_closes_at', 6)->nullable();
            $table->string('status', 24);
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['institution_id', 'id'], 'events_uq1');
            $table->index(['institution_id', 'starts_at'], 'events_idx1');
            $table->foreign(['institution_id', 'class_id'], 'events_fk1')->references(['institution_id', 'id'])->on('classes')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id', 'organizer_id'], 'events_fk2')->references(['institution_id', 'id'])->on('institution_users')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id'], 'events_fk3')->references(['id'])->on('institutions')->restrictOnDelete()->restrictOnUpdate();
        });
        DB::statement('ALTER TABLE events ADD CONSTRAINT events_chk1 CHECK (starts_at < ends_at)');
    }

    public function down(): void
    {
        Schema::dropIfExists('events');
    }
};
