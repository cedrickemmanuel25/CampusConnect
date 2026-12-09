<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Table departments [L] — générée depuis le MPD du cahier des charges (§13.5).
 * Ne pas modifier à la main : éditer tools/schema/ puis relancer le générateur.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('departments', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('institution_id');
            $table->unsignedBigInteger('faculty_id')->nullable();
            $table->string('code', 32);
            $table->string('name', 191);
            $table->string('status', 24);
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['institution_id', 'id'], 'departments_uq1');
            $table->unique(['institution_id', 'code'], 'departments_uq2');
            $table->foreign(['institution_id', 'faculty_id'], 'departments_fk1')->references(['institution_id', 'id'])->on('faculties')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id'], 'departments_fk2')->references(['id'])->on('institutions')->restrictOnDelete()->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('departments');
    }
};
