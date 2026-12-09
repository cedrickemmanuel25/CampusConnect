<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Table document_templates [L] — générée depuis le MPD du cahier des charges (§13.5).
 * Ne pas modifier à la main : éditer tools/schema/ puis relancer le générateur.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_templates', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('institution_id');
            $table->string('type', 32);
            $table->unsignedBigInteger('template_file_id');
            $table->string('required_source', 32);
            $table->json('fields');
            $table->json('validity_policy');
            $table->string('status', 24);
            $table->unsignedInteger('revision');
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['institution_id', 'id'], 'document_templates_uq1');
            $table->unique(['institution_id', 'type', 'revision'], 'document_templates_uq2');
            $table->foreign(['institution_id', 'approved_by'], 'document_templates_fk1')->references(['institution_id', 'id'])->on('institution_users')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id'], 'document_templates_fk2')->references(['id'])->on('institutions')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['template_file_id'], 'document_templates_fk3')->references(['id'])->on('files')->restrictOnDelete()->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_templates');
    }
};
