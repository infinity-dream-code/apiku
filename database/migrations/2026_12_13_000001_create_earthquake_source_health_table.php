<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('earthquake_source_health', function (Blueprint $table) {
            $table->id();
            $table->string('source_key', 40)->unique();
            $table->string('status', 20)->default('unknown');
            $table->timestamp('last_polled_at')->nullable();
            $table->timestamp('last_success_at')->nullable();
            $table->timestamp('last_failure_at')->nullable();
            $table->timestamp('last_data_at')->nullable();
            $table->unsignedInteger('last_http_status')->nullable();
            $table->unsignedInteger('last_latency_ms')->nullable();
            $table->unsignedInteger('last_event_count')->default(0);
            $table->unsignedInteger('consecutive_failures')->default(0);
            $table->unsignedBigInteger('events_found_total')->default(0);
            $table->unsignedBigInteger('duplicates_total')->default(0);
            $table->unsignedBigInteger('unmatched_total')->default(0);
            $table->text('last_error')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('earthquake_source_health');
    }
};
