<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Table jury_decisions [L] — générée depuis le MPD du cahier des charges (§13.5).
 * Ne pas modifier à la main : éditer tools/schema/ puis relancer le générateur.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('jury_decisions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('institution_id');
            $table->unsignedBigInteger('jury_id');
            $table->unsignedBigInteger('enrollment_id');
            $table->string('decision_code', 32);
            $table->text('reason')->nullable();
            $table->decimal('credits_total', 10, 3);
            $table->json('source_snapshot');
            $table->string('status', 24);
            $table->unsignedInteger('revision');
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['institution_id', 'id'], 'jury_decisions_uq1');
            $table->unique(['institution_id', 'jury_id', 'enrollment_id'], 'jury_decisions_uq2');
            $table->foreign(['institution_id', 'jury_id'], 'jury_decisions_fk1')->references(['institution_id', 'id'])->on('jury_sessions')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id', 'enrollment_id'], 'jury_decisions_fk2')->references(['institution_id', 'id'])->on('enrollments')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id'], 'jury_decisions_fk3')->references(['id'])->on('institutions')->restrictOnDelete()->restrictOnUpdate();
        });
        DB::statement('ALTER TABLE jury_decisions ADD CONSTRAINT jury_decisions_chk1 CHECK (credits_total >= 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('jury_decisions');
    }
};
