<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Table privacy_requests [G] — générée depuis le MPD du cahier des charges (§13.5).
 * Ne pas modifier à la main : éditer tools/schema/ puis relancer le générateur.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('privacy_requests', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('institution_id')->nullable();
            $table->string('requester_ref', 191);
            $table->string('request_type', 32);
            $table->dateTime('deadline_at', 6);
            $table->unsignedBigInteger('assigned_to')->nullable();
            $table->string('status', 24);
            $table->string('decision', 24)->nullable();
            $table->text('reason')->nullable();
            $table->string('evidence_ref', 191)->nullable();
            $table->unsignedInteger('revision');
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->index(['institution_id', 'status', 'deadline_at'], 'privacy_requests_idx1');
            $table->foreign(['institution_id'], 'privacy_requests_fk1')->references(['id'])->on('institutions')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['assigned_to'], 'privacy_requests_fk2')->references(['id'])->on('users')->restrictOnDelete()->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('privacy_requests');
    }
};
