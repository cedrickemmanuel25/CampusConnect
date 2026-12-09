<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Table students [L] — générée depuis le MPD du cahier des charges (§13.5).
 * Ne pas modifier à la main : éditer tools/schema/ puis relancer le générateur.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('students', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('institution_id');
            $table->unsignedBigInteger('membership_id')->nullable();
            $table->string('matricule', 64);
            $table->string('first_name', 100);
            $table->string('last_name', 100);
            $table->string('source_ref', 100)->nullable();
            $table->string('status', 24);
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['institution_id', 'id'], 'students_uq1');
            $table->unique(['institution_id', 'matricule'], 'students_uq2');
            $table->unique(['institution_id', 'membership_id'], 'students_uq3');
            $table->unique(['institution_id', 'source_ref'], 'students_uq4');
            $table->foreign(['institution_id', 'membership_id'], 'students_fk1')->references(['institution_id', 'id'])->on('institution_users')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id'], 'students_fk2')->references(['id'])->on('institutions')->restrictOnDelete()->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('students');
    }
};
