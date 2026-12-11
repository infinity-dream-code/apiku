<?php

namespace App\Http\Requests\Api;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * Semua request API SELAMET harus gagal validasi sebagai JSON,
 * bukan redirect HTML (Swagger sering kirim Accept wildcard).
 */
abstract class ApiFormRequest extends FormRequest
{
    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->json([
            'success' => false,
            'message' => 'Data tidak valid.',
            'errors' => $validator->errors(),
        ], 422));
    }

    public function expectsJson(): bool
    {
        return true;
    }
}
