<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Table central_role_approvals [G] — générée depuis le MPD du cahier des charges (§13.5).
 * Ne pas modifier à la main : éditer tools/schema/ puis relancer le générateur.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('central_role_approvals', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('role_id');
            $table->unsignedBigInteger('requested_by');
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->text('justification');
            $table->string('status', 24);
            $table->dateTime('expires_at', 6)->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->index(['user_id', 'role_id', 'status'], 'central_role_approvals_idx1');
            $table->foreign(['user_id'], 'central_role_approvals_fk1')->references(['id'])->on('users')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['role_id'], 'central_role_approvals_fk2')->references(['id'])->on('roles')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['requested_by'], 'central_role_approvals_fk3')->references(['id'])->on('users')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['approved_by'], 'central_role_approvals_fk4')->references(['id'])->on('users')->restrictOnDelete()->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('central_role_approvals');
    }
};
