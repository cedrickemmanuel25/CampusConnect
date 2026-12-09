<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Table study_contract_units [L] — générée depuis le MPD du cahier des charges (§13.5).
 * Ne pas modifier à la main : éditer tools/schema/ puis relancer le générateur.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('study_contract_units', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('institution_id');
            $table->unsignedBigInteger('contract_id');
            $table->unsignedBigInteger('unit_id');
            $table->string('kind', 24);
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['institution_id', 'id'], 'study_contract_units_uq1');
            $table->unique(['institution_id', 'contract_id', 'unit_id'], 'study_contract_units_uq2');
            $table->foreign(['institution_id', 'contract_id'], 'study_contract_units_fk1')->references(['institution_id', 'id'])->on('study_contracts')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id', 'unit_id'], 'study_contract_units_fk2')->references(['institution_id', 'id'])->on('teaching_units')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id'], 'study_contract_units_fk3')->references(['id'])->on('institutions')->restrictOnDelete()->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('study_contract_units');
    }
};
