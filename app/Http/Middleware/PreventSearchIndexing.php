<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class PreventSearchIndexing
{
    public const DIRECTIVE = 'noindex, nofollow, noarchive, nosnippet';

    /**
     * Ask crawlers not to index or follow any response.
     *
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $response->headers->set('X-Robots-Tag', self::DIRECTIVE);

        return $response;
    }
}
