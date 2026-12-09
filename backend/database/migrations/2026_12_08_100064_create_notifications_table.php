<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Table notifications [G] — générée depuis le MPD du cahier des charges (§13.5).
 * Ne pas modifier à la main : éditer tools/schema/ puis relancer le générateur.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notifications', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('institution_id')->nullable();
            $table->unsignedBigInteger('user_id');
            $table->string('event_key', 191);
            $table->string('kind', 32);
            $table->string('target_type', 32);
            $table->unsignedBigInteger('target_id');
            $table->dateTime('read_at', 6)->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['user_id', 'event_key'], 'notifications_uq1');
            $table->index(['user_id', 'read_at', 'created_at'], 'notifications_idx1');
            $table->foreign(['institution_id'], 'notifications_fk1')->references(['id'])->on('institutions')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['user_id'], 'notifications_fk2')->references(['id'])->on('users')->restrictOnDelete()->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
    }
};
