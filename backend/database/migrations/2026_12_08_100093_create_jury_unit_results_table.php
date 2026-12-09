<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Table jury_unit_results [L] — générée depuis le MPD du cahier des charges (§13.5).
 * Ne pas modifier à la main : éditer tools/schema/ puis relancer le générateur.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('jury_unit_results', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('institution_id');
            $table->unsignedBigInteger('decision_id');
            $table->unsignedBigInteger('unit_id');
            $table->decimal('score', 10, 3)->nullable();
            $table->decimal('credits_acquired', 10, 3);
            $table->string('outcome', 24);
            $table->json('source_snapshot');
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['institution_id', 'id'], 'jury_unit_results_uq1');
            $table->unique(['institution_id', 'decision_id', 'unit_id'], 'jury_unit_results_uq2');
            $table->foreign(['institution_id', 'decision_id'], 'jury_unit_results_fk1')->references(['institution_id', 'id'])->on('jury_decisions')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id', 'unit_id'], 'jury_unit_results_fk2')->references(['institution_id', 'id'])->on('teaching_units')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id'], 'jury_unit_results_fk3')->references(['id'])->on('institutions')->restrictOnDelete()->restrictOnUpdate();
        });
        DB::statement('ALTER TABLE jury_unit_results ADD CONSTRAINT jury_unit_results_chk1 CHECK (credits_acquired >= 0)');
        DB::statement('ALTER TABLE jury_unit_results ADD CONSTRAINT jury_unit_results_chk2 CHECK (score IS NULL OR score >= 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('jury_unit_results');
    }
};
