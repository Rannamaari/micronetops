<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Read-only API access for finance reporting.
 *
 * Accepts the read-only token (FINANCE_READ_TOKEN). That token works on GET requests only and
 * cannot be used on any other API route, so it can be shared with a reporting tool safely.
 * The main bot token (OPENCLAW_API_TOKEN) is accepted too, so existing integrations can read.
 */
class FinanceReadTokenMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->isMethod('GET') && ! $request->isMethod('HEAD')) {
            return response()->json(['error' => 'Read-only endpoint.'], 405);
        }

        $tokens = array_filter([
            (string) config('app.finance_read_token'),
            (string) config('app.openclaw_api_token'),
        ]);

        if (empty($tokens)) {
            return response()->json(['error' => 'API token not configured on server.'], 500);
        }

        $provided = (string) $request->bearerToken();

        foreach ($tokens as $token) {
            if ($provided !== '' && hash_equals($token, $provided)) {
                return $next($request);
            }
        }

        return response()->json(['error' => 'Unauthorized. Invalid or missing API token.'], 401);
    }
}
