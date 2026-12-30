<?php

namespace App\Http\Middleware;

use App\Support\LocaleUrl;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * On a storefront page shown in Russian or English, every internal link
 * gets `?lang=`: a crawler (no session) then stays in that language from
 * page to page, and a link a person copies opens in the language they saw.
 * Default-language pages are not touched.
 */
class KeepLocaleInLinks
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $locale = app()->getLocale();

        if ($locale === config('ribbon.locales')[0]
            || ! $request->isMethod('GET')
            || $request->is('admin*', 'seller/*', 'livewire*')
            || $response->getStatusCode() !== 200
            || ! str_contains((string) $response->headers->get('Content-Type'), 'text/html')
            || ! is_string($content = $response->getContent()) || $content === '') {
            return $response;
        }

        $response->setContent(LocaleUrl::keepInHtml($content, $locale));

        return $response;
    }
}
