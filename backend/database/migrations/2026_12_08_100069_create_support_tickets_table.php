<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Table support_tickets [G] — générée depuis le MPD du cahier des charges (§13.5).
 * Ne pas modifier à la main : éditer tools/schema/ puis relancer le générateur.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('support_tickets', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('institution_id')->nullable();
            $table->unsignedBigInteger('requester_id');
            $table->unsignedBigInteger('assigned_to')->nullable();
            $table->string('reference', 64);
            $table->string('category', 32);
            $table->string('priority', 8);
            $table->string('subject', 191);
            $table->string('status', 24);
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['reference'], 'support_tickets_uq1');
            $table->index(['institution_id', 'status'], 'support_tickets_idx1');
            $table->foreign(['institution_id'], 'support_tickets_fk1')->references(['id'])->on('institutions')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['requester_id'], 'support_tickets_fk2')->references(['id'])->on('users')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['assigned_to'], 'support_tickets_fk3')->references(['id'])->on('users')->restrictOnDelete()->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('support_tickets');
    }
};
