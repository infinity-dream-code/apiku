<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('safety_confirmations', function (Blueprint $table) {
            $table->timestamp('no_response_notified_at')->nullable()->after('emergency_notified_at');
        });
    }

    public function down(): void
    {
        Schema::table('safety_confirmations', function (Blueprint $table) {
            $table->dropColumn('no_response_notified_at');
        });
    }
};
