<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Table institution_contracts [L] — générée depuis le MPD du cahier des charges (§13.5).
 * Ne pas modifier à la main : éditer tools/schema/ puis relancer le générateur.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('institution_contracts', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('institution_id');
            $table->unsignedBigInteger('plan_id');
            $table->date('starts_on');
            $table->date('ends_on');
            $table->unsignedInteger('seat_count');
            $table->unsignedBigInteger('amount_xof');
            $table->unsignedBigInteger('contract_file_id')->nullable();
            $table->string('status', 24);
            $table->unsignedInteger('revision');
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['institution_id', 'id'], 'institution_contracts_uq1');
            $table->index(['institution_id', 'status', 'ends_on'], 'institution_contracts_idx1');
            $table->foreign(['institution_id'], 'institution_contracts_fk1')->references(['id'])->on('institutions')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['plan_id'], 'institution_contracts_fk2')->references(['id'])->on('commercial_plans')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['contract_file_id'], 'institution_contracts_fk3')->references(['id'])->on('files')->restrictOnDelete()->restrictOnUpdate();
        });
        DB::statement('ALTER TABLE institution_contracts ADD CONSTRAINT institution_contracts_chk1 CHECK (starts_on < ends_on)');
    }

    public function down(): void
    {
        Schema::dropIfExists('institution_contracts');
    }
};
