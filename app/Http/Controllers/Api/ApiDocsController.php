<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\File;

class ApiDocsController extends Controller
{
    public function ui(): Response
    {
        return response()->view('api.docs');
    }

    public function openapi(): JsonResponse
    {
        $path = storage_path('api-docs/openapi.json');

        if (! File::exists($path)) {
            return response()->json([
                'success' => false,
                'message' => 'OpenAPI spec tidak ditemukan.',
            ], 404);
        }

        $spec = json_decode(File::get($path), true);

        if (! is_array($spec)) {
            return response()->json([
                'success' => false,
                'message' => 'OpenAPI spec rusak.',
            ], 500);
        }

        // Sesuaikan server URL dengan host saat ini agar "Try it out" akurat.
        $spec['servers'] = [
            [
                'url' => url('/api/v1'),
                'description' => 'SELAMET API v1',
            ],
        ];

        return response()->json($spec);
    }
}
