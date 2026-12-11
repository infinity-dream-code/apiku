<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Historis: dulu email dibuat NOT NULL. Skip jika kolom sudah tidak ada.
        if (
            Schema::getConnection()->getDriverName() === 'mysql'
            && Schema::hasColumn('users', 'email')
        ) {
            DB::statement('ALTER TABLE `users` MODIFY `email` VARCHAR(255) NULL');
        }
    }

    public function down(): void
    {
        // no-op
    }
};
