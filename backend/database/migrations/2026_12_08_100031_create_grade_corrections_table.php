<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Table grade_corrections [L] — générée depuis le MPD du cahier des charges (§13.5).
 * Ne pas modifier à la main : éditer tools/schema/ puis relancer le générateur.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('grade_corrections', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('institution_id');
            $table->unsignedBigInteger('grade_id');
            $table->unsignedBigInteger('requested_by');
            $table->unsignedBigInteger('decided_by')->nullable();
            $table->decimal('old_score', 9, 3)->nullable();
            $table->decimal('new_score', 9, 3)->nullable();
            $table->string('old_absence', 24);
            $table->string('new_absence', 24);
            $table->text('reason');
            $table->string('status', 24);
            $table->dateTime('decided_at', 6)->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['institution_id', 'id'], 'grade_corrections_uq1');
            $table->index(['institution_id', 'grade_id', 'created_at'], 'grade_corrections_idx1');
            $table->foreign(['institution_id', 'grade_id'], 'grade_corrections_fk1')->references(['institution_id', 'id'])->on('grades')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id', 'requested_by'], 'grade_corrections_fk2')->references(['institution_id', 'id'])->on('institution_users')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id', 'decided_by'], 'grade_corrections_fk3')->references(['institution_id', 'id'])->on('institution_users')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id'], 'grade_corrections_fk4')->references(['id'])->on('institutions')->restrictOnDelete()->restrictOnUpdate();
        });
        DB::statement('ALTER TABLE grade_corrections ADD CONSTRAINT grade_corrections_chk1 CHECK ((old_score IS NULL OR old_score >= 0) AND (new_score IS NULL OR new_score >= 0))');
    }

    public function down(): void
    {
        Schema::dropIfExists('grade_corrections');
    }
};
