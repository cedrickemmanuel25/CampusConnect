<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Table reactions [L] — générée depuis le MPD du cahier des charges (§13.5).
 * Ne pas modifier à la main : éditer tools/schema/ puis relancer le générateur.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reactions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('institution_id');
            $table->unsignedBigInteger('post_id');
            $table->unsignedBigInteger('membership_id');
            $table->string('kind', 24);
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['institution_id', 'id'], 'reactions_uq1');
            $table->unique(['institution_id', 'post_id', 'membership_id', 'kind'], 'reactions_uq2');
            $table->foreign(['institution_id', 'post_id'], 'reactions_fk1')->references(['institution_id', 'id'])->on('posts')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id', 'membership_id'], 'reactions_fk2')->references(['institution_id', 'id'])->on('institution_users')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id'], 'reactions_fk3')->references(['id'])->on('institutions')->restrictOnDelete()->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reactions');
    }
};
