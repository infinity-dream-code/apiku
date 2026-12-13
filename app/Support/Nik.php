<?php

namespace App\Support;

class Nik
{
    public static function normalize(?string $nik): ?string
    {
        if ($nik === null) {
            return null;
        }

        $digits = preg_replace('/\D+/', '', $nik) ?? '';

        return $digits === '' ? null : $digits;
    }

    /**
     * @return list<string>
     */
    public static function rules(bool $required = true): array
    {
        return [
            $required ? 'required' : 'sometimes',
            'string',
            'size:16',
            'regex:/^\d{16}$/',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(string $field = 'nik'): array
    {
        return [
            "{$field}.size" => 'NIK harus 16 digit.',
            "{$field}.regex" => 'NIK harus berupa 16 digit angka.',
        ];
    }
}
