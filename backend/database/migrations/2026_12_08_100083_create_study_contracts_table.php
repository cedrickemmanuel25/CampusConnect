<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Table study_contracts [L] — générée depuis le MPD du cahier des charges (§13.5).
 * Ne pas modifier à la main : éditer tools/schema/ puis relancer le générateur.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('study_contracts', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('institution_id');
            $table->unsignedBigInteger('enrollment_id');
            $table->unsignedBigInteger('campus_id');
            $table->string('administrative_status', 24);
            $table->string('status', 24);
            $table->unsignedInteger('revision');
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->dateTime('approved_at', 6)->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['institution_id', 'id'], 'study_contracts_uq1');
            $table->unique(['institution_id', 'enrollment_id', 'revision'], 'study_contracts_uq2');
            $table->foreign(['institution_id', 'enrollment_id'], 'study_contracts_fk1')->references(['institution_id', 'id'])->on('enrollments')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id', 'campus_id'], 'study_contracts_fk2')->references(['institution_id', 'id'])->on('campuses')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id', 'approved_by'], 'study_contracts_fk3')->references(['institution_id', 'id'])->on('institution_users')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id'], 'study_contracts_fk4')->references(['id'])->on('institutions')->restrictOnDelete()->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('study_contracts');
    }
};
