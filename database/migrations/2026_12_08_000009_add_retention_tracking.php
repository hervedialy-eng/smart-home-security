<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('media', function (Blueprint $table) {
            // Confirmation par Frigate que le fichier est conservé indéfiniment (preuve).
            $table->timestamp('retained_at')->nullable()->after('protected');
            $table->timestamp('expired_at')->nullable()->after('retained_at');
        });
    }

    public function down(): void
    {
        Schema::table('media', function (Blueprint $table) {
            $table->dropColumn(['retained_at', 'expired_at']);
        });
    }
};
