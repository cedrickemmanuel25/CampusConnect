<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Table request_events [L] — générée depuis le MPD du cahier des charges (§13.5).
 * Ne pas modifier à la main : éditer tools/schema/ puis relancer le générateur.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('request_events', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('institution_id');
            $table->unsignedBigInteger('request_id');
            $table->unsignedBigInteger('actor_id');
            $table->string('status', 24);
            $table->text('reason')->nullable();
            $table->string('visibility', 24);
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['institution_id', 'id'], 'request_events_uq1');
            $table->index(['institution_id', 'request_id', 'created_at'], 'request_events_idx1');
            $table->foreign(['institution_id', 'request_id'], 'request_events_fk1')->references(['institution_id', 'id'])->on('service_requests')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id', 'actor_id'], 'request_events_fk2')->references(['institution_id', 'id'])->on('institution_users')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id'], 'request_events_fk3')->references(['id'])->on('institutions')->restrictOnDelete()->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('request_events');
    }
};
