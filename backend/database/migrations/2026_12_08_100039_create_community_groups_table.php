<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Table community_groups [L] — générée depuis le MPD du cahier des charges (§13.5).
 * Ne pas modifier à la main : éditer tools/schema/ puis relancer le générateur.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('community_groups', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('institution_id');
            $table->unsignedBigInteger('class_id')->nullable();
            $table->unsignedBigInteger('program_id')->nullable();
            $table->unsignedBigInteger('level_id')->nullable();
            $table->string('name', 191);
            $table->string('visibility', 24);
            $table->string('kind', 24);
            $table->string('status', 24);
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['institution_id', 'id'], 'community_groups_uq1');
            $table->index(['institution_id', 'kind', 'status'], 'community_groups_idx1');
            $table->foreign(['institution_id', 'class_id'], 'community_groups_fk1')->references(['institution_id', 'id'])->on('classes')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id', 'program_id'], 'community_groups_fk2')->references(['institution_id', 'id'])->on('programs')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id', 'level_id'], 'community_groups_fk3')->references(['institution_id', 'id'])->on('academic_levels')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id'], 'community_groups_fk4')->references(['id'])->on('institutions')->restrictOnDelete()->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('community_groups');
    }
};
