<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Table jury_approvals [L] — générée depuis le MPD du cahier des charges (§13.5).
 * Ne pas modifier à la main : éditer tools/schema/ puis relancer le générateur.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('jury_approvals', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('institution_id');
            $table->unsignedBigInteger('jury_id');
            $table->unsignedBigInteger('membership_id');
            $table->string('decision', 24);
            $table->string('approved_hash', 64);
            $table->text('reason')->nullable();
            $table->dateTime('approved_at', 6);
            $table->unsignedBigInteger('pv_file_id')->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['institution_id', 'id'], 'jury_approvals_uq1');
            $table->unique(['institution_id', 'jury_id', 'membership_id', 'approved_hash'], 'jury_approvals_uq2');
            $table->foreign(['institution_id', 'jury_id'], 'jury_approvals_fk1')->references(['institution_id', 'id'])->on('jury_sessions')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id', 'membership_id'], 'jury_approvals_fk2')->references(['institution_id', 'id'])->on('institution_users')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id'], 'jury_approvals_fk3')->references(['id'])->on('institutions')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['pv_file_id'], 'jury_approvals_fk4')->references(['id'])->on('files')->restrictOnDelete()->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('jury_approvals');
    }
};
