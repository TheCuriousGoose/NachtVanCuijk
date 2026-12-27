<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureCanonicalHost
{
    /** @return list<string> patterns for TrustHosts: the host of APP_URL, with and without www */
    public static function trustedHosts(): array
    {
        return array_map(fn (string $host) => '^'.preg_quote($host).'$', self::hosts());
    }

    public function handle(Request $request, Closure $next): Response
    {
        $hosts = self::hosts();

        if (! app()->isProduction() || $hosts === [] || ! in_array($request->method(), ['GET', 'HEAD'], true)) {
            return $next($request);
        }

        // getHost() refuses a host that TrustHosts does not know.
        if ($request->getHost() !== $hosts[1]) {
            return $next($request);
        }

        $address = parse_url((string) config('app.url'));
        $scheme = $request->isSecure() ? 'https' : ($address['scheme'] ?? 'http');
        $port = isset($address['port']) ? ':'.$address['port'] : '';

        return redirect()->away($scheme.'://'.$hosts[0].$port.$request->getRequestUri(), 301);
    }

    /** @return list<string> the host of APP_URL first, then its other spelling */
    private static function hosts(): array
    {
        $host = strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST));

        if ($host === '') {
            return [];
        }

        return [$host, str_starts_with($host, 'www.') ? substr($host, 4) : 'www.'.$host];
    }
}
