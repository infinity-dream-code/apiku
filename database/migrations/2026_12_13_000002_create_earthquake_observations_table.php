<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('earthquake_observations', function (Blueprint $table) {
            $table->id();
            $table->string('source_key', 40);
            $table->string('source_group', 30);
            $table->string('source_role', 40);
            $table->string('observation_fingerprint', 64);
            $table->string('source_event_id', 80)->nullable();
            $table->foreignId('earthquake_event_id')
                ->nullable()
                ->constrained('earthquake_events')
                ->nullOnDelete();
            $table->string('match_status', 20)->default('unmatched');
            $table->string('match_method', 40)->nullable();
            $table->timestamp('occurred_at');
            $table->timestamp('fetched_at');
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->decimal('magnitude', 5, 3);
            $table->decimal('depth_km', 8, 2);
            $table->string('region')->nullable();
            $table->string('potency')->nullable();
            $table->text('felt')->nullable();
            $table->text('headline')->nullable();
            $table->text('narrative')->nullable();
            $table->string('shakemap_file')->nullable();
            $table->string('shakemap_url', 500)->nullable();
            $table->string('phase')->nullable();
            $table->string('source_status')->nullable();
            $table->string('data_quality', 30)->default('unknown');
            $table->json('raw_payload')->nullable();
            $table->json('extra_fields')->nullable();
            $table->timestamps();

            $table->unique(['source_key', 'observation_fingerprint'], 'eq_obs_source_fp_unique');
            $table->index(['source_key', 'source_event_id']);
            $table->index(['match_status', 'occurred_at']);
            $table->index(['earthquake_event_id', 'source_key']);
            $table->index('occurred_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('earthquake_observations');
    }
};
