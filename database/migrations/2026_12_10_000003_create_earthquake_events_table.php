<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('earthquake_events', function (Blueprint $table) {
            $table->id();
            $table->char('fingerprint', 64)->unique();
            $table->timestamp('bmkg_datetime');
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->decimal('magnitude', 4, 2);
            $table->decimal('depth_km', 8, 2);
            $table->string('region');
            $table->string('potency')->nullable();
            $table->text('felt')->nullable();
            $table->string('shakemap_file')->nullable();
            $table->string('shakemap_url', 500)->nullable();
            $table->string('source_feed', 30);
            $table->json('raw_payload')->nullable();
            $table->timestamp('first_seen_at');
            $table->timestamp('last_updated_at');
            $table->timestamps();

            $table->index('bmkg_datetime');
            $table->index(['latitude', 'longitude']);
            $table->index('magnitude');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('earthquake_events');
    }
};
