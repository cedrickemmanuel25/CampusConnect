<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Photo de profil (ACC-09 « Modifier la photo ») : colonne absente du MPD §13.5, ajoutée à la main
 * (écart consigné dans docs/setup/KNOWN_ISSUES.md §H). Référence un fichier analysé du compte.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->unsignedBigInteger('avatar_file_id')->nullable()->after('phone');
            $table->foreign(['avatar_file_id'], 'users_fk_avatar')->references(['id'])->on('files')->nullOnDelete()->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropForeign('users_fk_avatar');
            $table->dropColumn('avatar_file_id');
        });
    }
};
