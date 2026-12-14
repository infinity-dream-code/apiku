<?php

namespace App\Support;

class PhoneNumber
{
    public static function normalize(?string $phone): ?string
    {
        if ($phone === null) {
            return null;
        }

        $digits = preg_replace('/\D+/', '', $phone) ?? '';

        return $digits === '' ? null : $digits;
    }

    public static function canonical(?string $phone): ?string
    {
        $digits = self::normalize($phone);
        if ($digits === null) {
            return null;
        }

        if (str_starts_with($digits, '62') && strlen($digits) >= 11) {
            $rest = substr($digits, 2);
            if (str_starts_with($rest, '0')) {
                $rest = ltrim($rest, '0');
            }

            return $rest === '' ? null : '0'.$rest;
        }

        if (str_starts_with($digits, '8') && ! str_starts_with($digits, '08')) {
            return '0'.$digits;
        }

        return $digits;
    }

    public static function forFonnte(?string $phone): ?string
    {
        return self::canonical($phone);
    }

    public static function lookupVariants(?string $phone): array
    {
        $normalized = self::normalize($phone);
        $canonical = self::canonical($phone);
        $variants = array_values(array_filter([$normalized, $canonical]));

        if (is_string($canonical) && str_starts_with($canonical, '0')) {
            $variants[] = '62'.substr($canonical, 1);
        }

        return array_values(array_unique($variants));
    }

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

    public static function messages(string $field = 'phone'): array
    {
        return [
            "{$field}.regex" => 'Nomor HP harus angka saja, diawali 08 atau 62, panjang 10–18 digit. Contoh: 081234567890 atau 628123456789.',
            "{$field}.min" => 'Nomor HP minimal 10 digit.',
            "{$field}.max" => 'Nomor HP maksimal 18 digit.',
        ];
    }
}