<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('earthquake_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('earthquake_event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('device_token_id')->nullable()->constrained()->nullOnDelete();
            $table->string('notification_type', 40)->default('earthquake_alert');
            $table->string('match_type', 40);
            $table->decimal('distance_km', 8, 2)->nullable();
            $table->string('title', 150);
            $table->text('body');
            $table->json('payload')->nullable();
            $table->string('status', 20)->default('pending');
            $table->string('provider_message_id', 100)->nullable();
            $table->text('error_message')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->unique(
                ['earthquake_event_id', 'user_id', 'notification_type'],
                'earthquake_notifications_unique'
            );
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('earthquake_notifications');
    }
};
