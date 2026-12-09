<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Table commercial_plans [G] — générée depuis le MPD du cahier des charges (§13.5).
 * Ne pas modifier à la main : éditer tools/schema/ puis relancer le générateur.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('commercial_plans', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 32);
            $table->string('name', 191);
            $table->json('pricing_data');
            $table->json('modules');
            $table->string('status', 24);
            $table->unsignedInteger('revision');
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['code', 'revision'], 'commercial_plans_uq1');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('commercial_plans');
    }
};
