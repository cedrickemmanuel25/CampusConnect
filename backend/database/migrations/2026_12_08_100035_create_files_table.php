<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Table files [G] — générée depuis le MPD du cahier des charges (§13.5).
 * Ne pas modifier à la main : éditer tools/schema/ puis relancer le générateur.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('files', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('institution_id')->nullable();
            $table->unsignedBigInteger('owner_user_id');
            $table->string('storage_key', 191);
            $table->string('original_name', 191);
            $table->string('mime', 100);
            $table->unsignedBigInteger('size_bytes');
            $table->string('scan_status', 24);
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['storage_key'], 'files_uq1');
            $table->index(['institution_id', 'owner_user_id'], 'files_idx1');
            $table->foreign(['institution_id'], 'files_fk1')->references(['id'])->on('institutions')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['owner_user_id'], 'files_fk2')->references(['id'])->on('users')->restrictOnDelete()->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('files');
    }
};
