<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Table messages [L] — générée depuis le MPD du cahier des charges (§13.5).
 * Ne pas modifier à la main : éditer tools/schema/ puis relancer le générateur.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('messages', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('institution_id');
            $table->unsignedBigInteger('conversation_id');
            $table->unsignedBigInteger('sender_id');
            $table->text('body')->nullable();
            $table->unsignedBigInteger('file_id')->nullable();
            $table->string('client_key', 64);
            $table->string('status', 24);
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['institution_id', 'id'], 'messages_uq1');
            $table->unique(['institution_id', 'conversation_id', 'sender_id', 'client_key'], 'messages_uq2');
            $table->index(['institution_id', 'conversation_id', 'created_at'], 'messages_idx1');
            $table->foreign(['institution_id', 'conversation_id'], 'messages_fk1')->references(['institution_id', 'id'])->on('conversations')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id', 'sender_id'], 'messages_fk2')->references(['institution_id', 'id'])->on('institution_users')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id'], 'messages_fk3')->references(['id'])->on('institutions')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['file_id'], 'messages_fk4')->references(['id'])->on('files')->restrictOnDelete()->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('messages');
    }
};
