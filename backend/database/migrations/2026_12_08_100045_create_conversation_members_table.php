<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Table conversation_members [L] — générée depuis le MPD du cahier des charges (§13.5).
 * Ne pas modifier à la main : éditer tools/schema/ puis relancer le générateur.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('conversation_members', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('institution_id');
            $table->unsignedBigInteger('conversation_id');
            $table->unsignedBigInteger('membership_id');
            $table->string('status', 24);
            $table->dateTime('last_read_at', 6)->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['institution_id', 'id'], 'conversation_members_uq1');
            $table->unique(['institution_id', 'conversation_id', 'membership_id'], 'conversation_members_uq2');
            $table->foreign(['institution_id', 'conversation_id'], 'conversation_members_fk1')->references(['institution_id', 'id'])->on('conversations')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id', 'membership_id'], 'conversation_members_fk2')->references(['institution_id', 'id'])->on('institution_users')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id'], 'conversation_members_fk3')->references(['id'])->on('institutions')->restrictOnDelete()->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('conversation_members');
    }
};
