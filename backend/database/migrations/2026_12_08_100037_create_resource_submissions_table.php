<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Table resource_submissions [L] — générée depuis le MPD du cahier des charges (§13.5).
 * Ne pas modifier à la main : éditer tools/schema/ puis relancer le générateur.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('resource_submissions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('institution_id');
            $table->unsignedBigInteger('resource_id');
            $table->unsignedBigInteger('enrollment_id');
            $table->unsignedBigInteger('file_id');
            $table->dateTime('submitted_at', 6);
            $table->text('feedback')->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['institution_id', 'id'], 'resource_submissions_uq1');
            $table->unique(['institution_id', 'resource_id', 'enrollment_id'], 'resource_submissions_uq2');
            $table->foreign(['institution_id', 'resource_id'], 'resource_submissions_fk1')->references(['institution_id', 'id'])->on('teaching_resources')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id', 'enrollment_id'], 'resource_submissions_fk2')->references(['institution_id', 'id'])->on('enrollments')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id'], 'resource_submissions_fk3')->references(['id'])->on('institutions')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['file_id'], 'resource_submissions_fk4')->references(['id'])->on('files')->restrictOnDelete()->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('resource_submissions');
    }
};
