<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Table applications [G] — générée depuis le MPD du cahier des charges (§13.5).
 * Ne pas modifier à la main : éditer tools/schema/ puis relancer le générateur.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('applications', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('offer_id');
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('resume_id');
            $table->json('profile_snapshot');
            $table->text('message')->nullable();
            $table->dateTime('consent_at', 6);
            $table->string('status', 24);
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['offer_id', 'user_id'], 'applications_uq1');
            $table->foreign(['offer_id'], 'applications_fk1')->references(['id'])->on('offers')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['user_id'], 'applications_fk2')->references(['id'])->on('users')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['resume_id'], 'applications_fk3')->references(['id'])->on('resumes')->restrictOnDelete()->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('applications');
    }
};
