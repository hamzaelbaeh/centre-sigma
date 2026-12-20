<?php

namespace App\Http\Middleware;

use App\Services\PushReminders;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Fallback when the hosting cron is not set: after a page is sent, check the reminders (at most every 4 minutes). */
class PushTick
{
    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        if (app()->runningUnitTests()) return;
        PushReminders::tick();
    }
}
