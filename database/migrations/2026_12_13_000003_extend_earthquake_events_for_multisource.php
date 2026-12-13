<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('earthquake_events', function (Blueprint $table) {
            $table->string('alert_status', 30)->default('preliminary')->after('source_feed');
            $table->string('primary_source_key', 40)->nullable()->after('alert_status');
            $table->string('data_quality', 30)->nullable()->after('primary_source_key');
            $table->json('official_event_ids')->nullable()->after('data_quality');
            $table->text('narrative')->nullable()->after('official_event_ids');
            $table->json('parameter_variants')->nullable()->after('narrative');
            $table->boolean('is_stale')->default(false)->after('parameter_variants');
            $table->timestamp('notified_at')->nullable()->after('is_stale');
            $table->timestamp('parameters_updated_at')->nullable()->after('notified_at');

            $table->index('alert_status');
            $table->index('primary_source_key');
        });
    }

    public function down(): void
    {
        Schema::table('earthquake_events', function (Blueprint $table) {
            $table->dropIndex(['alert_status']);
            $table->dropIndex(['primary_source_key']);
            $table->dropColumn([
                'alert_status',
                'primary_source_key',
                'data_quality',
                'official_event_ids',
                'narrative',
                'parameter_variants',
                'is_stale',
                'notified_at',
                'parameters_updated_at',
            ]);
        });
    }
};
