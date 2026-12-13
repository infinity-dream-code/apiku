<?php

namespace App\Services\Community;

use App\Models\Community;
use Illuminate\Support\Str;

class CommunityCodeGenerator
{
    /**
     * Format: INA-{YEAR}-{DISTRICT}-{VILLAGE}-{RT}[+suffix jika bentrok]
     */
    public function generate(array $parts): string
    {
        $year = now(config('selamet.check_in.timezone', 'Asia/Jakarta'))->format('Y');

        $district = $this->slug($parts['district'] ?? 'KECAMATAN');
        $village = $this->slug($parts['village'] ?? 'DESA');
        $rt = $this->slug($parts['rt'] ?? 'RT');

        $base = "INA-{$year}-{$district}-{$village}-{$rt}";
        $code = $base;
        $i = 2;

        while (Community::query()->where('code', $code)->exists()) {
            $code = $base.'-'.$i;
            $i++;
        }

        return $code;
    }

    private function slug(string $value): string
    {
        $value = Str::upper(trim($value));
        $value = preg_replace('/[^A-Z0-9]+/', '-', $value) ?? 'X';
        $value = trim($value, '-');

        return $value !== '' ? Str::limit($value, 24, '') : 'X';
    }
}
