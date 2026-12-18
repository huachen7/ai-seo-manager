<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Http\JsonResponse;

class ApiResponse
{
    public static function ok(mixed $data = null, array $meta = [], int $status = 200): JsonResponse
    {
        return new JsonResponse([
            'data' => $data,
            'meta' => (object) $meta,
            'request_id' => request()->attributes->get('request_id'),
        ], $status, [], JSON_UNESCAPED_UNICODE);
    }

    public static function error(string $code, string $message, int $status = 422, array $details = []): JsonResponse
    {
        return new JsonResponse([
            'error' => [
                'code' => $code,
                'message' => $message,
                'details' => (object) $details,
            ],
            'request_id' => request()->attributes->get('request_id'),
        ], $status, [], JSON_UNESCAPED_UNICODE);
    }
}
