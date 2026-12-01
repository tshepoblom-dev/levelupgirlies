<?php

namespace Webkul\Shop\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CanonicalHost
{
    /**
     * Send visitors of the http, www and index.php variants of the store to its canonical address.
     *
     * Any other host (localhost, staging) is left alone, and so are submitted forms and payment
     * notifications, which a redirect would turn into empty requests.
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->isMethod('GET') && ! $request->isMethod('HEAD')) {
            return $next($request);
        }

        $canonical = parse_url((string) config('app.url'));

        $host = strtolower($canonical['host'] ?? '');

        $bareHost = preg_replace('/^www\./', '', $host);

        if ($bareHost === '' || ! in_array($request->getHost(), [$bareHost, 'www.'.$bareHost], true)) {
            return $next($request);
        }

        $isCanonical = $request->getHost() === $host
            && ($request->isSecure() || ($canonical['scheme'] ?? '') !== 'https')
            && ! preg_match('#^/index\.php(/|\?|$)#', $request->getRequestUri());

        if ($isCanonical) {
            return $next($request);
        }

        $query = $request->server->get('QUERY_STRING');

        return redirect()->away(
            rtrim(config('app.url'), '/').'/'.ltrim($request->getPathInfo(), '/').($query ? '?'.$query : ''),
            301
        );
    }
}
