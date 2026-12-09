<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Table roles [G] — générée depuis le MPD du cahier des charges (§13.5).
 * Ne pas modifier à la main : éditer tools/schema/ puis relancer le générateur.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('roles', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 64);
            $table->string('label', 100);
            $table->string('scope', 16);
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['code'], 'roles_uq1');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('roles');
    }
};
