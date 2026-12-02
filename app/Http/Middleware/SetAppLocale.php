<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

class SetAppLocale
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        /** @var list<string> $supportedLocales */
        $supportedLocales = config('app.supported_locales', ['en', 'ar']);

        $locale = $request->getPreferredLanguage($supportedLocales)
            ?? (string) config('app.fallback_locale', 'en');

        App::setLocale($locale);

        return $next($request);
    }
}
