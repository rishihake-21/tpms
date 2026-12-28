<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class PrivateDriveShare
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $response->headers->set('Cache-Control','private, no-store, max-age=0');
        $response->headers->set('Referrer-Policy','no-referrer');
        $response->headers->set('X-Robots-Tag','noindex, nofollow, noarchive');
        $response->headers->set('Content-Security-Policy', "default-src 'none'; style-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'");

        return $response;
    }
}
