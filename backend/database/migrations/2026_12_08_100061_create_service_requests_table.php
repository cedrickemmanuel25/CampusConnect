<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Table service_requests [L] — générée depuis le MPD du cahier des charges (§13.5).
 * Ne pas modifier à la main : éditer tools/schema/ puis relancer le générateur.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_requests', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('institution_id');
            $table->unsignedBigInteger('service_type_id');
            $table->unsignedBigInteger('requester_id');
            $table->unsignedBigInteger('assigned_to')->nullable();
            $table->string('reference', 64);
            $table->text('description');
            $table->string('status', 24);
            $table->dateTime('appointment_at', 6)->nullable();
            $table->unsignedBigInteger('result_file_id')->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['institution_id', 'id'], 'service_requests_uq1');
            $table->unique(['institution_id', 'reference'], 'service_requests_uq2');
            $table->index(['institution_id', 'assigned_to', 'status'], 'service_requests_idx1');
            $table->foreign(['institution_id', 'service_type_id'], 'service_requests_fk1')->references(['institution_id', 'id'])->on('service_types')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id', 'requester_id'], 'service_requests_fk2')->references(['institution_id', 'id'])->on('institution_users')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id', 'assigned_to'], 'service_requests_fk3')->references(['institution_id', 'id'])->on('institution_users')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id'], 'service_requests_fk4')->references(['id'])->on('institutions')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['result_file_id'], 'service_requests_fk5')->references(['id'])->on('files')->restrictOnDelete()->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_requests');
    }
};
