<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Table ticket_events [G] — générée depuis le MPD du cahier des charges (§13.5).
 * Ne pas modifier à la main : éditer tools/schema/ puis relancer le générateur.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ticket_events', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('ticket_id');
            $table->unsignedBigInteger('actor_id');
            $table->text('body');
            $table->string('status', 24);
            $table->string('visibility', 24);
            $table->unsignedBigInteger('file_id')->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->index(['ticket_id', 'created_at'], 'ticket_events_idx1');
            $table->foreign(['ticket_id'], 'ticket_events_fk1')->references(['id'])->on('support_tickets')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['actor_id'], 'ticket_events_fk2')->references(['id'])->on('users')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['file_id'], 'ticket_events_fk3')->references(['id'])->on('files')->restrictOnDelete()->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ticket_events');
    }
};
