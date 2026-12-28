<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $cols = [
                'blood_type',
                'allergies',
                'medical_notes',
                'share_medical_on_sos',
            ];
            $existing = array_values(array_filter(
                $cols,
                static fn (string $col) => Schema::hasColumn('users', $col)
            ));
            if ($existing !== []) {
                $table->dropColumn($existing);
            }
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'blood_type')) {
                $table->string('blood_type', 5)->nullable()->after('nik');
            }
            if (! Schema::hasColumn('users', 'allergies')) {
                $table->text('allergies')->nullable()->after('blood_type');
            }
            if (! Schema::hasColumn('users', 'medical_notes')) {
                $table->text('medical_notes')->nullable()->after('allergies');
            }
            if (! Schema::hasColumn('users', 'share_medical_on_sos')) {
                $table->boolean('share_medical_on_sos')->default(true)->after('medical_notes');
            }
        });
    }
};
