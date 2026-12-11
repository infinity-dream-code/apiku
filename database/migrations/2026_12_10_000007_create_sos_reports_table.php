<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sos_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('earthquake_event_id')->nullable()->constrained()->nullOnDelete();
            $table->string('trigger_type', 40);
            $table->string('status', 20)->default('received');
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->decimal('location_accuracy_m', 8, 2)->nullable();
            $table->timestamp('location_updated_at')->nullable();
            $table->text('message')->nullable();
            $table->timestamp('reported_at');
            $table->timestamps();

            $table->index(['user_id', 'reported_at']);
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sos_reports');
    }
};
