<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('nik', 16)->nullable()->unique()->after('phone');
        });

        Schema::create('communities', function (Blueprint $table) {
            $table->id();
            $table->string('code', 80)->unique();
            $table->string('name', 150);
            $table->string('type', 30)->default('rt');
            $table->string('province', 100)->nullable();
            $table->string('regency', 100)->nullable();
            $table->string('district', 100)->nullable();
            $table->string('village', 100)->nullable();
            $table->string('rw', 20)->nullable();
            $table->string('rt', 20)->nullable();
            $table->string('address_text', 255)->nullable();
            $table->foreignId('owner_user_id')->constrained('users')->cascadeOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['district', 'village', 'rt']);
            $table->index('type');
        });

        Schema::create('community_roster_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('community_id')->constrained('communities')->cascadeOnDelete();
            $table->string('nik', 16);
            $table->string('name', 100)->nullable();
            $table->string('phone', 20)->nullable();
            $table->string('notes', 255)->nullable();
            $table->string('status', 20)->default('listed');
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['community_id', 'nik']);
            $table->index('nik');
        });

        Schema::create('community_memberships', function (Blueprint $table) {
            $table->id();
            $table->foreignId('community_id')->constrained('communities')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('role', 20)->default('member');
            $table->string('nik', 16)->nullable();
            $table->string('status', 20)->default('active');
            $table->timestamp('joined_at')->nullable();
            $table->timestamps();

            $table->unique(['community_id', 'user_id']);
            $table->index(['community_id', 'status']);
        });

        Schema::create('community_join_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('community_id')->constrained('communities')->cascadeOnDelete();
            $table->string('nik', 16);
            $table->string('name', 100);
            $table->string('phone', 20);
            $table->string('password');
            $table->string('status', 20)->default('pending');
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('rejection_reason', 255)->nullable();
            $table->timestamps();

            $table->index(['community_id', 'status']);
            $table->index(['community_id', 'nik']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('community_join_requests');
        Schema::dropIfExists('community_memberships');
        Schema::dropIfExists('community_roster_entries');
        Schema::dropIfExists('communities');

        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['nik']);
            $table->dropColumn('nik');
        });
    }
};
