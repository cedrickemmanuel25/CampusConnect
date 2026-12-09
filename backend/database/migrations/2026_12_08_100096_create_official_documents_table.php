<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Table official_documents [L] — générée depuis le MPD du cahier des charges (§13.5).
 * Ne pas modifier à la main : éditer tools/schema/ puis relancer le générateur.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('official_documents', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('institution_id');
            $table->unsignedBigInteger('enrollment_id');
            $table->unsignedBigInteger('template_id');
            $table->unsignedBigInteger('service_request_id')->nullable();
            $table->string('source_type', 32);
            $table->unsignedBigInteger('source_id');
            $table->json('source_snapshot');
            $table->unsignedBigInteger('file_id')->nullable();
            $table->string('reference', 64);
            $table->string('verification_hash', 64);
            $table->string('content_hash', 64)->nullable();
            $table->unsignedBigInteger('issuer_id');
            $table->string('status', 24);
            $table->dateTime('issued_at', 6)->nullable();
            $table->dateTime('expires_at', 6)->nullable();
            $table->unsignedBigInteger('replaces_id')->nullable();
            $table->unsignedInteger('revision');
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['institution_id', 'id'], 'official_documents_uq1');
            $table->unique(['institution_id', 'reference'], 'official_documents_uq2');
            $table->unique(['verification_hash'], 'official_documents_uq3');
            $table->index(['institution_id', 'enrollment_id', 'status'], 'official_documents_idx1');
            $table->foreign(['institution_id', 'enrollment_id'], 'official_documents_fk1')->references(['institution_id', 'id'])->on('enrollments')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id', 'template_id'], 'official_documents_fk2')->references(['institution_id', 'id'])->on('document_templates')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id', 'service_request_id'], 'official_documents_fk3')->references(['institution_id', 'id'])->on('service_requests')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id', 'issuer_id'], 'official_documents_fk4')->references(['institution_id', 'id'])->on('institution_users')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id', 'replaces_id'], 'official_documents_fk5')->references(['institution_id', 'id'])->on('official_documents')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id'], 'official_documents_fk6')->references(['id'])->on('institutions')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['file_id'], 'official_documents_fk7')->references(['id'])->on('files')->restrictOnDelete()->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('official_documents');
    }
};
