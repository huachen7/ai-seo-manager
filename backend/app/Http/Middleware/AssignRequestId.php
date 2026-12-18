<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class AssignRequestId
{
    public function handle(Request $request, Closure $next): Response
    {
        $request->attributes->set('request_id', $request->headers->get('X-Request-Id') ?: (string) Str::uuid());
        $response = $next($request);
        $response->headers->set('X-Request-Id', (string) $request->attributes->get('request_id'));

        return $response;
    }
}
