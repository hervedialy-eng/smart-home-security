<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('site_id')->constrained()->cascadeOnDelete();
            $table->foreignId('camera_id')->constrained()->cascadeOnDelete();
            $table->foreignId('zone_id')->nullable()->constrained()->nullOnDelete();
            // Identifiant Frigate : clé d'idempotence pour l'upsert du consommateur MQTT.
            $table->string('source_event_id')->unique();
            $table->string('type');
            $table->string('label')->nullable();
            $table->decimal('confidence', 5, 4)->nullable();
            $table->timestamp('started_at');
            $table->timestamp('ended_at')->nullable();
            $table->string('review_status')->default('detected');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_note')->nullable();
            $table->timestamps();
            $table->index(['site_id', 'started_at']);
        });

        Schema::create('media', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->string('kind');
            $table->string('uri');
            $table->char('sha256', 64)->nullable();
            $table->unsignedBigInteger('bytes')->nullable();
            $table->timestamp('retention_until')->nullable();
            // Preuve protégée : jamais purgée silencieusement.
            $table->boolean('protected')->default(false);
            $table->string('status')->default('recording');
            $table->string('backup_status')->default('pending');
            $table->unsignedSmallInteger('backup_attempts')->default(0);
            $table->timestamps();
            $table->index('retention_until');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('media');
        Schema::dropIfExists('events');
    }
};
