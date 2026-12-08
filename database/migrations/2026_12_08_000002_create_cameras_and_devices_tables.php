<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cameras', function (Blueprint $table) {
            $table->id();
            $table->foreignId('site_id')->constrained()->cascadeOnDelete();
            $table->foreignId('room_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->string('model')->nullable();
            $table->string('firmware')->nullable();
            // Nom de la caméra dans Frigate/go2rtc. Jamais d'URL RTSP ni d'identifiant ici :
            // les secrets restent dans la configuration Frigate hors dépôt.
            $table->string('frigate_name');
            $table->string('status')->default('unknown');
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamps();
            $table->unique(['site_id', 'frigate_name']);
        });

        Schema::create('devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('site_id')->constrained()->cascadeOnDelete();
            $table->foreignId('room_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind');
            $table->string('name');
            // Identifiant d'entité Home Assistant (ex. light.salon), autorisé côté serveur.
            $table->string('entity_ref');
            $table->boolean('reports_state')->default(true);
            $table->string('status')->default('unknown');
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamps();
            $table->unique(['site_id', 'entity_ref']);
        });

        Schema::create('zones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('camera_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->json('polygon')->nullable();
            $table->timestamps();
        });

        Schema::create('rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('site_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('trigger');
            $table->json('conditions')->nullable();
            $table->json('actions')->nullable();
            $table->unsignedSmallInteger('priority')->default(100);
            $table->unsignedInteger('cooldown_seconds')->default(60);
            $table->boolean('enabled')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rules');
        Schema::dropIfExists('zones');
        Schema::dropIfExists('devices');
        Schema::dropIfExists('cameras');
    }
};
