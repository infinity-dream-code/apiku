<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('emergency_notification_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('emergency_contact_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('sos_report_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('safety_confirmation_id')->nullable()->constrained()->nullOnDelete();
            $table->string('channel', 20)->default('fonnte');
            $table->string('target_phone', 20);
            $table->text('message');
            $table->string('status', 20)->default('pending');
            $table->json('provider_response')->nullable();
            $table->unsignedInteger('attempts')->default(0);
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('emergency_notification_logs');
    }
};
