<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class AssignApiTrace
{
    public function handle(Request $request, Closure $next): Response
    {
        $request->attributes->set('trace_id', (string) Str::uuid());

        return $next($request);
    }
}
