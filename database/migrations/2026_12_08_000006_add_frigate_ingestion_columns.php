<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            // Objets et zones signalés par Frigate. Jamais de sous-étiquette
            // (nom reconnu, plaque) : la reconnaissance faciale reste désactivée.
            $table->json('objects')->nullable()->after('label');
            $table->json('zones')->nullable()->after('objects');
            // Décision de conservation de l'incident : s'applique aussi aux médias arrivés après la revue.
            $table->boolean('evidence_protected')->default(false)->after('review_note');
        });

        Schema::table('media', function (Blueprint $table) {
            // Une seule capture et un seul clip par événement : l'ingestion reste idempotente.
            $table->unique(['event_id', 'kind']);
        });

        Schema::table('alert_deliveries', function (Blueprint $table) {
            $table->unique(['event_id', 'user_id', 'channel']);
            $table->string('error')->nullable()->after('state');
        });
    }

    public function down(): void
    {
        Schema::table('alert_deliveries', function (Blueprint $table) {
            $table->dropUnique(['event_id', 'user_id', 'channel']);
            $table->dropColumn('error');
        });

        Schema::table('media', function (Blueprint $table) {
            $table->dropUnique(['event_id', 'kind']);
        });

        Schema::table('events', function (Blueprint $table) {
            $table->dropColumn(['objects', 'zones', 'evidence_protected']);
        });
    }
};
