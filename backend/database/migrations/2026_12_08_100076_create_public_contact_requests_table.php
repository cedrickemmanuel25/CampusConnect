<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Table public_contact_requests [G] — générée depuis le MPD du cahier des charges (§13.5).
 * Ne pas modifier à la main : éditer tools/schema/ puis relancer le générateur.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('public_contact_requests', function (Blueprint $table): void {
            $table->id();
            $table->string('reference', 64);
            $table->char('request_key_hash', 64);
            $table->char('payload_hash', 64);
            $table->string('name', 191);
            $table->string('email', 191);
            $table->string('organization', 191)->nullable();
            $table->string('job_title', 100)->nullable();
            $table->string('kind', 32);
            $table->text('message');
            $table->string('status', 24);
            $table->unsignedBigInteger('assignee_id')->nullable();
            $table->unsignedInteger('revision');
            $table->dateTime('closed_at', 6)->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['reference'], 'public_contact_requests_uq1');
            $table->unique(['request_key_hash'], 'public_contact_requests_uq2');
            $table->index(['status', 'created_at'], 'public_contact_requests_idx1');
            $table->index(['assignee_id', 'status'], 'public_contact_requests_idx2');
            $table->foreign(['assignee_id'], 'public_contact_requests_fk1')->references(['id'])->on('users')->restrictOnDelete()->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('public_contact_requests');
    }
};
