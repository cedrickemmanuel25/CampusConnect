<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Table import_jobs [L] — générée depuis le MPD du cahier des charges (§13.5).
 * Ne pas modifier à la main : éditer tools/schema/ puis relancer le générateur.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('import_jobs', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('institution_id');
            $table->unsignedBigInteger('actor_id');
            $table->unsignedBigInteger('source_file_id');
            $table->string('source_hash', 64);
            $table->string('status', 24);
            $table->json('summary');
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['institution_id', 'id'], 'import_jobs_uq1');
            $table->unique(['institution_id', 'source_hash'], 'import_jobs_uq2');
            $table->foreign(['institution_id', 'actor_id'], 'import_jobs_fk1')->references(['institution_id', 'id'])->on('institution_users')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id'], 'import_jobs_fk2')->references(['id'])->on('institutions')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['source_file_id'], 'import_jobs_fk3')->references(['id'])->on('files')->restrictOnDelete()->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('import_jobs');
    }
};
