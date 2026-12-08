<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cameras', function (Blueprint $table) {
            // Ce que Laravel a demandé à Frigate, et ce que Frigate dit appliquer.
            // Une commande envoyée n'est pas une commande exécutée.
            $table->json('frigate_desired')->nullable();
            $table->json('frigate_reported')->nullable();
            $table->timestamp('frigate_requested_at')->nullable();
            $table->timestamp('frigate_reported_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('cameras', function (Blueprint $table) {
            $table->dropColumn(['frigate_desired', 'frigate_reported', 'frigate_requested_at', 'frigate_reported_at']);
        });
    }
};
