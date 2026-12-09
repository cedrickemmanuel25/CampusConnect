<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Table operational_incidents [G] — générée depuis le MPD du cahier des charges (§13.5).
 * Ne pas modifier à la main : éditer tools/schema/ puis relancer le générateur.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('operational_incidents', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('institution_id')->nullable();
            $table->string('service', 64);
            $table->string('severity', 8);
            $table->string('summary', 255);
            $table->string('metric_ref', 191)->nullable();
            $table->unsignedBigInteger('assigned_to')->nullable();
            $table->string('status', 24);
            $table->dateTime('resolved_at', 6)->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->index(['status', 'severity', 'created_at'], 'operational_incidents_idx1');
            $table->foreign(['institution_id'], 'operational_incidents_fk1')->references(['id'])->on('institutions')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['assigned_to'], 'operational_incidents_fk2')->references(['id'])->on('users')->restrictOnDelete()->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('operational_incidents');
    }
};
