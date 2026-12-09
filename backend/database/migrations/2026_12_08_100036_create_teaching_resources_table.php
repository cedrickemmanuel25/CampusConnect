<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Table teaching_resources [L] — générée depuis le MPD du cahier des charges (§13.5).
 * Ne pas modifier à la main : éditer tools/schema/ puis relancer le générateur.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('teaching_resources', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('institution_id');
            $table->unsignedBigInteger('assignment_id');
            $table->unsignedBigInteger('author_id');
            $table->string('title', 191);
            $table->text('description');
            $table->string('kind', 24);
            $table->unsignedBigInteger('file_id')->nullable();
            $table->string('external_url', 500)->nullable();
            $table->string('status', 24);
            $table->unsignedInteger('revision');
            $table->dateTime('due_at', 6)->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['institution_id', 'id'], 'teaching_resources_uq1');
            $table->index(['institution_id', 'assignment_id', 'status'], 'teaching_resources_idx1');
            $table->foreign(['institution_id', 'assignment_id'], 'teaching_resources_fk1')->references(['institution_id', 'id'])->on('course_assignments')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id', 'author_id'], 'teaching_resources_fk2')->references(['institution_id', 'id'])->on('institution_users')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['institution_id'], 'teaching_resources_fk3')->references(['id'])->on('institutions')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['file_id'], 'teaching_resources_fk4')->references(['id'])->on('files')->restrictOnDelete()->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('teaching_resources');
    }
};
