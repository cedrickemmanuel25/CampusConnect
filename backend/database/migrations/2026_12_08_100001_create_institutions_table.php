<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Table institutions [G] — générée depuis le MPD du cahier des charges (§13.5).
 * Ne pas modifier à la main : éditer tools/schema/ puis relancer le générateur.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('institutions', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 32);
            $table->string('name', 191);
            $table->string('type', 32);
            $table->string('city', 100);
            $table->string('contact_email', 191);
            $table->string('status', 24);
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['code'], 'institutions_uq1');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('institutions');
    }
};
