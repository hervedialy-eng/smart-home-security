<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cameras', function (Blueprint $table) {
            $table->boolean('enabled')->default(true)->after('frigate_name');
            // Les caméras existantes (salon) utilisaient la mire de test.
            $table->string('source_type')->default('test')->after('enabled');
            // Adresse du flux, CHIFFRÉE (cast « encrypted ») : elle peut contenir un mot de passe.
            // Jamais réaffichée en clair, jamais journalisée.
            $table->text('source_url')->nullable()->after('source_type');
        });
    }

    public function down(): void
    {
        Schema::table('cameras', function (Blueprint $table) {
            $table->dropColumn(['enabled', 'source_type', 'source_url']);
        });
    }
};
