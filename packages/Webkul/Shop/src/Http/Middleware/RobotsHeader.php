<?php

namespace Webkul\Shop\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RobotsHeader
{
    /**
     * Keep responses which are not storefront pages out of search results. The api has to stay
     * crawlable, because storefront pages are rendered from it.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $adminPath = config('app.admin_url');

        if ($request->is('api/*', $adminPath, $adminPath.'/*')) {
            $response->headers->set('X-Robots-Tag', 'noindex');
        }

        return $response;
    }
}
