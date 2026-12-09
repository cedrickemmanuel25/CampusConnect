<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Table audit_logs [G] — générée depuis le MPD du cahier des charges (§13.5).
 * Ne pas modifier à la main : éditer tools/schema/ puis relancer le générateur.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('institution_id')->nullable();
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('action', 100);
            $table->string('object_type', 64);
            $table->unsignedBigInteger('object_id')->nullable();
            $table->text('reason')->nullable();
            $table->json('details');
            $table->string('request_id', 64);
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->index(['institution_id', 'created_at'], 'audit_logs_idx1');
            $table->index(['actor_id', 'created_at'], 'audit_logs_idx2');
            $table->foreign(['institution_id'], 'audit_logs_fk1')->references(['id'])->on('institutions')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['actor_id'], 'audit_logs_fk2')->references(['id'])->on('users')->restrictOnDelete()->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};
