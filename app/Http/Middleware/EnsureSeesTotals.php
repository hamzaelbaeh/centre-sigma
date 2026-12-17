<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Pages with the centre's totals (stats, reports, exports, expenses): not for the secretary (see User::seesTotals). */
class EnsureSeesTotals
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($request->user()?->seesTotals(), 403, __('Accès réservé à l\'administration.'));

        return $next($request);
    }
}
