<?php

namespace App\Support;

class PhoneNumber
{
    /**
     * Ambil digit saja (hapus spasi, strip, plus, huruf).
     */
    public static function normalize(?string $phone): ?string
    {
        if ($phone === null) {
            return null;
        }

        $digits = preg_replace('/\D+/', '', $phone) ?? '';

        return $digits === '' ? null : $digits;
    }

    /**
     * Format HP Indonesia: 08xxxxxxxx atau 62xxxxxxxx, panjang 10–18 digit.
     *
     * @return list<string>
     */
    public static function rules(bool $required = true): array
    {
        return [
            $required ? 'required' : 'sometimes',
            'string',
            'min:10',
            'max:18',
            'regex:/^(08\d{8,16}|62\d{8,16})$/',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(string $field = 'phone'): array
    {
        return [
            "{$field}.regex" => 'Nomor HP harus angka saja, diawali 08 atau 62, panjang 10–18 digit.',
            "{$field}.min" => 'Nomor HP minimal 10 digit.',
            "{$field}.max" => 'Nomor HP maksimal 18 digit.',
        ];
    }
}
