<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('users')) {
            return;
        }

        if (Schema::hasColumn('users', 'email')) {
            if (Schema::getConnection()->getDriverName() === 'mysql') {
                // Lepas unique index lalu drop kolom (aman di hosting shared).
                try {
                    DB::statement('ALTER TABLE `users` DROP INDEX `users_email_unique`');
                } catch (\Throwable) {
                    // ignore
                }
                DB::statement('ALTER TABLE `users` DROP COLUMN `email`');
            } else {
                Schema::table('users', function (Blueprint $table) {
                    $table->dropColumn('email');
                });
            }
        }

        if (Schema::hasColumn('users', 'email_verified_at')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('email_verified_at');
            });
        }
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'email')) {
                $table->string('email')->nullable()->unique();
            }
            if (! Schema::hasColumn('users', 'email_verified_at')) {
                $table->timestamp('email_verified_at')->nullable();
            }
        });
    }
};
