<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Table conversations [L] — générée depuis le MPD du cahier des charges (§13.5).
 * Ne pas modifier à la main : éditer tools/schema/ puis relancer le générateur.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('conversations', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('institution_id');
            $table->unsignedBigInteger('group_id')->nullable();
            $table->string('kind', 24);
            $table->string('private_pair_key', 191)->nullable();
            $table->string('status', 24);
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['institution_id', 'id'], 'conversations_uq1');
            $table->unique(['institution_id', 'private_pair_key'], 'conversations_uq2');
            $table->foreign(['institution_id', 'group_id'], 'conversations_fk1')->references(['institution_id', 'id'])->on('community_groups')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id'], 'conversations_fk2')->references(['id'])->on('institutions')->restrictOnDelete()->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('conversations');
    }
};
