<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Historis: sempat menambah activities + flag share.
 * Kolom/tabel itu sudah di-drop di migrasi berikutnya.
 * File ini dibiarkan no-op agar migration history tetap aman.
 */
return new class extends Migration
{
    public function up(): void
    {
        //
    }

    public function down(): void
    {
        //
    }
};
