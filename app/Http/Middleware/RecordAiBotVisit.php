<?php

namespace App\Http\Middleware;

use App\Models\AiBotVisit;
use App\Support\AiBots;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Counts page reads by known AI bots for the admin SEO report. People and
 * ordinary search engines are not counted, and a failure to count never
 * affects the page.
 */
class RecordAiBotVisit
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($request->isMethod('GET') && $response->getStatusCode() === 200 && ! $request->is('admin*', 'seller/*', 'livewire*')
            && ($bot = AiBots::match($request->userAgent()))) {
            try {
                // Path only: a query string could carry a search phrase.
                AiBotVisit::record($bot, '/'.ltrim($request->path(), '/'));
            } catch (Throwable) {
                // e.g. the table is not migrated yet.
            }
        }

        return $response;
    }
}
