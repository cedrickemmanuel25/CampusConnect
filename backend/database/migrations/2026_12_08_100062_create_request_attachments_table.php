<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Table request_attachments [L] — générée depuis le MPD du cahier des charges (§13.5).
 * Ne pas modifier à la main : éditer tools/schema/ puis relancer le générateur.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('request_attachments', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('institution_id');
            $table->unsignedBigInteger('request_id');
            $table->unsignedBigInteger('file_id');
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['institution_id', 'id'], 'request_attachments_uq1');
            $table->unique(['institution_id', 'request_id', 'file_id'], 'request_attachments_uq2');
            $table->foreign(['institution_id', 'request_id'], 'request_attachments_fk1')->references(['institution_id', 'id'])->on('service_requests')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id'], 'request_attachments_fk2')->references(['id'])->on('institutions')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['file_id'], 'request_attachments_fk3')->references(['id'])->on('files')->restrictOnDelete()->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('request_attachments');
    }
};
