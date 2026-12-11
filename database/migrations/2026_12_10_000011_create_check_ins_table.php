<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('check_ins', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('question');
            $table->string('status', 30)->default('PENDING'); // PENDING, YA, TIDAK
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('warned_at')->nullable();
            $table->timestamp('responded_at')->nullable();
            $table->timestamp('emergency_notified_at')->nullable();
            $table->date('check_in_date'); // tanggal lokal check-in
            $table->timestamps();

            $table->unique(['user_id', 'check_in_date']);
            $table->index(['status', 'sent_at']);
            $table->index(['status', 'warned_at']);
        });

        Schema::table('emergency_notification_logs', function (Blueprint $table) {
            $table->foreignId('check_in_id')
                ->nullable()
                ->after('safety_confirmation_id')
                ->constrained('check_ins')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('emergency_notification_logs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('check_in_id');
        });

        Schema::dropIfExists('check_ins');
    }
};
