<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Table moderation_reports [L] — générée depuis le MPD du cahier des charges (§13.5).
 * Ne pas modifier à la main : éditer tools/schema/ puis relancer le générateur.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('moderation_reports', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('institution_id');
            $table->unsignedBigInteger('reporter_id');
            $table->string('target_type', 32);
            $table->unsignedBigInteger('target_id');
            $table->text('reason');
            $table->unsignedBigInteger('assigned_to')->nullable();
            $table->string('status', 24);
            $table->text('decision')->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['institution_id', 'id'], 'moderation_reports_uq1');
            $table->index(['institution_id', 'status', 'created_at'], 'moderation_reports_idx1');
            $table->foreign(['institution_id', 'reporter_id'], 'moderation_reports_fk1')->references(['institution_id', 'id'])->on('institution_users')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id', 'assigned_to'], 'moderation_reports_fk2')->references(['institution_id', 'id'])->on('institution_users')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id'], 'moderation_reports_fk3')->references(['id'])->on('institutions')->restrictOnDelete()->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('moderation_reports');
    }
};
