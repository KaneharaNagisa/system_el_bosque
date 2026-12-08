<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class DayUseAuthenticate
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! Auth::guard('dayuse')->check()) {
            return redirect('/dayuse/login?redirect='.urlencode($request->getRequestUri()));
        }

        Auth::shouldUse('dayuse');

        return $next($request);
    }
}
