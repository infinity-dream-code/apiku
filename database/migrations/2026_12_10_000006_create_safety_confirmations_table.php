<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('safety_confirmations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('earthquake_event_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 30)->default('BELUM_MERESPONS');
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->text('note')->nullable();
            $table->timestamp('responded_at')->nullable();
            $table->timestamp('emergency_notified_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'earthquake_event_id'], 'safety_confirmations_user_event_unique');
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('safety_confirmations');
    }
};
