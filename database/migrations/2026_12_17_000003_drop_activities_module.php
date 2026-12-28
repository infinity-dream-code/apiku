<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('activities');

        if (Schema::hasColumn('users', 'share_activity_with_community')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('share_activity_with_community');
            });
        }
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'share_activity_with_community')) {
                $table->boolean('share_activity_with_community')->default(false)->after('nik');
            }
        });

        if (! Schema::hasTable('activities')) {
            Schema::create('activities', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('type', 20)->default('run');
                $table->unsignedInteger('distance_m')->default(0);
                $table->unsignedInteger('duration_seconds')->default(0);
                $table->unsignedInteger('steps')->nullable();
                $table->decimal('calories', 8, 1)->nullable();
                $table->timestamp('started_at');
                $table->timestamp('ended_at')->nullable();
                $table->json('route_points')->nullable();
                $table->boolean('share_with_community')->default(false);
                $table->string('note', 255)->nullable();
                $table->timestamps();
                $table->index(['user_id', 'started_at']);
                $table->index(['user_id', 'type', 'started_at']);
            });
        }
    }
};
