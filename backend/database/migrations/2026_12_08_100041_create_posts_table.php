<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Table posts [L] — générée depuis le MPD du cahier des charges (§13.5).
 * Ne pas modifier à la main : éditer tools/schema/ puis relancer le générateur.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('posts', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('institution_id');
            $table->unsignedBigInteger('group_id');
            $table->unsignedBigInteger('author_id');
            $table->string('kind', 24);
            $table->text('body');
            $table->unsignedBigInteger('file_id')->nullable();
            $table->string('status', 24);
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['institution_id', 'id'], 'posts_uq1');
            $table->index(['institution_id', 'group_id', 'created_at'], 'posts_idx1');
            $table->foreign(['institution_id', 'group_id'], 'posts_fk1')->references(['institution_id', 'id'])->on('community_groups')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id', 'author_id'], 'posts_fk2')->references(['institution_id', 'id'])->on('institution_users')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id'], 'posts_fk3')->references(['id'])->on('institutions')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['file_id'], 'posts_fk4')->references(['id'])->on('files')->restrictOnDelete()->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('posts');
    }
};
