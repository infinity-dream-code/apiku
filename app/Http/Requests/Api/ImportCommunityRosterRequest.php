<?php

namespace App\Http\Requests\Api;

use App\Support\Nik;

class ImportCommunityRosterRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'roster' => ['required_without:file', 'array', 'max:5000'],
            'roster.*.nik' => array_merge(Nik::rules(), []),
            'roster.*.name' => ['nullable', 'string', 'max:100'],
            'roster.*.phone' => ['nullable', 'string', 'max:18'],
            'roster.*.notes' => ['nullable', 'string', 'max:255'],
            'file' => [
                'required_without:roster',
                'file',
                'max:10240',
                'mimes:csv,txt,xlsx,xls,ods,pdf',
            ],
        ];
    }

    public function messages(): array
    {
        return array_merge(Nik::messages('roster.*.nik'), [
            'file.mimes' => 'Format file: CSV, TXT, Excel (.xlsx/.xls), atau PDF.',
            'file.max' => 'Ukuran file maksimal 10 MB.',
        ]);
    }
}
