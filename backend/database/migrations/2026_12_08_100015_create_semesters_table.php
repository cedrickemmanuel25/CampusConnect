<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Table semesters [L] — générée depuis le MPD du cahier des charges (§13.5).
 * Ne pas modifier à la main : éditer tools/schema/ puis relancer le générateur.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('semesters', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('institution_id');
            $table->unsignedBigInteger('year_id');
            $table->string('code', 32);
            $table->date('starts_on');
            $table->date('ends_on');
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['institution_id', 'id'], 'semesters_uq1');
            $table->unique(['institution_id', 'year_id', 'code'], 'semesters_uq2');
            $table->foreign(['institution_id', 'year_id'], 'semesters_fk1')->references(['institution_id', 'id'])->on('academic_years')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id'], 'semesters_fk2')->references(['id'])->on('institutions')->restrictOnDelete()->restrictOnUpdate();
        });
        DB::statement('ALTER TABLE semesters ADD CONSTRAINT semesters_chk1 CHECK (starts_on < ends_on)');
    }

    public function down(): void
    {
        Schema::dropIfExists('semesters');
    }
};
