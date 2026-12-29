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
        if (in_array($response->getStatusCode(), [403, 404, 409, 429], true)) {
            $status = $response->getStatusCode();
            $retry = $response->headers->get('Retry-After');
            $response = response()->view('shares.unavailable', ['status'=>$status], $status);
            if ($retry !== null) {
                $response->headers->set('Retry-After', $retry);
            }
        }
        $response->headers->set('Cache-Control','private, no-store, max-age=0');
        $response->headers->set('Referrer-Policy','no-referrer');
        $response->headers->set('X-Robots-Tag','noindex, nofollow, noarchive');
        $response->headers->set('Content-Security-Policy', "default-src 'none'; style-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'");

        return $response;
    }
}
