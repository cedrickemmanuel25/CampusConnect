<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Table import_rows [L] — générée depuis le MPD du cahier des charges (§13.5).
 * Ne pas modifier à la main : éditer tools/schema/ puis relancer le générateur.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('import_rows', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('institution_id');
            $table->unsignedBigInteger('job_id');
            $table->unsignedInteger('row_number');
            $table->string('source_ref', 100)->nullable();
            $table->string('status', 24);
            $table->json('errors')->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['institution_id', 'id'], 'import_rows_uq1');
            $table->unique(['institution_id', 'job_id', 'row_number'], 'import_rows_uq2');
            $table->foreign(['institution_id', 'job_id'], 'import_rows_fk1')->references(['institution_id', 'id'])->on('import_jobs')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id'], 'import_rows_fk2')->references(['id'])->on('institutions')->restrictOnDelete()->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('import_rows');
    }
};
